# ThreadHub backend

ThreadHub requires PHP 8.2 or later (verified on PHP 8.3), PDO, and MariaDB 10.11+ or MySQL 8.0.16+ (with Composer 2.x for dependency autoloading). This guide documents the backend for database schema v2.0.0, including accounts, posts, search, reputation, badges, and preferences. The [academic SRS](../SRS/SRS_ThreadHub_v1.docx) defines the assignment requirements.

---

## 1. Runtime Environment & Configuration Precedence

- **PHP:** 8.3+ (`strict_types=1`), PDO MySQL driver (`PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`, `PDO::ATTR_EMULATE_PREPARES => false`, `PDO::ATTR_STRINGIFY_FETCHES => false`).
- **Database:** MariaDB 10.11+ / MySQL 8.0.16+ using `InnoDB`, `utf8mb4`, and `utf8mb4_unicode_ci`.
- **Configuration Load Order (lowest to highest priority):**
  1. `config/app.php` (committed defaults)
  2. `.env` (optional gitignored key-value environment file; see `.env.example`)
  3. `config/local.php` (optional gitignored PHP overrides, see [the example](../config/local.example.php))
  4. Recognized environment variables from the PHP process
  5. Constructor `$overrides` passed to `Config` and `App::boot()` (used by test harnesses)
- **Least-Privilege Database User:**
  - Runtime connections and `.env.example` MUST use the dedicated `threadhub_app` account (`SELECT, INSERT, UPDATE, DELETE` only on `threadhub_v2.*` and `threadhub_v2_test.*`), **never** `root`.
  - Administrative DDL (`CREATE DATABASE`, `CREATE TABLE`, `GRANT`) is restricted to local provisioning / `database/init.php`.
  - The initializer and seeder protect the legacy databases `threadhub_db`, `threadhub_test`, and `forum_db`.

---

## 2. Explicit UTC Timezone Enforcement

All persisted timestamps and time-window comparisons MUST operate in UTC:

1. **PHP:** `date_default_timezone_set('UTC')` (with `app.timezone = 'UTC'` default).
2. **Every PDO Connection:** Both the main singleton `Database::pdo()` and the isolated `Database::rateLimitPdo()` connection MUST execute on connect:
   ```sql
   SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
   SET time_zone = '+00:00';
   SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';
   ```
3. All `DATETIME` columns (`created_at`, `updated_at`, `deleted_at`, `expires_at`, `used_at`, `window_started_at`, `locked_until`, `username_changed_at`, `awarded_at`) store UTC timestamps and are compared against MySQL/MariaDB UTC `NOW()`.

---

## 3. Schema Versioning & Compatibility Guard

- `schema_meta` stores `(meta_key, meta_value, updated_at)` with:
  - `('schema_version', '2.0.0')`
  - `('spec_name', 'ThreadHub v2.0.0')` is the descriptive name for fresh schemas. Compatibility checks use `schema_version`.
- `Database::assertCompatibleSchema(string $expected = '2.0.0')` verifies `schema_meta.meta_key = 'schema_version'` equals `'2.0.0'`, throwing `IncompatibleSchemaException` if missing or mismatched.
- Legacy databases without `schema_meta` (such as `threadhub_db`) are rejected cleanly with a non-zero exit code by `database/init.php` and `database/seed.php` without modifying any table or row.

---

## 4. Database Schema (`database/schema_v2.sql` — 14 Tables)

`database/schema_v2.sql` targets a fresh, empty database selected by `database/init.php` (no `CREATE DATABASE`, `USE`, or `IF NOT EXISTS`).

