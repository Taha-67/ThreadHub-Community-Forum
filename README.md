# ThreadHub — Community Forum

ThreadHub is a PHP and MariaDB community forum with the Obsidian Bordeaux interface. Guests can browse and search. Members can post, reply, vote, save discussions, edit profiles and follow community notifications.

## Features

- User registration, PHP sessions, password recovery and profiles
- Category-based discussions with search and sorting
- Thread and reply management
- Nested comments with collapsible reply branches
- Upvotes, downvotes and saved discussions
- Image attachments, GIF search and emoji support
- Personal post management and solved discussions
- Persistent notifications, themes and desktop sidebar preferences
- Administrator moderation
- Responsive interface

## Run locally

1. Use PHP 8.3 with PDO MySQL, fileinfo, mbstring and GD. Run `composer install`.
2. Point Apache's document root at `public/`. Enable `mod_rewrite` and allow the repository's `public/.htaccess` rules. The configured XAMPP site opens at [threadhub.local](http://threadhub.local/).
3. Configure `.env` or local environment variables from [the example](.env.example). Set `APP_URL` to the site's canonical origin so recovery links open the correct site. Use the dedicated `threadhub_app` database account for web requests.
4. Initialize an empty database with `php database/init.php` using a database maintenance account. For an existing v2.0.0 database, take a backup and apply [the forum migration](database/migrations/001_forum.sql).
5. For local recovery testing, use Mailpit on `127.0.0.1:1025` and open its [inbox](http://127.0.0.1:8025/). A hosted deployment requires HTTPS and a separately configured TLS SMTP service.

The GitHub Pages workflow deploys the [static preview](frontend/prototype/README.md) from `frontend/prototype/`. Run the PHP forum under Apache or another compatible PHP host.

## Documentation

- [Software Requirements Specification](SRS/SRS_ThreadHub_v1.docx)
- [Backend and database](docs/BACKEND.md)
- [Frontend integration and API contracts](docs/BACKEND_INTEGRATION.md)
- [Implementation and verification handoff](docs/FRONTEND_HANDOFF.md)


## Academic Project

BCA — Third Year, Semester V  
PCA 2 — PHP Mini Project  
Bhawanipur Global Campus
