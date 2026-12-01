<?php

declare(strict_types=1);

/**
 * ThreadHub Neon v2.0.0 — Comprehensive Integration & Regression Suite (T-01..T-24).
 *
 * Strictly targets an isolated v2 test database:
 *   THREADHUB_V2_TEST_DB=threadhub_v2_test
 *   THREADHUB_V2_TEST_USER=threadhub_app
 *   THREADHUB_V2_TEST_PASS=<password>
 *
 * Refuses threadhub_db, threadhub_test, threadhub_v2, forum_db, and system schemas.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\AuthenticationException;
use ThreadHub\AuthorizationException;
use ThreadHub\ConflictException;
use ThreadHub\Core\Mailer;
use ThreadHub\Database;
use ThreadHub\IncompatibleSchemaException;
use ThreadHub\NotFoundException;
use ThreadHub\RateLimitException;
use ThreadHub\Security\Escape;
use ThreadHub\Security\PasswordHasher;
use ThreadHub\Security\RateLimiter;
use ThreadHub\Security\Session;
use ThreadHub\Security\Validator;
use ThreadHub\Services\AuthService;
use ThreadHub\Services\BadgeService;
use ThreadHub\Services\CategoryService;
use ThreadHub\Services\MediaService;
use ThreadHub\Services\PasswordResetService;
use ThreadHub\Services\PreferencesService;
use ThreadHub\Services\ProfileService;
use ThreadHub\Services\ReplyService;
use ThreadHub\Services\ReputationService;
use ThreadHub\Services\SearchService;
use ThreadHub\Services\StatsService;
use ThreadHub\Services\ThreadService;
use ThreadHub\Services\VoteSaveService;
use ThreadHub\ValidationException;

$dbName = trim((string) (getenv('THREADHUB_V2_TEST_DB') ?: ''));
$dbUser = trim((string) (getenv('THREADHUB_V2_TEST_USER') ?: ''));
$dbPass = (string) (getenv('THREADHUB_V2_TEST_PASS') ?: '');
$dbHost = trim((string) (getenv('THREADHUB_V2_TEST_HOST') ?: '127.0.0.1'));
$dbPort = (int) (getenv('THREADHUB_V2_TEST_PORT') ?: 3306);

if ($dbName === '' || $dbUser === '') {
    fwrite(STDERR, "Set THREADHUB_V2_TEST_DB=threadhub_v2_test and THREADHUB_V2_TEST_USER=threadhub_app.\n");
    exit(2);
}

$forbiddenDbs = ['threadhub_db', 'threadhub_test', 'threadhub_v2', 'forum_db', 'mysql', 'information_schema', 'performance_schema', 'sys'];
if (in_array(strtolower($dbName), $forbiddenDbs, true) || strtolower($dbName) !== 'threadhub_v2_test') {
    fwrite(STDERR, "Refusing to run v2 integration tests against '{$dbName}'. Only 'threadhub_v2_test' is permitted.\n");
    exit(2);
}

$phpExe = PHP_BINARY !== '' ? PHP_BINARY : 'C:\\xampp\\php\\php.exe';
$rootDir = dirname(__DIR__);

$tmpStorage = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'th_v2test_' . bin2hex(random_bytes(4));
mkdir($tmpStorage . '/uploads', 0750, true);
mkdir($tmpStorage . '/logs', 0750, true);
mkdir($tmpStorage . '/sessions', 0750, true);

$appOverrides = [
    'app' => [
        'env' => 'local',
        'debug' => false,
        'timezone' => 'UTC',
        'url' => 'http://127.0.0.1:18925',
        'base_path' => '',
    ],
    'db' => [
        'host' => $dbHost,
        'port' => $dbPort,
        'database' => $dbName,
        'username' => $dbUser,
        'password' => $dbPass,
        'require_schema_version' => '2.0.0',
    ],
    'session' => [
        'save_path' => $tmpStorage . '/sessions',
    ],
    'media' => [
        'storage_dir' => $tmpStorage . '/uploads',
    ],
    'mail' => [
        'driver' => 'mailpit',
        'host' => '127.0.0.1',
        'port' => 1025,
    ],
    'security' => [
        'rate_limits' => [
            'login' => [
                'max_attempts' => 4,
                'window_seconds' => 300,
                'lockout_seconds' => 30,
                'max_lockout_seconds' => 120,
                'ip_max_attempts' => 25,
            ],
            'forgot_password' => [
                'max_attempts' => 5,
                'window_seconds' => 300,
                'lockout_seconds' => 30,
                'max_lockout_seconds' => 120,
                'ip_max_attempts' => 25,
            ],
            'thread_create' => [
                'max_attempts' => 100,
                'window_seconds' => 3600,
                'lockout_seconds' => 60,
                'max_lockout_seconds' => 600,
                'ip_max_attempts' => 200,
            ],
            'reply_create' => [
                'max_attempts' => 100,
                'window_seconds' => 3600,
                'lockout_seconds' => 30,
                'max_lockout_seconds' => 300,
                'ip_max_attempts' => 200,
            ],
        ],
    ],
];

$app = App::boot($appOverrides, false);
$database = $app->database();
$pdo = $app->pdo();

function resetV2TestTables(PDO $pdo): void
{
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ([
        'rate_limits',
        'notifications',
        'community_imports',
        'user_badges',
        'reputation_events',
        'password_reset_tokens',
        'reply_votes',
        'thread_votes',
        'saved_posts',
        'replies',
        'threads',
        'user_preferences',
        'users',
    ] as $tbl) {
        $pdo->exec("DELETE FROM `{$tbl}`");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

function unusedLoopbackPort(): int
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    if ($socket === false) {
        throw new RuntimeException('Could not reserve a local test port.');
    }
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    return (int) substr(strrchr($address, ':'), 1);
}

resetV2TestTables($pdo);

$passed = 0;
$failed = 0;

function v2Check(string $name, callable $fn): void
{
    global $passed, $failed;
    $t0 = hrtime(true);
    try {
        $fn();
        $ms = (hrtime(true) - $t0) / 1_000_000;
        $passed++;
        echo sprintf("[PASS] %s (%.1f ms)\n", $name, $ms);
    } catch (Throwable $e) {
        $ms = (hrtime(true) - $t0) / 1_000_000;
        $failed++;
        echo sprintf("[FAIL] %s (%.1f ms): %s\n", $name, $ms, $e->getMessage());
    }
}

function assertEq(mixed $expected, mixed $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(($msg !== '' ? $msg . ': ' : '') . 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function assertCond(bool $cond, string $msg): void
{
    if (!$cond) {
        throw new RuntimeException($msg);
    }
}

function assertThrows(string $expectedClass, callable $fn, string $msg = ''): Throwable
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $expectedClass) {
            return $e;
        }
        throw new RuntimeException(($msg !== '' ? $msg . ': ' : '') . "Expected {$expectedClass}, got " . get_class($e) . ": {$e->getMessage()}");
    }
    throw new RuntimeException(($msg !== '' ? $msg . ': ' : '') . "Expected {$expectedClass}, nothing thrown.");
}

/**
 * @return array{exit: int, stdout: string, stderr: string}
 */
function runSubprocess(string $cmd, array $env = []): array
{
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open($cmd, $descriptors, $pipes, dirname(__DIR__), $env === [] ? null : array_merge(getenv(), $env));
    if (!is_resource($proc)) {
        throw new RuntimeException('Failed to start the PHP subprocess.');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]) ?: '';
    $stderr = stream_get_contents($pipes[2]) ?: '';
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($proc);
    return ['exit' => $exit, 'stdout' => $stdout, 'stderr' => $stderr];
}

/**
 * @return array{status: int, headers: array<string, list<string>>, body: string}
 */
function rawHttpRequest(string $host, int $port, string $path, array $headers = []): array
{
    $fp = @fsockopen($host, $port, $errno, $errstr, 3.0);
    if (!is_resource($fp)) {
        throw new RuntimeException("HTTP connect failed to {$host}:{$port}: {$errstr} ({$errno})");
    }
    stream_set_timeout($fp, 5);
    $req = "GET {$path} HTTP/1.1\r\nHost: {$host}:{$port}\r\nConnection: close\r\n";
    foreach ($headers as $k => $v) {
        $req .= "{$k}: {$v}\r\n";
    }
    $req .= "\r\n";
    fwrite($fp, $req);
    $raw = stream_get_contents($fp) ?: '';
    fclose($fp);

    $parts = explode("\r\n\r\n", $raw, 2);
    $head = $parts[0] ?? '';
    $body = $parts[1] ?? '';
    $lines = explode("\r\n", $head);
    $statusLine = array_shift($lines) ?: '';
    preg_match('#^HTTP/\S+\s+(\d{3})#', $statusLine, $m);
    $status = isset($m[1]) ? (int) $m[1] : 0;

    $hdrs = [];
    foreach ($lines as $line) {
        $pos = strpos($line, ':');
        if ($pos === false) {
            continue;
        }
        $name = strtolower(trim(substr($line, 0, $pos)));
        $val = trim(substr($line, $pos + 1));
        $hdrs[$name][] = $val;
    }

    return ['status' => $status, 'headers' => $hdrs, 'body' => $body];
}

function tinyPngBytes(): string
{
    $raw = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true);
    assertCond(is_string($raw), 'Valid test PNG');
    return $raw;
}

function tinyGifBytes(): string
{
    $raw = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', true);
    assertCond(is_string($raw), 'Valid test GIF');
    return $raw;
}

$rateLimiter = $app->rateLimiter();
$mailer = $app->mailer();
$auth = $app->auth();
$passwordReset = $app->passwordReset();
$categories = $app->categories();
$media = new MediaService($app->config(), requireHttpUpload: false);
$reputation = $app->reputation();
$badges = $app->badges();
$threads = new ThreadService($pdo, $app->config(), $categories, $media, $reputation, $badges, $rateLimiter);
$replies = new ReplyService($pdo, $app->config(), $media, $reputation, $badges, $rateLimiter);
$votes = $app->votes();
$profiles = new ProfileService($pdo, $app->config(), $media, $threads, $badges);
$prefs = $app->preferences();
$search = new SearchService($pdo, $app->config(), $threads);
$stats = $app->stats();

