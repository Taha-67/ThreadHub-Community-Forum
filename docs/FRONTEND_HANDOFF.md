# ThreadHub integration handoff

## Application routing

Apache serves the PHP application at [threadhub.local](http://threadhub.local/). The document root is `public/`. The PHP view mounts the same Obsidian Bordeaux UI as the static preview. The PHP forum store calls the existing JSON endpoints with the session CSRF token and keeps the current view and drafts in browser memory. PHP and MariaDB own accounts, sessions, posts, notifications, votes, saves and member preferences. Guest layout preferences and picker favorites and recents are local to the browser. GitHub Pages continues to serve `frontend/prototype/`.

The authentication scene uses two traced SVG compositions. ResizeObserver adjusts the mapping for viewport changes and keeps nearby routes clear of the form and branding. The portrait artwork follows the scrollable signup content. CSS runs the pulses and 6.4-second wordmark, pauses the pulses when the document is hidden, and follows reduced motion.

## Database import

The repository includes [the demonstration dataset](../database/datasets/community-demo.json). Its source is shared with the static preview. It holds 20 fictional profiles, 112 discussions across seven categories, 118 active replies, two deleted parents, five thread votes, four reply votes, and 11 saves. The [community notes](COMMUNITY_DEMO.md) list the research and media sources.

From the repository root, initialize the target schema with the configured maintenance account. A fresh schema gets the baseline and migration together. For an existing schema, take a backup before applying the migration separately as the maintenance account.

```sh
php database/init.php
php database/seed.php
```

The demo import is optional and uses the runtime database credentials. Run `php database/seed.php --db=threadhub_v2_test --dry-run` with an initialized, empty isolated schema to validate and roll back an import. Seeding the same file again is a no-op. For an earlier local import, follow the [in-place refresh instructions](COMMUNITY_DEMO.md#refreshing-an-existing-local-import). Fixture accounts have disabled login and recovery.

## Verification

| SRS scope | Verification |
| --- | --- |
| FR-01–03 and NFR-02 | Real session cookies, credential validation and throttling. The XAMPP site sent a usable Mailpit reset link with the configured canonical origin. Tests covered hashed storage, expiration, replay rejection, old-password rejection, revocation of an independent session and absence of that credential in Apache and application logs. |
| FR-04–09 and NFR-05 | Database feed, category/status/tag filters, search, pagination, session view counting, ownership, editing, solved state and deletion. Five local queries over 1,000 test threads had a median of 8.14 ms in the final v2 suite run. |
| FR-10–15 and NFR-06 | Nested replies, collapsed branches, deep links, votes, saves, same-thread validation and deleted-parent placeholders. Vote, save and preference changes were checked across independent sessions. |
| FR-16–18 and NFR-03, NFR-07 | Profile changes, post history, upload validation, packaged GIF submission and licensing. The approved 730-asset local library fulfills the GIF-picker function. |
| FR-19–20 and NFR-04, NFR-08 | Auth feedback, keyboard focus, short-viewport scrolling, four themes and responsive checks. Physical mobile keyboard behavior and a complete WCAG audit remain unverified. |
| NFR-01 and later features | CSRF and ownership checks, prepared SQL, escaped UI rendering, secure session rotation, upload restrictions, notification privacy and administrator authorization. SMTP over public internet remains unverified. |

Run `php tests/unit_tests.php` for offline checks. Use a dedicated schema named `threadhub_v2_test` or `threadhub_v2_test_<suffix>` for the integration suite. The suffix can contain lowercase letters and digits. Initialize this schema and grant the test application account DML privileges on that schema. Set `THREADHUB_V2_TEST_DB`, `THREADHUB_V2_TEST_USER`, and `THREADHUB_V2_TEST_PASS` in the private environment, then run `php tests/v2_integration_tests.php`. The suite resets the selected test schema’s fixture tables and uses Mailpit for recovery. Run the HTTP suite separately with Node and PHP’s local server.

```powershell
# In both terminal sessions, configure DB_NAME=threadhub_v2_test,
# APP_URL=http://127.0.0.1:8174 and the isolated database connection.
php -d display_errors=0 -d "upload_tmp_dir=$PWD/storage/cache" -S 127.0.0.1:8174 -t public tests/forum-test-router.php
# In the second terminal
node tests/forum_http.mjs
```

`THREADHUB_TEST_PHP` can point to the XAMPP PHP binary when it is outside PATH. To use another free loopback port, put it in both the PHP server command and `THREADHUB_TEST_HTTP`, and update `APP_URL` to match. The HTTP runner verifies the listening server’s database before creating fixtures. It checks the live JSON contracts, notification read isolation and password recovery. It leaves synthetic accounts in the test database. The v2 suite cleans that database before and after its own run.

Chrome captured the login scene at 1024×768, 1366×768, 1440×900, 360×640, 360×800, 390×844 and 430×932. Desktop brand and panel tops matched. The headline occupied two lines at each size. Sampled track centerlines stayed at least 21 px from the branding and copy in the login renders. The 360×640 registration screen scrolled to its focused password input. Reduced motion disabled the pulses. Local screenshots are under `test-results/`.

The [SRS verification matrix](SRS_VERIFICATION.md) records the later audit, including the full local HTTP feed benchmark, the fresh Chrome checks, and the limits of the local evidence. See the [Apache deployment instructions](BACKEND.md#11-deploy-on-apache-and-php) for hosting and SMTP configuration.
