<div align="center">

<a href="https://threadhub.alwaysdata.net/">
  <img src="docs/readme/hero-threadhub.svg" width="100%" alt="ThreadHub — Where ideas connect. Discussions branch. Full-stack PHP 8.3 and MariaDB community forum with nested Chikari replies, Ctrl+K command search, reputation XP, 730 GIFs, and four themes." />
</a>

<p>
  <a href="https://threadhub.alwaysdata.net/"><img src="https://img.shields.io/badge/Live-alwaysdata.net-8E1F36?style=for-the-badge&labelColor=080305&logoColor=F3ECEE&logo=php" alt="Open live ThreadHub forum" /></a>
  <a href="https://taha-67.github.io/ThreadHub-Community-Forum/"><img src="https://img.shields.io/badge/Preview-GitHub_Pages-5E1225?style=for-the-badge&labelColor=080305&logoColor=F3ECEE&logo=githubpages" alt="Open static Obsidian Bordeaux preview" /></a>
  <a href="#local-setup"><img src="https://img.shields.io/badge/Setup-Local_XAMPP-5E1225?style=for-the-badge&labelColor=080305&logoColor=F3ECEE&logo=mariadb" alt="Local setup overview" /></a>
  <a href="https://github.com/Taha-67/ThreadHub-Community-Forum/releases/tag/v2.0.0"><img src="https://img.shields.io/badge/Release-v2.0.0-5E1225?style=for-the-badge&labelColor=080305&logoColor=F3ECEE&logo=github" alt="Release v2.0.0" /></a>
</p>

<p>
  <b>ThreadHub</b> is a full-stack community discussion forum built with PHP 8.3, PDO, and MariaDB.<br/>
  Start focused discussions, follow branching replies without losing context, and switch across four adaptive themes.
</p>

<sub>
  <a href="https://threadhub.alwaysdata.net/">Live PHP + MariaDB forum</a> &nbsp;·&nbsp;
  <a href="https://taha-67.github.io/ThreadHub-Community-Forum/">Static preview</a> &nbsp;·&nbsp;
  <a href="docs/COMMUNITY_DEMO.md">Demo dataset</a> &nbsp;·&nbsp;
  <a href="docs/BACKEND_INTEGRATION.md">API contracts</a> &nbsp;·&nbsp;
  <a href="SRS/SRS_ThreadHub_v1.pdf">SRS</a>
</sub>

</div>

<br/>

<picture>
  <source media="(max-width: 600px)" srcset="docs/readme/title-01-mobile.svg">
  <img src="docs/readme/title-01.svg" width="100%" alt="01 Product Architecture — Built for branching clarity." />
</picture>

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
  <img src="docs/readme/title-03.svg" width="100%" alt="03 System Architecture — End-to-end request pipeline." />
</picture>

<picture>
  <source media="(max-width: 600px)" srcset="docs/readme/arch-system-mobile.svg">
  <img src="docs/readme/arch-system.svg" width="100%" alt="ThreadHub three-tier system architecture: browser presentation tier (3-column shell, Chikari tree, Ctrl+K, CSRF) -> PHP 8.3 application tier (API endpoints, stateless services, finfo and GD media pipeline) -> MariaDB InnoDB tier (16 tables, threads-replies-users lock order, FULLTEXT and LIKE search)." />
</picture>

<p align="center">
  <a href="docs/BACKEND.md"><img src="https://img.shields.io/badge/Architecture-Backend_Guide-5E1225?style=for-the-badge&labelColor=080305&logoColor=F3ECEE&logo=php" alt="Backend architecture guide" /></a>
  <a href="docs/BACKEND_INTEGRATION.md"><img src="https://img.shields.io/badge/Contracts-REST_&_DTO_Spec-5E1225?style=for-the-badge&labelColor=080305&logoColor=F3ECEE&logo=json" alt="API and DTO contracts" /></a>
  <a href="docs/BACKEND.md#5-global-transaction-lock-order-deadlock-prevention"><img src="https://img.shields.io/badge/Concurrency-Lock_Order-3A0B17?style=for-the-badge&labelColor=080305&logoColor=F3ECEE&logo=mariadb" alt="Global transaction lock order" /></a>
</p>

<br/>