| # | Table | Purpose & Key Constraints |
| --- | --- | --- |
| 1 | `schema_meta` | `meta_key` (PK), `meta_value`, `updated_at`. Seeded with `schema_version = '2.0.0'`. |
| 2 | `users` | `id`, `username` (UNIQUE), `display_name`, `email` (UNIQUE), `password_hash`, `avatar_path`, `bio`, `username_color` (default `'#F3ECEE'`, hex `CHECK`), `reputation_xp` (`INT UNSIGNED`), `session_version` (`INT UNSIGNED` default `1`), `username_changed_at`, `created_at`, `updated_at`. Non-blank checks on `username` (>= 3) and `display_name` (>= 2). |
| 3 | `user_preferences` | `user_id` (PK, FK `users.id` `ON DELETE CASCADE`), `left_sidebar_collapsed`, `right_sidebar_collapsed`, `updated_at`. |
| 4 | `categories` | `id`, `name` (UNIQUE), `slug` (UNIQUE), `description`, `icon_key`, `accent_color` (hex `CHECK`), `sort_order`. Statically seeded with 7 Obsidian Bordeaux categories (`general`, `gaming`, `anime`, `web-novels`, `fitness`, `comics`, `tech-setup`). |
| 5 | `threads` | `id`, `user_id` (FK `fk_threads_user` **`ON DELETE RESTRICT`**), `category_id` (FK `ON DELETE RESTRICT`), `title`, `content`, `media_path`, `media_kind`, `views`, `is_solved`, `is_featured`, `vote_score` (`INT`), `reply_count` (`INT UNSIGNED`), `created_at`, `updated_at`. Preserves `chk_threads_title` (`CHAR_LENGTH(TRIM(title)) > 0`), `chk_threads_content` (`CHAR_LENGTH(TRIM(content)) > 0`), and `chk_threads_media` (`CHAR_LENGTH(TRIM(media_path)) > 0`). Includes `FULLTEXT KEY ft_threads_title_content (title, content)`. |
| 6 | `replies` | `id`, `thread_id` (FK `fk_replies_thread` `ON DELETE CASCADE`), `user_id` (FK `fk_replies_user` **`ON DELETE RESTRICT`**), `parent_id` (composite FK `fk_replies_parent` `(thread_id, parent_id)` -> `replies(thread_id, id)` **`ON DELETE RESTRICT`**), `content`, `media_path`, `media_kind`, `vote_score` (`INT`), `deleted_at`, `created_at`, `updated_at`. Preserves `chk_replies_media` and `chk_replies_content` (live reply requires non-blank `content` OR `media_path`; deleted reply requires `content IS NULL`, `media_path IS NULL`, `media_kind IS NULL`). Includes `FULLTEXT KEY ft_replies_content (content)`. |
| 7 | `thread_votes` | `(user_id, thread_id)` PK, `value` (`CHECK value IN (-1, 1)`), `created_at`. |
| 8 | `reply_votes` | `(user_id, reply_id)` PK, `value` (`CHECK value IN (-1, 1)`), `created_at`. |
| 9 | `saved_posts` | `(user_id, thread_id)` PK, `created_at`. |
| 10 | `password_reset_tokens` | `id`, `user_id` (FK `ON DELETE CASCADE`), `token_hash` (UNIQUE `CHAR(64)` SHA-256), `requested_ip`, `expires_at`, `used_at`, `created_at`. |
| 11 | `reputation_events` | `id`, `user_id` (FK `ON DELETE RESTRICT`), `event_type`, `source_type` (`thread\|reply\|vote\|system`), `source_id`, `context_thread_id` (nullable, indexed, no FK so clawback audit history survives thread deletion), `delta_xp`, `created_at`. `UNIQUE KEY uq_rep_source_event (event_type, source_type, source_id)`, `KEY idx_rep_user_context (user_id, event_type, context_thread_id, created_at)`, `KEY idx_rep_context_event (context_thread_id, event_type)`. |
| 12 | `badges` | `id`, `slug` (UNIQUE), `name`, `description`, `icon_key`, `accent_color`, `sort_order`. Statically seeded with 6 badges (`first-thread`, `active-replier`, `problem-solver`, `rising-member`, `veteran-member`, `helpful-voice`). |
| 13 | `user_badges` | `(user_id, badge_id)` PK, `awarded_at`. |
| 14 | `rate_limits` | `bucket_key` (PK `VARCHAR(191)`), `action`, `attempts`, `window_started_at`, `locked_until`, `updated_at`. |

