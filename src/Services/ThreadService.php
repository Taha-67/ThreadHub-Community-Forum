<?php

declare(strict_types=1);

namespace ThreadHub\Services;

use PDO;
use ThreadHub\AuthorizationException;
use ThreadHub\Config;
use ThreadHub\NotFoundException;
use ThreadHub\Security\Escape;
use ThreadHub\Security\Session;
use ThreadHub\Security\Validator;
use ThreadHub\ValidationException;

final class ThreadService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly Config $config,
        private readonly CategoryService $categories,
        private readonly MediaService $media
    ) {
    }

    /**
     * Browse/search/filter/sort threads with 20-item pagination (FR-04, FR-05, NFR-05).
     *
     * @param array<string, mixed> $filters
     * @return array{
     *   items: list<array<string, mixed>>,
     *   pagination: array<string, int|bool>,
     *   filters: array{q: string, category: ?string, sort: string}
     * }
     */
    public function getFeed(array $filters, ?int $viewerUserId = null): array
    {
        $q = mb_substr(Validator::cleanText($filters['q'] ?? ''), 0, 200, 'UTF-8');
        $rawCategory = is_string($filters['category'] ?? null) || is_int($filters['category'] ?? null)
            ? trim((string) $filters['category'])
            : '';
        $sort = $this->normalizeSort($filters['sort'] ?? 'newest');
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min(20, (int) $this->config->get('forum.threads_per_page', 20)));

        $whereParts = ['1 = 1'];
        $params = [];
        $resolvedCategorySlug = null;

        if ($rawCategory !== '' && strtolower($rawCategory) !== 'all') {
            $category = $this->categories->findByIdOrSlug($rawCategory);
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
                        'sort' => $sort,
                    ],
                ];
            }
            $whereParts[] = 't.category_id = ?';
            $params[] = $category['id'];
            $resolvedCategorySlug = $category['slug'];
        }

        if ($q !== '') {
            $likePattern = '%' . Escape::escapeLike($q) . '%';
            $whereParts[] = "(t.title LIKE ? ESCAPE '\\\\' OR t.content LIKE ? ESCAPE '\\\\')";
            $params[] = $likePattern;
            $params[] = $likePattern;
        }

        $whereSql = implode(' AND ', $whereParts);

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM threads t WHERE {$whereSql}");
        $countStmt->execute($params);
        $totalItems = (int) $countStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($totalItems / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        if ($sort === 'top') {
            $sql = "SELECT
                        t.id, t.user_id, t.category_id, t.title, t.content,
                        t.media_path, t.media_kind, t.views, t.is_solved, t.created_at, t.updated_at,
                        u.username AS author_username, u.avatar_path AS author_avatar_path,
                        c.name AS category_name, c.slug AS category_slug,
                        COALESCE(tv.score, 0) AS sort_score
                    FROM threads t
                    INNER JOIN users u ON u.id = t.user_id
                    INNER JOIN categories c ON c.id = t.category_id
                    LEFT JOIN (
                        SELECT thread_id, SUM(value) AS score
                        FROM thread_votes
                        GROUP BY thread_id
                    ) tv ON tv.thread_id = t.id
                    WHERE {$whereSql}
                    ORDER BY sort_score DESC, t.created_at DESC, t.id DESC
                    LIMIT ? OFFSET ?";
        } else {
            $orderSql = match ($sort) {
                'oldest' => 't.created_at ASC, t.id ASC',
                'most_viewed' => 't.views DESC, t.created_at DESC, t.id DESC',
                default => 't.created_at DESC, t.id DESC',
            };
            $sql = "SELECT
                        t.id, t.user_id, t.category_id, t.title, t.content,
                        t.media_path, t.media_kind, t.views, t.is_solved, t.created_at, t.updated_at,
                        u.username AS author_username, u.avatar_path AS author_avatar_path,
                        c.name AS category_name, c.slug AS category_slug
                    FROM threads t
                    INNER JOIN users u ON u.id = t.user_id
                    INNER JOIN categories c ON c.id = t.category_id
                    WHERE {$whereSql}
                    ORDER BY {$orderSql}
                    LIMIT ? OFFSET ?";
        }

        $stmt = $this->pdo->prepare($sql);
        $bindIndex = 1;
        foreach ($params as $value) {
            $stmt->bindValue($bindIndex++, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue($bindIndex++, $perPage, PDO::PARAM_INT);
        $stmt->bindValue($bindIndex, $offset, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll();

        return [
            'items' => $this->hydrateThreadRows($rows, $viewerUserId),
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
                    t.id, t.user_id, t.category_id, t.title, t.content,
                    t.media_path, t.media_kind, t.views, t.is_solved, t.created_at, t.updated_at,
                    u.username AS author_username, u.avatar_path AS author_avatar_path,
                    c.name AS category_name, c.slug AS category_slug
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
                    t.id, t.user_id, t.category_id, t.title, t.content,
                    t.media_path, t.media_kind, t.views, t.is_solved, t.created_at, t.updated_at,
                    u.username AS author_username, u.avatar_path AS author_avatar_path,
                    c.name AS category_name, c.slug AS category_slug,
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
                    t.id, t.user_id, t.category_id, t.title, t.content,
                    t.media_path, t.media_kind, t.views, t.is_solved, t.created_at, t.updated_at,
                    u.username AS author_username, u.avatar_path AS author_avatar_path,
                    c.name AS category_name, c.slug AS category_slug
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
     * Create a new thread (FR-06, FR-18).
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $mediaFile
     * @return array<string, mixed>
     */
    public function createThread(int $userId, array $input, ?array $mediaFile = null): array
    {
        [$title, $categoryId, $content] = $this->validateThreadFields($input);

        $gifUrl = is_string($input['gif_url'] ?? null) ? $input['gif_url'] : null;
        $media = $this->media->resolvePostMedia($mediaFile, $gifUrl, 'media');
        $localCleanupOnFail = ($media !== null && $media['kind'] !== 'gif_remote') ? $media['path'] : null;

        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO threads (user_id, category_id, title, content, media_path, media_kind)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $userId,
                $categoryId,
                $title,
                $content,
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

        return $this->getThread($newId, $userId, false);
    }

    /**
     * Update an existing owned thread while preserving created_at (FR-08, NFR-06).
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $mediaFile
     * @return array<string, mixed>
     */
    public function updateThread(int $threadId, int $userId, array $input, ?array $mediaFile = null): array
    {
        $existing = $this->fetchOwnedThreadRow($threadId, $userId);
        [$title, $categoryId, $content] = $this->validateThreadFields($input);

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

        try {
            $stmt = $this->pdo->prepare(
                'UPDATE threads
                 SET category_id = ?, title = ?, content = ?, media_path = ?, media_kind = ?, updated_at = NOW()
                 WHERE id = ? AND user_id = ?'
            );
            $stmt->execute([
                $categoryId,
                $title,
                $content,
                $finalPath,
                $finalKind,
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
     * Delete an owned thread and clean up all local media on the thread and its replies (FR-08, NFR-06).
     */
    public function deleteThread(int $threadId, int $userId): void
    {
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
            if ((int) $thread['user_id'] !== $userId) {
                throw new AuthorizationException('You can only delete your own threads.');
            }

            if ($thread['media_path'] !== null && in_array($thread['media_kind'], ['image', 'gif_upload'], true)) {
                $localFilesToDelete[] = (string) $thread['media_path'];
            }

            $replyMediaStmt = $this->pdo->prepare(
                "SELECT media_path FROM replies
                 WHERE thread_id = ? AND media_path IS NOT NULL AND media_kind IN ('image', 'gif_upload')"
            );
            $replyMediaStmt->execute([$threadId]);
            foreach ($replyMediaStmt->fetchAll() as $rm) {
                $localFilesToDelete[] = (string) $rm['media_path'];
            }

            $del = $this->pdo->prepare('DELETE FROM threads WHERE id = ? AND user_id = ?');
            $del->execute([$threadId, $userId]);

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
     * Toggle or explicitly set solved status for an owned thread (FR-09).
     *
     * @return array{thread_id: int, is_solved: bool}
     */
    public function setSolved(int $threadId, int $userId, ?bool $desiredSolved = null): array
    {
        $thread = $this->fetchOwnedThreadRow($threadId, $userId);
        $next = $desiredSolved ?? !((bool) $thread['is_solved']);

        $stmt = $this->pdo->prepare('UPDATE threads SET is_solved = ? WHERE id = ? AND user_id = ?');
        $stmt->execute([$next ? 1 : 0, $threadId, $userId]);

        return [
            'thread_id' => $threadId,
            'is_solved' => $next,
        ];
    }

    /**
     * Hydrate raw thread SQL rows with score, active reply counts, viewer vote, and saved status.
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

        $scores = [];
        $scoreStmt = $this->pdo->prepare(
            "SELECT thread_id, COALESCE(SUM(value), 0) AS score
             FROM thread_votes WHERE thread_id IN ($placeholders) GROUP BY thread_id"
        );
        $scoreStmt->execute($ids);
        foreach ($scoreStmt->fetchAll() as $s) {
            $scores[(int) $s['thread_id']] = (int) $s['score'];
        }

        $replyCounts = [];
        $replyStmt = $this->pdo->prepare(
            "SELECT thread_id, COUNT(*) AS cnt
             FROM replies WHERE thread_id IN ($placeholders) AND deleted_at IS NULL GROUP BY thread_id"
        );
        $replyStmt->execute($ids);
        foreach ($replyStmt->fetchAll() as $rc) {
            $replyCounts[(int) $rc['thread_id']] = (int) $rc['cnt'];
        }

        $viewerVotes = [];
        $viewerSaved = [];
        if ($viewerUserId !== null) {
            $vStmt = $this->pdo->prepare(
                "SELECT thread_id, value FROM thread_votes WHERE user_id = ? AND thread_id IN ($placeholders)"
            );
            $vStmt->execute(array_merge([$viewerUserId], $ids));
            foreach ($vStmt->fetchAll() as $v) {
                $viewerVotes[(int) $v['thread_id']] = (int) $v['value'];
            }

            $sStmt = $this->pdo->prepare(
                "SELECT thread_id FROM saved_posts WHERE user_id = ? AND thread_id IN ($placeholders)"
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

            $items[] = [
                'id' => $tid,
                'title' => (string) $row['title'],
                'content' => (string) $row['content'],
                'media_path' => $mediaPath,
                'media_kind' => $mediaKind,
                'media_url' => MediaService::publicUrl($this->config, $mediaPath, $mediaKind),
                'views' => (int) $row['views'],
                'is_solved' => (bool) $row['is_solved'],
                'created_at' => (string) $row['created_at'],
                'updated_at' => $row['updated_at'] !== null ? (string) $row['updated_at'] : null,
                'is_edited' => $row['updated_at'] !== null,
                'score' => $scores[$tid] ?? 0,
                'reply_count' => $replyCounts[$tid] ?? 0,
                'user_vote' => $viewerVotes[$tid] ?? 0,
                'is_saved' => isset($viewerSaved[$tid]),
                'is_owner' => $viewerUserId !== null && (int) $row['user_id'] === $viewerUserId,
                'author' => [
                    'id' => (int) $row['user_id'],
                    'username' => (string) $row['author_username'],
                    'avatar_path' => $authorAvatar,
                    'avatar_url' => MediaService::publicUrl($this->config, $authorAvatar, 'image'),
                ],
                'category' => [
                    'id' => (int) $row['category_id'],
                    'name' => (string) $row['category_name'],
                    'slug' => (string) $row['category_slug'],
                ],
            ];
        }

        return $items;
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
    private function fetchOwnedThreadRow(int $threadId, int $userId): array
    {
        if ($threadId <= 0) {
            throw new NotFoundException('Discussion thread not found.');
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, user_id, category_id, title, content, media_path, media_kind, is_solved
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

    private function normalizeSort(mixed $raw): string
    {
        $sort = is_string($raw) ? strtolower(trim($raw)) : 'newest';
        return in_array($sort, ['newest', 'oldest', 'top', 'most_viewed'], true) ? $sort : 'newest';
    }
}