<picture>
  <source media="(max-width: 600px)" srcset="docs/readme/title-04-mobile.svg">
  <img src="docs/readme/title-04.svg" width="100%" alt="04 Toolkit and Stack — The stack behind ThreadHub." />
</picture>

<picture>
  <source media="(max-width: 600px)" srcset="docs/readme/tech-constellation-mobile.svg">
  <img src="docs/readme/tech-constellation.svg" width="100%" alt="ThreadHub technology constellation: Backend (PHP 8.3, PDO, Composer, PHPMailer), Database (MariaDB InnoDB, 16 tables, FULLTEXT + LIKE fallback), Frontend (Vanilla JS, HTML5, CSS Tokens, Living Thread SVG), Media (GD, finfo gate, 730 GIFs, Emoji Mart), Security (Argon2id, CSRF, Rate Limiter, CSP, SHA-256 reset), and Testing/Ops (PHPUnit, Playwright HTTP, XAMPP, Mailpit, Apache)." />
</picture>

<br/>

<picture>
  <source media="(max-width: 600px)" srcset="docs/readme/title-05-mobile.svg">
  <img src="docs/readme/title-05.svg" width="100%" alt="05 Capabilities and Operations — Engineered to deploy cleanly." />
</picture>

<picture>
  <source media="(max-width: 600px)" srcset="docs/readme/capabilities-matrix-mobile.svg">
  <img src="docs/readme/capabilities-matrix.svg" width="100%" alt="Complete capability matrix across Discussions and Discovery, Replies and Rich Media, Identity and Moderation, and Themes and Hardening." />
</picture>

<a id="local-setup"></a>

<picture>
  <source media="(max-width: 600px)" srcset="docs/readme/setup-deploy-mobile.svg">
  <img src="docs/readme/setup-deploy.svg" width="100%" alt="Local XAMPP and Apache production overview: composer install, php database/init.php, php database/seed.php, and automated unit, integration, and HTTP contract test suites." />
</picture>

<div align="center">

<details>
<summary><sub><b>Genuine application screenshots</b> — 12 unedited desktop &amp; mobile captures off the running PHP 8.3 &amp; MariaDB app</sub></summary>
<br/>

<sub><i>Captured directly from the live Obsidian Bordeaux interface (live forum persists to MariaDB; <a href="https://taha-67.github.io/ThreadHub-Community-Forum/">GitHub Pages preview</a> runs simulated local state).</i></sub>

<br/>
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

<details>
<summary><sub><b>Selectable setup commands, database architecture &amp; complete technical specification</b></sub></summary>
<br/>

<div align="left">

#### Local Setup &amp; Verification Commands

Copy `.env.example` to `.env`, configure the least-privilege `threadhub_app` database account using [`database/app_user.example.sql`](database/app_user.example.sql), and bootstrap the schema:

```sh
composer install
php database/init.php
php database/seed.php
```

- **Local environment &amp; mail**: XAMPP (PHP 8.2+ &amp; MariaDB) pairs with Mailpit (`127.0.0.1:1025` SMTP, `http://127.0.0.1:8025/` web inbox) or `MAIL_DRIVER=capture` (`storage/logs/mail-capture.txt`). `APP_ENV=local` accepts 8-character passwords; production enforces 12-character passwords and sends via AlwaysData TLS SMTP.
- **Verification suites**: run offline unit checks (`php tests/unit_tests.php`), isolated integration tests against `threadhub_v2_test` (`php tests/v2_integration_tests.php`), and HTTP contract checks (`node tests/forum_http.mjs`).
- **Administrator promotion**: grant moderation privileges via `database/promote-admin.php` to feature threads or moderate discussions and replies.

#### Core Architecture &amp; Security Reference