### Foreign Key Integrity Rationale

`fk_threads_user` and `fk_replies_user` MUST remain **`ON DELETE RESTRICT`** (matching the SRS exclusion of direct user deletion). Keeping user FKs as `RESTRICT` guarantees `fk_replies_parent ON DELETE RESTRICT` never conflicts with cascaded user deletions, and guarantees soft-deleted parent placeholders cannot be accidentally orphaned or cascaded mid-tree.

---

## 5. Global Transaction Lock Order (Deadlock Prevention)

To prevent AB-BA deadlocks across concurrent requests (`createReply`, `deleteReply`, `deleteThread`, `voteThread`, `voteReply`, and `ReputationService`), **every multi-table transaction MUST acquire row locks in strict global order**:

1. **`threads`** (`SELECT ... FROM threads WHERE id = ? FOR UPDATE` or `LOCK IN SHARE MODE`)
2. **`replies`** (`SELECT ... FROM replies ... FOR UPDATE`)
3. **`users`** (`SELECT id FROM users WHERE id IN (...) ORDER BY id ASC FOR UPDATE`)

Rules:
- Never lock `users` before locking `threads` when a transaction also touches `threads` or `replies`.
- When locking multiple user rows (e.g. `ReputationService::clawbackForThreadDeletion`), always lock distinct `user_id` values in ascending `ORDER BY id ASC` order.
- `RateLimiter` MUST run on its own separate PDO connection (`Database::rateLimitPdo()`) using `INSERT IGNORE` + `SELECT ... FOR UPDATE` + `UPDATE` inside an isolated transaction so attempt counters commit independently of outer service rollbacks and never contend with main transaction locks.

---

## 6. Reply Soft-Delete, Leaf Pruning & `reply_count` Invariant

`threads.reply_count` tracks **active** (`deleted_at IS NULL`) replies on the thread:

1. **Create (`createReply`):** Lock `threads` first (`FOR UPDATE`), verify parent (if any) belongs to the same thread and has `deleted_at IS NULL`, insert reply, increment `threads.reply_count = reply_count + 1`, then run `ReputationService::awardForReply` and `BadgeService::evaluateForUser`.
2. **Delete a reply with children:**
   - Lock `threads` (`FOR UPDATE`), lock target reply (`FOR UPDATE`), verify ownership and `deleted_at IS NULL`.
   - Soft-delete in place (`content = NULL, media_path = NULL, media_kind = NULL, deleted_at = NOW()`).
   - Delete rows in `reply_votes` for that reply and reset `vote_score = 0`.
   - Decrement `threads.reply_count` **once**: `UPDATE threads SET reply_count = GREATEST(0, reply_count - 1) WHERE id = ?`.
   - Run `ReputationService::clawbackForReplyDeletion`.
3. **Delete a leaf reply (no children):**
   - Lock `threads` (`FOR UPDATE`), lock target reply (`FOR UPDATE`), verify ownership and `deleted_at IS NULL`.
   - Delete `reply_votes`, hard-delete the leaf row, decrement `threads.reply_count` **once** (`GREATEST(0, reply_count - 1)`), and claw back reply XP.
   - Walk upward through `parent_id`: if an ancestor has `deleted_at IS NOT NULL` and now has zero remaining children, hard-delete that empty placeholder **WITHOUT decrementing `threads.reply_count` again** (its active count was already decremented when it was originally soft-deleted).
