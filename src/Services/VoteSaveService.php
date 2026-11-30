<?php

declare(strict_types=1);

namespace ThreadHub\Services;

use PDO;
use ThreadHub\ConflictException;
use ThreadHub\NotFoundException;
use ThreadHub\ValidationException;

final class VoteSaveService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Cast, switch, or remove a thread vote atomically (FR-14, T-06).
     * Submitting the same value (+1 or -1) toggles the existing vote off; value 0 explicitly clears it.
     *
     * @return array{target_type: string, target_id: int, user_vote: int, score: int}
     */
    public function voteThread(int $userId, int $threadId, int $value): array
    {
        $this->assertValidVoteValue($value);
        if ($threadId <= 0) {
            throw new NotFoundException('Discussion thread not found.');
        }

        $this->pdo->beginTransaction();
        try {
            $exists = $this->pdo->prepare('SELECT id FROM threads WHERE id = ? LOCK IN SHARE MODE');
            $exists->execute([$threadId]);
            if ($exists->fetch() === false) {
                throw new NotFoundException('Discussion thread not found.');
            }

            $newVote = $this->applyVote(
                'thread_votes',
                'thread_id',
                $userId,
                $threadId,
                $value
            );

            $scoreStmt = $this->pdo->prepare('SELECT COALESCE(SUM(value), 0) FROM thread_votes WHERE thread_id = ?');
            $scoreStmt->execute([$threadId]);
            $score = (int) $scoreStmt->fetchColumn();

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return [
            'target_type' => 'thread',
            'target_id' => $threadId,
            'user_vote' => $newVote,
            'score' => $score,
        ];
    }

    /**
     * Cast, switch, or remove a reply vote atomically while rejecting deleted replies (FR-14, NFR-06).
     *
     * @return array{target_type: string, target_id: int, user_vote: int, score: int}
     */
    public function voteReply(int $userId, int $replyId, int $value): array
    {
        $this->assertValidVoteValue($value);
        if ($replyId <= 0) {
            throw new NotFoundException('Reply not found.');
        }

        $this->pdo->beginTransaction();
        try {
            $exists = $this->pdo->prepare('SELECT id, deleted_at FROM replies WHERE id = ? FOR UPDATE');
            $exists->execute([$replyId]);
            $reply = $exists->fetch();
            if (!is_array($reply)) {
                throw new NotFoundException('Reply not found.');
            }
            if ($reply['deleted_at'] !== null) {
                throw new ConflictException('Cannot vote on a deleted reply.');
            }

            $newVote = $this->applyVote(
                'reply_votes',
                'reply_id',
                $userId,
                $replyId,
                $value
            );

            $scoreStmt = $this->pdo->prepare('SELECT COALESCE(SUM(value), 0) FROM reply_votes WHERE reply_id = ?');
            $scoreStmt->execute([$replyId]);
            $score = (int) $scoreStmt->fetchColumn();

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return [
            'target_type' => 'reply',
            'target_id' => $replyId,
            'user_vote' => $newVote,
            'score' => $score,
        ];
    }

    /**
     * Save or unsave a discussion for a member's private saved list (FR-15, T-06).
     *
     * @return array{thread_id: int, is_saved: bool}
     */
    public function toggleSave(int $userId, int $threadId, ?bool $desiredSaved = null): array
    {
        if ($threadId <= 0) {
            throw new NotFoundException('Discussion thread not found.');
        }

        $this->pdo->beginTransaction();
        try {
            $exists = $this->pdo->prepare('SELECT id FROM threads WHERE id = ? LOCK IN SHARE MODE');
            $exists->execute([$threadId]);
            if ($exists->fetch() === false) {
                throw new NotFoundException('Discussion thread not found.');
            }

            $check = $this->pdo->prepare(
                'SELECT 1 FROM saved_posts WHERE user_id = ? AND thread_id = ? FOR UPDATE'
            );
            $check->execute([$userId, $threadId]);
            $currentlySaved = $check->fetch() !== false;

            $targetState = $desiredSaved ?? !$currentlySaved;

            if ($targetState && !$currentlySaved) {
                $ins = $this->pdo->prepare('INSERT INTO saved_posts (user_id, thread_id) VALUES (?, ?)');
                $ins->execute([$userId, $threadId]);
            } elseif (!$targetState && $currentlySaved) {
                $del = $this->pdo->prepare('DELETE FROM saved_posts WHERE user_id = ? AND thread_id = ?');
                $del->execute([$userId, $threadId]);
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return [
            'thread_id' => $threadId,
            'is_saved' => $targetState,
        ];
    }

    private function applyVote(string $table, string $targetCol, int $userId, int $targetId, int $value): int
    {
        $select = $this->pdo->prepare(
            "SELECT value FROM {$table} WHERE user_id = ? AND {$targetCol} = ? FOR UPDATE"
        );
        $select->execute([$userId, $targetId]);
        $existing = $select->fetchColumn();

        if ($value === 0 || ($existing !== false && (int) $existing === $value)) {
            if ($existing !== false) {
                $del = $this->pdo->prepare(
                    "DELETE FROM {$table} WHERE user_id = ? AND {$targetCol} = ?"
                );
                $del->execute([$userId, $targetId]);
            }
            return 0;
        }

        if ($existing !== false) {
            $upd = $this->pdo->prepare(
                "UPDATE {$table} SET value = ? WHERE user_id = ? AND {$targetCol} = ?"
            );
            $upd->execute([$value, $userId, $targetId]);
            return $value;
        }

        $ins = $this->pdo->prepare(
            "INSERT INTO {$table} (user_id, {$targetCol}, value) VALUES (?, ?, ?)"
        );
        $ins->execute([$userId, $targetId, $value]);
        return $value;
    }

    private function assertValidVoteValue(int $value): void
    {
        if (!in_array($value, [-1, 0, 1], true)) {
            throw new ValidationException(['value' => 'Vote value must be 1, -1, or 0.']);
        }
    }
}
