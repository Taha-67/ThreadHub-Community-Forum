# ThreadHub integration handoff

## Application routing

Apache serves the PHP application at [threadhub.local](http://threadhub.local/). The document root is `public/`. The PHP view mounts the same Obsidian Bordeaux UI as the static preview. The PHP forum store calls the existing JSON endpoints with the session CSRF token and keeps the current view and drafts in browser memory. PHP and MariaDB own accounts, sessions, posts, notifications, votes, saves and member preferences. Guest layout preferences and picker favorites and recents are local to the browser. GitHub Pages continues to serve `frontend/prototype/`.

The auth scene routes its desktop and mobile SVGs from measured content boxes. ResizeObserver recalculates geometry when the viewport or content changes. CSS runs the original pulses with the 6.4-second wordmark, pauses the scene when the document is hidden, and follows reduced motion. The static preview retains its disclosure.

## Database import

The approved source was `C:\Projects\ThreadHub-Concepts\shared\hydrogen-dataset-export.json`. The export contains 20 users, 112 threads, 103 replies, five thread votes, four reply votes and 11 saves. The import preserved seven categories and 41 nested parent links. Two replies are deleted-parent placeholders. All 112 threads received the tags from the approved UI dataset. Score counters were calculated from the actual vote rows supplied in the export.

After backing up an existing schema, apply `database/migrations/001_forum.sql`. Use these commands from the repository root and supply database maintenance credentials through local configuration where required.

```powershell
New-Item -ItemType Directory -Force storage/cache
node database/prepare-community.mjs C:/Projects/ThreadHub-Concepts/shared/hydrogen-dataset-export.json storage/cache/community-prepared.json
php database/seed.php --db=threadhub_v2_test --dry-run --dataset=storage/cache/community-prepared.json
php database/seed.php --db=threadhub_v2 --dataset=storage/cache/community-prepared.json
```

The isolated import was rolled back. The development database was backed up before migration and import. Running the same import again produced a no-op. Fixture accounts have disabled login and recovery.

## Verification

| SRS scope | Verification |
| --- | --- |
| FR-01–03 and NFR-02 | Real session cookies, credential validation and throttling. The XAMPP site sent a usable Mailpit reset link with the configured canonical origin. Tests covered hashed storage, expiration, replay rejection, old-password rejection, revocation of an independent session and absence of that credential in Apache and application logs. |
| FR-04–09 and NFR-05 | Database feed, category/status/tag filters, search, pagination, session view counting, ownership, editing, solved state and deletion. Five local queries over 1,000 test threads had a median of 8.14 ms in the final v2 suite run. |
| FR-10–15 and NFR-06 | Nested replies, collapsed branches, deep links, votes, saves, same-thread validation and deleted-parent placeholders. Vote, save and preference changes were checked across independent sessions. |
| FR-16–18 and NFR-03, NFR-07 | Profile changes, post history, upload validation, packaged GIF submission and licensing. The approved 730-asset local library fulfills the GIF-picker function. |
| FR-19–20 and NFR-04, NFR-08 | Auth feedback, keyboard focus, short-viewport scrolling, four themes and responsive checks. Physical mobile keyboard behavior and a complete WCAG audit remain unverified. |
| NFR-01 and later features | CSRF and ownership checks, prepared SQL, escaped UI rendering, secure session rotation, upload restrictions, notification privacy and administrator authorization. SMTP over public internet remains unverified. |

Run `php tests/unit_tests.php` for offline checks. For `php tests/v2_integration_tests.php`, set `THREADHUB_V2_TEST_DB=threadhub_v2_test` and supply `THREADHUB_V2_TEST_USER` and `THREADHUB_V2_TEST_PASS` through the private environment. The v2 suite resets its isolated fixtures, uses Mailpit for recovery, and must run on its own. The HTTP suite uses Node and a disposable PHP server:

```powershell
# In both terminal sessions, configure DB_NAME=threadhub_v2_test,
# APP_URL=http://127.0.0.1:8174 and the isolated database connection.
php -d display_errors=0 -d "upload_tmp_dir=$PWD/storage/cache" -S 127.0.0.1:8174 -t public tests/forum-test-router.php
# In the second terminal
node tests/forum_http.mjs
```

`THREADHUB_TEST_PHP` can point to the XAMPP PHP binary when it is outside PATH. The HTTP suite checks the live JSON contracts, notification read isolation and password recovery. It leaves synthetic accounts in the test database. The v2 suite cleans that database before and after its own run.

Chrome captured the login scene at 1024×768, 1366×768, 1440×900, 360×640, 360×800, 390×844 and 430×932. Desktop brand and panel tops matched. The headline occupied two lines at each size. Sampled track centerlines stayed at least 21 px from the branding and copy in the login renders. The 360×640 registration screen scrolled to its focused password input. Reduced motion disabled the pulses. Local screenshots are under `test-results/`.

The [SRS verification matrix](SRS_VERIFICATION.md) records the later audit, including the full local HTTP feed benchmark, the fresh Chrome checks, and the limits of the local evidence. See the [Apache deployment instructions](BACKEND.md#11-deploy-on-apache-and-php) for hosting and SMTP configuration.