4. **Delete an entire thread (`deleteThread`):**
   - Lock `threads` (`FOR UPDATE`) -> lock `replies` (`FOR UPDATE`) and collect local media paths -> run `ReputationService::clawbackForThreadDeletion` (locks distinct `users` in `ORDER BY id ASC FOR UPDATE`) -> detach parent self-references (`UPDATE replies SET parent_id = NULL WHERE thread_id = ? AND parent_id IS NOT NULL`) -> `DELETE FROM threads WHERE id = ?` (cascades to `replies`, votes, `saved_posts`) -> commit -> unlink collected local files post-commit.

---

## 7. Authentication, Sessions & Password Reset Security

### Password Hashing (`PasswordHasher`)
- Primary: `PASSWORD_ARGON2ID` (`memory_cost = 65536`, `time_cost = 3`, `threads = 1`).
- Fallback (if Argon2id is unavailable): non-truncating `b64sha256$` + `PASSWORD_BCRYPT` (cost `12`) over `base64_encode(hash('sha256', $password, true))`.
- Verification supports Argon2id, `b64sha256$` bcrypt, and legacy raw `$2y$` bcrypt seed hashes; `needsRehash()` upgrades legacy hashes transparently on login.

### Sessions (`Session`)
- Authenticated sessions store `user_id`, `username`, and `session_version`.
- Every authenticated request verifies `users.session_version === $_SESSION['session_version']`; mismatch invalidates the session immediately.
- Enforces **2-hour** idle timeout and **24-hour** absolute session lifetime.