$state = [];

// Schema & UTC baseline guard
v2Check('Baseline: UTC (+00:00), schema_version=2.0.0, and legacy DB IncompatibleSchemaException (503)', function () use ($pdo, $database, $appOverrides): void {
    $tz = (string) $pdo->query('SELECT @@session.time_zone')->fetchColumn();
    assertEq('+00:00', $tz, 'Main PDO must enforce +00:00 UTC');
    $rlTz = (string) $database->rateLimitPdo()->query('SELECT @@session.time_zone')->fetchColumn();
    assertEq('+00:00', $rlTz, 'RateLimit PDO must enforce +00:00 UTC');
    $database->assertCompatibleSchema('2.0.0');

    // Verify IncompatibleSchemaException when pointing at a non-v2 DB (read-only check)
    $badDbConfig = $appOverrides;
    $badDbConfig['db']['database'] = 'threadhub_db';
    $ex = assertThrows(IncompatibleSchemaException::class, function () use ($badDbConfig): void {
        $badApp = App::boot($badDbConfig, false);
        $badApp->pdo();
    });
    assertEq(503, $ex->getStatusCode());
});

// T-01..T-03: Auth, DB rate_limits throttling, session regeneration & session_version, Thread CRUD, XSS/SQLi
v2Check('T-01..T-03: Registration, login, DB rate_limits throttle, session_version, thread CRUD, XSS/SQLi', function () use ($auth, $threads, $pdo, &$state, $phpExe, $tmpStorage, $appOverrides): void {
    $_SESSION = [];
    $state['alice'] = $auth->register('alice_dev', 'Alice@Example.test', 'SuperSecure123!', 'SuperSecure123!', 'Alice Mercer');
    $state['bob'] = $auth->register('bob_tester', 'bob@example.test', 'AnotherSecure123!', 'AnotherSecure123!', 'Bob Vance');
    $state['charlie'] = $auth->register('charlie_ops', 'charlie@example.test', 'ThirdSecure123!', 'ThirdSecure123!', 'Charlie Sato');

    assertEq('Alice Mercer', $state['alice']['display_name']);
    assertThrows(ValidationException::class, fn () => $auth->register('alice_dev', 'other@example.test', 'SuperSecure123!', 'SuperSecure123!'));
    assertThrows(ValidationException::class, fn () => $auth->register('shortpw_u', 'short@example.test', 'TooShort11!', 'TooShort11!'));

    $logged = $auth->login('alice@example.test', 'SuperSecure123!', '10.0.0.10', true);
    assertEq($state['alice']['id'], $logged['id']);
    assertEq('alice_dev', $_SESSION['username'] ?? null);
    assertEq(1, $_SESSION['session_version'] ?? null);
    assertCond($auth->currentUser() !== null, 'currentUser active while session_version matches');

    // Verify real session_regenerate_id(true) rotates session ID in clean PHP process
    $regenScript = $tmpStorage . '/test_regen.php';
    file_put_contents($regenScript, sprintf(
        '<?php require %s; $app = ThreadHub\App::boot(%s, false); ThreadHub\Security\Session::start($app->config()); $id1 = session_id(); ThreadHub\Security\Session::regenerateAfterAuth(%d, 1, "alice_dev"); $id2 = session_id(); echo json_encode([$id1, $id2, $_SESSION["user_id"] ?? null]);',
        var_export(dirname(__DIR__) . '/src/bootstrap.php', true),
        var_export($appOverrides, true),
        (int) $state['alice']['id']
    ));
    $sub = runSubprocess('"' . $phpExe . '" "' . $regenScript . '"');
    @unlink($regenScript);
    assertEq(0, $sub['exit'], 'Session regen subprocess exited 0: ' . $sub['stderr']);
    $regenData = json_decode(trim($sub['stdout']), true);
    assertCond(is_array($regenData) && $regenData[0] !== '' && $regenData[1] !== '' && $regenData[0] !== $regenData[1], 'Session ID must regenerate on auth');

    // session_version bump invalidates active session
    $pdo->prepare('UPDATE users SET session_version = session_version + 1 WHERE id = ?')->execute([(int) $state['alice']['id']]);
    assertEq(null, $auth->currentUser(), 'Session must invalidate when DB session_version increments');
    assertEq(null, $_SESSION['user_id'] ?? null, 'Stale session user_id must be cleared');

    // Restore alice session cleanly
    $auth->login('alice_dev', 'SuperSecure123!', '10.0.0.10', true);

    // Login throttling via DB rate_limits
    for ($i = 0; $i < 4; $i++) {
        assertThrows(AuthenticationException::class, fn () => $auth->login('alice_dev', 'WrongPassword99!', '10.0.0.99', false));
    }
    $rlRow = $pdo->query("SELECT attempts, locked_until FROM rate_limits WHERE action = 'login' AND locked_until IS NOT NULL LIMIT 1")->fetch();
    assertCond(is_array($rlRow) && (int) $rlRow['attempts'] >= 4, 'rate_limits row must record lockout in DB');
    assertThrows(RateLimitException::class, fn () => $auth->login('alice_dev', 'SuperSecure123!', '10.0.0.99', false));

    // Thread CRUD + XSS/SQLi + ownership + solved + single session view
    $aliceId = (int) $state['alice']['id'];
    $bobId = (int) $state['bob']['id'];
    $state['t1'] = $threads->createThread($aliceId, [
        'title' => "SQLi test ' OR 1=1 -- 🎉",
        'category_id' => 2,
        'content' => '<script>alert("xss")</script> Detailed body content with emoji 🚀 for testing.',
    ]);
    $t1Id = (int) $state['t1']['id'];
    assertCond(str_contains(Escape::html($state['t1']['content']), '&lt;script&gt;'), 'XSS payload escaped on output');

    $v1 = $threads->getThread($t1Id, $aliceId, true);
    assertEq(1, $v1['views']);
    $v2 = $threads->getThread($t1Id, $aliceId, true);
    assertEq(1, $v2['views'], 'Second view in same session must not increment');

    assertThrows(AuthorizationException::class, fn () => $threads->updateThread($t1Id, $bobId, [
        'title' => 'Hijack attempt title',
        'category_id' => 1,
        'content' => 'Unauthorized edit content.',
    ]));
    assertThrows(AuthorizationException::class, fn () => $threads->setSolved($t1Id, $bobId, true));
    assertEq(true, $threads->setSolved($t1Id, $aliceId, true)['is_solved']);
    assertEq(false, $threads->setSolved($t1Id, $aliceId, false)['is_solved']);
});

// T-04..T-06 & T-09: Replies, cross-thread rejection, deleted parent, votes, saved posts, upload security
v2Check('T-04..T-06, T-09: Nested replies, cross-thread reject, votes +1/-1/0, saved posts, upload rejections', function () use ($threads, $replies, $votes, $media, $pdo, $tmpStorage, &$state): void {
    $aliceId = (int) $state['alice']['id'];
    $bobId = (int) $state['bob']['id'];
    $t1Id = (int) $state['t1']['id'];
    $t2 = $threads->createThread($bobId, [
        'title' => 'Secondary Thread For Cross Check',
        'category_id' => 1,
        'content' => 'Secondary thread content exceeding minimum length cleanly.',
    ]);
    $t2Id = (int) $t2['id'];

    $r1 = $replies->createReply($t1Id, $aliceId, ['content' => 'Root reply comment text']);
    $r2 = $replies->createReply($t1Id, $bobId, ['parent_id' => $r1['id'], 'content' => 'Child reply text']);
    $r3 = $replies->createReply($t1Id, $aliceId, ['parent_id' => $r2['id'], 'content' => 'Grandchild reply text']);

    assertThrows(ValidationException::class, fn () => $replies->createReply($t2Id, $bobId, ['parent_id' => $r1['id'], 'content' => 'Cross thread reply']));
    assertThrows(ValidationException::class, fn () => $replies->updateReply((int) $r3['id'], $aliceId, ['parent_id' => $r1['id'], 'content' => 'Reparent attempt']));

    $votes->voteReply($aliceId, (int) $r2['id'], 1);
    $del = $replies->deleteReply((int) $r2['id'], $bobId);
    assertEq('soft_deleted', $del['mode']);
    assertEq(0, (int) $pdo->query('SELECT COUNT(*) FROM reply_votes WHERE reply_id = ' . (int) $r2['id'])->fetchColumn());
    assertThrows(ConflictException::class, fn () => $votes->voteReply($aliceId, (int) $r2['id'], 1));

    $tree = $replies->getThreadReplies($t1Id, $aliceId, 'oldest');
    assertEq(3, $tree['total_nodes']);
    assertEq(2, $tree['active_count']);
    assertEq(true, $tree['tree'][0]['children'][0]['is_deleted']);
    assertEq($r3['id'], $tree['tree'][0]['children'][0]['children'][0]['id']);

    // Vote switching +1 -> -1 -> remove
    assertEq(1, $votes->voteThread($bobId, $t1Id, 1)['score']);
    assertEq(-1, $votes->voteThread($bobId, $t1Id, -1)['score']);
    assertEq(0, $votes->voteThread($bobId, $t1Id, -1)['score']);

    // Saved posts private per user
    assertEq(true, $votes->toggleSave($bobId, $t1Id)['is_saved']);
    assertEq(1, count($threads->getSavedThreads($bobId)['items']));
    assertEq(0, count($threads->getSavedThreads($aliceId)['items']));
    assertEq(false, $votes->toggleSave($bobId, $t1Id)['is_saved']);

    // Upload security: shell.php.jpg, HTML, remote HTTP GIF, unapproved host, valid HTTPS giphy
    $badPhp = $tmpStorage . '/shell.php.jpg';
    file_put_contents($badPhp, '<?php echo "pwn"; ?>');
    assertThrows(ValidationException::class, fn () => $media->storeUpload(['name' => 'shell.php.jpg', 'tmp_name' => $badPhp, 'error' => UPLOAD_ERR_OK]));

    $badHtml = $tmpStorage . '/xss.html';
    file_put_contents($badHtml, '<html><script>alert(1)</script></html>');
    assertThrows(ValidationException::class, fn () => $media->storeUpload(['name' => 'xss.html', 'tmp_name' => $badHtml, 'error' => UPLOAD_ERR_OK]));

    assertThrows(ValidationException::class, fn () => $media->validateRemoteGifUrl('http://media.giphy.com/media/abc/giphy.gif'));
    assertThrows(ValidationException::class, fn () => $media->validateRemoteGifUrl('https://evil.example.com/a.gif'));
    assertEq('https://media.giphy.com/media/abc/giphy.gif', $media->validateRemoteGifUrl('https://media.giphy.com/media/abc/giphy.gif'));
});

