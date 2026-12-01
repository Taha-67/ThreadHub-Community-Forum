-- Apply to schema 2.0.0 with the database maintenance account.
-- Check each column so the migration can be reapplied in MySQL and MariaDB.
SET @threadhub_forum_ddl = IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role'),
    'SET @threadhub_forum_noop = 0',
    'ALTER TABLE users ADD COLUMN role ENUM(''member'', ''admin'') NOT NULL DEFAULT ''member'''
);
PREPARE threadhub_forum_statement FROM @threadhub_forum_ddl;
EXECUTE threadhub_forum_statement;
DEALLOCATE PREPARE threadhub_forum_statement;

SET @threadhub_forum_ddl = IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_preferences' AND COLUMN_NAME = 'theme'),
    'SET @threadhub_forum_noop = 0',
    'ALTER TABLE user_preferences ADD COLUMN theme ENUM(''oled'', ''dark'', ''light'', ''system'') NOT NULL DEFAULT ''oled'''
);
PREPARE threadhub_forum_statement FROM @threadhub_forum_ddl;
EXECUTE threadhub_forum_statement;
DEALLOCATE PREPARE threadhub_forum_statement;

SET @threadhub_forum_ddl = IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'threads' AND COLUMN_NAME = 'tags'),
    'SET @threadhub_forum_noop = 0',
    'ALTER TABLE threads ADD COLUMN tags JSON DEFAULT NULL'
);
PREPARE threadhub_forum_statement FROM @threadhub_forum_ddl;
EXECUTE threadhub_forum_statement;
DEALLOCATE PREPARE threadhub_forum_statement;

CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    actor_id BIGINT UNSIGNED DEFAULT NULL,
    thread_id BIGINT UNSIGNED DEFAULT NULL,
    reply_id BIGINT UNSIGNED DEFAULT NULL,
    type ENUM('reply','mention','upvote','badge') NOT NULL,
    event_key VARCHAR(95) CHARACTER SET ascii NOT NULL,
    badge_id BIGINT UNSIGNED DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_notification_event (user_id, event_key),
    KEY ix_notification_inbox (user_id, read_at, id),
    CONSTRAINT fk_notification_thread FOREIGN KEY (thread_id) REFERENCES threads (id) ON DELETE CASCADE,
    CONSTRAINT fk_notification_reply FOREIGN KEY (reply_id) REFERENCES replies (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS community_imports (
    source_hash CHAR(64) CHARACTER SET ascii NOT NULL PRIMARY KEY,
    imported_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
