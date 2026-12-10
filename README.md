<div align="center">

<a href="https://threadhub.alwaysdata.net/">
  <img src="docs/readme/hero-threadhub.svg" width="100%" alt="ThreadHub — Where ideas connect. Discussions branch. Full-stack PHP 8.3 and MariaDB community forum with nested Chikari replies, Ctrl+K command search, reputation XP, 730 GIFs, and four themes." />
</a>

<p>
  <a href="https://threadhub.alwaysdata.net/"><img src="https://img.shields.io/badge/Live-alwaysdata.net-8E1F36?style=for-the-badge&labelColor=080305&logoColor=F3ECEE&logo=php" alt="Open live ThreadHub forum" /></a>
  <a href="https://taha-67.github.io/ThreadHub-Community-Forum/"><img src="https://img.shields.io/badge/Preview-GitHub_Pages-5E1225?style=for-the-badge&labelColor=080305&logoColor=F3ECEE&logo=githubpages" alt="Open static Obsidian Bordeaux preview" /></a>
  <a href="#local-setup"><img src="https://img.shields.io/badge/Setup-Local_XAMPP-5E1225?style=for-the-badge&labelColor=080305&logoColor=F3ECEE&logo=mariadb" alt="Local setup instructions" /></a>
  <a href="https://github.com/Taha-67/ThreadHub-Community-Forum/releases/tag/v2.0.0"><img src="https://img.shields.io/badge/Release-v2.0.0-5E1225?style=for-the-badge&labelColor=080305&logoColor=F3ECEE&logo=github" alt="Release v2.0.0" /></a>
</p>

<p>
  <b>ThreadHub</b> is a full-stack community discussion forum built with PHP 8.3, PDO, and MariaDB.<br/>
  Start focused discussions, follow branching replies without losing context, and switch across four themes.
</p>

<sub>
  <a href="https://threadhub.alwaysdata.net/">Live PHP + MariaDB forum</a> &nbsp;·&nbsp;
  <a href="https://taha-67.github.io/ThreadHub-Community-Forum/">Static preview</a> &nbsp;·&nbsp;
  <a href="docs/COMMUNITY_DEMO.md">Demo dataset &amp; sources</a> &nbsp;·&nbsp;
  <a href="docs/BACKEND_INTEGRATION.md">API contracts</a> &nbsp;·&nbsp;
  <a href="SRS/SRS_ThreadHub_v1.pdf">SRS</a>
</sub>

</div>

<br/>

<picture>
  <source media="(max-width: 600px)" srcset="docs/readme/title-01-mobile.svg">
  <img src="docs/readme/title-01.svg" width="100%" alt="01 Product Architecture — Built for branching clarity." />
</picture>

*Illustrative animated architecture cards below link directly to the corresponding views on the live forum.*

<a href="https://threadhub.alwaysdata.net/thread.php?id=101">
  <img src="docs/readme/mod-01-replies.svg" width="100%" alt="01 Chikari Thread Engine — Nested reply trees with desktop depth cap 4, mobile depth cap 2, Top/New/Oldest sorting, branch collapse, and soft-deleted parent placeholders." />
</a>

<a href="https://threadhub.alwaysdata.net/">
  <img src="docs/readme/mod-02-search.svg" width="100%" alt="02 Command Search — Ctrl+K instant palette with @member and #topic prefix routing, FULLTEXT search, and automatic LIKE fallback for short tokens, C#/C++, and stopwords." />
</a>

<a href="https://taha-67.github.io/ThreadHub-Community-Forum/">
  <img src="docs/readme/mod-03-themes.svg" width="100%" alt="03 Themes and 3-Column Shell — Live transitions across OLED Black, Dark, Light, and System themes with collapsible sidebars persisted per user." />
</a>

<br/>

<picture>
  <source media="(max-width: 600px)" srcset="docs/readme/title-02-mobile.svg">
  <img src="docs/readme/title-02.svg" width="100%" alt="02 Identity and Media Pipeline — Accounts, badges, and verified uploads." />
</picture>

