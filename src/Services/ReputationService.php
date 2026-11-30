<?php

declare(strict_types=1);

namespace ThreadHub\Services;

use PDO;

/**
 * Reputation XP ledger & anti-gaming engine.
 *
 * Lock-order contract (deadlock prevention):
 * Every method touching threads, replies, and users acquires locks strictly in
 * global order: threads -> replies -> users (ORDER BY id ASC FOR UPDATE).
 */
final class ReputationService
{
    public const THREAD_XP = 50;
    public const REPLY_XP = 20;

    public const THREAD_MIN_TITLE_CHARS = 8;
    public const THREAD_MIN_BODY_CHARS = 25;
    public const THREAD_COOLDOWN_SECONDS = 60;
    public const THREAD_DAILY_CAP = 3;

    public const REPLY_MIN_BODY_CHARS = 10;
    public const REPLY_COOLDOWN_SECONDS = 20;
    public const REPLY_DAILY_CAP = 10;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Award +50 XP for a qualifying newly created thread inside the caller's transaction.
     *
     * Rules:
     * - Trimmed title >= 8 chars AND non-whitespace body >= 25 chars
     * - >= 60s since user's last thread_created event
     * - < 3 thread_created events in the last 24h (UTC)
     * - Idempotent via INSERT IGNORE on uq_rep_source_event
     */
    public function awardForThread(int $threadId, int $userId, string $title, string $content): int
    {
        if ($threadId <= 0 || $userId <= 0) {
            return 0;
        }

        if (mb_strlen(trim($title), 'UTF-8') < self::THREAD_MIN_TITLE_CHARS) {
            return 0;
        }
        if ($this->nonWhitespaceLength($content) < self::THREAD_MIN_BODY_CHARS) {
            return 0;
        }

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            // Strict global lock order: threads first, then users.
            $tLock = $this->pdo->prepare('SELECT id FROM threads WHERE id = ? FOR UPDATE');
            $tLock->execute([$threadId]);
            if ($tLock->fetch() === false) {
                if ($ownTx) {
                    $this->pdo->rollBack();
                }
                return 0;
            }

            $uLock = $this->pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
            $uLock->execute([$userId]);
            if ($uLock->fetch() === false) {
                if ($ownTx) {
                    $this->pdo->rollBack();
                }
                return 0;
            }

            $cooldownStmt = $this->pdo->prepare(
                "SELECT COUNT(*) FROM reputation_events
                 WHERE user_id = ?
                   AND event_type = 'thread_created'
                   AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)"
            );
            $cooldownStmt->bindValue(1, $userId, PDO::PARAM_INT);
            $cooldownStmt->bindValue(2, self::THREAD_COOLDOWN_SECONDS, PDO::PARAM_INT);
            $cooldownStmt->execute();
            if ((int) $cooldownStmt->fetchColumn() > 0) {
                if ($ownTx) {
                    $this->pdo->commit();
                }
                return 0;
            }

