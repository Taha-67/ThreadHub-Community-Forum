-- ThreadHub | Initial database schema (SRS v1.0, pages 10-11)
-- Target: MariaDB 10.11 / MySQL 8.0.16+ (InnoDB, enforced CHECK constraints).
-- Import once into the new, empty threadhub_db database.
-- No DROP, TRUNCATE, seed data, credentials or changes to forum_db.
-- Application contract:
-- * Always validate content, ownership, media and immutable reply parent/thread IDs in PHP.
-- * Soft-delete parent replies: clear content/media, set deleted_at, remove reply_votes
--   in one transaction. Only physically delete leaf replies or whole threads.
-- * Cascades below remove dependants on thread deletion; never hard-delete a live parent.
-- * Reject votes on deleted replies; validate media URLs/files and nonblank text in PHP.

USE `threadhub_db`;
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE `users` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(50) NOT NULL,
    `email` VARCHAR(254) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `avatar_path` VARCHAR(255) DEFAULT NULL,
    `bio` TEXT DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_username` (`username`),
    UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `categories` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(80) NOT NULL,
    `slug` VARCHAR(100) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_categories_name` (`name`),
    UNIQUE KEY `uq_categories_slug` (`slug`)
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
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_threads_category_date` (`category_id`, `created_at`, `id`),
    KEY `idx_threads_date` (`created_at`, `id`),
    KEY `idx_threads_author_date` (`user_id`, `created_at`),
    CONSTRAINT `fk_threads_author` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_threads_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_threads_media` CHECK ((`media_path` IS NULL AND `media_kind` IS NULL) OR (`media_path` IS NOT NULL AND CHAR_LENGTH(TRIM(`media_path`)) > 0 AND `media_kind` IS NOT NULL)),
    CONSTRAINT `chk_threads_title` CHECK (CHAR_LENGTH(TRIM(`title`)) > 0),
    CONSTRAINT `chk_threads_content` CHECK (CHAR_LENGTH(TRIM(`content`)) > 0),
    CONSTRAINT `chk_threads_solved` CHECK (`is_solved` IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `replies` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `thread_id` BIGINT UNSIGNED NOT NULL,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `parent_id` BIGINT UNSIGNED DEFAULT NULL,
    `content` TEXT DEFAULT NULL,
    `media_path` VARCHAR(2048) DEFAULT NULL,
    `media_kind` ENUM('image','gif_upload','gif_remote') DEFAULT NULL,
    `deleted_at` DATETIME DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_replies_thread_id` (`thread_id`, `id`),
    KEY `idx_replies_thread_parent_date` (`thread_id`, `parent_id`, `created_at`, `id`),
    KEY `idx_replies_author_date` (`user_id`, `created_at`),
    CONSTRAINT `fk_replies_thread` FOREIGN KEY (`thread_id`) REFERENCES `threads` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_replies_author` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_replies_parent` FOREIGN KEY (`thread_id`, `parent_id`) REFERENCES `replies` (`thread_id`, `id`) ON DELETE CASCADE,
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
    PRIMARY KEY (`user_id`, `thread_id`),
    KEY `idx_thread_votes_target` (`thread_id`),
    CONSTRAINT `fk_thread_votes_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_thread_votes_thread` FOREIGN KEY (`thread_id`) REFERENCES `threads` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_thread_votes_value` CHECK (`value` IN (-1,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reply_votes` (
    `user_id` BIGINT UNSIGNED NOT NULL,
    `reply_id` BIGINT UNSIGNED NOT NULL,
    `value` TINYINT NOT NULL,
    PRIMARY KEY (`user_id`, `reply_id`),
    KEY `idx_reply_votes_target` (`reply_id`),
    CONSTRAINT `fk_reply_votes_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_reply_votes_reply` FOREIGN KEY (`reply_id`) REFERENCES `replies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_reply_votes_value` CHECK (`value` IN (-1,1))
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