<a href="https://threadhub.alwaysdata.net/profile.php?u=riley">
  <img src="docs/readme/mod-04-reputation.svg" width="100%" alt="04 XP Ledger and Signals — +50 XP per eligible thread, +20 XP per eligible reply, 6 automated badges, 8 accessible handle color tints, vote toggles, and deduplicated notifications." />
</a>

<a href="https://threadhub.alwaysdata.net/login.php">
  <img src="docs/readme/mod-05-composer.svg" width="100%" alt="05 Rich Posts and Hardening — Ctrl+V uploads, 730 bundled GIFs, skin-toned Emoji Mart, outside-webroot media.php streaming, Argon2id auth, and 30-minute SHA-256 fragment recovery." />
</a>

<br/>

<picture>
  <source media="(max-width: 600px)" srcset="docs/readme/title-03-mobile.svg">
  <img src="docs/readme/title-03.svg" width="100%" alt="03 Genuine Captures — From the running application." />
</picture>

Everything below is captured directly from the running PHP 8.3 &amp; MariaDB interface—distinguished from the illustrative vector animations above. The **live forum** persists accounts, posts, votes, saves, notifications, and preferences in MariaDB; the **GitHub Pages preview** runs the same Obsidian Bordeaux UI with simulated local state.

<div align="center">

<a href="https://threadhub.alwaysdata.net/">
  <img src="docs/readme/demo-workflow.gif" width="840" alt="Real recorded interaction from ThreadHub: Ctrl+K instant search for burgundy, opening a solved discussion, collapsing and expanding a nested reply branch, and switching between OLED and Light themes." />
</a>

<br/>

<sub><b>Live recording:</b> <code>Ctrl+K</code> instant search → solved thread navigation → branch collapse/expand → <b>OLED / Light</b> theme switch.</sub>

<br/>
<br/>

<details>
<summary><sub><b>Genuine application screenshots</b> — unedited desktop &amp; mobile captures straight off the PHP app</sub></summary>
<br/>

<img src="docs/readme/plain-desktop-feed.jpg" width="400" alt="Desktop OLED feed" />
<img src="docs/readme/plain-desktop-thread.jpg" width="400" alt="Desktop nested Chikari thread" />

<sub><b>Desktop OLED Feed</b> &nbsp;·&nbsp; <b>Nested Reply Tree</b></sub>

<br/>
<br/>

<img src="docs/readme/plain-desktop-search.jpg" width="400" alt="Desktop Ctrl+K command search" />
<img src="docs/readme/plain-desktop-composer.jpg" width="400" alt="Desktop composer with 730-GIF picker" />

<sub><b>Ctrl+K Command Search</b> &nbsp;·&nbsp; <b>Composer &amp; 730-GIF Picker</b></sub>

<br/>
<br/>

<img src="docs/readme/plain-desktop-profile.jpg" width="400" alt="Desktop member profile and six badges" />
<img src="docs/readme/plain-desktop-light.jpg" width="400" alt="Desktop Light theme feed" />

<sub><b>Member Profile &amp; Badges</b> &nbsp;·&nbsp; <b>Light Theme</b></sub>

<br/>
<br/>

<img src="docs/readme/plain-desktop-auth.jpg" width="400" alt="Living Thread authentication scene" />
<img src="docs/readme/plain-desktop-rules.jpg" width="400" alt="Community handbook, rules, and FAQ" />

<sub><b>Living Thread Auth</b> &nbsp;·&nbsp; <b>Rules &amp; FAQ Handbook</b></sub>

<br/>
<br/>

<img src="docs/readme/plain-mobile-feed.jpg" width="196" alt="Mobile OLED feed" />
<img src="docs/readme/plain-mobile-drawer.jpg" width="196" alt="Mobile navigation drawer" />
<img src="docs/readme/plain-mobile-replies.jpg" width="196" alt="Mobile Light theme replies" />
<img src="docs/readme/plain-mobile-auth.jpg" width="196" alt="Mobile Living Thread sign-in" />

<sub><b>Mobile Feed</b> &nbsp;·&nbsp; <b>Drawer</b> &nbsp;·&nbsp; <b>Mobile Light Replies</b> &nbsp;·&nbsp; <b>Mobile Auth</b></sub>