### Password Reset (`PasswordResetService` & `Mailer`)
- **Anti-enumeration:** `requestReset()` always returns the same generic success message regardless of email existence.
- **Token storage:** Generates 32 random bytes (64-char hex), hashes with `hash('sha256', $rawToken)`, and stores ONLY `token_hash` in `password_reset_tokens` with a **30-minute** UTC TTL.
- **Browser delivery:** Mailpit, TLS SMTP, or the private local capture provides a link containing the credential in its fragment. The browser clears the fragment and submits the credential with the new password in a CSRF-protected POST. Apache receives the reset page path without the fragment. If delivery fails, the service logs the failure and revokes the undelivered token without changing the public response.
- **No token leakage:**
  - The diagnostic `MAIL_DRIVER=log` redacts recovery links. Use the [private loopback capture or Mailpit](LOCAL_DEVELOPMENT.md#local-development-in-xampp) for a usable local reset link.
  - Raw reset tokens, SMTP passwords, and email bodies MUST NEVER be written to `app.log` or HTTP responses.
  - `Mailer` enforces `SMTPDebug = 0` on PHPMailer and catches/sanitizes transport errors without exposing credentials or message payloads.
- **Atomic consumption & session invalidation:**
  - `consumeReset()` validates the environment's password minimum, atomically claims the token (`UPDATE password_reset_tokens SET used_at = NOW() WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()`, requiring `rowCount() === 1`), updates `users.password_hash` and increments `users.session_version = session_version + 1`.
  - Immediately clears any stale authenticated session on the current client (`Session::clearAuth()`) and regenerates the session ID so the user must sign in cleanly with the new password.

---

## 8. Media Uploads & GD Extension Gate

- Allowed uploads: JPEG, PNG, WebP, GIF up to **5 MiB** (`5242880` bytes), checked with `finfo`, `getimagesize()`, format signatures and dimension limits. GIFs must have a complete block structure with at least one frame. A GD build with GIF support also checks that the first frame decodes. Valid animations retain their original bytes.
- Remote GIFs require `https://` URLs matching `gif.allowed_hosts` (GIF search defaults to `provider = 'none'` / `'disabled'`).
- The integrated picker uses the existing 730-asset local GIF library. A submission supplies a catalog ID, which the backend resolves to a packaged GIF under the approved asset directory. This is the approved variation from the SRS external-provider option. [Asset credits](../frontend/forum/shared/ASSET_LICENSING.md).
- **GD Extension Gate:** Enable GD in PHP for image re-encoding. Before decoding, the service checks the image dimensions against PHP's available memory:
  - When `extension_loaded('gd')` is `true`, re-encode JPEG/PNG/WebP via GD before writing to `storage/uploads/`.
  - When `extension_loaded('gd')` is `false`, skip GD re-encoding without fatal error while still enforcing strict MIME, magic-byte, and dimension validation.

---

## 9. Reputation, Badges & Search Fallback

### Reputation (`ReputationService`)
- **Thread created:** `+50 XP` when trimmed `title` >= 8 chars, trimmed non-whitespace `content` >= 25 chars, >= 60s since user's last `thread_created` event, and < 3 `thread_created` events in the past 24 hours (UTC). Recorded idempotently via `INSERT IGNORE` on `uq_rep_source_event`.
- **Reply created:** `+20 XP` when trimmed non-whitespace `content` >= 10 chars, >= 20s since user's last `reply_created` event, < 10 `reply_created` events in the past 24 hours (UTC), not a direct self-reply (`parent.user_id !== $userId`), and if replying on one's own thread (`thread.user_id === $userId`), awarded at most once per thread (`idx_rep_user_context`).
- **Clawbacks:** Deleting a thread or reply inserts `thread_deleted_clawback` / `reply_deleted_clawback` idempotently (`INSERT IGNORE`) and deducts XP using `GREATEST(0, reputation_xp - :deduction)` so `reputation_xp` never underflows.

### Badges (`BadgeService`)
Six seeded badges evaluated idempotently via `INSERT IGNORE INTO user_badges`:
1. `first-thread` — >= 1 thread created
2. `active-replier` — >= 5 active (non-deleted) replies
3. `problem-solver` — >= 1 solved thread
4. `rising-member` — `reputation_xp >= 100`
5. `veteran-member` — `reputation_xp >= 500`
6. `helpful-voice` — >= 1 positive community vote score on authored content

### Search (`ThreadService::getFeed` & `SearchService`)
- Member prefix queries (`@handle`) match `users.username` / `users.display_name`.
- Feed queries such as `#gaming` resolve an exact category slug first. Other topic tokens use an exact thread tag. The same PHP rule applies on fresh navigation, reload and API requests.
- Discussion search uses `FULLTEXT` (`MATCH(title, content) AGAINST (... IN BOOLEAN MODE)` / natural language), with **automatic `LIKE` fallback** whenever:
  1. Any search token is shorter than 3 characters (`ft_min_word_len` / `innodb_ft_min_token_size`),
  2. The query contains punctuation or operator symbols (e.g., `c#`, `c++`, `.net`),
  3. Any token matches standard MySQL/MariaDB InnoDB/MyISAM **stopwords** (e.g., `the`, `and`, `for`, `how`, `with`), or
  4. `FULLTEXT` returns zero matches.

---

## 10. Database Provisioning & CLI Tools

### Initialize (`database/init.php`)
- CLI-only (`php database/init.php [--db=threadhub_v2]`).
- Creates the target database if missing. An empty database receives `schema_v2.sql` and `migrations/001_forum.sql`. The initializer verifies the schema version and all 16 tables.
- For a database already provisioned by your host, run `php database/init.php --existing --db=<name>` with the maintenance credentials in the process environment. This mode connects directly to the named database and skips server-level database creation.
- On an existing v2.0.0 install, back up the database first and apply `database/migrations/001_forum.sql` as the maintenance account. The migration adds member roles, theme preferences, thread tags, notifications and an import receipt table. The XAMPP migration was verified against MariaDB.
- Refuses to modify legacy databases lacking `schema_meta` (e.g., `threadhub_db`, `threadhub_test`, `forum_db`) and exits non-zero.
- The initializer and seeder use the web application's database configuration. The initializer can also read `DB_ADMIN_USER` and `DB_ADMIN_PASS` for schema creation. Provision the dedicated runtime account using the [grant template](../database/app_user.example.sql) and adjust the schema name and host entries for your installation.

### Seed (`database/seed.php`)
- CLI-only (`php database/seed.php [--db=threadhub_v2] [--dataset=...] [--benchmark]`).
- Reads the repository’s [demonstration dataset](../database/datasets/community-demo.json) by default. Pass `--dataset=<path>` to use a different compatible export.
- The exact same dataset is a successful no-op after its first import. A different dataset is refused on a nonempty database. The isolated `--dry-run` performs the import transaction and rolls it back.
- The demo import is optional. The generator reads the static preview fixtures, and releases include an export so an installation only needs PHP and a database. Fixture profiles have non-deliverable email addresses and disabled authentication and recovery.

### Moderation and notification events

Register an ordinary account, then run `php database/promote-admin.php <username>` from an authorized shell. Promotion invalidates existing sessions for that account. The moderation API reads the role from the database and shares the existing thread and reply deletion paths.

Notification events are written alongside replies, original post mentions, upvotes and badge awards. A unique recipient and event key prevents repeated delivery. Read queries and updates include the signed-in recipient ID. The inbox shows up to 100 recent events and reports the full unread count.

## 11. Deploy on Apache and PHP

1. Install PHP 8.2 or later (verified on PHP 8.3) with PDO MySQL, fileinfo, mbstring, GD and OpenSSL. Run `composer install --no-dev` from the repository root.
2. Set the Apache document root to `public/`. Enable `mod_rewrite` and `mod_headers`, allow the included `public/.htaccess` rules, and serve `index.php` as the directory index. Keep `config/`, `src/`, `database/`, `vendor/` and `storage/` outside the document root.
3. Set `APP_ENV=production`, `APP_DEBUG=false` and the externally reachable HTTPS origin in `APP_URL`, such as `https://forum.example.org`. For a subdirectory installation, specify the path separately in `APP_BASE_PATH`. Redirect HTTP to HTTPS at Apache or the proxy. The PHP application uses Secure cookies for production or a configured HTTPS origin.
4. Provision the database using the steps above. Use private runtime credentials. Set `DB_TLS_CA` to an absolute path to a trusted CA bundle for certificate-verified database TLS. Make `storage/uploads`, `storage/sessions`, and `storage/logs` writable by PHP. Set a writable PHP upload temporary directory, `upload_max_filesize` of at least 5 MiB, and `post_max_size` of at least 8 MiB. Disable `display_errors` and `display_startup_errors` in PHP and keep `log_errors` enabled.
5. Configure `MAIL_DRIVER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_ENCRYPTION`, and a verified `MAIL_FROM_ADDRESS`. Use `tls` for STARTTLS or `ssl` for implicit TLS according to the provider. Store `MAIL_USERNAME` and `MAIL_PASSWORD` in the host's private environment. The local Mailpit tests validate the recovery workflow.
6. Back up the database and uploads before upgrades. Keep access logs private and log the request path without the query string on recovery routes, including any legacy query-token requests. In Apache, `%U` records the path and `%r` includes the original request line. After deploy, verify a login, recovery email, media upload and logout over the actual HTTPS hostname.

The [production forum](https://threadhub.alwaysdata.net/) runs PHP and MariaDB on alwaysdata. The [GitHub Pages preview](https://taha-67.github.io/ThreadHub-Community-Forum/) simulates activity in the browser. For a local PHP and MariaDB instance, follow the [development setup](LOCAL_DEVELOPMENT.md#database-import).

On alwaysdata, ThreadHub uses the provider's internal SMTP relay at `smtp-threadhub.alwaysdata.net:465` with certificate-verified TLS. Set `MAIL_DRIVER=smtp`, `MAIL_ENCRYPTION=ssl`, `MAIL_FROM_ADDRESS=threadhub@alwaysdata.net`, and `MAIL_FROM_NAME=ThreadHub`. Leave `MAIL_USERNAME` and `MAIL_PASSWORD` empty for this internal route. [alwaysdata email configuration](https://help.alwaysdata.com/en/docs/emails/use-an-email-address/)
