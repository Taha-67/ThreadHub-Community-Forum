<?php

declare(strict_types=1);

namespace ThreadHub\Services;

use PDO;
use ThreadHub\AuthorizationException;
use ThreadHub\Config;
use ThreadHub\ConflictException;
use ThreadHub\NotFoundException;
use ThreadHub\Security\RateLimiter;
use ThreadHub\Security\Validator;
use ThreadHub\ValidationException;

final class ReplyService
{
    private ReputationService $reputation;
    private BadgeService $badges;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Config $config,
        private readonly MediaService $media,
        ?ReputationService $reputation = null,
        ?BadgeService $badges = null,
        private readonly ?RateLimiter $rateLimiter = null
    ) {
        $this->reputation = $reputation ?? new ReputationService($pdo);
        $this->badges = $badges ?? new BadgeService($pdo);
    }

    /**
     * Fetch all replies for a thread as an unlimited-depth tree + pre-order flat list,
     * including visual depth caps for desktop/mobile, parent_context, descendant counts, and deleted masking.
     *
     * @return array{
     *   thread_id: int,
     *   sort: string,
     *   total_nodes: int,
     *   active_count: int,
     *   visual_depth_desktop: int,
     *   visual_depth_mobile: int,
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
        $visualDepthDesktop = max(1, (int) $this->config->get('forum.reply_visual_depth_desktop', 4));
        $visualDepthMobile = max(1, (int) $this->config->get('forum.reply_visual_depth_mobile', 2));

        $stmt = $this->pdo->prepare(
            'SELECT
                r.id, r.thread_id, r.user_id, r.parent_id, r.content, r.media_path, r.media_kind,
                r.vote_score, r.deleted_at, r.created_at, r.updated_at,
                u.username AS author_username, u.display_name AS author_display_name,
                u.username_color AS author_username_color, u.avatar_path AS author_avatar_path,
                u.reputation_xp AS author_reputation_xp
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
                'visual_depth_desktop' => $visualDepthDesktop,
                'visual_depth_mobile' => $visualDepthMobile,
                'tree' => [],
                'flat' => [],
            ];
        }

        $replyIds = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $placeholders = implode(',', array_fill(0, count($replyIds), '?'));

        $viewerVotes = [];
        if ($viewerUserId !== null) {
            $vStmt = $this->pdo->prepare(
                "SELECT reply_id, value FROM reply_votes WHERE user_id = ? AND reply_id IN ({$placeholders})"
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

            $nodesById[$id] = $this->formatReplyNode(
                $row,
                (int) $row['vote_score'],
                $viewerVotes[$id] ?? 0,
                $viewerUserId
            );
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

        $buildSubtree = function (int $nodeId, int $depth, array $ancestors, ?array $parentContext) use (
            &$buildSubtree,
            &$nodesById,
            &$childrenByParent,
            &$flat,
            &$visited,
            $visualDepthDesktop,
            $visualDepthMobile
        ): array {
            $visited[$nodeId] = true;
            $node = $nodesById[$nodeId];
            $node['depth'] = $depth;
            $node['visual_depth_desktop'] = min($depth, $visualDepthDesktop);
            $node['visual_depth_mobile'] = min($depth, $visualDepthMobile);
            $node['is_visually_capped_desktop'] = $depth > $visualDepthDesktop;
            $node['is_visually_capped_mobile'] = $depth > $visualDepthMobile;
            $node['ancestor_ids'] = $ancestors;
            $node['parent_context'] = $parentContext;
            $node['parent_author_username'] = $parentContext === null
                ? null
                : ($parentContext['is_deleted'] ? '[deleted]' : $parentContext['username']);

            $myContext = [
                'id' => $nodeId,
                'username' => $node['is_deleted'] ? null : ($node['author']['username'] ?? null),
                'display_name' => $node['is_deleted'] ? null : ($node['author']['display_name'] ?? null),
                'is_deleted' => (bool) $node['is_deleted'],
            ];
            $nextAncestors = [...$ancestors, $nodeId];

            $childIds = $childrenByParent[$nodeId] ?? [];
            $children = [];
            $descendantCount = 0;
            $activeDescendantCount = 0;

            $flatIndex = count($flat);
            $flat[] = null;

            foreach ($childIds as $cid) {
                if (isset($visited[$cid])) {
                    continue;
                }
                $childNode = $buildSubtree($cid, $depth + 1, $nextAncestors, $myContext);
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
            'visual_depth_desktop' => $visualDepthDesktop,
            'visual_depth_mobile' => $visualDepthMobile,
            'tree' => $tree,
            'flat' => array_values(array_filter($flat, static fn ($item): bool => $item !== null)),
        ];
    }

    /**
     * Create a new reply or nested comment with strict lock order (threads -> replies -> users),
     * atomic reply_count increment, reputation XP award, and badge evaluation.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $mediaFile
     * @return array<string, mixed>
     */
    public function createReply(int $threadId, int $userId, array $input, ?array $mediaFile = null, ?string $clientIp = null): array
    {
        if ($threadId <= 0) {
            throw new NotFoundException('Discussion thread not found.');
        }

        $parentCheck = Validator::nullablePositiveInt($input['parent_id'] ?? null);
        if (!$parentCheck['valid']) {
            throw new ValidationException(['parent_id' => 'Invalid parent reply identifier.']);
        }
        $parentId = $parentCheck['value'];

        $content = Validator::cleanText($input['content'] ?? '');
        $maxLen = (int) $this->config->get('forum.reply_content_max_length', 10000);
        if (Validator::length($content) > $maxLen) {
            throw new ValidationException(['content' => "Reply cannot exceed {$maxLen} characters."]);
        }

        $gifUrl = is_string($input['gif_url'] ?? null) ? trim($input['gif_url']) : '';
        $hasFile = $mediaFile !== null && ((int) ($mediaFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE);
        if ($content === '' && !$hasFile && $gifUrl === '' && empty($input['catalog_gif']) && empty($input['clipboard_media'])) {
            throw new ValidationException(['content' => 'Reply must include text or a valid image/GIF.']);
        }

        if ($this->rateLimiter !== null) {
            $this->rateLimiter->consume('reply_create', (string) $userId, $clientIp ?? '');
        }

        $media = $this->media->resolveAttachment($input, $mediaFile);

        if ($content === '' && $media === null) {
            throw new ValidationException(['content' => 'Reply must include text or a valid image/GIF.']);
        }

        $localCleanupOnFail = ($media !== null && $media['kind'] !== 'gif_remote') ? $media['path'] : null;

        $this->pdo->beginTransaction();
        try {
            // Strict global lock order: threads FIRST.
            $threadStmt = $this->pdo->prepare('SELECT user_id FROM threads WHERE id = ? FOR UPDATE');
            $threadStmt->execute([$threadId]);
            $threadOwner = $threadStmt->fetchColumn();
            if ($threadOwner === false) {
                throw new NotFoundException('Discussion thread not found.');
            }

            $recipient = (int) $threadOwner;
            if ($parentId !== null) {
                $pStmt = $this->pdo->prepare('SELECT id, thread_id, user_id, deleted_at FROM replies WHERE id = ? FOR UPDATE');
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
                $recipient = (int) $parent['user_id'];
            }

            // Acquire X lock on author user row (threads -> replies -> users) before INSERT
            // so fk_replies_user does not take an S lock that upgrades S->X in ReputationService.
            $uLock = $this->pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
            $uLock->execute([$userId]);
            if ($uLock->fetch() === false) {
                throw new NotFoundException('Account not found.');
            }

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

            $incCount = $this->pdo->prepare('UPDATE threads SET reply_count = reply_count + 1 WHERE id = ?');
            $incCount->execute([$threadId]);

            $this->reputation->awardForReply($newId, $threadId, $userId, $parentId, $content);
            $this->badges->evaluateForUser($userId, ['active-replier', 'rising-member', 'veteran-member']);
            NotificationService::emit($this->pdo, $recipient, $userId, 'reply', "reply:$newId", $threadId, $newId);
            NotificationService::mentions($this->pdo, $userId, $content, $threadId, $newId, $recipient);

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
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

        $removeMedia = Validator::parseBool($input['remove_media'] ?? false, false) ?? false;

        $oldPath = $existing['media_path'] !== null ? (string) $existing['media_path'] : null;
        $oldKind = $existing['media_kind'] !== null ? (string) $existing['media_kind'] : null;

        $newMedia = $this->media->resolveAttachment($input, $mediaFile);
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
     * Delete an owned reply in strict global lock order (threads -> replies -> users):
     * - If children exist: soft-delete, clear reply_votes & vote_score, decrement threads.reply_count once, claw back XP.
     * - If leaf: delete reply_votes, hard-delete leaf, decrement threads.reply_count once,
     *   prune empty soft-deleted ancestors WITHOUT double-decrementing threads.reply_count, claw back XP.
     *
     * @return array{mode: string, reply_id: int, thread_id: int}
     */
    public function deleteReply(int $replyId, int $userId, bool $moderation = false): array
    {
        if ($replyId <= 0) {
            throw new NotFoundException('Reply not found.');
        }

        // Non-locking pre-lookup of thread_id so the transaction locks threads FIRST.
        $threadLookup = $this->pdo->prepare('SELECT thread_id FROM replies WHERE id = ? LIMIT 1');
        $threadLookup->execute([$replyId]);
        $threadIdRaw = $threadLookup->fetchColumn();
        if ($threadIdRaw === false) {
            throw new NotFoundException('Reply not found.');
        }
        $threadId = (int) $threadIdRaw;

        $localMediaToDelete = null;
        $mode = 'hard_deleted';

        $this->pdo->beginTransaction();
        try {
            // 1. Lock threads FIRST.
            $tLock = $this->pdo->prepare('SELECT id FROM threads WHERE id = ? FOR UPDATE');
            $tLock->execute([$threadId]);
            if ($tLock->fetch() === false) {
                throw new NotFoundException('Reply not found.');
            }

            // 2. Lock target reply SECOND.
            $stmt = $this->pdo->prepare(
                'SELECT id, thread_id, user_id, parent_id, media_path, media_kind, deleted_at
                 FROM replies WHERE id = ? FOR UPDATE'
            );
            $stmt->execute([$replyId]);
            $row = $stmt->fetch();

            if (!is_array($row)) {
                throw new NotFoundException('Reply not found.');
            }
            if (!$moderation && (int) $row['user_id'] !== $userId) {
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
                'SELECT id FROM replies WHERE thread_id = ? AND parent_id = ? ORDER BY id ASC FOR UPDATE'
            );
            $childCheck->execute([$threadId, $replyId]);
            $hasChildren = $childCheck->fetchAll() !== [];

            $delVotes = $this->pdo->prepare('DELETE FROM reply_votes WHERE reply_id = ?');
            $delVotes->execute([$replyId]);

            if ($hasChildren) {
                $soft = $this->pdo->prepare(
                    'UPDATE replies
                     SET content = NULL, media_path = NULL, media_kind = NULL, vote_score = 0, deleted_at = NOW()
                     WHERE id = ?'
                );
                $soft->execute([$replyId]);
                $mode = 'soft_deleted';
            } else {
                $hard = $this->pdo->prepare('DELETE FROM replies WHERE id = ?');
                $hard->execute([$replyId]);
                $mode = 'hard_deleted';

                // Prune empty soft-deleted ancestors WITHOUT decrementing threads.reply_count again.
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
                    if ($childCheck->fetchAll() !== []) {
                        break;
                    }

                    $nextParent = $ancestor['parent_id'] !== null ? (int) $ancestor['parent_id'] : null;
                    $hard->execute([$cursorParentId]);
                    $cursorParentId = $nextParent;
                }
            }

            // Decrement threads.reply_count once for the deleted live reply.
            $decCount = $this->pdo->prepare(
                'UPDATE threads SET reply_count = GREATEST(0, CAST(reply_count AS SIGNED) - 1) WHERE id = ?'
            );
            $decCount->execute([$threadId]);

            // 3. Lock users LAST via ReputationService clawback.
            $this->reputation->clawbackForReplyDeletion($replyId);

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
                r.vote_score, r.deleted_at, r.created_at, r.updated_at,
                u.username AS author_username, u.display_name AS author_display_name,
                u.username_color AS author_username_color, u.avatar_path AS author_avatar_path,
                u.reputation_xp AS author_reputation_xp
             FROM replies r
             INNER JOIN users u ON u.id = r.user_id
             WHERE r.id = ? LIMIT 1'
        );
        $stmt->execute([$replyId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            throw new NotFoundException('Reply not found.');
        }

        $userVote = 0;
        if ($viewerUserId !== null) {
            $vStmt = $this->pdo->prepare('SELECT value FROM reply_votes WHERE user_id = ? AND reply_id = ? LIMIT 1');
            $vStmt->execute([$viewerUserId, $replyId]);
            $val = $vStmt->fetchColumn();
            if ($val !== false) {
                $userVote = (int) $val;
            }
        }

        return $this->formatReplyNode($row, (int) $row['vote_score'], $userVote, $viewerUserId);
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
                'vote_score' => 0,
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
                'display_name' => (string) ($row['author_display_name'] ?? $row['author_username']),
                'username_color' => (string) ($row['author_username_color'] ?? '#F3ECEE'),
                'avatar_path' => $authorAvatar,
                'avatar_url' => MediaService::publicUrl($this->config, $authorAvatar, 'image'),
                'reputation_xp' => (int) ($row['author_reputation_xp'] ?? 0),
            ],
            'score' => $score,
            'vote_score' => $score,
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
