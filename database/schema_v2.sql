-- ThreadHub Neon v2.0.0 | Database Schema
-- Target: MariaDB 10.11+ / MySQL 8.0.16+ (InnoDB, enforced CHECK constraints, utf8mb4).
-- Intended to be imported into a fresh, empty database selected by database/init.php.
-- No CREATE DATABASE, USE, DROP, TRUNCATE, or IF NOT EXISTS statements.

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
SET time_zone = '+00:00';

CREATE TABLE `schema_meta` (
    `meta_key` VARCHAR(64) NOT NULL,
    `meta_value` VARCHAR(255) NOT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`meta_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(50) NOT NULL,
    `display_name` VARCHAR(60) NOT NULL,
    `email` VARCHAR(254) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `avatar_path` VARCHAR(255) DEFAULT NULL,
    `bio` TEXT DEFAULT NULL,
    `username_color` VARCHAR(7) NOT NULL DEFAULT '#F3ECEE',
    `reputation_xp` INT UNSIGNED NOT NULL DEFAULT 0,
    `session_version` INT UNSIGNED NOT NULL DEFAULT 1,
    `username_changed_at` DATETIME DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_username` (`username`),
    UNIQUE KEY `uq_users_email` (`email`),
    KEY `idx_users_reputation` (`reputation_xp`, `id`),
    KEY `idx_users_display_name` (`display_name`),
    CONSTRAINT `chk_users_username` CHECK (CHAR_LENGTH(TRIM(`username`)) >= 3),
    CONSTRAINT `chk_users_display_name` CHECK (CHAR_LENGTH(TRIM(`display_name`)) >= 2),
    CONSTRAINT `chk_users_username_color` CHECK (`username_color` REGEXP '^#[0-9A-Fa-f]{6}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_preferences` (
    `user_id` BIGINT UNSIGNED NOT NULL,
    `left_sidebar_collapsed` BOOLEAN NOT NULL DEFAULT FALSE,
    `right_sidebar_collapsed` BOOLEAN NOT NULL DEFAULT FALSE,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`),
    CONSTRAINT `fk_user_preferences_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_user_prefs_left` CHECK (`left_sidebar_collapsed` IN (0, 1)),
    CONSTRAINT `chk_user_prefs_right` CHECK (`right_sidebar_collapsed` IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `categories` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(80) NOT NULL,
    `slug` VARCHAR(100) NOT NULL,
    `description` VARCHAR(255) NOT NULL,
    `icon_key` VARCHAR(50) NOT NULL,
    `accent_color` VARCHAR(7) NOT NULL,
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_categories_name` (`name`),
    UNIQUE KEY `uq_categories_slug` (`slug`),
    KEY `idx_categories_sort` (`sort_order`, `id`),
    CONSTRAINT `chk_categories_accent_color` CHECK (`accent_color` REGEXP '^#[0-9A-Fa-f]{6}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `threads` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `category_id` BIGINT UNSIGNED NOT NULL,
    `title` VARCHAR(200) NOT NULL,
    `content` TEXT NOT NULL,
    `media_path` VARCHAR(2048) DEFAULT NULL,
    `media_kind` ENUM('image','gif_upload','gif_remote') DEFAULT NULL,
    `views` INT UNSIGNED NOT NULL DEFAULT 0,
    `is_solved` BOOLEAN NOT NULL DEFAULT FALSE,
    `is_featured` BOOLEAN NOT NULL DEFAULT FALSE,
    `vote_score` INT NOT NULL DEFAULT 0,
    `reply_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_threads_category_date` (`category_id`, `created_at`, `id`),
    KEY `idx_threads_date` (`created_at`, `id`),
    KEY `idx_threads_author_date` (`user_id`, `created_at`),
    KEY `idx_threads_featured_date` (`is_featured`, `created_at`, `id`),
    KEY `idx_threads_solved_date` (`is_solved`, `created_at`, `id`),
    KEY `idx_threads_vote_score` (`vote_score`, `created_at`, `id`),
    KEY `idx_threads_reply_count` (`reply_count`, `created_at`, `id`),
    KEY `idx_threads_views` (`views`, `created_at`, `id`),
    FULLTEXT KEY `ft_threads_title_content` (`title`, `content`),
    CONSTRAINT `fk_threads_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_threads_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_threads_media` CHECK ((`media_path` IS NULL AND `media_kind` IS NULL) OR (`media_path` IS NOT NULL AND CHAR_LENGTH(TRIM(`media_path`)) > 0 AND `media_kind` IS NOT NULL)),
    CONSTRAINT `chk_threads_title` CHECK (CHAR_LENGTH(TRIM(`title`)) > 0),
    CONSTRAINT `chk_threads_content` CHECK (CHAR_LENGTH(TRIM(`content`)) > 0),
    CONSTRAINT `chk_threads_solved` CHECK (`is_solved` IN (0, 1)),
    CONSTRAINT `chk_threads_featured` CHECK (`is_featured` IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `replies` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `thread_id` BIGINT UNSIGNED NOT NULL,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `parent_id` BIGINT UNSIGNED DEFAULT NULL,
    `content` TEXT DEFAULT NULL,
    `media_path` VARCHAR(2048) DEFAULT NULL,
    `media_kind` ENUM('image','gif_upload','gif_remote') DEFAULT NULL,
    `vote_score` INT NOT NULL DEFAULT 0,
    `deleted_at` DATETIME DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_replies_thread_id` (`thread_id`, `id`),
    KEY `idx_replies_thread_parent_date` (`thread_id`, `parent_id`, `created_at`, `id`),
    KEY `idx_replies_parent` (`parent_id`),
    KEY `idx_replies_author_date` (`user_id`, `created_at`),
    FULLTEXT KEY `ft_replies_content` (`content`),
    CONSTRAINT `fk_replies_thread` FOREIGN KEY (`thread_id`) REFERENCES `threads` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_replies_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_replies_parent` FOREIGN KEY (`thread_id`, `parent_id`) REFERENCES `replies` (`thread_id`, `id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_replies_media` CHECK ((`media_path` IS NULL AND `media_kind` IS NULL) OR (`media_path` IS NOT NULL AND CHAR_LENGTH(TRIM(`media_path`)) > 0 AND `media_kind` IS NOT NULL)),
    CONSTRAINT `chk_replies_content` CHECK (
        (`deleted_at` IS NULL AND (COALESCE(CHAR_LENGTH(TRIM(`content`)), 0) > 0 OR `media_path` IS NOT NULL))
        OR (`deleted_at` IS NOT NULL AND `content` IS NULL AND `media_path` IS NULL AND `media_kind` IS NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `thread_votes` (
    `user_id` BIGINT UNSIGNED NOT NULL,
    `thread_id` BIGINT UNSIGNED NOT NULL,
    `value` TINYINT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`, `thread_id`),
    KEY `idx_thread_votes_target` (`thread_id`),
    CONSTRAINT `fk_thread_votes_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_thread_votes_thread` FOREIGN KEY (`thread_id`) REFERENCES `threads` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_thread_votes_value` CHECK (`value` IN (-1, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reply_votes` (
    `user_id` BIGINT UNSIGNED NOT NULL,
    `reply_id` BIGINT UNSIGNED NOT NULL,
    `value` TINYINT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`, `reply_id`),
    KEY `idx_reply_votes_target` (`reply_id`),
    CONSTRAINT `fk_reply_votes_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_reply_votes_reply` FOREIGN KEY (`reply_id`) REFERENCES `replies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_reply_votes_value` CHECK (`value` IN (-1, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `saved_posts` (
    `user_id` BIGINT UNSIGNED NOT NULL,
    `thread_id` BIGINT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`, `thread_id`),
    KEY `idx_saved_posts_target` (`thread_id`),
    KEY `idx_saved_posts_user_date` (`user_id`, `created_at`),
    CONSTRAINT `fk_saved_posts_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_saved_posts_thread` FOREIGN KEY (`thread_id`) REFERENCES `threads` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `password_reset_tokens` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `token_hash` CHAR(64) NOT NULL,
    `requested_ip` VARCHAR(45) DEFAULT NULL,
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_password_reset_token_hash` (`token_hash`),
    KEY `idx_password_reset_user_active` (`user_id`, `used_at`, `expires_at`),
    CONSTRAINT `fk_password_reset_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reputation_events` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `event_type` VARCHAR(40) NOT NULL,
    `source_type` ENUM('thread','reply','vote','system') NOT NULL,
    `source_id` BIGINT UNSIGNED NOT NULL,
    `context_thread_id` BIGINT UNSIGNED DEFAULT NULL,
    `delta_xp` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_rep_source_event` (`event_type`, `source_type`, `source_id`),
    KEY `idx_rep_user_context` (`user_id`, `event_type`, `context_thread_id`, `created_at`),
    KEY `idx_rep_context_event` (`context_thread_id`, `event_type`),
    CONSTRAINT `fk_reputation_events_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `badges` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `slug` VARCHAR(64) NOT NULL,
    `name` VARCHAR(80) NOT NULL,
    `description` VARCHAR(255) NOT NULL,
    `icon_key` VARCHAR(50) NOT NULL,
    `accent_color` VARCHAR(7) NOT NULL,
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_badges_slug` (`slug`),
    KEY `idx_badges_sort` (`sort_order`, `id`),
    CONSTRAINT `chk_badges_accent_color` CHECK (`accent_color` REGEXP '^#[0-9A-Fa-f]{6}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_badges` (
    `user_id` BIGINT UNSIGNED NOT NULL,
    `badge_id` BIGINT UNSIGNED NOT NULL,
    `awarded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`, `badge_id`),
    KEY `idx_user_badges_badge` (`badge_id`),
    KEY `idx_user_badges_user_awarded` (`user_id`, `awarded_at`),
    CONSTRAINT `fk_user_badges_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_user_badges_badge` FOREIGN KEY (`badge_id`) REFERENCES `badges` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `rate_limits` (
    `bucket_key` VARCHAR(191) NOT NULL,
    `action` VARCHAR(40) NOT NULL,
    `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
    `window_started_at` DATETIME NOT NULL,
    `locked_until` DATETIME DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`bucket_key`),
    KEY `idx_rate_limits_action_window` (`action`, `window_started_at`),
    KEY `idx_rate_limits_locked_until` (`locked_until`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

START TRANSACTION;

INSERT INTO `schema_meta` (`meta_key`, `meta_value`) VALUES
    ('schema_version', '2.0.0'),
    ('spec_name', 'ThreadHub Neon v2.0.0');

INSERT INTO `categories` (`id`, `name`, `slug`, `description`, `icon_key`, `accent_color`, `sort_order`) VALUES
    (1, 'General', 'general', 'Everyday stories, craft hobbies, rituals, reflections, and open questions.', 'message-square', '#EAE2E5', 1),
    (2, 'Gaming', 'gaming', 'PC & console hardware, RPG world design, frame telemetry, and mechanics.', 'gamepad-2', '#EE7D95', 2),
    (3, 'Anime', 'anime', 'Key animation, seasonal standouts, soundtrack motifs, and adaptation pacing.', 'clapperboard', '#C6A8F4', 3),
    (4, 'Web Novels', 'web-novels', 'Serialized fiction, progression fantasy, translation nuance, and reading setups.', 'book-open', '#E6C692', 4),
    (5, 'Fitness', 'fitness', 'Strength programming, Zone 2 endurance, garage setups, mobility, and recovery.', 'dumbbell', '#90D4B0', 5),
    (6, 'Comics', 'comics', 'India ink craft, lettering rhythms, graphic noir, manga, and tactile print editions.', 'book-marked', '#F48A8E', 6),
    (7, 'Tech & Setup', 'tech-setup', 'Workstations, mechanical keyboards, optics, SQL/storage systems, and UI typography.', 'cpu', '#93C6F6', 7);

INSERT INTO `badges` (`id`, `slug`, `name`, `description`, `icon_key`, `accent_color`, `sort_order`) VALUES
    (1, 'first-thread', 'First Thread', 'Started your first discussion thread.', 'sparkles', '#D88C9A', 1),
    (2, 'active-replier', 'Active Replier', 'Contributed 5 or more active replies to discussions.', 'messages-square', '#C96A7C', 2),
    (3, 'problem-solver', 'Problem Solver', 'Solved at least one discussion thread.', 'check-circle-2', '#7BD88F', 3),
    (4, 'rising-member', 'Rising Member', 'Reached 100 or more reputation XP.', 'trending-up', '#E5B567', 4),
    (5, 'veteran-member', 'Veteran Member', 'Reached 500 or more reputation XP.', 'award', '#F3ECEE', 5),
    (6, 'helpful-voice', 'Helpful Voice', 'Earned positive community votes on threads or replies.', 'heart-handshake', '#E07A8D', 6);

COMMIT;
