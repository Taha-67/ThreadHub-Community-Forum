# ThreadHub integration handoff

## Application routing

Apache serves the PHP application at [threadhub.local](http://threadhub.local/). The document root is `public/`. The PHP view mounts the same Obsidian Bordeaux UI as the static preview. The PHP forum store calls the existing JSON endpoints with the session CSRF token and keeps the current view and drafts in browser memory. PHP and MariaDB own accounts, sessions, posts, notifications, votes, saves and member preferences. Guest layout preferences and picker favorites and recents are local to the browser. GitHub Pages continues to serve `frontend/prototype/`.

The authentication scene uses two traced SVG compositions. ResizeObserver adjusts the mapping for viewport changes and keeps nearby routes clear of the form and branding. The portrait artwork follows the scrollable signup content. CSS runs the pulses and 6.4-second wordmark, pauses the pulses when the document is hidden, and follows reduced motion.

## Local development in XAMPP

1. In the XAMPP Control Panel, start **Apache** and **MySQL**. Keep the existing ThreadHub database and `.env` credentials. The Apache `threadhub.local` virtual host should point to this checkout's `public/` directory with `AllowOverride All`. The Windows hosts file should map `threadhub.local` to `127.0.0.1`. Open [ThreadHub on this computer](http://threadhub.local/).
2. In the checkout's private `.env`, use `APP_ENV=local`, `APP_URL=http://threadhub.local`, `MAIL_DRIVER=mailpit`, `MAIL_HOST=127.0.0.1`, and `MAIL_PORT=1025`. Leave the mail username, password, and encryption blank for this loopback connection. If you use `config/local.php` or Apache environment variables, check for overrides. Local registration, reset, and password changes accept eight characters. Other environments require at least twelve. Register a fictional demonstration account. The seeded accounts have disabled credentials.
3. Start a local Mailpit instance bound to `127.0.0.1:1025` (SMTP) and `127.0.0.1:8025` (web inbox). Request recovery on ThreadHub and open the newest message in [Mailpit](http://127.0.0.1:8025/). The reset link expires after 30 minutes and works once.

For file-based recovery testing, explicitly set `MAIL_DRIVER=capture`. Read `storage/logs/mail-capture.txt` privately from the hosting computer. The capture option requires no SMTP server and accepts only loopback requests in `APP_ENV=local`. Hosted recovery uses AlwaysData SMTP.

In the XAMPP PHP configuration, enable `file_uploads`, `fileinfo`, `gd`, `mbstring`, and `pdo_mysql`. Set `upload_max_filesize` to at least `5M` and `post_max_size` to at least `8M`. Apache must be able to write to the configured PHP upload temporary directory and `storage/uploads` and `storage/logs`. Restart Apache after editing `php.ini` or the virtual host. The current application uses schema v2.0.0 without additional migrations.

## Database import

The repository includes [the demonstration dataset](../database/datasets/community-demo.json). Its source is shared with the static preview. It holds 20 fictional profiles, 112 discussions across seven categories, 118 active replies, two deleted parents, five thread votes, four reply votes, and 11 saves. The [community notes](COMMUNITY_DEMO.md) list the research and media sources.

From the repository root, run `composer install`. Copy [the environment example](../.env.example) to `.env`, set `APP_URL`, and configure the [dedicated runtime database account](../database/app_user.example.sql). Keep maintenance credentials in the private environment. A fresh schema gets the baseline and migration together. For an existing schema, take a backup before applying the migration separately as the maintenance account.

```sh
php database/init.php
php database/seed.php
```

The demo import is optional and uses the runtime database credentials. Run `php database/seed.php --db=threadhub_v2_test --dry-run` with an initialized, empty isolated schema to validate and roll back an import. Seeding the same file again is a no-op. For an earlier local import, follow the [in-place refresh instructions](COMMUNITY_DEMO.md#refreshing-an-existing-local-import). Fixture accounts have disabled login and recovery.

## Verification

Run `php tests/unit_tests.php` for offline checks. Use a dedicated schema named `threadhub_v2_test` or `threadhub_v2_test_<suffix>` for the integration suite. The suffix can contain lowercase letters and digits. Initialize this schema and grant the test application account DML privileges on that schema. Set `THREADHUB_V2_TEST_DB`, `THREADHUB_V2_TEST_USER`, and `THREADHUB_V2_TEST_PASS` in the private environment, then run `php tests/v2_integration_tests.php`. The suite resets the selected test schema’s fixture tables. Set `MAIL_DRIVER=capture` in the test shell to use the private local capture for recovery, or run Mailpit. Run the HTTP suite separately with Node and PHP’s local server.

```powershell
# In both terminal sessions, configure DB_NAME=threadhub_v2_test,
# APP_URL=http://127.0.0.1:8174, MAIL_DRIVER=capture and the isolated database connection.
php -d display_errors=0 -d "upload_tmp_dir=$PWD/storage/cache" -S 127.0.0.1:8174 -t public tests/forum-test-router.php
# In the second terminal
node tests/forum_http.mjs
```

`THREADHUB_TEST_PHP` can point to the XAMPP PHP binary when it is outside PATH. To use another free loopback port, put it in both the PHP server command and `THREADHUB_TEST_HTTP`, and update `APP_URL` to match. The HTTP runner verifies the listening server’s database before creating fixtures. It checks the live JSON contracts, notification read isolation and password recovery. It leaves synthetic accounts in the test database. The v2 suite cleans that database before and after its own run.

See the [Apache deployment instructions](BACKEND.md#11-deploy-on-apache-and-php) for hosting and SMTP configuration.