// T-10: 7 categories in sort_order, combined category + status=solved + featured=1 + sort=top + 20/page pagination
v2Check('T-10: 7 categories in sort_order and combined category/status=solved/featured=1/sort=top/20-per-page feed', function () use ($categories, $threads, $pdo, &$state): void {
    $cats = $categories->getAll();
    assertEq(7, count($cats));
    $slugs = array_map(static fn (array $c): string => $c['slug'], $cats);
    assertEq(['general', 'gaming', 'anime', 'web-novels', 'fitness', 'comics', 'tech-setup'], $slugs);
    $orders = array_map(static fn (array $c): int => $c['sort_order'], $cats);
    assertEq([1, 2, 3, 4, 5, 6, 7], $orders);

    $bobId = (int) $state['bob']['id'];
    // Insert 23 matching threads in 'gaming' (id=2) with is_solved=1, is_featured=1, varying vote_score,
    // plus distractors (unsolved featured, solved unfeatured, other category)
    $ins = $pdo->prepare('INSERT INTO threads (user_id, category_id, title, content, is_solved, is_featured, vote_score) VALUES (?, ?, ?, ?, ?, ?, ?)');
    for ($i = 1; $i <= 23; $i++) {
        $ins->execute([$bobId, 2, "Gaming Solved Featured #{$i}", "Detailed gaming discussion #{$i}", 1, 1, $i * 3]);
    }
    $ins->execute([$bobId, 2, 'Gaming Unsolved Featured', 'Not solved distractor', 0, 1, 999]);
    $ins->execute([$bobId, 2, 'Gaming Solved Unfeatured', 'Not featured distractor', 1, 0, 999]);
    $ins->execute([$bobId, 3, 'Anime Solved Featured', 'Wrong category distractor', 1, 1, 999]);

    $p1 = $threads->getFeed(['category' => 'gaming', 'status' => 'solved', 'featured' => 1, 'sort' => 'top', 'page' => 1]);
    assertEq(23, $p1['pagination']['total_items']);
    assertEq(20, $p1['pagination']['per_page']);
    assertEq(2, $p1['pagination']['total_pages']);
    assertEq(true, $p1['pagination']['has_next']);
    assertEq(20, count($p1['items']));
    assertEq(69, $p1['items'][0]['vote_score'], 'Top sort puts highest vote_score (69) first');
    assertEq(12, $p1['items'][19]['vote_score'], 'Item 20 should have score 12');

    foreach ($p1['items'] as $item) {
        assertEq('gaming', $item['category']['slug']);
        assertEq(true, $item['is_solved']);
        assertEq(true, $item['is_featured']);
    }

    $p2 = $threads->getFeed(['category' => 'gaming', 'status' => 'solved', 'featured' => 1, 'sort' => 'top', 'page' => 2]);
    assertEq(3, count($p2['items']));
    assertEq(false, $p2['pagination']['has_next']);
    assertEq(3, $p2['items'][2]['vote_score']);
});

// T-11: display_name, Obsidian Bordeaux username_color, changeUsername + wrong pw + reserved + duplicate + 14-day cooldown + session sync
v2Check('T-11: display_name, Obsidian Bordeaux colors, changeUsername password/reserved/duplicate/14d-cooldown/session sync', function () use ($profiles, $auth, $pdo, $tmpStorage, &$state): void {
    $aliceId = (int) $state['alice']['id'];
    $auth->login('alice_dev', 'SuperSecure123!', '10.0.0.10', true);

    $png1 = $tmpStorage . '/av1.png';
    file_put_contents($png1, tinyPngBytes());
    $updated = $profiles->updateOwnProfile($aliceId, [
        'display_name' => 'Alice V2 ✨',
        'bio' => 'Obsidian Bordeaux tester',
        'username_color' => '#EE7D95',
    ], ['tmp_name' => $png1, 'error' => UPLOAD_ERR_OK]);
    assertEq('Alice V2 ✨', $updated['display_name']);
    assertEq('#EE7D95', $updated['username_color']);
    assertCond(is_string($updated['avatar_path']) && is_file($tmpStorage . '/uploads/' . $updated['avatar_path']), 'Avatar stored');

    $updated2 = $profiles->updateOwnProfile($aliceId, ['username_color' => '#90D4B0']);
    assertEq('#90D4B0', $updated2['username_color']);

    // Non-palette color rejected
    assertThrows(ValidationException::class, fn () => $profiles->updateOwnProfile($aliceId, ['username_color' => '#123456']));

    // Wrong password rejected
    assertThrows(ValidationException::class, fn () => $profiles->changeUsername($aliceId, 'alice_renamed', 'WrongPassword123!'));
    // Reserved handle rejected
    assertThrows(ValidationException::class, fn () => $profiles->changeUsername($aliceId, 'admin', 'SuperSecure123!'));
    assertThrows(ValidationException::class, fn () => $profiles->changeUsername($aliceId, 'moderator', 'SuperSecure123!'));
    // Duplicate handle rejected
    assertThrows(ValidationException::class, fn () => $profiles->changeUsername($aliceId, 'bob_tester', 'SuperSecure123!'));

    // Valid username change succeeds & refreshes $_SESSION['username'] & sets username_changed_at
    $renamed = $profiles->changeUsername($aliceId, 'alice_neon', 'SuperSecure123!');
    assertEq('alice_neon', $renamed['username']);
    assertCond($renamed['username_changed_at'] !== null, 'username_changed_at populated');
    assertEq('alice_neon', $_SESSION['username'] ?? null, 'Session username refreshed');

    // Immediate second rename within 14-day cooldown rejected
    assertThrows(ValidationException::class, fn () => $profiles->changeUsername($aliceId, 'alice_neon2', 'SuperSecure123!'));

    // Backdate username_changed_at by 15 days -> allowed again
    $pdo->prepare('UPDATE users SET username_changed_at = DATE_SUB(NOW(), INTERVAL 15 DAY) WHERE id = ?')->execute([$aliceId]);
    $renamed2 = $profiles->changeUsername($aliceId, 'alice_dev', 'SuperSecure123!');
    assertEq('alice_dev', $renamed2['username']);
    assertEq('alice_dev', $_SESSION['username'] ?? null);
});

