<?php

declare(strict_types=1);

namespace ThreadHub\Services;

use PDO;
use ThreadHub\Config;
use ThreadHub\Security\Escape;
use ThreadHub\Security\Validator;

final class SearchService
{
    /** @var array<string, true> */
    private const STOPWORDS = [
        'a' => true, 'about' => true, 'an' => true, 'and' => true, 'are' => true,
        'as' => true, 'at' => true, 'be' => true, 'by' => true, 'com' => true,
        'de' => true, 'en' => true, 'for' => true, 'from' => true, 'how' => true,
        'i' => true, 'in' => true, 'is' => true, 'it' => true, 'la' => true,
        'of' => true, 'on' => true, 'or' => true, 'that' => true, 'the' => true,
        'this' => true, 'to' => true, 'was' => true, 'what' => true, 'when' => true,
        'where' => true, 'who' => true, 'will' => true, 'with' => true, 'und' => true,
        'www' => true, 'also' => true, 'any' => true, 'but' => true, 'can' => true,
        'do' => true, 'does' => true, 'get' => true, 'got' => true, 'had' => true,
        'has' => true, 'have' => true, 'he' => true, 'her' => true, 'his' => true,
        'if' => true, 'into' => true, 'its' => true, 'just' => true, 'like' => true,
        'me' => true, 'more' => true, 'my' => true, 'no' => true, 'not' => true,
        'now' => true, 'only' => true, 'other' => true, 'our' => true, 'out' => true,
        'over' => true, 'said' => true, 'say' => true, 'she' => true, 'so' => true,
        'some' => true, 'such' => true, 'than' => true, 'their' => true, 'them' => true,
        'then' => true, 'there' => true, 'these' => true, 'they' => true, 'those' => true,
        'too' => true, 'up' => true, 'use' => true, 'very' => true, 'we' => true,
        'were' => true, 'which' => true, 'while' => true, 'would' => true, 'you' => true,
        'your' => true,
    ];

    public function __construct(
        private readonly PDO $pdo,
        private readonly Config $config,
        private readonly ThreadService $threads
    ) {
    }

    /**
     * Build a FULLTEXT BOOLEAN MODE query string if safe for InnoDB FULLTEXT,
     * or return null to trigger LIKE fallback for <3-char tokens, punctuation, or stopwords.
     */
    public static function buildFulltextBooleanQuery(string $query): ?string
    {
        $tokens = preg_split('/\s+/u', trim($query), -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($tokens) || $tokens === []) {
            return null;
        }

        $terms = [];
        foreach ($tokens as $token) {
            if (mb_strlen($token, 'UTF-8') < 3) {
                return null;
            }
            if (preg_match('/^[\p{L}\p{N}_]+$/u', $token) !== 1) {
                return null;
            }
            if (isset(self::STOPWORDS[strtolower($token)])) {
                return null;
            }
            $terms[] = '+' . $token . '*';
        }

        return implode(' ', $terms);
    }

    /**
     * Build a LIKE fallback SQL predicate and bound parameters for thread title/content search.
     *
     * @return array{0: string, 1: list<string>}
     */
    public static function buildThreadLikeClause(string $query, string $alias = 't', bool $splitTokens = false): array
    {
        if (!$splitTokens) {
            $pattern = '%' . Escape::escapeLike($query) . '%';
            return ["({$alias}.title LIKE ? ESCAPE '\\\\' OR {$alias}.content LIKE ? ESCAPE '\\\\')", [$pattern, $pattern]];
        }

        $tokens = preg_split('/\s+/u', trim($query), -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($tokens) || $tokens === []) {
            $pattern = '%' . Escape::escapeLike($query) . '%';
            return ["({$alias}.title LIKE ? ESCAPE '\\\\' OR {$alias}.content LIKE ? ESCAPE '\\\\')", [$pattern, $pattern]];
        }

        $clauses = [];
        $params = [];
        foreach ($tokens as $token) {
            $pattern = '%' . Escape::escapeLike($token) . '%';
            $clauses[] = "({$alias}.title LIKE ? ESCAPE '\\\\' OR {$alias}.content LIKE ? ESCAPE '\\\\')";
            $params[] = $pattern;
            $params[] = $pattern;
        }

        return ['(' . implode(' AND ', $clauses) . ')', $params];
    }