</details>

</div>

<br/>

<picture>
  <source media="(max-width: 600px)" srcset="docs/readme/title-04-mobile.svg">
  <img src="docs/readme/title-04.svg" width="100%" alt="04 Complete Capability Index — Everything shipped, selectable on mobile." />
</picture>

### Discussions & Discovery

- **Seven topic categories** (`General`, `Gaming`, `Anime`, `Web Novels`, `Fitness`, `Comics`, `Tech & Setup`) with live thread counts.
- **Feed views & sorting**: `Everything`, `Featured`, `Solved`, `Saved`, and `My Posts`, sorted by `Recent`, `Top`, or `Discussed`.
- **Command Palette (`Ctrl+K`)** with `@member` handle lookup, `#category` / `#tag` prefix routing, and full keyboard navigation.
- **FULLTEXT + `LIKE` fallback** search automatically handles short tokens (`< 3` chars), symbols (`C#`, `C++`, `.NET`), and stopwords.
- **Collapsible 3-column workspace**: left navigation rail and right **Community Pulse** + **Top Contributors** rail persist per user.

### Nested Replies & Rich Media

- **Chikari curved reply geometry** built from recursive trees and pre-order DFS traversal, sorted `Top`, `New`, or `Oldest`.
- **Visual depth capping** at `4` levels on desktop and `2` on mobile, with clickable `↳ to @user` context links and branch collapse.
- **Preserved reply trees**: deleting a parent comment with children inserts a neutral `[deleted comment]` placeholder; leaf deletion prunes empty ancestors cleanly.
- **Rich composers**: create or edit threads and replies with **`Ctrl+V` clipboard paste**, local uploads up to **5 MB** (`JPEG`, `PNG`, `WebP`, `GIF`).
- **730 bundled animated GIFs** (Noto Emoji Apache-2.0 & Wikimedia CC) with search, categories, favorites, recents, and a full skin-toned **Emoji Mart** picker.

### Identity, XP & Moderation

- **Reputation ledger**: `+50 XP` per eligible thread and `+20 XP` per eligible reply, guarded by cooldowns, 24-hour caps, self-reply exclusions, and deletion clawbacks.
- **Six automated badges** (`First Thread`, `Active Replier`, `Problem Solver`, `Rising Member`, `Veteran Member`, `Helpful Voice`) awarded idempotently.
- **Profile Customization Studio**: edit display name, bio, avatar, and **8 accessible username color presets** with live feed preview (`14-day` handle-change cooldown).
- **Notifications inbox** deduplicated per `(user_id, event_key)` for replies, `@mentions`, upvotes, and badges with read-state isolation.
- **Administrator moderation**: promote accounts via `database/promote-admin.php` to feature/unfeature threads or remove threads and replies.

### Themes, Auth & Hardening

- **Four adaptive themes**: **OLED** (default), **Dark**, **Light**, and **System**, synced to MariaDB for members or `localStorage` for guests.
- **Living Thread authentication**: traced SVG scenes on desktop and portrait mobile viewports with a live password strength meter and `prefers-reduced-motion` support.
- **Argon2id / bcrypt** (`b64sha256$` fallback) password hashing with automatic transparent rehash on login and `session_version` invalidation.
- **Fragment-delivered recovery**: 32-byte random reset tokens stored only as `SHA-256` hashes with a **30-minute** UTC TTL and zero `Referer` leakage.
- **Outside-webroot uploads**: validated via `finfo`, `getimagesize()`, magic bytes, and GD re-encoding, streamed through `public/media.php` with `nosniff` and `CSP: default-src 'none'`.

<br/>

<a id="local-setup"></a>

<picture>
  <source media="(max-width: 600px)" srcset="docs/readme/title-05-mobile.svg">
  <img src="docs/readme/title-05.svg" width="100%" alt="05 Security and Local Setup — Hardened down to the lock order." />
</picture>