// T-12: Reputation XP (+50 thread / +20 reply), cooldowns (60s/20s), 24h caps, self-reply=0, own-thread once, idempotency
v2Check('T-12: Reputation XP rules, cooldowns, rolling 24h caps, self-reply, own-thread limit, idempotency', function () use ($auth, $threads, $replies, $reputation, $pdo): void {
    $u1 = $auth->register('rep_author', 'rep_author@example.test', 'SuperSecure123!', 'SuperSecure123!');
    $u2 = $auth->register('rep_replier', 'rep_replier@example.test', 'SuperSecure123!', 'SuperSecure123!');
    $u1Id = (int) $u1['id'];
    $u2Id = (int) $u2['id'];

    // Short title/body thread gives 0 XP
    $shortT = $threads->createThread($u1Id, [
        'title' => 'Short',
        'category_id' => 1,
        'content' => 'Too short',
    ]);
    assertEq(0, (int) $pdo->query("SELECT reputation_xp FROM users WHERE id = {$u1Id}")->fetchColumn());

    // Valid thread #1 gives +50 XP
    $t1 = $threads->createThread($u1Id, [
        'title' => 'Valid Thread Title One',
        'category_id' => 1,
        'content' => 'This content easily exceeds twenty-five non-whitespace characters.',
    ]);
    $t1Id = (int) $t1['id'];
    assertEq(50, (int) $pdo->query("SELECT reputation_xp FROM users WHERE id = {$u1Id}")->fetchColumn());

    // Duplicate idempotency check (uq_rep_source_event)
    $dupXp = $reputation->awardForThread($t1Id, $u1Id, 'Valid Thread Title One', 'This content easily exceeds twenty-five non-whitespace characters.');
    assertEq(0, $dupXp, 'Duplicate awardForThread must return 0');
    assertEq(50, (int) $pdo->query("SELECT reputation_xp FROM users WHERE id = {$u1Id}")->fetchColumn());

    // Immediate 2nd thread hits 60s cooldown -> 0 XP
    $threads->createThread($u1Id, [
        'title' => 'Valid Thread Title Two',
        'category_id' => 1,
        'content' => 'Second valid body exceeding twenty-five non-whitespace characters.',
    ]);
    assertEq(50, (int) $pdo->query("SELECT reputation_xp FROM users WHERE id = {$u1Id}")->fetchColumn(), '60s cooldown blocks XP');

    // Backdate thread_created event by 61s and create threads #2 & #3 -> reach 24h cap (3)
    $pdo->exec("UPDATE reputation_events SET created_at = DATE_SUB(NOW(), INTERVAL 120 MINUTE) WHERE user_id = {$u1Id} AND event_type = 'thread_created'");
    $threads->createThread($u1Id, [
        'title' => 'Valid Thread Title Three',
        'category_id' => 1,
        'content' => 'Third valid body exceeding twenty-five non-whitespace characters.',
    ]);
    assertEq(100, (int) $pdo->query("SELECT reputation_xp FROM users WHERE id = {$u1Id}")->fetchColumn());

    $pdo->exec("UPDATE reputation_events SET created_at = DATE_SUB(NOW(), INTERVAL 60 MINUTE) WHERE user_id = {$u1Id} AND event_type = 'thread_created' ORDER BY id DESC LIMIT 1");
    $threads->createThread($u1Id, [
        'title' => 'Valid Thread Title Four',
        'category_id' => 1,
        'content' => 'Fourth valid body exceeding twenty-five non-whitespace characters.',
    ]);
    assertEq(150, (int) $pdo->query("SELECT reputation_xp FROM users WHERE id = {$u1Id}")->fetchColumn());

    // Backdate cooldown only (5 mins ago), 4th thread_created in 24h must hit daily cap (3) -> 0 XP
    $pdo->exec("UPDATE reputation_events SET created_at = DATE_SUB(NOW(), INTERVAL 5 MINUTE) WHERE user_id = {$u1Id} AND event_type = 'thread_created' ORDER BY id DESC LIMIT 1");
    $threads->createThread($u1Id, [
        'title' => 'Valid Thread Title Five Capped',
        'category_id' => 1,
        'content' => 'Fifth valid body exceeding twenty-five non-whitespace characters.',
    ]);
    assertEq(150, (int) $pdo->query("SELECT reputation_xp FROM users WHERE id = {$u1Id}")->fetchColumn(), '24h cap of 3 threads must block 4th XP');

    // Reply XP tests on $u2Id
    // 1. Short reply -> 0 XP
    $replies->createReply($t1Id, $u2Id, ['content' => 'ok']);
    assertEq(0, (int) $pdo->query("SELECT reputation_xp FROM users WHERE id = {$u2Id}")->fetchColumn());

    // 2. Valid reply -> +20 XP
    $rep1 = $replies->createReply($t1Id, $u2Id, ['content' => 'Helpful detailed reply message here']);
    assertEq(20, (int) $pdo->query("SELECT reputation_xp FROM users WHERE id = {$u2Id}")->fetchColumn());

    // Duplicate idempotency for reply
    assertEq(0, $reputation->awardForReply((int) $rep1['id'], $t1Id, $u2Id, null, 'Helpful detailed reply message here'));
    assertEq(20, (int) $pdo->query("SELECT reputation_xp FROM users WHERE id = {$u2Id}")->fetchColumn());

    // 3. Immediate reply -> 20s cooldown -> 0 XP
    $replies->createReply($t1Id, $u2Id, ['content' => 'Another helpful reply within cooldown']);
    assertEq(20, (int) $pdo->query("SELECT reputation_xp FROM users WHERE id = {$u2Id}")->fetchColumn());

    // Backdate by 30s, then direct self-reply -> 0 XP
    $pdo->exec("UPDATE reputation_events SET created_at = DATE_SUB(NOW(), INTERVAL 30 SECOND) WHERE user_id = {$u2Id} AND event_type = 'reply_created'");
    $replies->createReply($t1Id, $u2Id, ['parent_id' => $rep1['id'], 'content' => 'Direct self-reply should yield zero XP']);
    assertEq(20, (int) $pdo->query("SELECT reputation_xp FROM users WHERE id = {$u2Id}")->fetchColumn(), 'Direct self-reply must yield 0 XP');

    // 4. Own-thread reply XP at most once per thread (u1 replies to u2's reply on u1's thread)
    $u1OwnRep1 = $replies->createReply($t1Id, $u1Id, ['parent_id' => $rep1['id'], 'content' => 'Author thanking replier with details']);
    assertEq(170, (int) $pdo->query("SELECT reputation_xp FROM users WHERE id = {$u1Id}")->fetchColumn(), 'First reply on own thread (to another user) gives +20 XP');
    $pdo->exec("UPDATE reputation_events SET created_at = DATE_SUB(NOW(), INTERVAL 30 SECOND) WHERE user_id = {$u1Id} AND event_type = 'reply_created'");
    $replies->createReply($t1Id, $u1Id, ['parent_id' => $rep1['id'], 'content' => 'Second reply on own thread to another user']);
    assertEq(170, (int) $pdo->query("SELECT reputation_xp FROM users WHERE id = {$u1Id}")->fetchColumn(), 'Second reply on own thread must yield 0 XP');

    // 5. Rolling 24h reply cap (10)
    for ($i = 2; $i <= 10; $i++) {
        $pdo->exec("UPDATE reputation_events SET created_at = DATE_SUB(NOW(), INTERVAL 2 MINUTE) WHERE user_id = {$u2Id} AND event_type = 'reply_created'");
        $replies->createReply($t1Id, $u2Id, ['content' => "Rolling cap reply number {$i} with enough text"]);
    }
    assertEq(200, (int) $pdo->query("SELECT reputation_xp FROM users WHERE id = {$u2Id}")->fetchColumn(), '10 replies = 200 XP');
    $pdo->exec("UPDATE reputation_events SET created_at = DATE_SUB(NOW(), INTERVAL 2 MINUTE) WHERE user_id = {$u2Id} AND event_type = 'reply_created'");
    $replies->createReply($t1Id, $u2Id, ['content' => 'Eleventh reply within 24 hours should yield zero XP']);
    assertEq(200, (int) $pdo->query("SELECT reputation_xp FROM users WHERE id = {$u2Id}")->fetchColumn(), '11th reply in 24h must yield 0 XP');
});

// T-13: Full thread deletion clawback (A +50, B +20, C +20, media unlink, GREATEST >=0, cascades, StatsService)
v2Check('T-13: Thread deletion clawback (-50/-20/-20), GREATEST >=0, cascades, media unlink, StatsService update', function () use ($auth, $threads, $replies, $votes, $stats, $pdo, $tmpStorage): void {
    $uA = $auth->register('claw_a', 'claw_a@example.test', 'SuperSecure123!', 'SuperSecure123!');
    $uB = $auth->register('claw_b', 'claw_b@example.test', 'SuperSecure123!', 'SuperSecure123!');
    $uC = $auth->register('claw_c', 'claw_c@example.test', 'SuperSecure123!', 'SuperSecure123!');
    $aId = (int) $uA['id'];
    $bId = (int) $uB['id'];
    $cId = (int) $uC['id'];

    $img1 = $tmpStorage . '/claw_t.png';
    $img2 = $tmpStorage . '/claw_r.png';
    file_put_contents($img1, tinyPngBytes());
    file_put_contents($img2, tinyPngBytes());

    $t = $threads->createThread($aId, [
        'title' => 'Clawback Test Thread Title',
        'category_id' => 1,
        'content' => 'Thread content long enough to earn fifty reputation XP.',
    ], ['tmp_name' => $img1, 'error' => UPLOAD_ERR_OK]);
    $tid = (int) $t['id'];

    $rb = $replies->createReply($tid, $bId, ['content' => 'Reply from user B earning twenty XP'], ['tmp_name' => $img2, 'error' => UPLOAD_ERR_OK]);
    $rc = $replies->createReply($tid, $cId, ['parent_id' => $rb['id'], 'content' => 'Reply from user C earning twenty XP']);

    assertEq(50, (int) $pdo->query("SELECT reputation_xp FROM users WHERE id = {$aId}")->fetchColumn());
    assertEq(20, (int) $pdo->query("SELECT reputation_xp FROM users WHERE id = {$bId}")->fetchColumn());
    assertEq(20, (int) $pdo->query("SELECT reputation_xp FROM users WHERE id = {$cId}")->fetchColumn());

    // Artificially set uC XP to 5 to verify GREATEST(0, ...) prevents negative/underflow
    $pdo->exec("UPDATE users SET reputation_xp = 5 WHERE id = {$cId}");

    $votes->voteThread($bId, $tid, 1);
    $votes->voteReply($aId, (int) $rb['id'], 1);
    $votes->toggleSave($cId, $tid);

    $tMedia = $tmpStorage . '/uploads/' . $t['media_path'];
    $rMedia = $tmpStorage . '/uploads/' . $rb['media_path'];
    assertCond(is_file($tMedia) && is_file($rMedia), 'Thread & reply media files exist');

    $statsBefore = $stats->getCommunityStats();
    $threads->deleteThread($tid, $aId);
    $statsAfter = $stats->getCommunityStats();

    assertEq(0, (int) $pdo->query("SELECT reputation_xp FROM users WHERE id = {$aId}")->fetchColumn());
    assertEq(0, (int) $pdo->query("SELECT reputation_xp FROM users WHERE id = {$bId}")->fetchColumn());
    assertEq(0, (int) $pdo->query("SELECT reputation_xp FROM users WHERE id = {$cId}")->fetchColumn(), 'GREATEST(0) clamps underflow');
    assertCond(!is_file($tMedia) && !is_file($rMedia), 'Thread & reply media files unlinked');

    assertEq(0, (int) $pdo->query("SELECT COUNT(*) FROM replies WHERE thread_id = {$tid}")->fetchColumn());
    assertEq(0, (int) $pdo->query("SELECT COUNT(*) FROM thread_votes WHERE thread_id = {$tid}")->fetchColumn());
    assertEq(0, (int) $pdo->query("SELECT COUNT(*) FROM saved_posts WHERE thread_id = {$tid}")->fetchColumn());
    assertEq($statsBefore['total_threads'] - 1, $statsAfter['total_threads']);
    assertEq($statsBefore['total_active_replies'] - 2, $statsAfter['total_active_replies']);
});

