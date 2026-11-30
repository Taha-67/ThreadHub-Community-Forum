<?php

declare(strict_types=1);

namespace ThreadHub\Services;

use PDO;
use ThreadHub\AuthorizationException;
use ThreadHub\Config;
use ThreadHub\ConflictException;
use ThreadHub\NotFoundException;
use ThreadHub\Security\Validator;
use ThreadHub\ValidationException;

final class ReplyService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly Config $config,
        private readonly MediaService $media
    ) {
    }

    /**
     * Fetch all replies for a thread as a sorted recursive tree and pre-order flat list (FR-11, FR-13).
     *
     * @return array{
     *   thread_id: int,
     *   sort: string,
     *   total_nodes: int,
     *   active_count: int,
     *   tree: list<array<string, mixed>>,
     *   flat: list<array<string, mixed>>
     * }
     */
    public function getThreadReplies(int $threadId, ?int $viewerUserId = null, string $rawSort = 'top'): array
    {
        if ($threadId <= 0) {
            throw new NotFoundException('Discussion thread not found.');
        }

        $existsStmt = $this->pdo->prepare('SELECT id FROM threads WHERE id = ? LIMIT 1');
        $existsStmt->execute([$threadId]);
        if ($existsStmt->fetch() === false) {
            throw new NotFoundException('Discussion thread not found.');
        }

        $sort = $this->normalizeSort($rawSort);

        $stmt = $this->pdo->prepare(
            'SELECT
                r.id, r.thread_id, r.user_id, r.parent_id, r.content, r.media_path, r.media_kind,
                r.deleted_at, r.created_at, r.updated_at,
                u.username AS author_username, u.avatar_path AS author_avatar_path
             FROM replies r
             INNER JOIN users u ON u.id = r.user_id
             WHERE r.thread_id = ?
             ORDER BY r.created_at ASC, r.id ASC'
        );
        $stmt->execute([$threadId]);
        $rows = $stmt->fetchAll();

        if ($rows === []) {
            return [
                'thread_id' => $threadId,
                'sort' => $sort,
                'total_nodes' => 0,
                'active_count' => 0,
                'tree' => [],
                'flat' => [],
            ];
        }

        $replyIds = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $placeholders = implode(',', array_fill(0, count($replyIds), '?'));

        $scores = [];
        $scoreStmt = $this->pdo->prepare(
            "SELECT reply_id, COALESCE(SUM(value), 0) AS score
             FROM reply_votes WHERE reply_id IN ($placeholders) GROUP BY reply_id"
        );
        $scoreStmt->execute($replyIds);
        foreach ($scoreStmt->fetchAll() as $s) {
            $scores[(int) $s['reply_id']] = (int) $s['score'];
        }

        $viewerVotes = [];
        if ($viewerUserId !== null) {
            $vStmt = $this->pdo->prepare(
                "SELECT reply_id, value FROM reply_votes WHERE user_id = ? AND reply_id IN ($placeholders)"
            );
            $vStmt->execute(array_merge([$viewerUserId], $replyIds));
            foreach ($vStmt->fetchAll() as $v) {
                $viewerVotes[(int) $v['reply_id']] = (int) $v['value'];
            }
        }

        $nodesById = [];
        $childrenByParent = [];
        $rootIds = [];
        $activeCount = 0;

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $isDeleted = $row['deleted_at'] !== null;
            if (!$isDeleted) {
                $activeCount++;
            }

            $nodesById[$id] = $this->formatReplyNode($row, $scores[$id] ?? 0, $viewerVotes[$id] ?? 0, $viewerUserId);
        }

        foreach ($nodesById as $id => $node) {
            $parentId = $node['parent_id'];
            if ($parentId === null || !isset($nodesById[$parentId]) || $parentId === $id) {
                $rootIds[] = $id;
            } else {
                $childrenByParent[$parentId][] = $id;
            }
        }

        $sortIds = function (array &$ids) use ($nodesById, $sort): void {
            usort($ids, static function (int $aId, int $bId) use ($nodesById, $sort): int {
                $a = $nodesById[$aId];
                $b = $nodesById[$bId];

                if ($sort === 'top') {
                    if ($a['score'] !== $b['score']) {
                        return $b['score'] <=> $a['score'];
                    }
                } elseif ($sort === 'new') {
                    if ($a['created_at'] !== $b['created_at']) {
                        return $b['created_at'] <=> $a['created_at'];
                    }
                    return $b['id'] <=> $a['id'];
                }

                if ($a['created_at'] !== $b['created_at']) {
                    return $a['created_at'] <=> $b['created_at'];
                }
                return $a['id'] <=> $b['id'];
            });
        };

        $sortIds($rootIds);
        foreach ($childrenByParent as &$childList) {
            $sortIds($childList);
        }
        unset($childList);

        $flat = [];
        $visited = [];

        $buildSubtree = function (int $nodeId, int $depth, array $ancestors, ?string $parentAuthor) use (
            &$buildSubtree,
            &$nodesById,
            &$childrenByParent,
            &$flat,
            &$visited
        ): array {
            $visited[$nodeId] = true;
            $node = $nodesById[$nodeId];
            $node['depth'] = $depth;
            $node['ancestor_ids'] = $ancestors;
            $node['parent_author_username'] = $parentAuthor;

            $myLabel = $node['is_deleted'] ? '[deleted]' : ($node['author']['username'] ?? null);
            $nextAncestors = [...$ancestors, $nodeId];

            $childIds = $childrenByParent[$nodeId] ?? [];
            $children = [];
            $descendantCount = 0;
            $activeDescendantCount = 0;

            $flatIndex = count($flat);
            $flat[] = null; // Reserve pre-order slot before descending into children.

            foreach ($childIds as $cid) {
                if (isset($visited[$cid])) {
                    continue;
                }
                $childNode = $buildSubtree($cid, $depth + 1, $nextAncestors, $myLabel);
                $children[] = $childNode;
                $descendantCount += 1 + $childNode['descendant_count'];
                $activeDescendantCount += ($childNode['is_deleted'] ? 0 : 1) + $childNode['active_descendant_count'];
            }

            $node['direct_reply_count'] = count($children);
            $node['descendant_count'] = $descendantCount;
            $node['active_descendant_count'] = $activeDescendantCount;

            $flatNode = $node;
            $flatNode['has_children'] = $children !== [];
            $flat[$flatIndex] = $flatNode;

            $node['children'] = $children;
            return $node;
        };

        $tree = [];
        foreach ($rootIds as $rootId) {
            if (!isset($visited[$rootId])) {
                $tree[] = $buildSubtree($rootId, 0, [], null);
            }
        }

        return [
            'thread_id' => $threadId,
            'sort' => $sort,
            'total_nodes' => count($nodesById),
            'active_count' => $activeCount,
            'tree' => $tree,
            'flat' => array_values(array_filter($flat, static fn ($item): bool => $item !== null)),
        ];
    }

    /**
     * Create a new reply or nested comment with strict same-thread parent validation (FR-10, FR-11).
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $mediaFile
     * @return array<string, mixed>
     */
    public function createReply(int $threadId, int $userId, array $input, ?array $mediaFile = null): array
    {
        if ($threadId <= 0) {
            throw new NotFoundException('Discussion thread not found.');
        }

        $threadStmt = $this->pdo->prepare('SELECT id FROM threads WHERE id = ? LIMIT 1');
        $threadStmt->execute([$threadId]);
        if ($threadStmt->fetch() === false) {
            throw new NotFoundException('Discussion thread not found.');
        }

        $parentCheck = Validator::nullablePositiveInt($input['parent_id'] ?? null);
        if (!$parentCheck['valid']) {
            throw new ValidationException(['parent_id' => 'Invalid parent reply identifier.']);
        }
        $parentId = $parentCheck['value'];

        if ($parentId !== null) {
            $pStmt = $this->pdo->prepare('SELECT id, thread_id, deleted_at FROM replies WHERE id = ? LIMIT 1');
            $pStmt->execute([$parentId]);
            $parent = $pStmt->fetch();

            if (!is_array($parent)) {
                throw new ValidationException(['parent_id' => 'Parent reply does not exist.']);
            }
            if ((int) $parent['thread_id'] !== $threadId) {
                throw new ValidationException(['parent_id' => 'Cannot reply to a comment from another thread.']);
            }
            if ($parent['deleted_at'] !== null) {
                throw new ValidationException(['parent_id' => 'Cannot reply to a deleted comment.']);
            }
        }

        $content = Validator::cleanText($input['content'] ?? '');
        $maxLen = (int) $this->config->get('forum.reply_content_max_length', 10000);
        if (Validator::length($content) > $maxLen) {
            throw new ValidationException(['content' => "Reply cannot exceed {$maxLen} characters."]);
        }

        $gifUrl = is_string($input['gif_url'] ?? null) ? $input['gif_url'] : null;
        $media = $this->media->resolvePostMedia($mediaFile, $gifUrl, 'media');

        if ($content === '' && $media === null) {
            throw new ValidationException(['content' => 'Reply must include text or a valid image/GIF.']);
        }

        $localCleanupOnFail = ($media !== null && $media['kind'] !== 'gif_remote') ? $media['path'] : null;

        try {
            $insert = $this->pdo->prepare(
                'INSERT INTO replies (thread_id, user_id, parent_id, content, media_path, media_kind)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $insert->execute([
                $threadId,
                $userId,
                $parentId,
                $content !== '' ? $content : null,
                $media['path'] ?? null,
                $media['kind'] ?? null,
            ]);
            $newId = (int) $this->pdo->lastInsertId();
        } catch (\Throwable $e) {
            if ($localCleanupOnFail !== null) {
                $this->media->deleteLocalFile($localCleanupOnFail);
            }
            throw $e;
        }

        return $this->getSingleReply($newId, $userId);
    }

    /**
     * Edit an owned active reply without altering its thread_id or parent_id (FR-11, FR-12).
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $mediaFile
     * @return array<string, mixed>
     */
    public function updateReply(int $replyId, int $userId, array $input, ?array $mediaFile = null): array
    {
        $existing = $this->fetchOwnedReplyRow($replyId, $userId);

        if ($existing['deleted_at'] !== null) {
            throw new ConflictException('Deleted replies cannot be edited.');
        }

        // Enforce immutable parent/thread relationships if caller passes them explicitly.
        if (array_key_exists('thread_id', $input) && $input['thread_id'] !== '' && (int) $input['thread_id'] !== (int) $existing['thread_id']) {
            throw new ValidationException(['thread_id' => 'Reply thread cannot be changed after creation.']);
        }
        if (array_key_exists('parent_id', $input)) {
            $submittedParent = ($input['parent_id'] === '' || $input['parent_id'] === null) ? null : (int) $input['parent_id'];
            $existingParent = $existing['parent_id'] !== null ? (int) $existing['parent_id'] : null;
            if ($submittedParent !== $existingParent) {
                throw new ValidationException(['parent_id' => 'Reply parent relationship is immutable after creation.']);
            }
        }

        $content = Validator::cleanText($input['content'] ?? '');
        $maxLen = (int) $this->config->get('forum.reply_content_max_length', 10000);
        if (Validator::length($content) > $maxLen) {
            throw new ValidationException(['content' => "Reply cannot exceed {$maxLen} characters."]);
        }

        $gifUrl = is_string($input['gif_url'] ?? null) ? $input['gif_url'] : null;
        $removeMedia = Validator::parseBool($input['remove_media'] ?? false, false) ?? false;

        $oldPath = $existing['media_path'] !== null ? (string) $existing['media_path'] : null;
        $oldKind = $existing['media_kind'] !== null ? (string) $existing['media_kind'] : null;

        $newMedia = $this->media->resolvePostMedia($mediaFile, $gifUrl, 'media');
        $finalPath = $oldPath;
        $finalKind = $oldKind;
        $localCleanupOnFail = null;
        $localCleanupOnSuccess = null;

        if ($newMedia !== null) {
            $finalPath = $newMedia['path'];
            $finalKind = $newMedia['kind'];
            if ($finalKind !== 'gif_remote') {
                $localCleanupOnFail = $finalPath;
            }
            if ($oldPath !== null && $oldKind !== 'gif_remote' && $oldPath !== $finalPath) {
                $localCleanupOnSuccess = $oldPath;
            }
        } elseif ($removeMedia) {
            $finalPath = null;
            $finalKind = null;
            if ($oldPath !== null && $oldKind !== 'gif_remote') {
                $localCleanupOnSuccess = $oldPath;
            }
        }

        if ($content === '' && $finalPath === null) {
            if ($localCleanupOnFail !== null) {
                $this->media->deleteLocalFile($localCleanupOnFail);
            }
            throw new ValidationException(['content' => 'Reply must keep text or valid media.']);
        }

        try {
            $stmt = $this->pdo->prepare(
                'UPDATE replies
                 SET content = ?, media_path = ?, media_kind = ?, updated_at = NOW()
                 WHERE id = ? AND user_id = ? AND deleted_at IS NULL'
            );
            $stmt->execute([
                $content !== '' ? $content : null,
                $finalPath,
                $finalKind,
                $replyId,
                $userId,
            ]);
        } catch (\Throwable $e) {
            if ($localCleanupOnFail !== null) {
                $this->media->deleteLocalFile($localCleanupOnFail);
            }
            throw $e;
        }

        if ($localCleanupOnSuccess !== null) {
            $this->media->deleteLocalFile($localCleanupOnSuccess);
        }

        return $this->getSingleReply($replyId, $userId);
    }

    /**
     * Delete an owned reply: soft-delete to placeholder when descendants exist, hard-delete leaf replies (FR-12, T-05).
     * Removes reply_votes in the same transaction and cleans up orphaned local media after commit.
     *
     * @return array{mode: string, reply_id: int, thread_id: int}
     */
    public function deleteReply(int $replyId, int $userId): array
    {
        if ($replyId <= 0) {
            throw new NotFoundException('Reply not found.');
        }

        $localMediaToDelete = null;
        $mode = 'hard_deleted';
        $threadId = 0;

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT id, thread_id, user_id, parent_id, media_path, media_kind, deleted_at
                 FROM replies WHERE id = ? FOR UPDATE'
            );
            $stmt->execute([$replyId]);
            $row = $stmt->fetch();

            if (!is_array($row)) {
                throw new NotFoundException('Reply not found.');
            }
            if ((int) $row['user_id'] !== $userId) {
                throw new AuthorizationException('You can only delete your own replies.');
            }
            if ($row['deleted_at'] !== null) {
                throw new ConflictException('This reply has already been deleted.');
            }

            $threadId = (int) $row['thread_id'];
            $parentId = $row['parent_id'] !== null ? (int) $row['parent_id'] : null;

            if ($row['media_path'] !== null && in_array($row['media_kind'], ['image', 'gif_upload'], true)) {
                $localMediaToDelete = (string) $row['media_path'];
            }

            $childCheck = $this->pdo->prepare(
                'SELECT COUNT(*) FROM replies WHERE thread_id = ? AND parent_id = ? FOR UPDATE'
            );
            $childCheck->execute([$threadId, $replyId]);
            $childCount = (int) $childCheck->fetchColumn();

            $delVotes = $this->pdo->prepare('DELETE FROM reply_votes WHERE reply_id = ?');
            $delVotes->execute([$replyId]);

            if ($childCount > 0) {
                $soft = $this->pdo->prepare(
                    'UPDATE replies
                     SET content = NULL, media_path = NULL, media_kind = NULL, deleted_at = NOW()
                     WHERE id = ?'
                );
                $soft->execute([$replyId]);
                $mode = 'soft_deleted';
            } else {
                $hard = $this->pdo->prepare('DELETE FROM replies WHERE id = ?');
                $hard->execute([$replyId]);
                $mode = 'hard_deleted';

                // Clean up immediate soft-deleted ancestors that now have zero remaining descendants.
                $cursorParentId = $parentId;
                while ($cursorParentId !== null) {
                    $pStmt = $this->pdo->prepare(
                        'SELECT id, parent_id, deleted_at FROM replies WHERE id = ? AND thread_id = ? FOR UPDATE'
                    );
                    $pStmt->execute([$cursorParentId, $threadId]);
                    $ancestor = $pStmt->fetch();

                    if (!is_array($ancestor) || $ancestor['deleted_at'] === null) {
                        break;
                    }

                    $childCheck->execute([$threadId, $cursorParentId]);
                    if ((int) $childCheck->fetchColumn() > 0) {
                        break;
                    }

                    $nextParent = $ancestor['parent_id'] !== null ? (int) $ancestor['parent_id'] : null;
                    $hard->execute([$cursorParentId]);
                    $cursorParentId = $nextParent;
                }
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        if ($localMediaToDelete !== null) {
            $this->media->deleteLocalFile($localMediaToDelete);
        }

        return [
            'mode' => $mode,
            'reply_id' => $replyId,
            'thread_id' => $threadId,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getSingleReply(int $replyId, ?int $viewerUserId = null): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                r.id, r.thread_id, r.user_id, r.parent_id, r.content, r.media_path, r.media_kind,
                r.deleted_at, r.created_at, r.updated_at,
                u.username AS author_username, u.avatar_path AS author_avatar_path
             FROM replies r
             INNER JOIN users u ON u.id = r.user_id
             WHERE r.id = ? LIMIT 1'
        );
        $stmt->execute([$replyId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            throw new NotFoundException('Reply not found.');
        }

        $scoreStmt = $this->pdo->prepare('SELECT COALESCE(SUM(value), 0) FROM reply_votes WHERE reply_id = ?');
        $scoreStmt->execute([$replyId]);
        $score = (int) $scoreStmt->fetchColumn();

        $userVote = 0;
        if ($viewerUserId !== null) {
            $vStmt = $this->pdo->prepare('SELECT value FROM reply_votes WHERE user_id = ? AND reply_id = ? LIMIT 1');
            $vStmt->execute([$viewerUserId, $replyId]);
            $val = $vStmt->fetchColumn();
            if ($val !== false) {
                $userVote = (int) $val;
            }
        }

        return $this->formatReplyNode($row, $score, $userVote, $viewerUserId);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatReplyNode(array $row, int $score, int $userVote, ?int $viewerUserId): array
    {
        $id = (int) $row['id'];
        $isDeleted = $row['deleted_at'] !== null;
        $isOwner = !$isDeleted && $viewerUserId !== null && (int) $row['user_id'] === $viewerUserId;

        if ($isDeleted) {
            return [
                'id' => $id,
                'thread_id' => (int) $row['thread_id'],
                'parent_id' => $row['parent_id'] !== null ? (int) $row['parent_id'] : null,
                'is_deleted' => true,
                'deleted_at' => (string) $row['deleted_at'],
                'content' => null,
                'media_path' => null,
                'media_kind' => null,
                'media_url' => null,
                'author' => null,
                'score' => 0,
                'user_vote' => 0,
                'is_owner' => false,
                'can_edit' => false,
                'can_delete' => false,
                'can_vote' => false,
                'can_reply' => false,
                'created_at' => (string) $row['created_at'],
                'updated_at' => $row['updated_at'] !== null ? (string) $row['updated_at'] : null,
                'is_edited' => false,
                'permalink_fragment' => 'reply-' . $id,
            ];
        }

        $mediaPath = $row['media_path'] !== null ? (string) $row['media_path'] : null;
        $mediaKind = $row['media_kind'] !== null ? (string) $row['media_kind'] : null;
        $authorAvatar = $row['author_avatar_path'] !== null ? (string) $row['author_avatar_path'] : null;

        return [
            'id' => $id,
            'thread_id' => (int) $row['thread_id'],
            'parent_id' => $row['parent_id'] !== null ? (int) $row['parent_id'] : null,
            'is_deleted' => false,
            'deleted_at' => null,
            'content' => $row['content'] !== null ? (string) $row['content'] : null,
            'media_path' => $mediaPath,
            'media_kind' => $mediaKind,
            'media_url' => MediaService::publicUrl($this->config, $mediaPath, $mediaKind),
            'author' => [
                'id' => (int) $row['user_id'],
                'username' => (string) $row['author_username'],
                'avatar_path' => $authorAvatar,
                'avatar_url' => MediaService::publicUrl($this->config, $authorAvatar, 'image'),
            ],
            'score' => $score,
            'user_vote' => $userVote,
            'is_owner' => $isOwner,
            'can_edit' => $isOwner,
            'can_delete' => $isOwner,
            'can_vote' => true,
            'can_reply' => true,
            'created_at' => (string) $row['created_at'],
            'updated_at' => $row['updated_at'] !== null ? (string) $row['updated_at'] : null,
            'is_edited' => $row['updated_at'] !== null,
            'permalink_fragment' => 'reply-' . $id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchOwnedReplyRow(int $replyId, int $userId): array
    {
        if ($replyId <= 0) {
            throw new NotFoundException('Reply not found.');
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, thread_id, user_id, parent_id, content, media_path, media_kind, deleted_at
             FROM replies WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$replyId]);
        $row = $stmt->fetch();

        if (!is_array($row)) {
            throw new NotFoundException('Reply not found.');
        }
        if ((int) $row['user_id'] !== $userId) {
            throw new AuthorizationException('You do not have permission to modify this reply.');
        }

        return $row;
    }

    private function normalizeSort(mixed $raw): string
    {
        $sort = is_string($raw) ? strtolower(trim($raw)) : 'top';
        return in_array($sort, ['top', 'new', 'oldest'], true) ? $sort : 'top';
    }
}