- **Schema &amp; lock order**: `16` normalized InnoDB `utf8mb4` tables verified at boot via `schema_meta.schema_version = '2.0.0'`, explicit UTC (`+00:00`), strict SQL mode, `ON DELETE RESTRICT` user foreign keys, and global ascending row locking (`threads` → `replies` → `users`). Rate limits commit on an isolated PDO connection (`429` throttling).
- **Authentication &amp; uploads**: `THREADHUB_SESSID` (`2h` idle / `24h` absolute), `session_version` invalidation, Argon2id / `b64sha256$` hashing, single-use `SHA-256` fragment resets (`30 min` TTL), session-bound `X-CSRF-Token`, outside-webroot `finfo` + `getimagesize()` + GD re-encoding (`<= 5 MB`), and `public/media.php` (`nosniff`, `CSP: default-src 'none'`).
- **Forum engine details**: `7` topic categories (`General`, `Gaming`, `Anime`, `Web Novels`, `Fitness`, `Comics`, `Tech & Setup`), `5` feed views, Chikari DFS trees (`4` desktop / `2` mobile depth caps, `[deleted comment]` ancestor retention + leaf pruning), `+50`/`+20` XP rules with cooldowns/clawbacks, `6` idempotent badges, `8` handle color tints (`14-day` rename cooldown), `730` bundled GIFs, Emoji Mart, and seeded demo catalog (`20` authors, `112` discussions, `118` active replies + `2` deleted parents in `community-demo.json`).

[XAMPP local setup](docs/FRONTEND_HANDOFF.md#local-development-in-xampp) · [Verification commands](docs/FRONTEND_HANDOFF.md#verification) · [Apache production deploy](docs/BACKEND.md#11-deploy-on-apache-and-php) · [Backend guide](docs/BACKEND.md) · [API &amp; DTO contracts](docs/BACKEND_INTEGRATION.md) · [Demo sources](docs/COMMUNITY_DEMO.md)

</div>

</details>

</div>

<br/>

<picture>
  <source media="(max-width: 600px)" srcset="docs/readme/title-06-mobile.svg">
  <img src="docs/readme/title-06.svg" width="100%" alt="06 Specification and Artifacts — Documented end to end." />
</picture>

<picture>
  <source media="(max-width: 600px)" srcset="docs/readme/docs-showcase-mobile.svg">
  <img src="docs/readme/docs-showcase.svg" width="100%" alt="Verified engineering artifacts: SRS v1 Specification (20 functional and 8 NFR specs), Engineering Report v2, Service and DTO Reference, and Release v2.0.0 Asset Licensing." />
</picture>

<p align="center">
  <a href="SRS/SRS_ThreadHub_v1.pdf"><img src="https://img.shields.io/badge/SRS_v1-PDF_Spec-8E1F36?style=for-the-badge&labelColor=080305&logoColor=F3ECEE&logo=adobeacrobatreader" alt="Software Requirements Specification PDF" /></a>
  <a href="Report/ThreadHub_Project_Report_v2.pdf"><img src="https://img.shields.io/badge/Report_v2-Engineering_PDF-5E1225?style=for-the-badge&labelColor=080305&logoColor=F3ECEE&logo=bookstack" alt="Engineering Report v2 PDF" /></a>
  <a href="docs/BACKEND.md"><img src="https://img.shields.io/badge/Reference-Backend_&_API-5E1225?style=for-the-badge&labelColor=080305&logoColor=F3ECEE&logo=markdown" alt="Backend and API reference" /></a>
  <a href="frontend/prototype/shared/ASSET_LICENSING.md"><img src="https://img.shields.io/badge/Notices-Asset_Licensing-3A0B17?style=for-the-badge&labelColor=080305&logoColor=F3ECEE&logo=opensourceinitiative" alt="Third-party asset licenses and credits" /></a>
</p>

<div align="center">

<sub>
  <a href="SRS/SRS_ThreadHub_v1.docx">SRS v1 (DOCX)</a> &nbsp;·&nbsp;
  <a href="Report/ThreadHub_Project_Report_v2.docx">Engineering Report v2 (DOCX)</a> &nbsp;·&nbsp;
  <a href="docs/BACKEND_INTEGRATION.md">API &amp; DTO Contracts</a> &nbsp;·&nbsp;
  <a href="https://github.com/Taha-67/ThreadHub-Community-Forum/releases/tag/v2.0.0">Release v2.0.0</a> &nbsp;·&nbsp;
  <a href="composer.lock">composer.lock</a>
</sub>

<br/>
<br/>

<a href="https://threadhub.alwaysdata.net/">
  <img src="docs/readme/footer-threadhub.svg" width="100%" alt="ThreadHub — Where ideas connect. Discussions branch." />
</a>

</div>
