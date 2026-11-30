<?php

declare(strict_types=1);

namespace ThreadHub\Services;

use PDO;
use ThreadHub\Config;
use ThreadHub\NotFoundException;

final class StatsService
{
    private BadgeService $badgeService;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Config $config,
        private readonly CategoryService $categories,
        ?BadgeService $badges = null
    ) {
        $this->badgeService = $badges ?? new BadgeService($this->pdo);
    }

    /**
     * Community-wide stats, category breakdown, and top contributors for the right-rail and landing context.
     *
     * @return array{
     *   total_members: int,
     *   total_threads: int,
     *   total_active_replies: int,
     *   total_solved_threads: int,
     *   total_featured_threads: int,
     *   total_community_views: int,
     *   threads_last_7d: int,
     *   categories: list<array<string, mixed>>,
     *   top_contributors: list<array<string, mixed>>
     * }
     */
    public function getCommunityStats(int $topContributorsLimit = 5): array
    {
        $topLimit = max(1, min(20, $topContributorsLimit));

        $countsRow = $this->pdo->query(
            'SELECT
                (SELECT COUNT(*) FROM users) AS total_members,
                (SELECT COUNT(*) FROM threads) AS total_threads,
                (SELECT COUNT(*) FROM replies WHERE deleted_at IS NULL) AS total_active_replies,
                (SELECT COUNT(*) FROM threads WHERE is_solved = 1) AS total_solved_threads,
                (SELECT COUNT(*) FROM threads WHERE is_featured = 1) AS total_featured_threads,
                (SELECT COALESCE(SUM(views), 0) FROM threads) AS total_community_views,
                (SELECT COUNT(*) FROM threads WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)) AS threads_last_7d'
        )->fetch() ?: [];

        $contribStmt = $this->pdo->prepare(
            'SELECT u.id, u.username, u.display_name, u.username_color, u.avatar_path, u.reputation_xp,
                    (SELECT COUNT(*) FROM threads t WHERE t.user_id = u.id) AS thread_count,
                    (SELECT COUNT(*) FROM replies r WHERE r.user_id = u.id AND r.deleted_at IS NULL) AS reply_count
             FROM users u
             ORDER BY u.reputation_xp DESC, u.id ASC
             LIMIT ?'
        );
        $contribStmt->bindValue(1, $topLimit, PDO::PARAM_INT);
        $contribStmt->execute();

        $topContributors = [];
        foreach ($contribStmt->fetchAll() as $row) {
            $avatarPath = $row['avatar_path'] !== null ? (string) $row['avatar_path'] : null;
            $topContributors[] = [
                'id' => (int) $row['id'],
                'username' => (string) $row['username'],
                'display_name' => (string) $row['display_name'],
                'username_color' => (string) $row['username_color'],
                'avatar_path' => $avatarPath,
                'avatar_url' => MediaService::publicUrl($this->config, $avatarPath, 'image'),
                'reputation_xp' => (int) $row['reputation_xp'],
                'thread_count' => (int) $row['thread_count'],
                'reply_count' => (int) $row['reply_count'],
            ];
        }

        return [
            'total_members' => (int) ($countsRow['total_members'] ?? 0),
            'total_threads' => (int) ($countsRow['total_threads'] ?? 0),
            'total_active_replies' => (int) ($countsRow['total_active_replies'] ?? 0),
            'total_solved_threads' => (int) ($countsRow['total_solved_threads'] ?? 0),
            'total_featured_threads' => (int) ($countsRow['total_featured_threads'] ?? 0),
            'total_community_views' => (int) ($countsRow['total_community_views'] ?? 0),
            'threads_last_7d' => (int) ($countsRow['threads_last_7d'] ?? 0),
            'categories' => $this->categories->getAll(),
            'top_contributors' => $topContributors,
        ];
    }

    /**
     * Context summary for a single category (thread/reply/solved counts + category top contributors).
     *
     * @return array<string, mixed>
     */
    public function getCategoryContext(int $categoryId): array
    {
        if ($categoryId <= 0) {
            throw new NotFoundException('Category not found.');
        }

        $category = $this->categories->findByIdOrSlug($categoryId);
        if ($category === null) {
            throw new NotFoundException('Category not found.');
        }

        $statsStmt = $this->pdo->prepare(
            'SELECT
                COUNT(*) AS thread_count,
                COALESCE(SUM(CASE WHEN is_solved = 1 THEN 1 ELSE 0 END), 0) AS solved_thread_count,
                COALESCE(SUM(CASE WHEN is_featured = 1 THEN 1 ELSE 0 END), 0) AS featured_thread_count,
                COALESCE(SUM(reply_count), 0) AS active_reply_count,
                COALESCE(SUM(views), 0) AS total_views,
                COALESCE(SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END), 0) AS threads_last_7d
             FROM threads
             WHERE category_id = ?'
        );
        $statsStmt->execute([$categoryId]);
        $stats = $statsStmt->fetch() ?: [];

        $contribStmt = $this->pdo->prepare(
            'SELECT u.id, u.username, u.display_name, u.username_color, u.avatar_path, u.reputation_xp,
                    COUNT(t.id) AS category_thread_count
             FROM threads t
             INNER JOIN users u ON u.id = t.user_id
             WHERE t.category_id = ?
             GROUP BY u.id, u.username, u.display_name, u.username_color, u.avatar_path, u.reputation_xp
             ORDER BY category_thread_count DESC, u.reputation_xp DESC, u.id ASC
             LIMIT 5'
        );
        $contribStmt->execute([$categoryId]);

        $topContributors = [];
        foreach ($contribStmt->fetchAll() as $row) {
            $avatarPath = $row['avatar_path'] !== null ? (string) $row['avatar_path'] : null;
            $topContributors[] = [
                'id' => (int) $row['id'],
                'username' => (string) $row['username'],
                'display_name' => (string) $row['display_name'],
                'username_color' => (string) $row['username_color'],
                'avatar_path' => $avatarPath,
                'avatar_url' => MediaService::publicUrl($this->config, $avatarPath, 'image'),
                'reputation_xp' => (int) $row['reputation_xp'],
                'category_thread_count' => (int) $row['category_thread_count'],
            ];
        }

        return [
            'category' => $category,
            'stats' => [
                'thread_count' => (int) ($stats['thread_count'] ?? 0),
                'solved_thread_count' => (int) ($stats['solved_thread_count'] ?? 0),
                'featured_thread_count' => (int) ($stats['featured_thread_count'] ?? 0),
                'active_reply_count' => (int) ($stats['active_reply_count'] ?? 0),
                'total_views' => (int) ($stats['total_views'] ?? 0),
                'threads_last_7d' => (int) ($stats['threads_last_7d'] ?? 0),
            ],
            'top_contributors' => $topContributors,
        ];
    }

    /**
     * Context summary for a single thread (author profile summary + badges, participant count, related threads).
     *
     * @return array<string, mixed>
     */
    public function getThreadContext(int $threadId): array
    {
        if ($threadId <= 0) {
            throw new NotFoundException('Discussion thread not found.');
        }

        $stmt = $this->pdo->prepare(
            'SELECT
                t.id, t.user_id, t.category_id, t.title, t.views, t.is_solved, t.is_featured,
                t.vote_score, t.reply_count, t.created_at, t.updated_at,
                u.username AS author_username, u.display_name AS author_display_name,
                u.username_color AS author_username_color, u.avatar_path AS author_avatar_path,
                u.bio AS author_bio, u.reputation_xp AS author_reputation_xp,
                c.name AS category_name, c.slug AS category_slug,
                c.icon_key AS category_icon_key, c.accent_color AS category_accent_color
             FROM threads t
             INNER JOIN users u ON u.id = t.user_id
             INNER JOIN categories c ON c.id = t.category_id
             WHERE t.id = ?
             LIMIT 1'
        );
        $stmt->execute([$threadId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            throw new NotFoundException('Discussion thread not found.');
        }

        $authorId = (int) $row['user_id'];
        $categoryId = (int) $row['category_id'];

        $authorStatsStmt = $this->pdo->prepare(
            'SELECT
                (SELECT COUNT(*) FROM threads WHERE user_id = ?) AS thread_count,
                (SELECT COUNT(*) FROM replies WHERE user_id = ? AND deleted_at IS NULL) AS reply_count'
        );
        $authorStatsStmt->execute([$authorId, $authorId]);
        $authorStats = $authorStatsStmt->fetch() ?: [];

        $partStmt = $this->pdo->prepare(
            'SELECT COUNT(DISTINCT uid) FROM (
                SELECT user_id AS uid FROM threads WHERE id = ?
                UNION
                SELECT user_id AS uid FROM replies WHERE thread_id = ? AND deleted_at IS NULL
            ) participants'
        );
        $partStmt->execute([$threadId, $threadId]);
        $participantsCount = (int) $partStmt->fetchColumn();

        $relStmt = $this->pdo->prepare(
            'SELECT id, title, is_solved, is_featured, vote_score, reply_count, views, created_at
             FROM threads
             WHERE category_id = ? AND id <> ?
             ORDER BY is_featured DESC, vote_score DESC, created_at DESC, id DESC
             LIMIT 5'
        );
        $relStmt->execute([$categoryId, $threadId]);
        $relatedThreads = [];
        foreach ($relStmt->fetchAll() as $rel) {
            $relatedThreads[] = [
                'id' => (int) $rel['id'],
                'title' => (string) $rel['title'],
                'is_solved' => (bool) $rel['is_solved'],
                'is_featured' => (bool) $rel['is_featured'],
                'vote_score' => (int) $rel['vote_score'],
                'reply_count' => (int) $rel['reply_count'],
                'views' => (int) $rel['views'],
                'created_at' => (string) $rel['created_at'],
            ];
        }

        $authorAvatar = $row['author_avatar_path'] !== null ? (string) $row['author_avatar_path'] : null;

        return [
            'thread' => [
                'id' => (int) $row['id'],
                'title' => (string) $row['title'],
                'is_solved' => (bool) $row['is_solved'],
                'is_featured' => (bool) $row['is_featured'],
                'views' => (int) $row['views'],
                'vote_score' => (int) $row['vote_score'],
                'reply_count' => (int) $row['reply_count'],
                'created_at' => (string) $row['created_at'],
                'updated_at' => $row['updated_at'] !== null ? (string) $row['updated_at'] : null,
            ],
            'category' => [
                'id' => $categoryId,
                'name' => (string) $row['category_name'],
                'slug' => (string) $row['category_slug'],
                'icon_key' => (string) $row['category_icon_key'],
                'accent_color' => (string) $row['category_accent_color'],
            ],
            'author' => [
                'id' => $authorId,
                'username' => (string) $row['author_username'],
                'display_name' => (string) $row['author_display_name'],
                'username_color' => (string) $row['author_username_color'],
                'avatar_path' => $authorAvatar,
                'avatar_url' => MediaService::publicUrl($this->config, $authorAvatar, 'image'),
                'bio' => $row['author_bio'] !== null ? (string) $row['author_bio'] : null,
                'reputation_xp' => (int) $row['author_reputation_xp'],
                'thread_count' => (int) ($authorStats['thread_count'] ?? 0),
                'reply_count' => (int) ($authorStats['reply_count'] ?? 0),
                'badges' => $this->badgeService->getUserBadges($authorId),
            ],
            'participants_count' => $participantsCount,
            'related_threads' => $relatedThreads,
        ];
    }
}
