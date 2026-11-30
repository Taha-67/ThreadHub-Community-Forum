<?php

declare(strict_types=1);

namespace ThreadHub\Services;

use PDO;
use ThreadHub\Config;
use ThreadHub\NotFoundException;
use ThreadHub\Security\Validator;
use ThreadHub\ValidationException;

final class ProfileService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly Config $config,
        private readonly MediaService $media,
        private readonly ?ThreadService $threads = null
    ) {
    }

    /**
     * Retrieve a member's public profile and derived activity statistics (FR-16).
     * Never exposes email or password_hash.
     *
     * @return array<string, mixed>
     */
    public function getProfileByUsername(string $username, ?int $viewerUserId = null): array
    {
        $clean = trim($username);
        if ($clean === '') {
            throw new NotFoundException('User profile not found.');
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, username, avatar_path, bio, created_at FROM users WHERE username = :username LIMIT 1'
        );
        $stmt->execute([':username' => $clean]);
        $user = $stmt->fetch();

        if (!is_array($user)) {
            throw new NotFoundException('User profile not found.');
        }

        return $this->buildProfilePayload($user, $viewerUserId);
    }

    /**
     * @return array<string, mixed>
     */
    public function getProfileById(int $userId, ?int $viewerUserId = null): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, username, avatar_path, bio, created_at FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch();

        if (!is_array($user)) {
            throw new NotFoundException('User profile not found.');
        }

        return $this->buildProfilePayload($user, $viewerUserId);
    }

    /**
     * Paginated list of threads created by a user (FR-16, FR-17).
     *
     * @return array{items: list<array<string, mixed>>, pagination: array<string, int|bool>}
     */
    public function getUserThreads(int $profileUserId, ?int $viewerUserId = null, int $page = 1, int $perPage = 20): array
    {
        $threadService = $this->threads ?? new ThreadService(
            $this->pdo,
            $this->config,
            new CategoryService($this->pdo),
            $this->media
        );

        return $threadService->getThreadsByAuthor($profileUserId, $viewerUserId, $page, $perPage);
    }

    /**
     * Paginated list of active (non-deleted) replies authored by a user (FR-16, FR-17).
     *
     * @return array{items: list<array<string, mixed>>, pagination: array<string, int|bool>}
     */
    public function getUserReplies(int $profileUserId, ?int $viewerUserId = null, int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(50, $perPage));

        $countStmt = $this->pdo->prepare('SELECT COUNT(*) FROM replies WHERE user_id = :uid AND deleted_at IS NULL');
        $countStmt->execute([':uid' => $profileUserId]);
        $totalItems = (int) $countStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($totalItems / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $sql = 'SELECT
                    r.id, r.thread_id, r.user_id, r.parent_id, r.content, r.media_path, r.media_kind,
                    r.created_at, r.updated_at,
                    t.title AS thread_title,
                    c.name AS category_name, c.slug AS category_slug,
                    COALESCE((SELECT SUM(rv.value) FROM reply_votes rv WHERE rv.reply_id = r.id), 0) AS score
                FROM replies r
                INNER JOIN threads t ON t.id = r.thread_id
                INNER JOIN categories c ON c.id = t.category_id
                WHERE r.user_id = :uid AND r.deleted_at IS NULL
                ORDER BY r.created_at DESC, r.id DESC
                LIMIT :limit OFFSET :offset';

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':uid', $profileUserId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();

        $items = [];
        foreach ($rows as $row) {
            $mediaPath = $row['media_path'] !== null ? (string) $row['media_path'] : null;
            $mediaKind = $row['media_kind'] !== null ? (string) $row['media_kind'] : null;

            $items[] = [
                'id' => (int) $row['id'],
                'thread_id' => (int) $row['thread_id'],
                'thread_title' => (string) $row['thread_title'],
                'parent_id' => $row['parent_id'] !== null ? (int) $row['parent_id'] : null,
                'content' => $row['content'] !== null ? (string) $row['content'] : null,
                'media_path' => $mediaPath,
                'media_kind' => $mediaKind,
                'media_url' => MediaService::publicUrl($this->config, $mediaPath, $mediaKind),
                'score' => (int) $row['score'],
                'created_at' => (string) $row['created_at'],
                'updated_at' => $row['updated_at'] !== null ? (string) $row['updated_at'] : null,
                'is_edited' => $row['updated_at'] !== null,
                'is_owner' => $viewerUserId !== null && (int) $row['user_id'] === $viewerUserId,
                'category' => [
                    'name' => (string) $row['category_name'],
                    'slug' => (string) $row['category_slug'],
                ],
                'permalink_fragment' => 'reply-' . (int) $row['id'],
            ];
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
     * Edit authenticated owner's biography and avatar (FR-16, FR-18).
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $avatarFile
     * @return array<string, mixed>
     */
    public function updateOwnProfile(int $userId, array $input, ?array $avatarFile = null): array
    {
        $stmt = $this->pdo->prepare('SELECT id, avatar_path FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $current = $stmt->fetch();
        if (!is_array($current)) {
            throw new NotFoundException('Account not found.');
        }

        $bio = Validator::cleanText($input['bio'] ?? '');
        $maxBio = (int) $this->config->get('forum.bio_max_length', 1000);
        if (Validator::length($bio) > $maxBio) {
            throw new ValidationException(['bio' => "Biography cannot exceed {$maxBio} characters."]);
        }

        $removeAvatar = Validator::parseBool($input['remove_avatar'] ?? false, false) ?? false;
        $oldAvatarPath = $current['avatar_path'] !== null ? (string) $current['avatar_path'] : null;
        $newAvatarPath = $oldAvatarPath;
        $uploadedPathToCleanupOnFail = null;
        $oldPathToCleanupOnSuccess = null;

        $hasUpload = $avatarFile !== null && ((int) ($avatarFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE);
        if ($hasUpload) {
            $stored = $this->media->storeUpload($avatarFile, 'avatars', 'avatar');
            $newAvatarPath = $stored['path'];
            $uploadedPathToCleanupOnFail = $newAvatarPath;
            if ($oldAvatarPath !== null && $oldAvatarPath !== $newAvatarPath) {
                $oldPathToCleanupOnSuccess = $oldAvatarPath;
            }
        } elseif ($removeAvatar) {
            $newAvatarPath = null;
            if ($oldAvatarPath !== null) {
                $oldPathToCleanupOnSuccess = $oldAvatarPath;
            }
        }

        try {
            $update = $this->pdo->prepare(
                'UPDATE users SET bio = :bio, avatar_path = :avatar_path WHERE id = :id'
            );
            $update->execute([
                ':bio' => $bio !== '' ? $bio : null,
                ':avatar_path' => $newAvatarPath,
                ':id' => $userId,
            ]);
        } catch (\Throwable $e) {
            if ($uploadedPathToCleanupOnFail !== null) {
                $this->media->deleteLocalFile($uploadedPathToCleanupOnFail);
            }
            throw $e;
        }

        if ($oldPathToCleanupOnSuccess !== null) {
            $this->media->deleteLocalFile($oldPathToCleanupOnSuccess);
        }

        return $this->getProfileById($userId, $userId);
    }

    /**
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    private function buildProfilePayload(array $user, ?int $viewerUserId): array
    {
        $uid = (int) $user['id'];
        $avatarPath = $user['avatar_path'] !== null ? (string) $user['avatar_path'] : null;

        $statsStmt = $this->pdo->prepare(
            'SELECT
                (SELECT COUNT(*) FROM threads WHERE user_id = :u1) AS thread_count,
                (SELECT COUNT(*) FROM threads WHERE user_id = :u2 AND is_solved = 1) AS solved_thread_count,
                (SELECT COUNT(*) FROM replies WHERE user_id = :u3 AND deleted_at IS NULL) AS reply_count,
                (SELECT COALESCE(SUM(tv.value), 0) FROM thread_votes tv INNER JOIN threads t ON t.id = tv.thread_id WHERE t.user_id = :u4) AS thread_score,
                (SELECT COALESCE(SUM(rv.value), 0) FROM reply_votes rv INNER JOIN replies r ON r.id = rv.reply_id WHERE r.user_id = :u5 AND r.deleted_at IS NULL) AS reply_score'
        );
        $statsStmt->execute([
            ':u1' => $uid,
            ':u2' => $uid,
            ':u3' => $uid,
            ':u4' => $uid,
            ':u5' => $uid,
        ]);
        $stats = $statsStmt->fetch() ?: [];

        $threadScore = (int) ($stats['thread_score'] ?? 0);
        $replyScore = (int) ($stats['reply_score'] ?? 0);

        return [
            'id' => $uid,
            'username' => (string) $user['username'],
            'avatar_path' => $avatarPath,
            'avatar_url' => MediaService::publicUrl($this->config, $avatarPath, 'image'),
            'bio' => $user['bio'] !== null ? (string) $user['bio'] : null,
            'created_at' => (string) $user['created_at'],
            'is_own_profile' => $viewerUserId !== null && $viewerUserId === $uid,
            'stats' => [
                'thread_count' => (int) ($stats['thread_count'] ?? 0),
                'solved_thread_count' => (int) ($stats['solved_thread_count'] ?? 0),
                'reply_count' => (int) ($stats['reply_count'] ?? 0),
                'thread_score' => $threadScore,
                'reply_score' => $replyScore,
                'total_score' => $threadScore + $replyScore,
            ],
        ];
    }
}
