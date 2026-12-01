<?php

declare(strict_types=1);

namespace ThreadHub\Services;

use PDO;
use ThreadHub\AuthorizationException;
use ThreadHub\Config;
use ThreadHub\NotFoundException;
use ThreadHub\Security\RateLimiter;
use ThreadHub\Security\Session;
use ThreadHub\Security\Validator;
use ThreadHub\ValidationException;

final class ThreadService
{
    private ReputationService $reputation;
    private BadgeService $badges;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Config $config,
        private readonly CategoryService $categories,
        private readonly MediaService $media,
        ?ReputationService $reputation = null,
        ?BadgeService $badges = null,
        private readonly ?RateLimiter $rateLimiter = null
    ) {
        $this->reputation = $reputation ?? new ReputationService($pdo);
        $this->badges = $badges ?? new BadgeService($pdo);
    }

    /**
     * Browse/search/filter/sort threads with 20-item pagination (FR-04, FR-05, NFR-05).
     *
     * @param array<string, mixed> $filters
     * @return array{
     *   items: list<array<string, mixed>>,
     *   pagination: array<string, int|bool>,
     *   filters: array{q: string, category: ?string, status: string, featured: ?int, sort: string}
     * }
     */
    public function getFeed(array $filters, ?int $viewerUserId = null): array
    {
        $q = mb_substr(Validator::cleanText($filters['q'] ?? ''), 0, 200, 'UTF-8');
        $rawCategory = is_string($filters['category'] ?? null) || is_int($filters['category'] ?? null)
            ? trim((string) $filters['category'])
            : '';
        $status = $this->normalizeStatus($filters['status'] ?? 'all');
        $featured = $this->normalizeFeatured($filters['featured'] ?? null);
        $sort = $this->normalizeSort($filters['sort'] ?? 'latest');
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min(20, (int) $this->config->get('forum.threads_per_page', 20)));
        $tag = strtolower(Validator::cleanText($filters['tag'] ?? ''));
        $searchText = $q;
        $topic = str_starts_with($q, '#') ? strtolower(trim(substr($q, 1))) : '';
        $category = null;

        if ($topic !== '') {
            $searchText = '';
            $topicCategory = $this->categories->findByIdOrSlug($topic);
            if (($topicCategory['slug'] ?? null) === $topic) {
                $category = $topicCategory;
                $rawCategory = $topic;
            } else {
                $tag = $topic;
            }
        }

        $whereParts = ['1 = 1'];
        $params = [];
        $resolvedCategorySlug = null;

        if ($rawCategory !== '' && strtolower($rawCategory) !== 'all') {
            $category ??= $this->categories->findByIdOrSlug($rawCategory);
            if ($category === null) {
                return [
                    'items' => [],
                    'pagination' => [
                        'page' => 1,
                        'per_page' => $perPage,
                        'total_items' => 0,
                        'total_pages' => 1,
                        'has_prev' => false,
                        'has_next' => false,
                    ],
                    'filters' => [
                        'q' => $q,
                        'category' => $rawCategory,
                        'status' => $status,
                        'featured' => $featured,
                        'sort' => $sort,
                    ],
                ];
            }
            $whereParts[] = 't.category_id = ?';
            $params[] = $category['id'];
            $resolvedCategorySlug = $category['slug'];
        }

        if ($status === 'solved') {
            $whereParts[] = 't.is_solved = 1';
        } elseif ($status === 'unsolved') {
            $whereParts[] = 't.is_solved = 0';
        }

        if ($featured !== null) {
            $whereParts[] = 't.is_featured = ?';
            $params[] = $featured;
        }

        if ($tag !== '') {
            $whereParts[] = 'JSON_CONTAINS(t.tags, JSON_QUOTE(?))';
            $params[] = $tag;
        }

        $totalItems = $this->countFeedWithSearchFallback($whereParts, $params, $searchText);
        $totalPages = max(1, (int) ceil($totalItems / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $whereSql = implode(' AND ', $whereParts);
        $orderSql = match ($sort) {
            'top' => 't.vote_score DESC, t.created_at DESC, t.id DESC',
            'most_replied' => 't.reply_count DESC, t.created_at DESC, t.id DESC',
            'most_viewed' => 't.views DESC, t.created_at DESC, t.id DESC',
            'oldest' => 't.created_at ASC, t.id ASC',
            default => 't.created_at DESC, t.id DESC',
        };

        $sql = "SELECT
                    t.id, t.user_id, t.category_id, t.title, t.content, t.tags,
                    t.media_path, t.media_kind, t.views, t.is_solved, t.is_featured,
                    t.vote_score, t.reply_count, t.created_at, t.updated_at,
                    u.username AS author_username, u.display_name AS author_display_name,
                    u.username_color AS author_username_color, u.avatar_path AS author_avatar_path,
                    u.reputation_xp AS author_reputation_xp,
                    c.name AS category_name, c.slug AS category_slug,
                    c.icon_key AS category_icon_key, c.accent_color AS category_accent_color
                FROM threads t
                INNER JOIN users u ON u.id = t.user_id
                INNER JOIN categories c ON c.id = t.category_id
                WHERE {$whereSql}
                ORDER BY {$orderSql}
                LIMIT ? OFFSET ?";

        $stmt = $this->pdo->prepare($sql);
        $bindIndex = 1;
        foreach ($params as $value) {
            $stmt->bindValue($bindIndex++, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue($bindIndex++, $perPage, PDO::PARAM_INT);
        $stmt->bindValue($bindIndex, $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $this->hydrateThreadRows($stmt->fetchAll(), $viewerUserId),
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total_items' => $totalItems,
                'total_pages' => $totalPages,
                'has_prev' => $page > 1,
                'has_next' => $page < $totalPages,
            ],
            'filters' => [
                'q' => $q,
                'category' => $resolvedCategorySlug,
                'status' => $status,
                'featured' => $featured,
                'sort' => $sort,
            ],
        ];
    }

    /**
     * Paginated list of threads created by a specific author (FR-16, FR-17).
     *
     * @return array{items: list<array<string, mixed>>, pagination: array<string, int|bool>}
     */
    public function getThreadsByAuthor(int $authorId, ?int $viewerUserId = null, int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(50, $perPage));

        $countStmt = $this->pdo->prepare('SELECT COUNT(*) FROM threads WHERE user_id = ?');
        $countStmt->execute([$authorId]);
        $totalItems = (int) $countStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($totalItems / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $sql = 'SELECT
                    t.id, t.user_id, t.category_id, t.title, t.content, t.tags,
                    t.media_path, t.media_kind, t.views, t.is_solved, t.is_featured,
                    t.vote_score, t.reply_count, t.created_at, t.updated_at,
                    u.username AS author_username, u.display_name AS author_display_name,
                    u.username_color AS author_username_color, u.avatar_path AS author_avatar_path,
                    u.reputation_xp AS author_reputation_xp,
                    c.name AS category_name, c.slug AS category_slug,
                    c.icon_key AS category_icon_key, c.accent_color AS category_accent_color
                FROM threads t
                INNER JOIN users u ON u.id = t.user_id
                INNER JOIN categories c ON c.id = t.category_id
                WHERE t.user_id = ?
                ORDER BY t.created_at DESC, t.id DESC
                LIMIT ? OFFSET ?';

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(1, $authorId, PDO::PARAM_INT);
        $stmt->bindValue(2, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $this->hydrateThreadRows($stmt->fetchAll(), $viewerUserId),
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total_items' => $totalItems,
                'total_pages' => $totalPages,
                'has_prev' => $page > 1,
                'has_next' => $page < $totalPages,
            ],
        ];
    }

    /**
     * Private saved discussions list for an authenticated member (FR-15).
     *
     * @return array{items: list<array<string, mixed>>, pagination: array<string, int|bool>}
     */
    public function getSavedThreads(int $userId, int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(20, $perPage));

        $countStmt = $this->pdo->prepare('SELECT COUNT(*) FROM saved_posts WHERE user_id = ?');
        $countStmt->execute([$userId]);
        $totalItems = (int) $countStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($totalItems / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $sql = 'SELECT
                    t.id, t.user_id, t.category_id, t.title, t.content, t.tags,
                    t.media_path, t.media_kind, t.views, t.is_solved, t.is_featured,
                    t.vote_score, t.reply_count, t.created_at, t.updated_at,
                    u.username AS author_username, u.display_name AS author_display_name,
                    u.username_color AS author_username_color, u.avatar_path AS author_avatar_path,
                    u.reputation_xp AS author_reputation_xp,
                    c.name AS category_name, c.slug AS category_slug,
                    c.icon_key AS category_icon_key, c.accent_color AS category_accent_color,
                    sp.created_at AS saved_at
                FROM saved_posts sp
                INNER JOIN threads t ON t.id = sp.thread_id
                INNER JOIN users u ON u.id = t.user_id
                INNER JOIN categories c ON c.id = t.category_id
                WHERE sp.user_id = ?
                ORDER BY sp.created_at DESC, t.id DESC
                LIMIT ? OFFSET ?';

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();

        $items = $this->hydrateThreadRows($rows, $userId);
        foreach (array_keys($items) as $idx) {
            $items[$idx]['saved_at'] = (string) ($rows[$idx]['saved_at'] ?? '');
        }

        return [
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total_items' => $totalItems,
                'total_pages' => $totalPages,
                'has_prev' => $page > 1,
                'has_next' => $page < $totalPages,
            ],
        ];
    }

    /**
     * Fetch a single thread and increment view counter once per browser session (FR-07).
     *
     * @return array<string, mixed>
     */
    public function getThread(int $threadId, ?int $viewerUserId = null, bool $countSessionView = false): array
    {
        if ($threadId <= 0) {
            throw new NotFoundException('Discussion thread not found.');
        }

        $sql = 'SELECT
                    t.id, t.user_id, t.category_id, t.title, t.content, t.tags,
                    t.media_path, t.media_kind, t.views, t.is_solved, t.is_featured,
                    t.vote_score, t.reply_count, t.created_at, t.updated_at,
                    u.username AS author_username, u.display_name AS author_display_name,
                    u.username_color AS author_username_color, u.avatar_path AS author_avatar_path,
                    u.reputation_xp AS author_reputation_xp,
                    c.name AS category_name, c.slug AS category_slug,
                    c.icon_key AS category_icon_key, c.accent_color AS category_accent_color
                FROM threads t
                INNER JOIN users u ON u.id = t.user_id
                INNER JOIN categories c ON c.id = t.category_id
                WHERE t.id = ?
                LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$threadId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            throw new NotFoundException('Discussion thread not found.');
        }

        if ($countSessionView && Session::markThreadViewedIfNew($threadId)) {
            $inc = $this->pdo->prepare('UPDATE threads SET views = views + 1 WHERE id = ?');
            $inc->execute([$threadId]);
            $row['views'] = (int) $row['views'] + 1;
        }

        $hydrated = $this->hydrateThreadRows([$row], $viewerUserId);
        return $hydrated[0];
    }

    /**
     * Create a new thread (FR-06, FR-18), awarding reputation XP and evaluating badges atomically.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $mediaFile
     * @return array<string, mixed>
     */
    public function createThread(int $userId, array $input, ?array $mediaFile = null, ?string $clientIp = null): array
    {
        $this->rejectPrivilegedCreateFields($input);
        [$title, $categoryId, $content] = $this->validateThreadFields($input);
        $tags = self::encodeTags($input['tags'] ?? []);

        if ($this->rateLimiter !== null) {
            $this->rateLimiter->consume('thread_create', (string) $userId, $clientIp ?? '');
        }

        $media = $this->media->resolveAttachment($input, $mediaFile);
        $localCleanupOnFail = ($media !== null && $media['kind'] !== 'gif_remote') ? $media['path'] : null;

        $this->pdo->beginTransaction();
        try {
            // Acquire X lock on user row before INSERT so fk_threads_user does not take an S lock
            // that would later upgrade S->X inside ReputationService::awardForThread.
            $lockUser = $this->pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
            $lockUser->execute([$userId]);
            if ($lockUser->fetch() === false) {
                throw new NotFoundException('Account not found.');
            }

            $stmt = $this->pdo->prepare(
                'INSERT INTO threads (user_id, category_id, title, content, media_path, media_kind, tags, is_featured)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 0)'
            );
            $stmt->execute([
                $userId,
                $categoryId,
                $title,
                $content,
                $media['path'] ?? null,
                $media['kind'] ?? null,
                $tags,
            ]);
            $newId = (int) $this->pdo->lastInsertId();

            // Enforce lock order (threads -> users) before ReputationService locks users row.
            $lockThread = $this->pdo->prepare('SELECT id FROM threads WHERE id = ? FOR UPDATE');
            $lockThread->execute([$newId]);

            $this->reputation->awardForThread($newId, $userId, $title, $content);
            $this->badges->evaluateForUser($userId, ['first-thread', 'rising-member', 'veteran-member']);
            NotificationService::mentions($this->pdo, $userId, $content, $newId);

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

        return $this->getThread($newId, $userId, false);
    }

    /**
     * Update an existing owned thread while preserving created_at and ignoring is_featured (FR-08, NFR-06).
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $mediaFile
     * @return array<string, mixed>
     */
    public function updateThread(int $threadId, int $userId, array $input, ?array $mediaFile = null): array
    {
        $existing = $this->fetchOwnedThreadRow($threadId, $userId);
        [$title, $categoryId, $content] = $this->validateThreadFields($input);
        $tags = array_key_exists('tags', $input) ? self::encodeTags($input['tags']) : null;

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

        try {
            $stmt = $this->pdo->prepare(
                'UPDATE threads
                 SET category_id = ?, title = ?, content = ?, media_path = ?, media_kind = ?, tags = COALESCE(?, tags), updated_at = NOW()
                 WHERE id = ? AND user_id = ?'
            );
            $stmt->execute([
                $categoryId,
                $title,
                $content,
                $finalPath,
                $finalKind,
                $tags,
                $threadId,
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

        return $this->getThread($threadId, $userId, false);
    }

    /**
     * Delete a thread after checking ownership or authorized moderation, in strict global lock order:
     * threads FOR UPDATE -> replies FOR UPDATE -> ReputationService clawback (users ORDER BY id ASC) ->
     * detach reply parents -> DELETE thread -> commit -> unlink local media.
     */
    public function deleteThread(int $threadId, int $userId, bool $moderation = false): void
    {
        if ($threadId <= 0) {
            throw new NotFoundException('Discussion thread not found.');
        }

        $localFilesToDelete = [];

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT id, user_id, media_path, media_kind FROM threads WHERE id = ? FOR UPDATE'
            );
            $stmt->execute([$threadId]);
            $thread = $stmt->fetch();

            if (!is_array($thread)) {
                throw new NotFoundException('Discussion thread not found.');
            }
            if (!$moderation && (int) $thread['user_id'] !== $userId) {
                throw new AuthorizationException('You can only delete your own threads.');
            }

            if ($thread['media_path'] !== null && in_array($thread['media_kind'], ['image', 'gif_upload'], true)) {
                $localFilesToDelete[] = (string) $thread['media_path'];
            }

            $replyMediaStmt = $this->pdo->prepare(
                'SELECT id, media_path, media_kind FROM replies WHERE thread_id = ? ORDER BY id ASC FOR UPDATE'
            );
            $replyMediaStmt->execute([$threadId]);
            foreach ($replyMediaStmt->fetchAll() as $rm) {
                if ($rm['media_path'] !== null && in_array($rm['media_kind'], ['image', 'gif_upload'], true)) {
                    $localFilesToDelete[] = (string) $rm['media_path'];
                }
            }

            // Claw back all un-clawed-back XP for thread + replies (locks users ORDER BY id ASC FOR UPDATE).
            $this->reputation->clawbackForThreadDeletion($threadId);

            // Detach parent self-references so fk_replies_parent ON DELETE RESTRICT does not block thread cascade.
            $detach = $this->pdo->prepare(
                'UPDATE replies SET parent_id = NULL WHERE thread_id = ? AND parent_id IS NOT NULL'
            );
            $detach->execute([$threadId]);

            $del = $this->pdo->prepare('DELETE FROM threads WHERE id = ?');
            $del->execute([$threadId]);
            if ($del->rowCount() !== 1) {
                throw new NotFoundException('Discussion thread not found.');
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        foreach (array_unique($localFilesToDelete) as $path) {
            $this->media->deleteLocalFile($path);
        }
    }

    /**
     * Toggle or explicitly set solved status for an owned thread without altering updated_at (FR-09).
     *
     * @return array{thread_id: int, is_solved: bool}
     */
    public function setSolved(int $threadId, int $userId, ?bool $desiredSolved = null): array
    {
        $thread = $this->fetchOwnedThreadRow($threadId, $userId);
        $next = $desiredSolved ?? !((bool) $thread['is_solved']);

        $stmt = $this->pdo->prepare('UPDATE threads SET is_solved = ? WHERE id = ? AND user_id = ?');
        $stmt->execute([$next ? 1 : 0, $threadId, $userId]);

        if ($next) {
            $this->badges->evaluateForUser($userId, ['problem-solver']);
        }

        return [
            'thread_id' => $threadId,
            'is_solved' => $next,
        ];
    }

    /**
     * Hydrate raw thread SQL rows with score, active reply count, viewer vote, saved status, and rich author DTO.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public function hydrateThreadRows(array $rows, ?int $viewerUserId = null): array
    {
        if ($rows === []) {
            return [];
        }

        $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $viewerVotes = [];
        $viewerSaved = [];
        if ($viewerUserId !== null) {
            $vStmt = $this->pdo->prepare(
                "SELECT thread_id, value FROM thread_votes WHERE user_id = ? AND thread_id IN ({$placeholders})"
            );
            $vStmt->execute(array_merge([$viewerUserId], $ids));
            foreach ($vStmt->fetchAll() as $v) {
                $viewerVotes[(int) $v['thread_id']] = (int) $v['value'];
            }

            $sStmt = $this->pdo->prepare(
                "SELECT thread_id FROM saved_posts WHERE user_id = ? AND thread_id IN ({$placeholders})"
            );
            $sStmt->execute(array_merge([$viewerUserId], $ids));
            foreach ($sStmt->fetchAll() as $sv) {
                $viewerSaved[(int) $sv['thread_id']] = true;
            }
        }

        $items = [];
        foreach ($rows as $row) {
            $tid = (int) $row['id'];
            $mediaPath = $row['media_path'] !== null ? (string) $row['media_path'] : null;
            $mediaKind = $row['media_kind'] !== null ? (string) $row['media_kind'] : null;
            $authorAvatar = $row['author_avatar_path'] !== null ? (string) $row['author_avatar_path'] : null;
            $voteScore = (int) ($row['vote_score'] ?? 0);
            $replyCount = (int) ($row['reply_count'] ?? 0);

            $items[] = [
                'id' => $tid,
                'title' => (string) $row['title'],
                'content' => (string) $row['content'],
                'media_path' => $mediaPath,
                'media_kind' => $mediaKind,
                'media_url' => MediaService::publicUrl($this->config, $mediaPath, $mediaKind),
                'views' => (int) $row['views'],
                'is_solved' => (bool) $row['is_solved'],
                'is_featured' => (bool) ($row['is_featured'] ?? false),
                'created_at' => (string) $row['created_at'],
                'updated_at' => $row['updated_at'] !== null ? (string) $row['updated_at'] : null,
                'is_edited' => $row['updated_at'] !== null,
                'score' => $voteScore,
                'vote_score' => $voteScore,
                'reply_count' => $replyCount,
                'tags' => json_decode((string) ($row['tags'] ?? '[]'), true) ?: [],
                'user_vote' => $viewerVotes[$tid] ?? 0,
                'is_saved' => isset($viewerSaved[$tid]),
                'is_owner' => $viewerUserId !== null && (int) $row['user_id'] === $viewerUserId,
                'author' => [
                    'id' => (int) $row['user_id'],
                    'username' => (string) $row['author_username'],
                    'display_name' => (string) ($row['author_display_name'] ?? $row['author_username']),
                    'username_color' => (string) ($row['author_username_color'] ?? '#F3ECEE'),
                    'avatar_path' => $authorAvatar,
                    'avatar_url' => MediaService::publicUrl($this->config, $authorAvatar, 'image'),
                    'reputation_xp' => (int) ($row['author_reputation_xp'] ?? 0),
                ],
                'category' => [
                    'id' => (int) $row['category_id'],
                    'name' => (string) $row['category_name'],
                    'slug' => (string) $row['category_slug'],
                    'icon_key' => (string) ($row['category_icon_key'] ?? 'message-square'),
                    'accent_color' => (string) ($row['category_accent_color'] ?? '#D88C9A'),
                ],
            ];
        }

        return $items;
    }

    /**
     * Apply FULLTEXT search when safe, falling back automatically to LIKE for <3 chars,
     * punctuation, stopwords, or zero FULLTEXT hits. Mutates $whereParts and $params.
     *
     * @param list<string> $whereParts
     * @param list<mixed> $params
     */
    private function countFeedWithSearchFallback(array &$whereParts, array &$params, string $q): int
    {
        if ($q === '') {
            $countStmt = $this->pdo->prepare('SELECT COUNT(*) FROM threads t WHERE ' . implode(' AND ', $whereParts));
            $countStmt->execute($params);
            return (int) $countStmt->fetchColumn();
        }

        $ftBoolean = SearchService::buildFulltextBooleanQuery($q);
        if ($ftBoolean !== null) {
            $ftWhere = $whereParts;
            $ftWhere[] = 'MATCH(t.title, t.content) AGAINST (? IN BOOLEAN MODE)';
            $ftParams = array_merge($params, [$ftBoolean]);

            $ftStmt = $this->pdo->prepare('SELECT COUNT(*) FROM threads t WHERE ' . implode(' AND ', $ftWhere));
            $ftStmt->execute($ftParams);
            $ftCount = (int) $ftStmt->fetchColumn();
            if ($ftCount > 0) {
                $whereParts = $ftWhere;
                $params = $ftParams;
                return $ftCount;
            }
        }

        [$likeClause, $likeParams] = SearchService::buildThreadLikeClause($q, 't', false);
        $likeWhere = $whereParts;
        $likeWhere[] = $likeClause;
        $mergedParams = array_merge($params, $likeParams);

        $likeStmt = $this->pdo->prepare('SELECT COUNT(*) FROM threads t WHERE ' . implode(' AND ', $likeWhere));
        $likeStmt->execute($mergedParams);
        $likeCount = (int) $likeStmt->fetchColumn();

        if ($likeCount === 0 && str_contains(trim($q), ' ')) {
            [$tokenClause, $tokenParams] = SearchService::buildThreadLikeClause($q, 't', true);
            $tokenWhere = $whereParts;
            $tokenWhere[] = $tokenClause;
            $mergedTokenParams = array_merge($params, $tokenParams);

            $tokenStmt = $this->pdo->prepare('SELECT COUNT(*) FROM threads t WHERE ' . implode(' AND ', $tokenWhere));
            $tokenStmt->execute($mergedTokenParams);
            $tokenCount = (int) $tokenStmt->fetchColumn();
            if ($tokenCount > 0) {
                $whereParts = $tokenWhere;
                $params = $mergedTokenParams;
                return $tokenCount;
            }
        }

        $whereParts = $likeWhere;
        $params = $mergedParams;
        return $likeCount;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function rejectPrivilegedCreateFields(array $input): void
    {
        $errors = [];
        if (array_key_exists('is_featured', $input)) {
            $errors['is_featured'] = 'Featured status cannot be set by clients.';
        }
        if (array_key_exists('reputation_xp', $input)) {
            $errors['reputation_xp'] = 'Reputation XP cannot be modified by clients.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: string, 1: int, 2: string}
     */
    private function validateThreadFields(array $input): array
    {
        $errors = [];

        $title = Validator::cleanText($input['title'] ?? '');
        $maxTitle = (int) $this->config->get('forum.title_max_length', 200);
        if ($title === '') {
            $errors['title'] = 'Thread title is required.';
        } elseif (Validator::length($title) > $maxTitle) {
            $errors['title'] = "Thread title cannot exceed {$maxTitle} characters.";
        }

        $categoryId = Validator::positiveInt($input['category_id'] ?? null);
        if ($categoryId === null) {
            $errors['category_id'] = 'Please choose a category.';
        } else {
            try {
                $categoryId = $this->categories->requireValidCategoryId($categoryId);
            } catch (ValidationException $ve) {
                $errors += $ve->getErrors();
            }
        }

        $content = Validator::cleanText($input['content'] ?? '');
        $maxContent = (int) $this->config->get('forum.thread_content_max_length', 20000);
        if ($content === '') {
            $errors['content'] = 'Thread body cannot be empty.';
        } elseif (Validator::length($content) > $maxContent) {
            $errors['content'] = "Thread body cannot exceed {$maxContent} characters.";
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [$title, (int) $categoryId, $content];
    }

    /**
     * @return array<string, mixed>
     */
    private static function encodeTags(mixed $raw): string
    {
        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }
        if (!is_array($raw) || count($raw) > 8) {
            throw new ValidationException(['tags' => 'Use up to eight tags.']);
        }
        $tags = [];
        foreach ($raw as $tag) {
            $tag = strtolower(Validator::cleanText($tag));
            if ($tag === '') {
                continue;
            }
            if (preg_match('/^[a-z0-9][a-z0-9_-]{0,39}$/', $tag) !== 1) {
                throw new ValidationException(['tags' => 'Tags can use letters, numbers, underscores and hyphens.']);
            }
            $tags[$tag] = $tag;
        }
        return json_encode(array_values($tags), JSON_THROW_ON_ERROR);
    }

    private function fetchOwnedThreadRow(int $threadId, int $userId): array
    {
        if ($threadId <= 0) {
            throw new NotFoundException('Discussion thread not found.');
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, user_id, category_id, title, content, media_path, media_kind, is_solved, is_featured
             FROM threads WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$threadId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            throw new NotFoundException('Discussion thread not found.');
        }
        if ((int) $row['user_id'] !== $userId) {
            throw new AuthorizationException('You do not have permission to modify this thread.');
        }
        return $row;
    }

    private function normalizeStatus(mixed $raw): string
    {
        $status = is_string($raw) ? strtolower(trim($raw)) : 'all';
        return in_array($status, ['all', 'solved', 'unsolved'], true) ? $status : 'all';
    }

    private function normalizeFeatured(mixed $raw): ?int
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        $parsed = Validator::parseBool($raw, null);
        if ($parsed === null) {
            return null;
        }
        return $parsed ? 1 : 0;
    }

    private function normalizeSort(mixed $raw): string
    {
        $sort = is_string($raw) ? strtolower(trim($raw)) : 'latest';
        return in_array($sort, ['latest', 'newest', 'top', 'most_replied', 'most_viewed', 'oldest'], true)
            ? $sort
            : 'latest';
    }
}