// T-14: 6 achievement badges, no duplicate user_badges, accurate ProfileService stats
v2Check('T-14: All 6 achievement badges, idempotent user_badges, accurate ProfileService stats', function () use ($auth, $threads, $replies, $votes, $badges, $profiles, $pdo): void {
    $u = $auth->register('badge_hero', 'badge_hero@example.test', 'SuperSecure123!', 'SuperSecure123!');
    $voter = $auth->register('badge_voter', 'badge_voter@example.test', 'SuperSecure123!', 'SuperSecure123!');
    $uid = (int) $u['id'];
    $vid = (int) $voter['id'];

    $t = $threads->createThread($uid, [
        'title' => 'Badge Showcase Thread Title',
        'category_id' => 1,
        'content' => 'Thread content long enough for XP and first-thread badge.',
    ]);
    $tid = (int) $t['id'];
    $threads->setSolved($tid, $uid, true);

    // Add 5 replies on another thread (so all 5 count cleanly without cooldown blocking DB insertion)
    $tOther = $threads->createThread($vid, [
        'title' => 'Other Thread For Active Replier',
        'category_id' => 1,
        'content' => 'Another thread content long enough for XP evaluation.',
    ]);
    for ($i = 1; $i <= 5; $i++) {
        $replies->createReply((int) $tOther['id'], $uid, ['content' => "Badge reply #{$i} content"]);
    }

    // Vote on u's thread -> helpful-voice; boost XP to 500 -> rising-member + veteran-member
    $votes->voteThread($vid, $tid, 1);
    $pdo->exec("UPDATE users SET reputation_xp = 520 WHERE id = {$uid}");

    $earned = $badges->evaluateForUser($uid);
    $earned2 = $badges->evaluateForUser($uid);
    assertEq(6, count($earned), 'All 6 badges earned');
    assertEq(6, count($earned2), 'Re-evaluation produces no duplicates');
    $slugs = array_map(static fn (array $b): string => $b['slug'], $earned);
    assertEq(['first-thread', 'active-replier', 'problem-solver', 'rising-member', 'veteran-member', 'helpful-voice'], $slugs);
    assertEq(6, (int) $pdo->query("SELECT COUNT(*) FROM user_badges WHERE user_id = {$uid}")->fetchColumn());

    $prof = $profiles->getProfileByUsername('badge_hero', $vid);
    assertEq(6, count($prof['badges']));
    assertEq(1, $prof['stats']['thread_count']);
    assertEq(1, $prof['stats']['solved_thread_count']);
    assertEq(5, $prof['stats']['reply_count']);
    assertEq(1, $prof['stats']['thread_score']);
    assertEq(0, $prof['stats']['reply_score']);
    assertEq(1, $prof['stats']['total_score']);
});

// T-15: Recovery through Mailpit, with an isolated account and reset credential.
function recoveryMailToken(string $email, ?string $previous = null): string
{
    for ($attempt = 0; $attempt < 30; $attempt++) {
        $messages = @file_get_contents('http://127.0.0.1:8025/api/v1/messages');
        foreach (json_decode($messages ?: '{}', true)['messages'] ?? [] as $message) {
            if (!in_array($email, array_column($message['To'] ?? [], 'Address'), true)) {
                continue;
            }
            $raw = @file_get_contents('http://127.0.0.1:8025/api/v1/message/' . rawurlencode($message['ID']));
            $text = json_decode($raw ?: '{}', true)['Text'] ?? '';
            if (preg_match('/reset-password\.php#token=([a-f0-9]{64})/', $text, $match) === 1 && $match[1] !== $previous) {
                return $match[1];
            }
        }
        usleep(100000);
    }
    throw new RuntimeException('Mailpit did not capture a recovery link.');
}

v2Check('T-15: PasswordResetService anti-enumeration, SHA-256 hash, no app.log leak, single-use, session_version bump, live 303', function () use ($auth, $passwordReset, $pdo, $tmpStorage, $phpExe, $rootDir): void {
    $handle = 'reset_' . bin2hex(random_bytes(4));
    $email = $handle . '@example.test';
    $u = $auth->register($handle, $email, 'InitialPass123!', 'InitialPass123!');
    $uid = (int) $u['id'];

    // Simulate active authenticated session before reset
    $_SESSION = [];
    $auth->login($handle, 'InitialPass123!', '10.0.0.55', true);
    assertEq($uid, Session::userId());

    $appLog = $rootDir . '/storage/logs/app.log';
    $appLogBeforeLen = is_file($appLog) ? filesize($appLog) : 0;

    $rUnknown = $passwordReset->requestReset('does_not_exist@example.test', '10.0.0.55');
    $rKnown = $passwordReset->requestReset($email, '10.0.0.55');
    assertEq($rUnknown, $rKnown, 'Anti-enumeration requires identical responses');

    $rawToken = recoveryMailToken($email);

    // Confirm raw token NOT stored in DB (only SHA-256 hash)
    $dbRow = $pdo->prepare('SELECT token_hash, used_at FROM password_reset_tokens WHERE user_id = ? ORDER BY id DESC LIMIT 1');
    $dbRow->execute([$uid]);
    $row = $dbRow->fetch();
    assertCond(is_array($row) && $row['token_hash'] === hash('sha256', $rawToken), 'DB stores SHA-256(token) only');
    assertCond($row['token_hash'] !== $rawToken, 'Raw token not stored in DB');

    // Confirm raw token did NOT leak into app.log
    if (is_file($appLog)) {
        $newAppLog = (string) file_get_contents($appLog, false, null, (int) $appLogBeforeLen);
        assertCond(!str_contains($newAppLog, $rawToken), 'Raw token must NEVER appear in app.log');
    }

    // Expired token rejected
    $pdo->prepare('UPDATE password_reset_tokens SET expires_at = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE token_hash = ?')->execute([hash('sha256', $rawToken)]);
    assertEq(false, $passwordReset->verifyToken($rawToken));
    assertThrows(ValidationException::class, fn () => $passwordReset->consumeReset($rawToken, 'BrandNewPass123!', 'BrandNewPass123!'));

    // Request fresh token, verify valid, consume atomically
    $passwordReset->requestReset($email, '10.0.0.56');
    $freshToken = recoveryMailToken($email, $rawToken);
    assertCond(is_string($freshToken) && $freshToken !== $rawToken, 'Fresh token issued');
    assertEq(true, $passwordReset->verifyToken($freshToken));

    // Preserve prior session vars to simulate another client session
    $priorVersion = $_SESSION['session_version'];
    $res = $passwordReset->consumeReset($freshToken, 'BrandNewPass123!', 'BrandNewPass123!');
    assertEq(true, $res['ok']);
    assertEq(null, Session::userId(), 'consumeReset must clear stale authenticated session');

    $newDbVer = (int) $pdo->query("SELECT session_version FROM users WHERE id = {$uid}")->fetchColumn();
    assertEq($priorVersion + 1, $newDbVer, 'session_version must increment on password reset');

    // Prior session fails verification
    $_SESSION['user_id'] = $uid;
    $_SESSION['session_version'] = $priorVersion;
    assertEq(null, $auth->currentUser(), 'Prior session invalidated after session_version bump');

    // Single-use: 2nd consumeReset fails
    assertThrows(ValidationException::class, fn () => $passwordReset->consumeReset($freshToken, 'AnotherNewPass123!', 'AnotherNewPass123!'));

    // New password works
    assertThrows(AuthenticationException::class, fn () => $auth->login($handle, 'InitialPass123!', '10.0.0.57', false));
    $logged = $auth->login($handle, 'BrandNewPass123!', '10.0.0.57', false);
    assertEq($uid, $logged['id']);

    // Live php -S HTTP test on /reset-password.php?token=...
    $port = unusedLoopbackPort();
    $srvCmd = [$phpExe, '-S', '127.0.0.1:' . $port, '-t', $rootDir . DIRECTORY_SEPARATOR . 'public'];
    $srvProc = proc_open($srvCmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $srvPipes, $rootDir);
    assertCond(is_resource($srvProc), 'Spawn php -S for reset-password 303 check');
    try {
        $ready = false;
        for ($i = 0; $i < 25; $i++) {
            $fp = @fsockopen('127.0.0.1', $port, $en, $es, 0.2);
            if (is_resource($fp)) {
                fclose($fp);
                $ready = true;
                break;
            }
            usleep(100000);
        }
        assertCond($ready, 'Live php -S listening on port ' . $port);

        $dummyToken = str_repeat('a', 64);
        $resp = rawHttpRequest('127.0.0.1', $port, '/reset-password.php?token=' . $dummyToken);
        assertEq(303, $resp['status'], 'GET /reset-password.php?token=... must respond 303');
        $loc = $resp['headers']['location'][0] ?? '';
        assertCond($loc !== '' && !str_contains($loc, 'token='), 'Location header must strip ?token=');
        assertEq('no-referrer', $resp['headers']['referrer-policy'][0] ?? '');
        $cc = strtolower($resp['headers']['cache-control'][0] ?? '');
        assertCond(str_contains($cc, 'no-store'), 'Cache-Control must include no-store');
    } finally {
        proc_terminate($srvProc);
        foreach ($srvPipes as $p) {
            if (is_resource($p)) {
                fclose($p);
            }
        }
        proc_close($srvProc);
    }
});

// T-16: 80-byte passphrase b64sha256$ fallback
v2Check('T-16: PasswordHasher b64sha256$ fallback handles 80-byte passphrase without 72-byte bcrypt truncation', function () use ($pdo, $auth): void {
    $pw80 = str_repeat('A', 72) . 'SUFFIX88';
    assertEq(80, strlen($pw80));
    $hash = PasswordHasher::hash($pw80, forceBcryptFallback: true);
    assertCond(str_starts_with($hash, 'b64sha256$'), 'Fallback hash must start with b64sha256$');
    assertCond(PasswordHasher::verify($pw80, $hash), 'Exact 80-byte passphrase must verify');
    assertCond(!PasswordHasher::verify(str_repeat('A', 72), $hash), 'Truncated 72-byte prefix must fail');
    assertCond(!PasswordHasher::verify(str_repeat('A', 72) . 'SUFFIX99', $hash), 'Altered suffix must fail');

    // Insert user directly with b64sha256$ hash and test AuthService::login
    $ins = $pdo->prepare('INSERT INTO users (username, display_name, email, password_hash) VALUES (?, ?, ?, ?)');
    $ins->execute(['pass80_user', 'Pass80 User', 'pass80@example.test', $hash]);

    assertThrows(AuthenticationException::class, fn () => $auth->login('pass80_user', str_repeat('A', 72), '10.0.0.80', false));
    assertThrows(AuthenticationException::class, fn () => $auth->login('pass80_user', str_repeat('A', 72) . 'SUFFIX99', '10.0.0.80', false));
    $okUser = $auth->login('pass80_user', $pw80, '10.0.0.80', false);
    assertEq('pass80_user', $okUser['username']);
});

