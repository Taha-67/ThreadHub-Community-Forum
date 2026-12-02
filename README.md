<h1><img src="docs/readme/feed-header.svg" alt="ThreadHub · Project documentation" width="896"></h1>

<table>
<tbody><tr><td>
<h2><img src="docs/readme/pinned.svg" alt="Pinned — ThreadHub" width="896"></h2>
<p>ThreadHub is a community discussion board built for Project 06, the PHP mini project for BCA Semester V at Bhawanipur Global Campus. Its Obsidian Bordeaux interface uses HTML, CSS and JavaScript. The integrated application uses PHP sessions and PDO with MariaDB or MySQL.</p>
<p><a href="https://taha-67.github.io/ThreadHub-Community-Forum/">Open the static preview</a> · <a href="SRS/SRS_ThreadHub_v1.docx">Read the approved SRS</a> · <a href="docs/SRS_VERIFICATION.md">Review the verification matrix</a></p>
<p>The GitHub Pages preview runs on demonstration data in the browser. Run the PHP application locally or on a PHP host to use database-backed accounts, posts and notifications.</p>
</td></tr></tbody>
</table>

<table>
<tbody><tr><td>
<h2><img src="docs/readme/interface.svg" alt="Interface &amp; Functionality" width="896"></h2>
<picture>
  <source media="(max-width: 600px)" srcset="docs/readme/mobile-replies.webp">
  <img src="docs/readme/desktop-feed.webp" alt="Integrated ThreadHub forum in the OLED theme" width="896">
</picture>
<p>Captured from the PHP application with the demonstration dataset. <a href="docs/COMMUNITY_DEMO.md">Demo content and sources</a> · <a href="docs/readme/desktop-feed.webp">Desktop discussion feed</a> · <a href="docs/readme/mobile-replies.webp">Mobile nested replies</a></p>
<ul>
  <li><strong>Browse and discover.</strong> Browse seven categories, search discussions, filter by tag or solved status, and sort the feed.</li>
  <li><strong>Participate.</strong> Create, edit and manage posts. Follow nested reply branches, vote, save discussions and mark threads solved. Add images, emoji and GIFs from a bundled library.</li>
  <li><strong>Manage an account.</strong> Register, sign in or recover a password. Edit your public profile, review your post history, receive notifications and save theme and layout preferences. Administrators can feature and moderate posts.</li>
</ul>
<p>The bundled GIF picker is the approved variation from the external GIF provider in the SRS. See the <a href="frontend/prototype/shared/ASSET_LICENSING.md">GIF and emoji sources and licenses</a>.</p>
</td></tr></tbody>
</table>

<table>
<tbody><tr><td>
<h2><img src="docs/readme/development.svg" alt="Installation &amp; Development" width="896"></h2>
<h3>Run the PHP application</h3>
<ol>
  <li>Install PHP 8.3 with PDO MySQL, fileinfo, mbstring and GD, plus Composer and MariaDB 10.11 or MySQL 8.0.16+. XAMPP can provide Apache, PHP and MariaDB on Windows.</li>
  <li>Run <code>composer install</code>. Copy <a href=".env.example"><code>.env.example</code></a> to <code>.env</code>, set <code>APP_URL</code> to your site's origin and configure the database connection. Provision the dedicated runtime account using the <a href="database/app_user.example.sql">grant template</a>.</li>
  <li>For a fresh database, run <code>php database/init.php</code> with maintenance credentials. This applies the baseline schema and the forum migration. Back up an existing v2 database before applying <a href="database/migrations/001_forum.sql"><code>001_forum.sql</code></a>. The <a href="docs/FRONTEND_HANDOFF.md">integration handoff</a> covers the optional dataset import.</li>
  <li>Point Apache's document root at <code>public/</code>, enable <code>mod_rewrite</code> and allow <a href="public/.htaccess"><code>public/.htaccess</code></a>. Open the origin configured in <code>APP_URL</code>. For local recovery mail, configure Mailpit on SMTP port <code>1025</code> and open its inbox on port <code>8025</code>.</li>
</ol>
<h3>Architecture and tests</h3>
<p><code>public/</code> serves the routes, API and production browser store. <code>src/</code> contains the PHP services, <code>database/</code> holds schema and migration tools, and the shared UI lives in <code>frontend/prototype/</code>.</p>
<p><code>php</code> <code>tests/unit_tests.php</code><br>
<code>php</code> <code>tests/v2_integration_tests.php</code><br>
<code>node</code> <code>tests/forum_http.mjs</code></p>
<p>Configure the database and HTTP suites for <code>threadhub_v2_test</code> before running them. The integration suite resets its fixtures. The <a href="docs/FRONTEND_HANDOFF.md#verification">test setup</a> lists the router command and Mailpit requirements.</p>
<h3>Deploy the integrated forum</h3>
<p>Use a PHP host with HTTPS, a canonical <code>APP_URL</code>, secure session cookies, TLS SMTP and writable runtime storage outside <code>public/</code>. Set production configuration through private environment variables. To promote a registered member, run <code>php</code> <code>database/promote-admin.php</code> <code>&lt;username&gt;</code> from the server CLI.</p>
<p><a href="docs/BACKEND.md#11-deploy-on-apache-and-php">Apache deployment</a> · <a href="docs/BACKEND.md">Backend and database</a> · <a href="docs/BACKEND_INTEGRATION.md">API integration</a> · <a href="frontend/prototype/README.md">Static prototype</a></p>
</td></tr></tbody>
</table>
