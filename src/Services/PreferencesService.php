<?php

declare(strict_types=1);

namespace ThreadHub\Services;

use PDO;
use ThreadHub\NotFoundException;
use ThreadHub\Security\Validator;
use ThreadHub\ValidationException;

final class PreferencesService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Retrieve sidebar/layout preferences for an authenticated user.
     *
     * @return array{
     *   user_id: int,
     *   left_sidebar_collapsed: bool,
     *   right_sidebar_collapsed: bool,
     *   updated_at: ?string
     * }
     */
    public function getForUser(int $userId): array
    {
        if ($userId <= 0) {
            throw new NotFoundException('Account not found.');
        }

        $stmt = $this->pdo->prepare(
            'SELECT u.id, p.left_sidebar_collapsed, p.right_sidebar_collapsed, p.updated_at, p.theme
             FROM users u
             LEFT JOIN user_preferences p ON p.user_id = u.id
             WHERE u.id = ?
             LIMIT 1'
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        if (!is_array($row)) {
            throw new NotFoundException('Account not found.');
        }

        return [
            'user_id' => $userId,
            'left_sidebar_collapsed' => (bool) ($row['left_sidebar_collapsed'] ?? false),
            'right_sidebar_collapsed' => (bool) ($row['right_sidebar_collapsed'] ?? false),
            'theme' => $row['theme'] ?? 'oled',
            'updated_at' => $row['updated_at'] !== null ? (string) $row['updated_at'] : null,
        ];
    }

    /**
     * Partially update only the supplied left_sidebar_collapsed / right_sidebar_collapsed flags.
     *
     * @param array<string, mixed> $input
     * @return array{
     *   user_id: int,
     *   left_sidebar_collapsed: bool,
     *   right_sidebar_collapsed: bool,
     *   updated_at: ?string
     * }
     */
    public function updatePartial(int $userId, array $input): array
    {
        $current = $this->getForUser($userId);

        $errors = [];
        $hasLeft = array_key_exists('left_sidebar_collapsed', $input);
        $hasRight = array_key_exists('right_sidebar_collapsed', $input);
        $hasTheme = array_key_exists('theme', $input);
        $theme = $hasTheme ? $input['theme'] : $current['theme'];
        if (!in_array($theme, ['oled', 'dark', 'light', 'system'], true)) {
            $errors['theme'] = 'Choose OLED, Dark, Light or System.';
        }

        $leftValue = $current['left_sidebar_collapsed'];
        $rightValue = $current['right_sidebar_collapsed'];

        if ($hasLeft) {
            $parsed = Validator::parseBool($input['left_sidebar_collapsed'], null);
            if ($parsed === null) {
                $errors['left_sidebar_collapsed'] = 'left_sidebar_collapsed must be a boolean.';
            } else {
                $leftValue = $parsed;
            }
        }

        if ($hasRight) {
            $parsed = Validator::parseBool($input['right_sidebar_collapsed'], null);
            if ($parsed === null) {
                $errors['right_sidebar_collapsed'] = 'right_sidebar_collapsed must be a boolean.';
            } else {
                $rightValue = $parsed;
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        if (!$hasLeft && !$hasRight && !$hasTheme) {
            return $current;
        }

        $updateClauses = [];
        if ($hasLeft) {
            $updateClauses[] = 'left_sidebar_collapsed = VALUES(left_sidebar_collapsed)';
        }
        if ($hasRight) {
            $updateClauses[] = 'right_sidebar_collapsed = VALUES(right_sidebar_collapsed)';
        }
        if ($hasTheme) {
            $updateClauses[] = 'theme = VALUES(theme)';
        }
        $updateSql = implode(', ', $updateClauses);

        $stmt = $this->pdo->prepare(
            "INSERT INTO user_preferences (user_id, left_sidebar_collapsed, right_sidebar_collapsed, theme)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE {$updateSql}"
        );
        $stmt->execute([
            $userId,
            $leftValue ? 1 : 0,
            $rightValue ? 1 : 0,
            $theme,
        ]);

        return $this->getForUser($userId);
    }
}
