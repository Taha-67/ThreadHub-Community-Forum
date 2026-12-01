<?php

declare(strict_types=1);

namespace ThreadHub\Services;

use PDO;
use PDOException;
use ThreadHub\Config;
use ThreadHub\NotFoundException;
use ThreadHub\Security\PasswordHasher;
use ThreadHub\Security\Session;
use ThreadHub\Security\Validator;
use ThreadHub\ValidationException;

final class ProfileService
{
    private BadgeService $badgeService;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Config $config,
        private readonly MediaService $media,
        private readonly ?ThreadService $threads = null,
        ?BadgeService $badges = null
    ) {
        $this->badgeService = $badges ?? new BadgeService($this->pdo);
    }

    /**
     * Retrieve a member's public profile, earned badges, and derived activity statistics (FR-16).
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
            'SELECT id, username, display_name, username_color, avatar_path, bio, reputation_xp, username_changed_at, created_at
             FROM users WHERE username = :username LIMIT 1'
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
            'SELECT id, username, display_name, username_color, avatar_path, bio, reputation_xp, username_changed_at, created_at
             FROM users WHERE id = :id LIMIT 1'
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
                    r.vote_score, r.created_at, r.updated_at,
                    t.title AS thread_title,
                    c.name AS category_name, c.slug AS category_slug,
                    c.icon_key AS category_icon_key, c.accent_color AS category_accent_color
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
            $score = (int) $row['vote_score'];

            $items[] = [
                'id' => (int) $row['id'],
                'thread_id' => (int) $row['thread_id'],
                'thread_title' => (string) $row['thread_title'],
                'parent_id' => $row['parent_id'] !== null ? (int) $row['parent_id'] : null,
                'content' => $row['content'] !== null ? (string) $row['content'] : null,
                'media_path' => $mediaPath,
                'media_kind' => $mediaKind,
                'media_url' => MediaService::publicUrl($this->config, $mediaPath, $mediaKind),
                'score' => $score,
                'vote_score' => $score,
                'created_at' => (string) $row['created_at'],
                'updated_at' => $row['updated_at'] !== null ? (string) $row['updated_at'] : null,
                'is_edited' => $row['updated_at'] !== null,
                'is_owner' => $viewerUserId !== null && (int) $row['user_id'] === $viewerUserId,
                'category' => [
                    'name' => (string) $row['category_name'],
                    'slug' => (string) $row['category_slug'],
                    'icon_key' => (string) ($row['category_icon_key'] ?? 'message-square'),
                    'accent_color' => (string) ($row['category_accent_color'] ?? '#D88C9A'),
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
     * Edit authenticated owner's display_name, biography, allowlisted username_color, and avatar (FR-16, FR-18).
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $avatarFile
     * @return array<string, mixed>
     */
    public function updateOwnProfile(int $userId, array $input, ?array $avatarFile = null): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, display_name, username_color, avatar_path, bio FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $current = $stmt->fetch();
        if (!is_array($current)) {
            throw new NotFoundException('Account not found.');
        }

        $errors = [];

        $nextDisplayName = (string) $current['display_name'];
        if (array_key_exists('display_name', $input)) {
            $minDisplay = (int) $this->config->get('forum.display_name_min_length', 2);
            $maxDisplay = (int) $this->config->get('forum.display_name_max_length', 60);
            [$validDisplay, $displayErr] = Validator::validateDisplayName($input['display_name'], $minDisplay, $maxDisplay);
            if ($displayErr !== null) {
                $errors['display_name'] = $displayErr;
            } else {
                $nextDisplayName = (string) $validDisplay;
            }
        }

        $nextBio = $current['bio'] !== null ? (string) $current['bio'] : null;
        if (array_key_exists('bio', $input)) {
            $bio = Validator::cleanText($input['bio'] ?? '');
            $maxBio = (int) $this->config->get('forum.bio_max_length', 1000);
            if (Validator::length($bio) > $maxBio) {
                $errors['bio'] = "Biography cannot exceed {$maxBio} characters.";
            } else {
                $nextBio = $bio !== '' ? $bio : null;
            }
        }

        $nextColor = (string) $current['username_color'];
        if (array_key_exists('username_color', $input) && is_string($input['username_color']) && trim($input['username_color']) !== '') {
            [$validColor, $colorErr] = Validator::validateUsernameColor($input['username_color']);
            if ($colorErr !== null) {
                $errors['username_color'] = $colorErr;
            } else {
                $nextColor = (string) $validColor;
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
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
                'UPDATE users
                 SET display_name = :display_name,
                     bio = :bio,
                     username_color = :username_color,
                     avatar_path = :avatar_path,
                     updated_at = NOW()
                 WHERE id = :id'
            );
            $update->execute([
                ':display_name' => $nextDisplayName,
                ':bio' => $nextBio,
                ':username_color' => $nextColor,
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
     * Change authenticated member's username handle with password verification,
     * 14-day cooldown enforcement, unique constraint handling, and session sync.
     *
     * @return array<string, mixed>
     */
    public function changeUsername(int $userId, string $newUsername, string $currentPassword): array
    {
        [$validUsername, $usernameErr] = Validator::validateEditableUsername($newUsername);
        if ($usernameErr !== null) {
            throw new ValidationException(['username' => $usernameErr]);
        }
        $validUsername = (string) $validUsername;

        if ($currentPassword === '') {
            throw new ValidationException(['current_password' => 'Current password is required to change your username.']);
        }

        $cooldownDays = max(1, (int) $this->config->get('security.username_change_cooldown_days', 14));
        $cooldownSeconds = $cooldownDays * 86400;

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT id, username, password_hash, username_changed_at,
                        TIMESTAMPDIFF(SECOND, username_changed_at, NOW()) AS elapsed_seconds
                 FROM users
                 WHERE id = :id
                 FOR UPDATE'
            );
            $stmt->execute([':id' => $userId]);
            $user = $stmt->fetch();

            if (!is_array($user)) {
                throw new NotFoundException('Account not found.');
            }

            if (!PasswordHasher::verify($currentPassword, (string) $user['password_hash'])) {
                throw new ValidationException(['current_password' => 'Current password is incorrect.']);
            }

            if (strcasecmp((string) $user['username'], $validUsername) === 0 && (string) $user['username'] === $validUsername) {
                throw new ValidationException(['username' => 'New username must be different from your current username.']);
            }

            if ($user['username_changed_at'] !== null) {
                $elapsed = (int) ($user['elapsed_seconds'] ?? 0);
                if ($elapsed < $cooldownSeconds) {
                    $remainingDays = max(1, (int) ceil(($cooldownSeconds - $elapsed) / 86400));
                    throw new ValidationException([
                        'username' => "You can change your username again in {$remainingDays} day(s) ({$cooldownDays}-day cooldown).",
                    ]);
                }
            }

            $dupStmt = $this->pdo->prepare('SELECT id FROM users WHERE username = :username AND id <> :id LIMIT 1');
            $dupStmt->execute([':username' => $validUsername, ':id' => $userId]);
            if ($dupStmt->fetch() !== false) {
                throw new ValidationException(['username' => 'That username is already taken.']);
            }

            $upd = $this->pdo->prepare(
                'UPDATE users
                 SET username = :username,
                     username_changed_at = NOW(),
                     updated_at = NOW()
                 WHERE id = :id'
            );
            $upd->execute([
                ':username' => $validUsername,
                ':id' => $userId,
            ]);

            $this->pdo->commit();
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ((string) $e->getCode() === '23000') {
                throw new ValidationException(['username' => 'That username is already taken.']);
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        Session::setUsername($validUsername);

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
                (SELECT COALESCE(SUM(vote_score), 0) FROM threads WHERE user_id = :u4) AS thread_score,
                (SELECT COALESCE(SUM(vote_score), 0) FROM replies WHERE user_id = :u5 AND deleted_at IS NULL) AS reply_score,
                (SELECT COUNT(*) FROM (
                    SELECT category_id FROM threads WHERE user_id = :u6
                    UNION
                    SELECT t.category_id FROM replies r JOIN threads t ON t.id = r.thread_id
                    WHERE r.user_id = :u7 AND r.deleted_at IS NULL
                ) categories_used) AS category_count'
        );
        $statsStmt->execute([
            ':u1' => $uid,
            ':u2' => $uid,
            ':u3' => $uid,
            ':u4' => $uid,
            ':u5' => $uid,
            ':u6' => $uid,
            ':u7' => $uid,
        ]);
        $stats = $statsStmt->fetch() ?: [];

        $threadScore = (int) ($stats['thread_score'] ?? 0);
        $replyScore = (int) ($stats['reply_score'] ?? 0);

        return [
            'id' => $uid,
            'username' => (string) $user['username'],
            'display_name' => (string) ($user['display_name'] ?? $user['username']),
            'username_color' => (string) ($user['username_color'] ?? '#F3ECEE'),
            'avatar_path' => $avatarPath,
            'avatar_url' => MediaService::publicUrl($this->config, $avatarPath, 'image'),
            'bio' => $user['bio'] !== null ? (string) $user['bio'] : null,
            'reputation_xp' => (int) ($user['reputation_xp'] ?? 0),
            'badges' => $this->badgeService->getUserBadges($uid),
            'username_changed_at' => isset($user['username_changed_at']) && $user['username_changed_at'] !== null
                ? (string) $user['username_changed_at']
                : null,
            'created_at' => (string) $user['created_at'],
            'is_own_profile' => $viewerUserId !== null && $viewerUserId === $uid,
            'stats' => [
                'thread_count' => (int) ($stats['thread_count'] ?? 0),
                'solved_thread_count' => (int) ($stats['solved_thread_count'] ?? 0),
                'reply_count' => (int) ($stats['reply_count'] ?? 0),
                'thread_score' => $threadScore,
                'reply_score' => $replyScore,
                'total_score' => $threadScore + $replyScore,
                'category_count' => (int) ($stats['category_count'] ?? 0),
            ],
        ];
    }
}
