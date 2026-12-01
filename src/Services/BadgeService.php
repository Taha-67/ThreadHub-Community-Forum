<?php

declare(strict_types=1);

namespace ThreadHub\Services;

use PDO;

final class BadgeService
{
    /** @var list<string> */
    private const ALL_SLUGS = [
        'first-thread',
        'active-replier',
        'problem-solver',
        'rising-member',
        'veteran-member',
        'helpful-voice',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Evaluate and idempotently award qualifying badges for a user (INSERT IGNORE INTO user_badges).
     *
     * @param list<string>|null $onlySlugs Optional subset of badge slugs to evaluate
     * @return list<array<string, mixed>> User's full earned badges after evaluation
     */
    public function evaluateForUser(int $userId, ?array $onlySlugs = null): array
    {
        if ($userId <= 0) {
            return [];
        }

        $targets = $onlySlugs !== null
            ? array_values(array_intersect(self::ALL_SLUGS, $onlySlugs))
            : self::ALL_SLUGS;

        if ($targets === []) {
            return $this->getUserBadges($userId);
        }

        $earnedStmt = $this->pdo->prepare(
            'SELECT b.slug
             FROM user_badges ub
             INNER JOIN badges b ON b.id = ub.badge_id
             WHERE ub.user_id = ?'
        );
        $earnedStmt->execute([$userId]);
        $alreadyEarned = array_flip(array_map('strval', $earnedStmt->fetchAll(PDO::FETCH_COLUMN)));

        $pending = array_values(array_filter(
            $targets,
            static fn (string $slug): bool => !isset($alreadyEarned[$slug])
        ));

        if ($pending === []) {
            return $this->getUserBadges($userId);
        }

        $xp = null;
        if (in_array('rising-member', $pending, true) || in_array('veteran-member', $pending, true)) {
            $xpStmt = $this->pdo->prepare('SELECT reputation_xp FROM users WHERE id = ? LIMIT 1');
            $xpStmt->execute([$userId]);
            $xpVal = $xpStmt->fetchColumn();
            if ($xpVal === false) {
                return [];
            }
            $xp = (int) $xpVal;
        }

        $awardedSlugs = [];
        foreach ($pending as $slug) {
            $qualifies = match ($slug) {
                'first-thread' => $this->hasFirstThread($userId),
                'active-replier' => $this->isActiveReplier($userId),
                'problem-solver' => $this->isProblemSolver($userId),
                'rising-member' => $xp !== null && $xp >= 100,
                'veteran-member' => $xp !== null && $xp >= 500,
                'helpful-voice' => $this->hasHelpfulVoice($userId),
                default => false,
            };

            if ($qualifies) {
                $awardedSlugs[] = $slug;
            }
        }

        if ($awardedSlugs !== []) {
            $placeholders = implode(',', array_fill(0, count($awardedSlugs), '?'));
            $definition = $this->pdo->prepare("SELECT id FROM badges WHERE slug IN ({$placeholders}) ORDER BY id");
            $definition->execute($awardedSlugs);
            $ins = $this->pdo->prepare('INSERT IGNORE INTO user_badges (user_id, badge_id) VALUES (?, ?)');
            foreach ($definition->fetchAll(PDO::FETCH_COLUMN) as $id) {
                $ins->execute([$userId, $id]);
                if ($ins->rowCount() === 1) {
                    NotificationService::emit($this->pdo, $userId, null, 'badge', "badge:$id", badge: (int) $id);
                }
            }
        }

        return $this->getUserBadges($userId);
    }

    /**
     * Retrieve all badges earned by a user, ordered by badge sort_order ASC, id ASC.
     *
     * @return list<array{
     *   id: int,
     *   slug: string,
     *   name: string,
     *   description: string,
     *   icon_key: string,
     *   accent_color: string,
     *   sort_order: int,
     *   awarded_at: string
     * }>
     */
    public function getUserBadges(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        $stmt = $this->pdo->prepare(
            'SELECT b.id, b.slug, b.name, b.description, b.icon_key, b.accent_color, b.sort_order, ub.awarded_at
             FROM user_badges ub
             INNER JOIN badges b ON b.id = ub.badge_id
             WHERE ub.user_id = ?
             ORDER BY b.sort_order ASC, b.id ASC'
        );
        $stmt->execute([$userId]);

        $badges = [];
        foreach ($stmt->fetchAll() as $row) {
            $badges[] = [
                'id' => (int) $row['id'],
                'slug' => (string) $row['slug'],
                'name' => (string) $row['name'],
                'description' => (string) $row['description'],
                'icon_key' => (string) $row['icon_key'],
                'accent_color' => (string) $row['accent_color'],
                'sort_order' => (int) $row['sort_order'],
                'awarded_at' => (string) $row['awarded_at'],
            ];
        }

        return $badges;
    }

    /**
     * Batch-fetch earned badges for a list of user IDs.
     *
     * @param list<int> $userIds
     * @return array<int, list<array<string, mixed>>>
     */
    public function getBadgesForUsers(array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $userIds),
            static fn (int $id): bool => $id > 0
        )));

        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT ub.user_id, b.id, b.slug, b.name, b.description, b.icon_key, b.accent_color, b.sort_order, ub.awarded_at
             FROM user_badges ub
             INNER JOIN badges b ON b.id = ub.badge_id
             WHERE ub.user_id IN ({$placeholders})
             ORDER BY b.sort_order ASC, b.id ASC"
        );
        $stmt->execute($ids);

        $map = [];
        foreach ($ids as $id) {
            $map[$id] = [];
        }

        foreach ($stmt->fetchAll() as $row) {
            $uid = (int) $row['user_id'];
            $map[$uid][] = [
                'id' => (int) $row['id'],
                'slug' => (string) $row['slug'],
                'name' => (string) $row['name'],
                'description' => (string) $row['description'],
                'icon_key' => (string) $row['icon_key'],
                'accent_color' => (string) $row['accent_color'],
                'sort_order' => (int) $row['sort_order'],
                'awarded_at' => (string) $row['awarded_at'],
            ];
        }

        return $map;
    }

    /**
     * Return all badge definitions seeded in the system.
     *
     * @return list<array{
     *   id: int,
     *   slug: string,
     *   name: string,
     *   description: string,
     *   icon_key: string,
     *   accent_color: string,
     *   sort_order: int
     * }>
     */
    public function getAllDefinitions(): array
    {
        $rows = $this->pdo->query(
            'SELECT id, slug, name, description, icon_key, accent_color, sort_order
             FROM badges
             ORDER BY sort_order ASC, id ASC'
        )->fetchAll();

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) $row['id'],
                'slug' => (string) $row['slug'],
                'name' => (string) $row['name'],
                'description' => (string) $row['description'],
                'icon_key' => (string) $row['icon_key'],
                'accent_color' => (string) $row['accent_color'],
                'sort_order' => (int) $row['sort_order'],
            ];
        }
        return $out;
    }

    private function hasFirstThread(int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM threads WHERE user_id = ? LIMIT 1');
        $stmt->execute([$userId]);
        return $stmt->fetch() !== false;
    }

    private function isActiveReplier(int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM replies WHERE user_id = ? AND deleted_at IS NULL');
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn() >= 5;
    }

    private function isProblemSolver(int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM threads WHERE user_id = ? AND is_solved = 1 LIMIT 1');
        $stmt->execute([$userId]);
        return $stmt->fetch() !== false;
    }

    private function hasHelpfulVoice(int $userId): bool
    {
        $tStmt = $this->pdo->prepare('SELECT 1 FROM threads WHERE user_id = ? AND vote_score > 0 LIMIT 1');
        $tStmt->execute([$userId]);
        if ($tStmt->fetch() !== false) {
            return true;
        }

        $rStmt = $this->pdo->prepare(
            'SELECT 1 FROM replies WHERE user_id = ? AND deleted_at IS NULL AND vote_score > 0 LIMIT 1'
        );
        $rStmt->execute([$userId]);
        return $rStmt->fetch() !== false;
    }
}