// T-17: RateLimiter DB isolation (rateLimitPdo unaffected by rolled-back pdo() tx) + HTTP 429
v2Check('T-17: RateLimiter rateLimitPdo() commits independently of rolled-back pdo() tx + HTTP 429', function () use ($database, $rateLimiter, $pdo, $tmpStorage, $phpExe, $rootDir, $appOverrides): void {
    $ident = 'rl_iso_' . bin2hex(random_bytes(3));
    $ip = '10.9.9.9';

    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO users (username, display_name, email, password_hash) VALUES (?, ?, ?, ?)')
        ->execute([$ident, 'Rollback User', $ident . '@example.test', 'x']);
    for ($i = 0; $i < 4; $i++) {
        $rateLimiter->recordFailure('login', $ident, $ip);
    }
    $pdo->rollBack();

    // User rolled back, but rate_limits row committed!
    $uExists = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
    $uExists->execute([$ident]);
    assertEq(0, (int) $uExists->fetchColumn(), 'Main tx user insert rolled back');

    $rlEx = assertThrows(RateLimitException::class, fn () => $rateLimiter->assertAllowed('login', $ident, $ip));
    assertEq(429, $rlEx->getStatusCode());
    assertCond($rlEx->getRetryAfter() > 0, 'Retry-After positive');

    // Verify HTTP 429 + Retry-After via bootstrap exception handler
    $port = unusedLoopbackPort();
    $tmpRouter = $tmpStorage . '/rl_429_endpoint.php';
    file_put_contents($tmpRouter, sprintf(
        '<?php require %s; $_SERVER["HTTP_ACCEPT"] = "application/json"; $app = ThreadHub\App::boot(%s, false); $app->rateLimiter()->assertAllowed("login", %s, %s);',
        var_export($rootDir . '/src/bootstrap.php', true),
        var_export($appOverrides, true),
        var_export($ident, true),
        var_export($ip, true)
    ));
    $srvCmd = [$phpExe, '-S', '127.0.0.1:' . $port, $tmpRouter];
    $srvProc = proc_open($srvCmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $srvPipes, $rootDir);
    assertCond(is_resource($srvProc), 'Spawn php -S for 429 check');
    try {
        $ready = false;
        for ($i = 0; $i < 25; $i++) {
            $fp = @fsockopen('127.0.0.1', $port, $en, $es, 0.2);
            if (is_resource($fp)) {
                fclose($fp);
                $ready = true;
                break;
            }
            usleep(100000);
        }
        assertCond($ready, '429 test server ready');
        $resp = rawHttpRequest('127.0.0.1', $port, '/', ['Accept' => 'application/json']);
        assertEq(429, $resp['status'], 'RateLimitException renders HTTP 429');
        assertCond(isset($resp['headers']['retry-after'][0]) && (int) $resp['headers']['retry-after'][0] > 0, 'Retry-After header present');
    } finally {
        proc_terminate($srvProc);
        foreach ($srvPipes as $p) {
            if (is_resource($p)) {
                fclose($p);
            }
        }
        proc_close($srvProc);
        @unlink($tmpRouter);
    }
});

// T-18: 7-level nested reply chain (depth 0..6), visual depth caps, parent_context, soft-delete + pruning without double-decrement
v2Check('T-18: 7-level nested replies (depth 0..6), visual caps, parent_context, soft-delete & prune without double-decrement', function () use ($auth, $threads, $replies, $pdo): void {
    $u = $auth->register('tree_user', 'tree_user@example.test', 'SuperSecure123!', 'SuperSecure123!');
    $uid = (int) $u['id'];
    $t = $threads->createThread($uid, [
        'title' => 'Seven Level Nested Chain Thread',
        'category_id' => 1,
        'content' => 'Testing 7 levels of nested replies and pruning invariants.',
    ]);
    $tid = (int) $t['id'];

    $chain = [];
    $parentId = null;
    for ($d = 0; $d <= 6; $d++) {
        $r = $replies->createReply($tid, $uid, [
            'parent_id' => $parentId,
            'content' => "Chain node at depth {$d}",
        ]);
        $chain[$d] = (int) $r['id'];
        $parentId = (int) $r['id'];
    }

    $countDb = (int) $pdo->query("SELECT reply_count FROM threads WHERE id = {$tid}")->fetchColumn();
    assertEq(7, $countDb);

    $res = $replies->getThreadReplies($tid, $uid, 'oldest');
    assertEq(7, count($res['flat']));
    for ($d = 0; $d <= 6; $d++) {
        $node = $res['flat'][$d];
        assertEq($d, $node['depth']);
        assertEq(min($d, 4), $node['visual_depth_desktop']);
        assertEq(min($d, 2), $node['visual_depth_mobile']);
        assertEq($d > 4, $node['is_visually_capped_desktop']);
        assertEq($d > 2, $node['is_visually_capped_mobile']);
        if ($d > 0) {
            assertEq($chain[$d - 1], $node['parent_context']['id']);
            assertEq('tree_user', $node['parent_context']['username']);
        } else {
            assertEq(null, $node['parent_context']);
        }
    }

    // Soft-delete at depth 3 -> preserves 4..6 and decrements reply_count once (7 -> 6)
    $del3 = $replies->deleteReply($chain[3], $uid);
    assertEq('soft_deleted', $del3['mode']);
    assertEq(6, (int) $pdo->query("SELECT reply_count FROM threads WHERE id = {$tid}")->fetchColumn());

    $afterSoft = $replies->getThreadReplies($tid, $uid, 'oldest');
    assertEq(7, $afterSoft['total_nodes']);
    assertEq(6, $afterSoft['active_count']);
    assertEq(true, $afterSoft['flat'][3]['is_deleted']);
    assertEq(true, $afterSoft['flat'][4]['parent_context']['is_deleted']);
    assertEq('[deleted]', $afterSoft['flat'][4]['parent_author_username']);

    // Delete descendants 6, 5, 4 bottom-up -> pruning depth 3 placeholder WITHOUT double-decrementing reply_count!
    assertEq('hard_deleted', $replies->deleteReply($chain[6], $uid)['mode']);
    assertEq(5, (int) $pdo->query("SELECT reply_count FROM threads WHERE id = {$tid}")->fetchColumn());
    assertEq('hard_deleted', $replies->deleteReply($chain[5], $uid)['mode']);
    assertEq(4, (int) $pdo->query("SELECT reply_count FROM threads WHERE id = {$tid}")->fetchColumn());
    assertEq('hard_deleted', $replies->deleteReply($chain[4], $uid)['mode']);
    assertEq(3, (int) $pdo->query("SELECT reply_count FROM threads WHERE id = {$tid}")->fetchColumn(), 'Pruning depth 3 must NOT double-decrement reply_count');

    $remaining = (int) $pdo->query("SELECT COUNT(*) FROM replies WHERE thread_id = {$tid}")->fetchColumn();
    assertEq(3, $remaining, 'Soft-deleted depth 3 placeholder must be pruned when last descendant is deleted');
});

// T-19: Clipboard data-URI PNG paste + media.php streaming headers + >5MB, shell.php.jpg, traversal rejections
v2Check('T-19: Clipboard data-URI PNG paste, media.php streaming headers, >5MB & traversal rejections', function () use ($media, $tmpStorage, $phpExe, $rootDir, $appOverrides): void {
    $dataUri = 'data:image/png;base64,' . base64_encode(tinyPngBytes());
    $stored = $media->storeClipboardOrUpload(null, $dataUri, 'media', 'media');
    assertCond(is_array($stored) && $stored['kind'] === 'image', 'Clipboard PNG stored');
    assertCond(is_file($tmpStorage . '/uploads/' . $stored['path']), 'Clipboard PNG file exists');

    // Oversized > 5 MB rejected (both clipboard and file)
    $overUri = 'data:image/png;base64,' . base64_encode(str_repeat('X', 5 * 1024 * 1024 + 64));
    assertThrows(ValidationException::class, fn () => $media->storeClipboardOrUpload(null, $overUri));
    $bigFile = $tmpStorage . '/over5mb.png';
    file_put_contents($bigFile, tinyPngBytes() . str_repeat('0', 5 * 1024 * 1024 + 16));
    assertThrows(ValidationException::class, fn () => $media->storeUpload(['name' => 'big.png', 'tmp_name' => $bigFile, 'error' => UPLOAD_ERR_OK]));

    // Traversal rejected
    assertThrows(NotFoundException::class, fn () => $media->streamStoredFile('../config/local.php'));

    // Live HTTP streaming check with nosniff & CSP: default-src 'none'
    $port = unusedLoopbackPort();
    $tmpStream = $tmpStorage . '/stream_media.php';
    file_put_contents($tmpStream, sprintf(
        '<?php require %s; $app = ThreadHub\App::boot(%s, false); $app->media()->streamStoredFile((string) ($_GET["file"] ?? ""));',
        var_export($rootDir . '/src/bootstrap.php', true),
        var_export($appOverrides, true)
    ));
    $srvCmd = [$phpExe, '-S', '127.0.0.1:' . $port, $tmpStream];
    $srvProc = proc_open($srvCmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $srvPipes, $rootDir);
    assertCond(is_resource($srvProc), 'Spawn php -S for media streaming');
    try {
        $ready = false;
        for ($i = 0; $i < 25; $i++) {
            $fp = @fsockopen('127.0.0.1', $port, $en, $es, 0.2);
            if (is_resource($fp)) {
                fclose($fp);
                $ready = true;
                break;
            }
            usleep(100000);
        }
        assertCond($ready, 'Media test server ready');
        $resp = rawHttpRequest('127.0.0.1', $port, '/?file=' . rawurlencode($stored['path']));
        assertEq(200, $resp['status']);
        assertEq('image/png', $resp['headers']['content-type'][0] ?? '');
        assertEq('nosniff', $resp['headers']['x-content-type-options'][0] ?? '');
        assertCond(str_contains($resp['headers']['content-security-policy'][0] ?? '', "default-src 'none'"), 'CSP default-src none present');
        assertCond(strlen($resp['body']) > 0, 'Streamed image body non-empty');
    } finally {
        proc_terminate($srvProc);
        foreach ($srvPipes as $p) {
            if (is_resource($p)) {
                fclose($p);
            }
        }
        proc_close($srvProc);
        @unlink($tmpStream);
    }
});

