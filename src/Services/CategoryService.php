<?php

declare(strict_types=1);

namespace ThreadHub\Services;

use PDO;
use ThreadHub\Security\Validator;
use ThreadHub\ValidationException;

final class CategoryService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Return all 7 categories ordered by sort_order ASC, id ASC with thread counts.
     *
     * @return list<array{
     *   id: int,
     *   name: string,
     *   slug: string,
     *   description: string,
     *   icon_key: string,
     *   accent_color: string,
     *   sort_order: int,
     *   thread_count: int
     * }>
     */
    public function getAll(): array
    {
        $sql = 'SELECT
                    c.id, c.name, c.slug, c.description, c.icon_key, c.accent_color, c.sort_order,
                    COUNT(t.id) AS thread_count
                FROM categories c
                LEFT JOIN threads t ON t.category_id = c.id
                GROUP BY c.id, c.name, c.slug, c.description, c.icon_key, c.accent_color, c.sort_order
                ORDER BY c.sort_order ASC, c.id ASC';
        $rows = $this->pdo->query($sql)->fetchAll();

        $categories = [];
        foreach ($rows as $row) {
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
     * @return array{
     *   id: int,
     *   name: string,
     *   slug: string,
     *   description: string,
     *   icon_key: string,
     *   accent_color: string,
     *   sort_order: int
     * }|null
     */
    public function findByIdOrSlug(int|string|null $identifier): ?array
    {
        if ($identifier === null || $identifier === '') {
            return null;
        }

        $id = Validator::positiveInt($identifier);
        if ($id !== null) {
            $stmt = $this->pdo->prepare(
                'SELECT id, name, slug, description, icon_key, accent_color, sort_order
                 FROM categories WHERE id = :id LIMIT 1'
            );
            $stmt->execute([':id' => $id]);
        } else {
            $slug = strtolower(trim((string) $identifier));
            $stmt = $this->pdo->prepare(
                'SELECT id, name, slug, description, icon_key, accent_color, sort_order
                 FROM categories WHERE slug = :slug LIMIT 1'
            );
            $stmt->execute([':slug' => $slug]);
        }

        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'slug' => (string) $row['slug'],
            'description' => (string) $row['description'],
            'icon_key' => (string) $row['icon_key'],
            'accent_color' => (string) $row['accent_color'],
            'sort_order' => (int) $row['sort_order'],
        ];
    }

    public function requireValidCategoryId(mixed $rawCategoryId): int
    {
        $id = Validator::positiveInt($rawCategoryId);
        if ($id === null) {
            throw new ValidationException(['category_id' => 'Please choose a valid category.']);
        }

        $stmt = $this->pdo->prepare('SELECT id FROM categories WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        if ($stmt->fetch() === false) {
            throw new ValidationException(['category_id' => 'Selected category does not exist.']);
        }

        return $id;
    }
}