ThreadHub serves PHP page controllers and JSON API endpoints from `public/`, backed by stateless domain services in `src/Services/` and an InnoDB `utf8mb4` MariaDB/MySQL schema (`schema_v2.sql` + `migrations/001_forum.sql`).

- **Database Schema (`16` tables)** — Verified at boot via `schema_meta.schema_version = '2.0.0'`, explicit UTC (`+00:00`), strict SQL mode, and `ON DELETE RESTRICT` user foreign keys · [Backend Guide](docs/BACKEND.md#4-database-schema-databaseschema_v2sql--14-tables)
- **Concurrency & Lock Order** — Multi-table writes acquire row locks in strict global order (`threads` → `replies` → `users` ascending); rate limits commit on an isolated PDO connection · [Lock Order](docs/BACKEND.md#5-global-transaction-lock-order-deadlock-prevention)
- **Authentication & CSRF** — `THREADHUB_SESSID` (`2h` idle / `24h` absolute), session-bound CSRF tokens on every state-changing form and JSON POST, per-action rate throttling (`429`) · [API & CSRF Contracts](docs/BACKEND_INTEGRATION.md#2-csrf--request-rules)
- **Media & Security Headers** — `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, strict `CSP`, `5 MB` upload cap, and `public/media.php` binary streaming outside webroot · [Media & GD Gate](docs/BACKEND.md#8-media-uploads--gd-extension-gate)
- **Demonstration Dataset** — `community-demo.json`: `20` fictional authors, `112` discussions across `7` categories, `118` active replies + `2` deleted parents, votes, and saves · [Community Notes](docs/COMMUNITY_DEMO.md)

Install Composer dependencies (`phpmailer/phpmailer`), copy `.env.example` to `.env`, configure the least-privilege `threadhub_app` database account from [`database/app_user.example.sql`](database/app_user.example.sql), and initialize the schema:

```sh
composer install
php database/init.php
php database/seed.php
```

- **Local mail & passwords**: XAMPP (PHP 8.2+ and MariaDB) pairs with Mailpit (`127.0.0.1:1025` SMTP, `http://127.0.0.1:8025/` web inbox) or `MAIL_DRIVER=capture` (`storage/logs/mail-capture.txt`). `APP_ENV=local` accepts 8-character passwords; production enforces 12 characters and uses AlwaysData TLS SMTP.
- **Verification suites**: run offline unit tests (`php tests/unit_tests.php`), isolated integration tests against `threadhub_v2_test` (`php tests/v2_integration_tests.php`), and the HTTP contract suite (`node tests/forum_http.mjs`).

[XAMPP local setup](docs/FRONTEND_HANDOFF.md#local-development-in-xampp) · [Verification commands](docs/FRONTEND_HANDOFF.md#verification) · [Apache production deploy](docs/BACKEND.md#11-deploy-on-apache-and-php) · [API & DTO contracts](docs/BACKEND_INTEGRATION.md)

<br/>

<picture>
  <source media="(max-width: 600px)" srcset="docs/readme/title-06-mobile.svg">
  <img src="docs/readme/title-06.svg" width="100%" alt="06 Specification and Licensing — Documented end to end." />
</picture>

ThreadHub was built for **Project 06 — Forum or Discussion Board**. The Software Requirements Specification and Project Report document all **20 functional** and **8 non-functional** requirements.

[Requirements Specification (DOCX)](SRS/SRS_ThreadHub_v1.docx) · [Requirements Specification (PDF)](SRS/SRS_ThreadHub_v1.pdf) · [Project Report v2 (DOCX)](Report/ThreadHub_Project_Report_v2.docx) · [Project Report v2 (PDF)](Report/ThreadHub_Project_Report_v2.pdf)

All rights reserved for ThreadHub’s original work. Third-party dependencies and bundled media retain their respective licenses and attribution; see [asset licenses and credits](frontend/prototype/shared/ASSET_LICENSING.md) and [`composer.lock`](composer.lock).

<br/>

<a href="https://threadhub.alwaysdata.net/">
  <img src="docs/readme/footer-threadhub.svg" width="100%" alt="ThreadHub — Where ideas connect. Discussions branch." />
</a>