            $dailyStmt = $this->pdo->prepare(
                "SELECT COUNT(*) FROM reputation_events
                 WHERE user_id = ?
                   AND event_type = 'thread_created'
                   AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)"
            );
            $dailyStmt->execute([$userId]);
            if ((int) $dailyStmt->fetchColumn() >= self::THREAD_DAILY_CAP) {
                if ($ownTx) {
                    $this->pdo->commit();
                }
                return 0;
            }

            $ins = $this->pdo->prepare(
                "INSERT IGNORE INTO reputation_events
                    (user_id, event_type, source_type, source_id, context_thread_id, delta_xp)
                 VALUES (?, 'thread_created', 'thread', ?, ?, ?)"
            );
            $ins->execute([$userId, $threadId, $threadId, self::THREAD_XP]);

            if ($ins->rowCount() === 1) {
                $upd = $this->pdo->prepare('UPDATE users SET reputation_xp = reputation_xp + ? WHERE id = ?');
                $upd->execute([self::THREAD_XP, $userId]);

                if ($ownTx) {
                    $this->pdo->commit();
                }
                return self::THREAD_XP;
            }

            if ($ownTx) {
                $this->pdo->commit();
            }
            return 0;
        } catch (\Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Award +20 XP for a qualifying newly created reply inside the caller's transaction.
     *
     * Rules:
     * - Non-whitespace body >= 10 chars
     * - >= 20s since user's last reply_created event
     * - < 10 reply_created events in the last 24h (UTC)
     * - NOT a direct self-reply (parent.user_id !== $userId)
     * - If replying on own thread (thread.user_id === $userId), at most once per thread
     * - Idempotent via INSERT IGNORE on uq_rep_source_event
     */
    public function awardForReply(int $replyId, int $threadId, int $userId, ?int $parentId, string $content): int
    {
        if ($replyId <= 0 || $threadId <= 0 || $userId <= 0) {
            return 0;
        }

        if ($this->nonWhitespaceLength($content) < self::REPLY_MIN_BODY_CHARS) {
            return 0;
        }

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            // Strict global lock order: threads -> replies -> users.
            $tStmt = $this->pdo->prepare('SELECT id, user_id FROM threads WHERE id = ? FOR UPDATE');
            $tStmt->execute([$threadId]);
            $thread = $tStmt->fetch();
            if (!is_array($thread)) {
                if ($ownTx) {
                    $this->pdo->rollBack();
                }
                return 0;
            }

            if ($parentId !== null) {
                $pStmt = $this->pdo->prepare('SELECT id, user_id FROM replies WHERE id = ? AND thread_id = ? FOR UPDATE');
                $pStmt->execute([$parentId, $threadId]);
                $parent = $pStmt->fetch();
                if (is_array($parent) && (int) $parent['user_id'] === $userId) {
                    if ($ownTx) {
                        $this->pdo->commit();
                    }
                    return 0;
                }
            }

            $uLock = $this->pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
            $uLock->execute([$userId]);
            if ($uLock->fetch() === false) {
                if ($ownTx) {
                    $this->pdo->rollBack();
                }
                return 0;
            }

            if ((int) $thread['user_id'] === $userId) {
                $ownThreadCheck = $this->pdo->prepare(
                    "SELECT 1 FROM reputation_events
                     WHERE user_id = ?
                       AND event_type = 'reply_created'
                       AND context_thread_id = ?
                     LIMIT 1"
                );
                $ownThreadCheck->execute([$userId, $threadId]);
                if ($ownThreadCheck->fetch() !== false) {
                    if ($ownTx) {
                        $this->pdo->commit();
                    }
                    return 0;
                }
            }

            $cooldownStmt = $this->pdo->prepare(
                "SELECT COUNT(*) FROM reputation_events
                 WHERE user_id = ?
                   AND event_type = 'reply_created'
                   AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)"
            );
            $cooldownStmt->bindValue(1, $userId, PDO::PARAM_INT);
            $cooldownStmt->bindValue(2, self::REPLY_COOLDOWN_SECONDS, PDO::PARAM_INT);
            $cooldownStmt->execute();
            if ((int) $cooldownStmt->fetchColumn() > 0) {
                if ($ownTx) {
                    $this->pdo->commit();
                }
                return 0;
            }

            $dailyStmt = $this->pdo->prepare(
                "SELECT COUNT(*) FROM reputation_events
                 WHERE user_id = ?
                   AND event_type = 'reply_created'
                   AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)"
            );
            $dailyStmt->execute([$userId]);
            if ((int) $dailyStmt->fetchColumn() >= self::REPLY_DAILY_CAP) {
                if ($ownTx) {
                    $this->pdo->commit();
                }
                return 0;
            }

            $ins = $this->pdo->prepare(
                "INSERT IGNORE INTO reputation_events
                    (user_id, event_type, source_type, source_id, context_thread_id, delta_xp)
                 VALUES (?, 'reply_created', 'reply', ?, ?, ?)"
            );
            $ins->execute([$userId, $replyId, $threadId, self::REPLY_XP]);

            if ($ins->rowCount() === 1) {
                $upd = $this->pdo->prepare('UPDATE users SET reputation_xp = reputation_xp + ? WHERE id = ?');
                $upd->execute([self::REPLY_XP, $userId]);

                if ($ownTx) {
                    $this->pdo->commit();
                }
                return self::REPLY_XP;
            }

            if ($ownTx) {
                $this->pdo->commit();
            }
            return 0;
        } catch (\Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Idempotently claw back all un-clawed-back thread_created and reply_created XP
     * associated with a thread being deleted.
     *
     * Caller should already hold locks on threads/replies in global order; this method
     * locks distinct affected users in ORDER BY id ASC FOR UPDATE.
     */
    public function clawbackForThreadDeletion(int $threadId): int
    {
        if ($threadId <= 0) {
            return 0;
        }

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $stmt = $this->pdo->prepare(
                "SELECT re.user_id, re.event_type, re.source_type, re.source_id, re.delta_xp
                 FROM reputation_events re
                 WHERE re.context_thread_id = ?
                   AND re.event_type IN ('thread_created', 'reply_created')
                   AND re.delta_xp > 0
                   AND NOT EXISTS (
                       SELECT 1
                       FROM reputation_events cb
                       WHERE cb.source_type = re.source_type
                         AND cb.source_id = re.source_id
                         AND cb.event_type = CASE re.event_type
                             WHEN 'thread_created' THEN 'thread_deleted_clawback'
                             WHEN 'reply_created' THEN 'reply_deleted_clawback'
                         END
                   )
                 ORDER BY re.user_id ASC, re.id ASC"
            );
            $stmt->execute([$threadId]);
            $events = $stmt->fetchAll();

            if ($events === []) {
                if ($ownTx) {
                    $this->pdo->commit();
                }
                return 0;
            }

            $totalClawedBack = $this->applyClawbackEvents($events, $threadId);

            if ($ownTx) {
                $this->pdo->commit();
            }
            return $totalClawedBack;
        } catch (\Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Idempotently claw back XP awarded for a single deleted reply.
     */
    public function clawbackForReplyDeletion(int $replyId): int
    {
        if ($replyId <= 0) {
            return 0;
        }

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $stmt = $this->pdo->prepare(
                "SELECT re.user_id, re.event_type, re.source_type, re.source_id, re.context_thread_id, re.delta_xp
                 FROM reputation_events re
                 WHERE re.source_type = 'reply'
                   AND re.source_id = ?
                   AND re.event_type = 'reply_created'
                   AND re.delta_xp > 0
                   AND NOT EXISTS (
                       SELECT 1
                       FROM reputation_events cb
                       WHERE cb.source_type = 'reply'
                         AND cb.source_id = re.source_id
                         AND cb.event_type = 'reply_deleted_clawback'
                   )
                 ORDER BY re.user_id ASC, re.id ASC"
            );
            $stmt->execute([$replyId]);
            $events = $stmt->fetchAll();

            if ($events === []) {
                if ($ownTx) {
                    $this->pdo->commit();
                }
                return 0;
            }

            $contextThreadId = $events[0]['context_thread_id'] !== null
                ? (int) $events[0]['context_thread_id']
                : null;

            $totalClawedBack = $this->applyClawbackEvents($events, $contextThreadId);

            if ($ownTx) {
                $this->pdo->commit();
            }
            return $totalClawedBack;
        } catch (\Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return list<array{
     *   id: int,
     *   event_type: string,
     *   source_type: string,
     *   source_id: int,
     *   context_thread_id: ?int,
     *   delta_xp: int,
     *   created_at: string
     * }>
     */
    public function getRecentEventsForUser(int $userId, int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));
        $stmt = $this->pdo->prepare(
            'SELECT id, event_type, source_type, source_id, context_thread_id, delta_xp, created_at
             FROM reputation_events
             WHERE user_id = ?
             ORDER BY created_at DESC, id DESC
             LIMIT ?'
        );
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();

        $events = [];
        foreach ($stmt->fetchAll() as $row) {
            $events[] = [
                'id' => (int) $row['id'],
                'event_type' => (string) $row['event_type'],
                'source_type' => (string) $row['source_type'],
                'source_id' => (int) $row['source_id'],
                'context_thread_id' => $row['context_thread_id'] !== null ? (int) $row['context_thread_id'] : null,
                'delta_xp' => (int) $row['delta_xp'],
                'created_at' => (string) $row['created_at'],
            ];
        }

        return $events;
    }

    /**
     * @param list<array<string, mixed>> $events
     */
    private function applyClawbackEvents(array $events, ?int $defaultContextThreadId): int
    {
        $userIds = array_values(array_unique(array_map(
            static fn (array $ev): int => (int) $ev['user_id'],
            $events
        )));
        sort($userIds, SORT_NUMERIC);

        if ($userIds !== []) {
            $placeholders = implode(',', array_fill(0, count($userIds), '?'));
            $lockStmt = $this->pdo->prepare(
                "SELECT id FROM users WHERE id IN ({$placeholders}) ORDER BY id ASC FOR UPDATE"
            );
            $lockStmt->execute($userIds);
            $lockStmt->fetchAll();
        }

        $insertCb = $this->pdo->prepare(
            'INSERT IGNORE INTO reputation_events
                (user_id, event_type, source_type, source_id, context_thread_id, delta_xp)
             VALUES (?, ?, ?, ?, ?, ?)'
        );

        $deductionsByUser = [];
        $totalClawedBack = 0;

        foreach ($events as $ev) {
            $uid = (int) $ev['user_id'];
            $eventType = (string) $ev['event_type'];
            $clawbackType = $eventType === 'thread_created'
                ? 'thread_deleted_clawback'
                : 'reply_deleted_clawback';
            $sourceType = (string) $ev['source_type'];
            $sourceId = (int) $ev['source_id'];
            $contextThreadId = isset($ev['context_thread_id']) && $ev['context_thread_id'] !== null
                ? (int) $ev['context_thread_id']
                : $defaultContextThreadId;
            $deduction = max(0, (int) $ev['delta_xp']);
            if ($deduction === 0) {
                continue;
            }

            $insertCb->execute([
                $uid,
                $clawbackType,
                $sourceType,
                $sourceId,
                $contextThreadId,
                -$deduction,
            ]);

            if ($insertCb->rowCount() === 1) {
                $deductionsByUser[$uid] = ($deductionsByUser[$uid] ?? 0) + $deduction;
                $totalClawedBack += $deduction;
            }
        }

        if ($deductionsByUser !== []) {
            ksort($deductionsByUser, SORT_NUMERIC);
            // Cast unsigned reputation_xp to SIGNED before subtraction to prevent BIGINT UNSIGNED underflow error 1690.
            $deductStmt = $this->pdo->prepare(
                'UPDATE users
                 SET reputation_xp = GREATEST(0, CAST(reputation_xp AS SIGNED) - :deduction)
                 WHERE id = :id'
            );
            foreach ($deductionsByUser as $uid => $deduction) {
                $deductStmt->execute([
                    ':deduction' => $deduction,
                    ':id' => $uid,
                ]);
            }
        }

        return $totalClawedBack;
    }

    private function nonWhitespaceLength(string $text): int
    {
        $stripped = preg_replace('/\s+/u', '', $text);
        return mb_strlen($stripped ?? '', 'UTF-8');
    }
}