// T-20: SearchService (@handle, #slug, FULLTEXT multi-word, <3-char pc/ai, punctuation c#/c++, stopword fallback)
v2Check('T-20: SearchService @handle, #slug, FULLTEXT multi-word, <3-char pc/ai, c#/c++, stopword fallback', function () use ($auth, $threads, $search): void {
    $u = $auth->register('search_ninja', 'search_ninja@example.test', 'SuperSecure123!', 'SuperSecure123!', 'Search Ninja');
    $uid = (int) $u['id'];

    $threads->createThread($uid, [
        'title' => 'Building a quiet pc and ai workstation',
        'category_id' => 7,
        'content' => 'Comparing low-noise airflow and local inference latency.',
    ]);
    $threads->createThread($uid, [
        'title' => 'Migrating from c# to c++ memory models',
        'category_id' => 7,
        'content' => 'Deterministic RAII destructors versus managed GC.',
    ]);
    $threads->createThread($uid, [
        'title' => 'How the and for with guide',
        'category_id' => 1,
        'content' => 'Stopword-only title fallback verification thread.',
    ]);
    $threads->createThread($uid, [
        'title' => 'Mechanical Keyboard Acoustics Guide',
        'category_id' => 7,
        'content' => 'Gasket mount plate dampening and switch lube.',
    ]);

    $mRes = $search->search('@search_ninja');
    assertEq('members', $mRes['mode']);
    assertCond(count($mRes['members']) >= 1 && $mRes['members'][0]['username'] === 'search_ninja', '@handle search matches');

    $cRes = $search->search('#tech-setup');
    assertEq('topics', $cRes['mode']);
    assertCond(count($cRes['categories']) === 1 && $cRes['categories'][0]['slug'] === 'tech-setup', '#slug search matches');
    assertCond(count($cRes['threads']) >= 3, '#slug returns tech-setup threads');

    $ftRes = $search->search('Mechanical Acoustics');
    $ftTitles = array_column($ftRes['threads'], 'title');
    assertCond(in_array('Mechanical Keyboard Acoustics Guide', $ftTitles, true), 'Multi-word FULLTEXT matches');

    $pcRes = $search->search('pc');
    $pcTitles = array_column($pcRes['threads'], 'title');
    assertCond(in_array('Building a quiet pc and ai workstation', $pcTitles, true), '<3-char pc fallback matches');

    $aiRes = $search->search('ai');
    $aiTitles = array_column($aiRes['threads'], 'title');
    assertCond(in_array('Building a quiet pc and ai workstation', $aiTitles, true), '<3-char ai fallback matches');

    $csRes = $search->search('c#');
    $csTitles = array_column($csRes['threads'], 'title');
    assertCond(in_array('Migrating from c# to c++ memory models', $csTitles, true), 'Punctuation c# fallback matches');

    $cppRes = $search->search('c++');
    $cppTitles = array_column($cppRes['threads'], 'title');
    assertCond(in_array('Migrating from c# to c++ memory models', $cppTitles, true), 'Punctuation c++ fallback matches');

    $swRes = $search->search('how the and');
    $swTitles = array_column($swRes['threads'], 'title');
    assertCond(in_array('How the and for with guide', $swTitles, true), 'Stopword fallback matches');
});

// T-21: StatsService::getCommunityStats total_community_views, updated_at semantics, PreferencesService::updatePartial
v2Check('T-21: StatsService total_community_views, updated_at NULL until edit, PreferencesService independent flags', function () use ($auth, $threads, $votes, $stats, $prefs, $pdo): void {
    $u = $auth->register('prefs_user', 'prefs_user@example.test', 'SuperSecure123!', 'SuperSecure123!');
    $uid = (int) $u['id'];

    $t = $threads->createThread($uid, [
        'title' => 'UpdatedAt Invariant Thread',
        'category_id' => 1,
        'content' => 'Checking that view/vote/solve leave updated_at NULL.',
    ]);
    $tid = (int) $t['id'];
    assertEq(null, $t['updated_at']);

    $_SESSION = [];
    $threads->getThread($tid, $uid, true);
    $votes->voteThread($uid, $tid, 1);
    $threads->setSolved($tid, $uid, true);
    $afterOps = $threads->getThread($tid, $uid, false);
    assertEq(null, $afterOps['updated_at'], 'updated_at must remain NULL after view/vote/solve');

    $edited = $threads->updateThread($tid, $uid, [
        'title' => 'UpdatedAt Populated After Edit',
        'category_id' => 1,
        'content' => 'Edited content populates updated_at.',
    ]);
    assertCond($edited['updated_at'] !== null && $edited['is_edited'] === true, 'updated_at populates on edit');

    $sumViews = (int) $pdo->query('SELECT COALESCE(SUM(views), 0) FROM threads')->fetchColumn();
    assertEq($sumViews, $stats->getCommunityStats()['total_community_views']);

    // PreferencesService partial updates
    $p0 = $prefs->getForUser($uid);
    assertEq(false, $p0['left_sidebar_collapsed']);
    assertEq(false, $p0['right_sidebar_collapsed']);

    $p1 = $prefs->updatePartial($uid, ['left_sidebar_collapsed' => true]);
    assertEq(true, $p1['left_sidebar_collapsed']);
    assertEq(false, $p1['right_sidebar_collapsed']);

    $p2 = $prefs->updatePartial($uid, ['right_sidebar_collapsed' => true]);
    assertEq(true, $p2['left_sidebar_collapsed']);
    assertEq(true, $p2['right_sidebar_collapsed']);

    $p3 = $prefs->updatePartial($uid, ['left_sidebar_collapsed' => false]);
    assertEq(false, $p3['left_sidebar_collapsed']);
    assertEq(true, $p3['right_sidebar_collapsed']);
});

// T-22: is_featured orthogonal to is_solved; client is_featured=1 ignored/rejected
v2Check('T-22: is_featured orthogonal to is_solved and rejected/ignored from client input', function () use ($auth, $threads, $pdo): void {
    $u = $auth->register('feat_user', 'feat_user@example.test', 'SuperSecure123!', 'SuperSecure123!');
    $uid = (int) $u['id'];

    assertThrows(ValidationException::class, fn () => $threads->createThread($uid, [
        'title' => 'Client Featured Rejected',
        'category_id' => 1,
        'content' => 'Client supplying is_featured=1 on create must be rejected.',
        'is_featured' => 1,
    ]));

    $t = $threads->createThread($uid, [
        'title' => 'Featured Orthogonal Thread',
        'category_id' => 1,
        'content' => 'Testing featured independence from solved toggle.',
    ]);
    $tid = (int) $t['id'];
    assertEq(false, $t['is_featured']);

    // Update attempting to set is_featured=1 must ignore it
    $uRes = $threads->updateThread($tid, $uid, [
        'title' => 'Featured Orthogonal Thread Edited',
        'category_id' => 1,
        'content' => 'Client is_featured=1 ignored on update.',
        'is_featured' => 1,
    ]);
    assertEq(false, $uRes['is_featured']);

    // Server sets is_featured=1; toggling solved preserves is_featured=1
    $pdo->prepare('UPDATE threads SET is_featured = 1 WHERE id = ?')->execute([$tid]);
    $threads->setSolved($tid, $uid, true);
    $row1 = $threads->getThread($tid, $uid, false);
    assertEq(true, $row1['is_solved']);
    assertEq(true, $row1['is_featured']);

    $threads->setSolved($tid, $uid, false);
    $row2 = $threads->getThread($tid, $uid, false);
    assertEq(false, $row2['is_solved']);
    assertEq(true, $row2['is_featured']);
});

// T-23: CLI safety guards (init.php --db=threadhub_db, seed.php --fresh, missing dataset, non-empty DB)
$cliTestEnv = [
    'DB_NAME' => 'threadhub_v2_test',
    'DB_HOST' => $dbHost,
    'DB_PORT' => (string) $dbPort,
    'DB_USER' => $dbUser,
    'DB_PASS' => $dbPass,
];
v2Check('T-23: database CLI honors runtime configuration and protects existing databases', function () use ($phpExe, $rootDir, $tmpStorage, $cliTestEnv): void {
    $verify = runSubprocess('"' . $phpExe . '" "' . $rootDir . '/database/init.php"', $cliTestEnv);
    assertEq(0, $verify['exit'], 'The initializer should use configured environment credentials');
    assertCond(str_contains($verify['stdout'], "Database 'threadhub_v2_test' verified"), 'The initializer should honor DB_NAME');

    $initCmd = '"' . $phpExe . '" "' . $rootDir . '/database/init.php" --db=threadhub_db';
    $r1 = runSubprocess($initCmd);
    assertCond($r1['exit'] !== 0, 'init.php --db=threadhub_db must abort non-zero');

    $freshCmd = '"' . $phpExe . '" "' . $rootDir . '/database/seed.php" --fresh';
    $r2 = runSubprocess($freshCmd);
    assertCond($r2['exit'] !== 0, 'seed.php --fresh must abort non-zero');

    $missingCmd = '"' . $phpExe . '" "' . $rootDir . '/database/seed.php" --db=threadhub_v2_test --dataset="' . $tmpStorage . '/does_not_exist.json"';
    $r3 = runSubprocess($missingCmd);
    assertCond($r3['exit'] !== 0, 'seed.php missing dataset must abort non-zero');

    // Non-empty DB guard
    $minimalJson = $tmpStorage . '/minimal_seed.json';
    file_put_contents($minimalJson, json_encode([
        'users' => [['id' => 1, 'username' => 'tmp_u', 'email' => 'tmp_u@example.test', 'password' => 'SuperSecure123!']],
        'threads' => [['id' => 1, 'user_id' => 1, 'category_id' => 1, 'title' => 'Tmp Title', 'content' => 'Tmp Content']],
    ]));
    $nonEmptyCmd = '"' . $phpExe . '" "' . $rootDir . '/database/seed.php" --dataset="' . $minimalJson . '"';
    $r4 = runSubprocess($nonEmptyCmd, $cliTestEnv);
    @unlink($minimalJson);
    assertCond($r4['exit'] !== 0, 'seed.php into non-empty DB must abort non-zero');
});