    /**
     * Global search across @handles, #topics, and discussions (FULLTEXT + automatic LIKE fallback).
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function search(string $q, array $filters = [], ?int $viewerUserId = null): array
    {
        $clean = mb_substr(Validator::cleanText($q), 0, 200, 'UTF-8');
        if ($clean === '') {
            return [
                'query' => '',
                'mode' => 'empty',
                'members' => [],
                'categories' => [],
                'threads' => [],
                'pagination' => [
                    'page' => 1,
                    'per_page' => (int) $this->config->get('forum.threads_per_page', 20),
                    'total_items' => 0,
                    'total_pages' => 1,
                    'has_prev' => false,
                    'has_next' => false,
                ],
                'filters' => [
                    'q' => '',
                    'category' => null,
                    'status' => 'all',
                    'featured' => null,
                    'sort' => 'latest',
                ],
            ];
        }

        if (str_starts_with($clean, '@')) {
            $handle = ltrim(substr($clean, 1));
            $members = $this->searchMembers($handle, 20);
            return [
                'query' => $clean,
                'mode' => 'members',
                'members' => $members,
                'categories' => [],
                'threads' => [],
                'pagination' => [
                    'page' => 1,
                    'per_page' => 20,
                    'total_items' => count($members),
                    'total_pages' => 1,
                    'has_prev' => false,
                    'has_next' => false,
                ],
                'filters' => [
                    'q' => $clean,
                    'category' => null,
                    'status' => 'all',
                    'featured' => null,
                    'sort' => 'latest',
                ],
            ];
        }

        if (str_starts_with($clean, '#')) {
            $slugTerm = ltrim(substr($clean, 1));
            $categories = $this->searchCategories($slugTerm, 10);
            $feedFilters = $filters;
            if ($slugTerm !== '' && count($categories) === 1 && empty($feedFilters['category'])) {
                $feedFilters['category'] = $categories[0]['slug'];
                $feedFilters['q'] = '';
            } else {
                $feedFilters['q'] = $slugTerm;
            }
            $feed = $this->threads->getFeed($feedFilters, $viewerUserId);

            return [
                'query' => $clean,
                'mode' => 'topics',
                'members' => [],
                'categories' => $categories,
                'threads' => $feed['items'],
                'pagination' => $feed['pagination'],
                'filters' => $feed['filters'],
            ];
        }

        $feed = $this->threads->getFeed(array_merge($filters, ['q' => $clean]), $viewerUserId);

        return [
            'query' => $clean,
            'mode' => 'discussions',
            'members' => $this->searchMembers($clean, 5),
            'categories' => $this->searchCategories($clean, 5),
            'threads' => $feed['items'],
            'pagination' => $feed['pagination'],
            'filters' => $feed['filters'],
        ];
    }

    /**
     * Quick autocomplete suggestions for @handle, #slug, or discussion queries.
     *
     * @return array{
     *   query: string,
     *   mode: string,
     *   members: list<array<string, mixed>>,
     *   categories: list<array<string, mixed>>,
     *   threads: list<array<string, mixed>>
     * }
     */
    public function suggest(string $q, int $limit = 8): array
    {
        $clean = mb_substr(Validator::cleanText($q), 0, 200, 'UTF-8');
        $limit = max(1, min(20, $limit));

        if ($clean === '') {
            return [
                'query' => '',
                'mode' => 'empty',
                'members' => [],
                'categories' => [],
                'threads' => [],
            ];
        }

        if (str_starts_with($clean, '@')) {
            $handle = ltrim(substr($clean, 1));
            return [
                'query' => $clean,
                'mode' => 'members',
                'members' => $this->searchMembers($handle, $limit),
                'categories' => [],
                'threads' => [],
            ];
        }

        if (str_starts_with($clean, '#')) {
            $slugTerm = ltrim(substr($clean, 1));
            $categories = $this->searchCategories($slugTerm, $limit);
            $threads = $slugTerm !== '' ? $this->searchThreadSuggestions($slugTerm, $limit, $categories) : [];
            return [
                'query' => $clean,
                'mode' => 'topics',
                'members' => [],
                'categories' => $categories,
                'threads' => $threads,
            ];
        }

        return [
            'query' => $clean,
            'mode' => 'all',
            'members' => $this->searchMembers($clean, min(4, $limit)),
            'categories' => $this->searchCategories($clean, min(4, $limit)),
            'threads' => $this->searchThreadSuggestions($clean, $limit),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function searchMembers(string $term, int $limit): array
    {
        $limit = max(1, min(25, $limit));
        $trimmed = trim($term);

        if ($trimmed === '') {
            $stmt = $this->pdo->prepare(
                'SELECT id, username, display_name, username_color, avatar_path, reputation_xp
                 FROM users
                 ORDER BY reputation_xp DESC, id ASC
                 LIMIT ?'
            );
            $stmt->bindValue(1, $limit, PDO::PARAM_INT);
            $stmt->execute();
        } else {
            $escaped = Escape::escapeLike($trimmed);
            $prefix = $escaped . '%';
            $contains = '%' . $escaped . '%';

            $stmt = $this->pdo->prepare(
                "SELECT id, username, display_name, username_color, avatar_path, reputation_xp
                 FROM users
                 WHERE username LIKE ? ESCAPE '\\\\' OR display_name LIKE ? ESCAPE '\\\\'
                 ORDER BY
                    CASE
                        WHEN username LIKE ? ESCAPE '\\\\' THEN 0
                        WHEN display_name LIKE ? ESCAPE '\\\\' THEN 1
                        ELSE 2
                    END,
                    reputation_xp DESC,
                    id ASC
                 LIMIT ?"
            );
            $stmt->bindValue(1, $contains, PDO::PARAM_STR);
            $stmt->bindValue(2, $contains, PDO::PARAM_STR);
            $stmt->bindValue(3, $prefix, PDO::PARAM_STR);
            $stmt->bindValue(4, $prefix, PDO::PARAM_STR);
            $stmt->bindValue(5, $limit, PDO::PARAM_INT);
            $stmt->execute();
        }

        $members = [];
        foreach ($stmt->fetchAll() as $row) {
            $avatarPath = $row['avatar_path'] !== null ? (string) $row['avatar_path'] : null;
            $members[] = [
                'id' => (int) $row['id'],
                'username' => (string) $row['username'],
                'display_name' => (string) $row['display_name'],
                'username_color' => (string) $row['username_color'],
                'avatar_path' => $avatarPath,
                'avatar_url' => MediaService::publicUrl($this->config, $avatarPath, 'image'),
                'reputation_xp' => (int) $row['reputation_xp'],
            ];
        }

        return $members;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function searchCategories(string $term, int $limit): array
    {
        $limit = max(1, min(20, $limit));
        $trimmed = trim($term);

        if ($trimmed === '') {
            $stmt = $this->pdo->prepare(
                'SELECT c.id, c.name, c.slug, c.description, c.icon_key, c.accent_color, c.sort_order,
                        COUNT(t.id) AS thread_count
                 FROM categories c
                 LEFT JOIN threads t ON t.category_id = c.id
                 GROUP BY c.id, c.name, c.slug, c.description, c.icon_key, c.accent_color, c.sort_order
                 ORDER BY c.sort_order ASC, c.id ASC
                 LIMIT ?'
            );
            $stmt->bindValue(1, $limit, PDO::PARAM_INT);
            $stmt->execute();
        } else {
            $escaped = Escape::escapeLike($trimmed);
            $prefix = $escaped . '%';
            $contains = '%' . $escaped . '%';

            $stmt = $this->pdo->prepare(
                "SELECT c.id, c.name, c.slug, c.description, c.icon_key, c.accent_color, c.sort_order,
                        COUNT(t.id) AS thread_count
                 FROM categories c
                 LEFT JOIN threads t ON t.category_id = c.id
                 WHERE c.slug LIKE ? ESCAPE '\\\\' OR c.name LIKE ? ESCAPE '\\\\'
                 GROUP BY c.id, c.name, c.slug, c.description, c.icon_key, c.accent_color, c.sort_order
                 ORDER BY
                    CASE WHEN c.slug LIKE ? ESCAPE '\\\\' THEN 0 ELSE 1 END,
                    c.sort_order ASC,
                    c.id ASC
                 LIMIT ?"
            );
            $stmt->bindValue(1, $contains, PDO::PARAM_STR);
            $stmt->bindValue(2, $contains, PDO::PARAM_STR);
            $stmt->bindValue(3, $prefix, PDO::PARAM_STR);
            $stmt->bindValue(4, $limit, PDO::PARAM_INT);
            $stmt->execute();
        }

        $categories = [];
        foreach ($stmt->fetchAll() as $row) {
            $categories[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'slug' => (string) $row['slug'],
                'description' => (string) $row['description'],
                'icon_key' => (string) $row['icon_key'],
                'accent_color' => (string) $row['accent_color'],
                'sort_order' => (int) $row['sort_order'],
                'thread_count' => (int) $row['thread_count'],
            ];
        }

        return $categories;
    }

    /**
     * Lightweight discussion suggestions using FULLTEXT with LIKE fallback.
     *
     * @param list<array<string, mixed>> $matchedCategories
     * @return list<array<string, mixed>>
     */
    private function searchThreadSuggestions(string $term, int $limit, array $matchedCategories = []): array
    {
        $limit = max(1, min(20, $limit));
        $booleanQuery = self::buildFulltextBooleanQuery($term);
        $rows = [];

        if ($booleanQuery !== null) {
            $stmt = $this->pdo->prepare(
                'SELECT t.id, t.title, t.is_solved, t.is_featured, t.vote_score, t.reply_count, t.created_at,
                        c.name AS category_name, c.slug AS category_slug, c.accent_color AS category_accent_color,
                        u.username AS author_username, u.display_name AS author_display_name, u.username_color AS author_username_color
                 FROM threads t
                 INNER JOIN categories c ON c.id = t.category_id
                 INNER JOIN users u ON u.id = t.user_id
                 WHERE MATCH(t.title, t.content) AGAINST (? IN BOOLEAN MODE)
                 ORDER BY t.vote_score DESC, t.created_at DESC, t.id DESC
                 LIMIT ?'
            );
            $stmt->bindValue(1, $booleanQuery, PDO::PARAM_STR);
            $stmt->bindValue(2, $limit, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll();
        }

        if ($rows === []) {
            $whereParts = [];
            $params = [];

            [$likeClause, $likeParams] = self::buildThreadLikeClause($term, 't', false);
            if ($matchedCategories !== []) {
                $catIds = array_map(static fn (array $c): int => (int) $c['id'], $matchedCategories);
                $catPlaceholders = implode(',', array_fill(0, count($catIds), '?'));
                $whereParts[] = "(t.category_id IN ({$catPlaceholders}) OR {$likeClause})";
                $params = array_merge($catIds, $likeParams);
            } else {
                $whereParts[] = $likeClause;
                $params = $likeParams;
            }

            $rows = $this->executeSuggestedThreadQuery(implode(' AND ', $whereParts), $params, $term, $limit);

            if ($rows === [] && str_contains(trim($term), ' ')) {
                [$tokenClause, $tokenParams] = self::buildThreadLikeClause($term, 't', true);
                $rows = $this->executeSuggestedThreadQuery($tokenClause, $tokenParams, $term, $limit);
            }
        }

        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'id' => (int) $row['id'],
                'title' => (string) $row['title'],
                'is_solved' => (bool) $row['is_solved'],
                'is_featured' => (bool) $row['is_featured'],
                'vote_score' => (int) $row['vote_score'],
                'reply_count' => (int) $row['reply_count'],
                'created_at' => (string) $row['created_at'],
                'category' => [
                    'name' => (string) $row['category_name'],
                    'slug' => (string) $row['category_slug'],
                    'accent_color' => (string) $row['category_accent_color'],
                ],
                'author' => [
                    'username' => (string) $row['author_username'],
                    'display_name' => (string) $row['author_display_name'],
                    'username_color' => (string) $row['author_username_color'],
                ],
            ];
        }

        return $items;
    }

    /**
     * @param list<mixed> $params
     * @return list<array<string, mixed>>
     */
    private function executeSuggestedThreadQuery(string $whereSql, array $params, string $term, int $limit): array
    {
        $titleLike = '%' . Escape::escapeLike($term) . '%';
        $sql = "SELECT t.id, t.title, t.is_solved, t.is_featured, t.vote_score, t.reply_count, t.created_at,
                       c.name AS category_name, c.slug AS category_slug, c.accent_color AS category_accent_color,
                       u.username AS author_username, u.display_name AS author_display_name, u.username_color AS author_username_color
                FROM threads t
                INNER JOIN categories c ON c.id = t.category_id
                INNER JOIN users u ON u.id = t.user_id
                WHERE {$whereSql}
                ORDER BY
                   CASE WHEN t.title LIKE ? ESCAPE '\\\\' THEN 0 ELSE 1 END,
                   t.vote_score DESC,
                   t.created_at DESC,
                   t.id DESC
                LIMIT ?";

        $stmt = $this->pdo->prepare($sql);
        $idx = 1;
        foreach ($params as $val) {
            $stmt->bindValue($idx++, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue($idx++, $titleLike, PDO::PARAM_STR);
        $stmt->bindValue($idx, $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }
}