// T-24: 1,000-thread feed benchmark (< 2000ms) + seed.php compatibility against ThreadHub-Concepts/shared/
v2Check('T-24: 1,000-thread feed benchmark (<2000ms median) + database/seed.php compatibility with Concepts dataset', function () use ($pdo, $threads, $replies, $tmpStorage, $phpExe, $rootDir, $cliTestEnv): void {
    $benchUserId = (int) $pdo->query('SELECT id FROM users ORDER BY id ASC LIMIT 1')->fetchColumn();
    assertCond($benchUserId > 0, 'Have user for benchmark threads');

    $ins = $pdo->prepare('INSERT INTO threads (user_id, category_id, title, content, views, is_solved, is_featured, vote_score) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $pdo->beginTransaction();
    for ($i = 1; $i <= 1000; $i++) {
        $ins->execute([
            $benchUserId,
            ($i % 7) + 1,
            "Neon Benchmark Thread #{$i}",
            "Synthetic benchmark payload content for Neon v2 feed pagination #{$i}.",
            $i % 500,
            $i % 4 === 0 ? 1 : 0,
            $i % 10 === 0 ? 1 : 0,
            ($i % 50) - 10,
        ]);
    }
    $pdo->commit();

    $timingsMs = [];
    for ($run = 0; $run < 5; $run++) {
        $t0 = hrtime(true);
        $feed = $threads->getFeed(['sort' => 'newest', 'page' => 1], $benchUserId);
        $timingsMs[] = (hrtime(true) - $t0) / 1_000_000;
        assertEq(20, count($feed['items']));
        assertEq(20, $feed['pagination']['per_page']);
    }
    sort($timingsMs);
    $medianMs = $timingsMs[2];
    echo sprintf("       1,000-thread feed median: %.2f ms (runs: %s ms)\n", $medianMs, implode(', ', array_map(fn ($v) => sprintf('%.2f', $v), $timingsMs)));
    assertCond($medianMs < 2000.0, 'Feed median response exceeded 2000 ms');

    // Extract temporary JSON from C:\Projects\ThreadHub-Concepts\shared\ into sys_get_temp_dir()
    $nodeExe = 'C:\\Program Files\\nodejs\\node.exe';
    assertCond(is_file($nodeExe), 'Node.js available for extracting Concepts dataset');

    $extractJs = $tmpStorage . '/extract_concepts.mjs';
    $conceptsJson = $tmpStorage . '/concepts_seed.json';
    file_put_contents($extractJs, <<<'JS'
import fs from 'node:fs';
import {
  CATEGORIES,
  USERNAME_COLOR_PRESETS,
  INITIAL_USERS,
  INITIAL_THREADS,
  INITIAL_REPLIES,
  INITIAL_VOTES_BY_USER,
  INITIAL_SAVES_BY_USER,
} from 'file:///C:/Projects/ThreadHub-Concepts/shared/mock-data.js';

const outPath = process.argv[2];
const colorMap = Object.fromEntries(USERNAME_COLOR_PRESETS.map((c) => [c.id, c.hex]));
const catMap = Object.fromEntries(
  CATEGORIES.filter((c) => c.slug !== 'all').map((c, idx) => [c.id, idx + 1])
);
const userMap = {};
const toMysqlDt = (iso) => {
  if (!iso) return null;
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '2026-11-30 00:00:00';
  return d.toISOString().slice(0, 19).replace('T', ' ');
};

// Precomputed bcrypt hash for 'ConceptDemoPass123!' to seed quickly without Argon2id CPU loop
const demoHash = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

const users = INITIAL_USERS.map((u, idx) => {
  const numId = idx + 1;
  userMap[u.id] = numId;
  return {
    id: numId,
    username: u.handle,
    display_name: u.displayName,
    email: `${u.handle}@threadhub.demo`,
    password_hash: demoHash,
    bio: u.bio,
    username_color: colorMap[u.nameColorId] || '#F3ECEE',
    reputation_xp: 100 + idx * 25,
    created_at: toMysqlDt(u.joinedAt),
  };
});

const threads = INITIAL_THREADS.map((t) => {
  let mediaPath = t.mediaPath || null;
  let mediaKind = t.mediaKind || null;
  if (!mediaPath || mediaPath.length > 2048 || mediaPath.startsWith('data:') || mediaPath.startsWith('../../')) {
    mediaPath = null;
    mediaKind = null;
  } else if (mediaKind === 'gif') {
    mediaKind = 'gif_remote';
  }
  return {
    id: Number(t.id),
    user_id: userMap[t.userId] || 1,
    category_id: catMap[t.categoryId] || 1,
    title: t.title,
    content: t.content,
    media_path: mediaPath,
    media_kind: mediaKind,
    views: Number(t.views || 0),
    is_solved: Boolean(t.isSolved),
    is_featured: Boolean(t.isFeatured),
    created_at: toMysqlDt(t.createdAt),
    updated_at: toMysqlDt(t.updatedAt),
  };
});

const replyIdMap = {};
INITIAL_REPLIES.forEach((r, idx) => {
  replyIdMap[r.id] = idx + 1;
});

const replies = INITIAL_REPLIES.map((r) => {
  const isDeleted = Boolean(r.isDeletedPlaceholder);
  let mediaPath = isDeleted ? null : (r.mediaPath || null);
  let mediaKind = isDeleted ? null : (r.mediaKind || null);
  if (!mediaPath || mediaPath.length > 2048 || mediaPath.startsWith('data:') || mediaPath.startsWith('../../')) {
    mediaPath = null;
    mediaKind = null;
  } else if (mediaKind === 'gif') {
    mediaKind = 'gif_remote';
  }
  return {
    id: replyIdMap[r.id],
    thread_id: Number(r.threadId),
    user_id: userMap[r.userId] || 1,
    parent_id: r.parentId ? replyIdMap[r.parentId] : null,
    content: isDeleted ? null : r.content,
    media_path: mediaPath,
    media_kind: mediaKind,
    deleted_at: isDeleted ? toMysqlDt(r.createdAt) : null,
    created_at: toMysqlDt(r.createdAt),
    updated_at: isDeleted ? null : toMysqlDt(r.updatedAt),
  };
});

const threadVotes = [];
const replyVotes = [];
for (const [uKey, votesObj] of Object.entries(INITIAL_VOTES_BY_USER)) {
  const uid = userMap[uKey];
  if (!uid) continue;
  for (const [targetKey, val] of Object.entries(votesObj)) {
    if (targetKey.startsWith('thread:')) {
      threadVotes.push({ user_id: uid, thread_id: Number(targetKey.slice(7)), value: Number(val) });
    } else if (targetKey.startsWith('reply:')) {
      const rid = replyIdMap[targetKey.slice(6)];
      if (rid) replyVotes.push({ user_id: uid, reply_id: rid, value: Number(val) });
    }
  }
}

const savedPosts = [];
for (const [uKey, tIds] of Object.entries(INITIAL_SAVES_BY_USER)) {
  const uid = userMap[uKey];
  if (!uid) continue;
  for (const tid of tIds) {
    savedPosts.push({ user_id: uid, thread_id: Number(tid) });
  }
}

fs.writeFileSync(outPath, JSON.stringify({
  users,
  threads,
  replies,
  thread_votes: threadVotes,
  reply_votes: replyVotes,
  saved_posts: savedPosts,
}, null, 2));
JS
    );

    $extRes = runSubprocess('"' . $nodeExe . '" "' . $extractJs . '" "' . $conceptsJson . '"');
    @unlink($extractJs);
    assertEq(0, $extRes['exit'], 'Extract Concepts dataset failed: ' . $extRes['stderr']);
    assertCond(is_file($conceptsJson), 'Temporary concepts JSON written');

    // Reset threadhub_v2_test and run database/seed.php against the temporary extracted JSON
    resetV2TestTables($pdo);
    $seedCmd = '"' . $phpExe . '" "' . $rootDir . '/database/seed.php" --dataset="' . $conceptsJson . '"';
    $seedRes = runSubprocess($seedCmd, $cliTestEnv);
    @unlink($conceptsJson);
    assertEq(0, $seedRes['exit'], 'seed.php exited non-zero: ' . $seedRes['stderr']);

    $seededUsers = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $seededThreads = (int) $pdo->query('SELECT COUNT(*) FROM threads')->fetchColumn();
    $seededReplies = (int) $pdo->query('SELECT COUNT(*) FROM replies')->fetchColumn();
    assertEq(20, $seededUsers, 'Concepts seed users count');
    assertEq(112, $seededThreads, 'Concepts seed threads count');
    assertEq(103, $seededReplies, 'Concepts seed replies count');

    $t101 = $threads->getThread(101, 1, false);
    assertEq(true, $t101['is_featured']);
    $rTree101 = $replies->getThreadReplies(101, 1, 'top');
    assertCond($rTree101['total_nodes'] > 10 && $rTree101['active_count'] < $rTree101['total_nodes'], 'Thread 101 nested tree + deleted placeholder seeded properly');
});

// Reset threadhub_v2_test and clean temporary storage
resetV2TestTables($pdo);

foreach (glob($tmpStorage . '/uploads/*/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpStorage . '/uploads/avatars');
@rmdir($tmpStorage . '/uploads/media');
@rmdir($tmpStorage . '/uploads');
foreach (glob($tmpStorage . '/logs/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpStorage . '/logs');
foreach (glob($tmpStorage . '/sessions/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpStorage . '/sessions');
foreach (glob($tmpStorage . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpStorage);

echo "\nV2 Integration Summary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
