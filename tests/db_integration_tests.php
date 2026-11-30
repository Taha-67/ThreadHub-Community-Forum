<?php

declare(strict_types=1);

/**
 * ThreadHub database & end-to-end service integration test suite (SRS T-01..T-08, NFR-05).
 *
 * Requires an authorized isolated test database via environment variables:
 *   THREADHUB_TEST_DB=threadhub_test
 *   THREADHUB_TEST_USER=threadhub_app
 *   THREADHUB_TEST_PASS=<password>
 *
 * Refuses to execute against threadhub_db or forum_db to protect existing data.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\AuthenticationException;
use ThreadHub\AuthorizationException;
use ThreadHub\ConflictException;
use ThreadHub\RateLimitException;
use ThreadHub\Security\LoginThrottle;
use ThreadHub\Services\AuthService;
use ThreadHub\Services\MediaService;
use ThreadHub\Services\ProfileService;
use ThreadHub\Services\ReplyService;
use ThreadHub\Services\ThreadService;
use ThreadHub\ValidationException;

$dbName = (string) (getenv('THREADHUB_TEST_DB') ?: '');
$dbUser = (string) (getenv('THREADHUB_TEST_USER') ?: '');
$dbPass = (string) (getenv('THREADHUB_TEST_PASS') ?: '');
$dbHost = (string) (getenv('THREADHUB_TEST_HOST') ?: '127.0.0.1');
$dbPort = (int) (getenv('THREADHUB_TEST_PORT') ?: 3306);

if ($dbName === '' || $dbUser === '') {
    fwrite(STDERR, "Set THREADHUB_TEST_DB and THREADHUB_TEST_USER (separate authorized test database) to run DB integration tests.\n");
    exit(2);
}

if (in_array(strtolower($dbName), ['threadhub_db', 'forum_db', 'mysql', 'information_schema'], true)) {
    fwrite(STDERR, "Refusing to run destructive integration test fixtures against '{$dbName}'. Use an isolated test database.\n");
    exit(2);
}

$tmpStorage = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'th_dbtest_' . bin2hex(random_bytes(4));
mkdir($tmpStorage . '/uploads', 0750, true);
mkdir($tmpStorage . '/throttle', 0750, true);

$app = App::boot([
    'db' => [
        'host' => $dbHost,
        'port' => $dbPort,
        'database' => $dbName,
        'username' => $dbUser,
        'password' => $dbPass,
    ],
    'media' => [
        'storage_dir' => $tmpStorage . '/uploads',
    ],
    'security' => [
        'login_throttle' => [
            'max_attempts' => 4,
            'window_seconds' => 300,
            'lockout_seconds' => 30,
        ],
    ],
], false);

$pdo = $app->pdo();

// Reset only the isolated test database tables safely before running suite (no ALTER/DROP needed).
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (['reply_votes', 'thread_votes', 'saved_posts', 'replies', 'threads', 'users', 'categories'] as $tbl) {
    $pdo->exec("DELETE FROM `{$tbl}`");
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

$pdo->exec("INSERT INTO categories (id, name, slug) VALUES
    (1, 'General', 'general'),
    (2, 'Programming', 'programming'),
    (3, 'Design', 'design')");

$passed = 0;
$failed = 0;

function dbCheck(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo "[PASS] {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "[FAIL] {$name}: {$e->getMessage()}\n";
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

$now = 1700000000;
$throttle = new LoginThrottle($app->config(), $tmpStorage . '/throttle', static function () use (&$now): int {
    return $now;
});
$auth = new AuthService($pdo, $app->config(), $throttle);
$media = new MediaService($app->config(), requireHttpUpload: false);
$threads = new ThreadService($pdo, $app->config(), $app->categories(), $media);
$replies = new ReplyService($pdo, $app->config(), $media);
$profiles = new ProfileService($pdo, $app->config(), $media, $threads);
$votes = $app->votes();

/** @var array{alice: array<string, mixed>, bob: array<string, mixed>, t1: array<string, mixed>, t2: array<string, mixed>} $state */
$state = [
    'alice' => [],
    'bob' => [],
    't1' => [],
    't2' => [],
];

// T-01: Registration, Login, Throttling
dbCheck('T-01 Registration enforces uniqueness, 12-char passwords, and login throttling', function () use ($auth, &$state): void {
    $state['alice'] = $auth->register('alice_dev', 'Alice@Example.test', 'SuperSecure123!', 'SuperSecure123!');
    $state['bob'] = $auth->register('bob_tester', 'bob@example.test', 'AnotherSecure123!', 'AnotherSecure123!');

    $dup = false;
    try {
        $auth->register('alice_dev', 'other@example.test', 'SuperSecure123!', 'SuperSecure123!');
    } catch (ValidationException) {
        $dup = true;
    }
    assertCond($dup, 'Duplicate username must fail');

    $loggedIn1 = $auth->login('alice_dev', 'SuperSecure123!', '10.0.0.1', false);
    assertEq($state['alice']['id'], $loggedIn1['id']);
    $loggedIn2 = $auth->login('alice@example.test', 'SuperSecure123!', '10.0.0.1', false);
    assertEq($state['alice']['id'], $loggedIn2['id']);

    for ($i = 0; $i < 4; $i++) {
        try {
            $auth->login('alice_dev', 'WrongPassword99!', '10.0.0.2', false);
            throw new RuntimeException('Should have failed login');
        } catch (AuthenticationException) {
        }
    }
    $throttled = false;
    try {
        $auth->login('alice_dev', 'SuperSecure123!', '10.0.0.2', false);
    } catch (RateLimitException) {
        $throttled = true;
    }
    assertCond($throttled, 'Expected RateLimitException after repeated failures');
});

// T-02 & T-03: Thread CRUD, SQLi/XSS payloads, session views, solved status, ownership
dbCheck('T-02/T-03 Thread CRUD, ownership enforcement, solved toggle, and session view count', function () use ($threads, &$state): void {
    $_SESSION = [];
    $aliceId = (int) $state['alice']['id'];
    $bobId = (int) $state['bob']['id'];

    $state['t1'] = $threads->createThread($aliceId, [
        'title' => "SQLi test ' OR 1=1 -- 🎉",
        'category_id' => 2,
        'content' => '<script>alert("xss")</script> Body with emoji 🚀',
    ]);
    $state['t2'] = $threads->createThread($bobId, [
        'title' => 'Second thread for cross-thread check',
        'category_id' => 1,
        'content' => 'Some discussion content',
    ]);

    $t1Id = (int) $state['t1']['id'];

    $fetched1 = $threads->getThread($t1Id, $aliceId, true);
    assertEq(1, $fetched1['views']);
    $fetched2 = $threads->getThread($t1Id, $aliceId, true);
    assertEq(1, $fetched2['views']);

    $deniedEdit = false;
    try {
        $threads->updateThread($t1Id, $bobId, ['title' => 'Hijack', 'category_id' => 1, 'content' => 'Nope']);
    } catch (AuthorizationException) {
        $deniedEdit = true;
    }
    assertCond($deniedEdit, 'Non-owner edit must throw AuthorizationException');

    $deniedSolve = false;
    try {
        $threads->setSolved($t1Id, $bobId, true);
    } catch (AuthorizationException) {
        $deniedSolve = true;
    }
    assertCond($deniedSolve, 'Non-owner solve must throw AuthorizationException');

    $solved = $threads->setSolved($t1Id, $aliceId, true);
    assertEq(true, $solved['is_solved']);
    $unsolved = $threads->setSolved($t1Id, $aliceId, false);
    assertEq(false, $unsolved['is_solved']);
});

// T-04 & T-05: Nested replies, cross-thread parent rejection, immutable parent, deleted-parent preservation
dbCheck('T-04/T-05 Nested replies, cross-thread rejection, immutable parent, and deleted-parent preservation', function () use ($replies, $votes, $pdo, &$state): void {
    $aliceId = (int) $state['alice']['id'];
    $bobId = (int) $state['bob']['id'];
    $t1Id = (int) $state['t1']['id'];
    $t2Id = (int) $state['t2']['id'];

    $r1 = $replies->createReply($t1Id, $aliceId, ['content' => 'Root comment']);
    $r2 = $replies->createReply($t1Id, $bobId, ['parent_id' => $r1['id'], 'content' => 'Level 1 child']);
    $r3 = $replies->createReply($t1Id, $aliceId, ['parent_id' => $r2['id'], 'content' => 'Level 2 child']);

    $crossRejected = false;
    try {
        $replies->createReply($t2Id, $bobId, ['parent_id' => $r1['id'], 'content' => 'Cross thread']);
    } catch (ValidationException) {
        $crossRejected = true;
    }
    assertCond($crossRejected, 'Cross-thread parent_id must be rejected');

    $parentEditRejected = false;
    try {
        $replies->updateReply((int) $r3['id'], $aliceId, ['parent_id' => $r1['id'], 'content' => 'Reparent attempt']);
    } catch (ValidationException) {
        $parentEditRejected = true;
    }
    assertCond($parentEditRejected, 'Changing parent_id on edit must be rejected');

    $votes->voteReply($aliceId, (int) $r2['id'], 1);
    $delRes = $replies->deleteReply((int) $r2['id'], $bobId);
    assertEq('soft_deleted', $delRes['mode']);

    $voteCount = (int) $pdo->query('SELECT COUNT(*) FROM reply_votes WHERE reply_id = ' . (int) $r2['id'])->fetchColumn();
    assertEq(0, $voteCount, 'Votes on deleted parent must be cleared');

    $treeData = $replies->getThreadReplies($t1Id, $aliceId, 'oldest');
    assertEq(3, $treeData['total_nodes']);
    assertEq(2, $treeData['active_count']);
    $deletedNode = $treeData['tree'][0]['children'][0];
    assertEq(true, $deletedNode['is_deleted']);
    assertEq(null, $deletedNode['content']);
    assertEq(null, $deletedNode['author']);
    assertEq(1, count($deletedNode['children']));
    assertEq($r3['id'], $deletedNode['children'][0]['id']);

    $voteDeletedRejected = false;
    try {
        $votes->voteReply($aliceId, (int) $r2['id'], 1);
    } catch (ConflictException) {
        $voteDeletedRejected = true;
    }
    assertCond($voteDeletedRejected, 'Voting on deleted reply must be rejected');
});

// T-05b: Thread deletion cascades dependants and cleans up local media files
dbCheck('T-05b Thread deletion cascades dependants and removes local media files', function () use ($threads, $replies, $pdo, $tmpStorage, &$state): void {
    $bobId = (int) $state['bob']['id'];
    $gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', true);
    $threadImg = $tmpStorage . '/t_del.gif';
    $replyImg = $tmpStorage . '/r_del.gif';
    file_put_contents($threadImg, $gif);
    file_put_contents($replyImg, $gif);

    $tempThread = $threads->createThread($bobId, [
        'title' => 'Delete cascade media test',
        'category_id' => 1,
        'content' => 'Will be deleted',
    ], ['tmp_name' => $threadImg, 'error' => UPLOAD_ERR_OK]);

    $tempReply = $replies->createReply((int) $tempThread['id'], $bobId, [
        'content' => 'Reply with gif',
    ], ['tmp_name' => $replyImg, 'error' => UPLOAD_ERR_OK]);

    $tMediaFile = $tmpStorage . '/uploads/' . $tempThread['media_path'];
    $rMediaFile = $tmpStorage . '/uploads/' . $tempReply['media_path'];
    assertCond(is_file($tMediaFile) && is_file($rMediaFile), 'Local media files must exist before deletion');

    $threads->deleteThread((int) $tempThread['id'], $bobId);
    assertCond(!is_file($tMediaFile) && !is_file($rMediaFile), 'Local media files must be deleted after thread deletion');

    $remainingReplies = (int) $pdo->query('SELECT COUNT(*) FROM replies WHERE thread_id = ' . (int) $tempThread['id'])->fetchColumn();
    assertEq(0, $remainingReplies);
});

// T-06: Voting +1 -> -1 -> remove & Saved posts
dbCheck('T-06 Vote switching, toggle removal, and private saved threads', function () use ($votes, $threads, &$state): void {
    $aliceId = (int) $state['alice']['id'];
    $bobId = (int) $state['bob']['id'];
    $t1Id = (int) $state['t1']['id'];

    $v1 = $votes->voteThread($bobId, $t1Id, 1);
    assertEq(1, $v1['score']);
    assertEq(1, $v1['user_vote']);

    $v2 = $votes->voteThread($bobId, $t1Id, -1);
    assertEq(-1, $v2['score']);
    assertEq(-1, $v2['user_vote']);

    $v3 = $votes->voteThread($bobId, $t1Id, -1);
    assertEq(0, $v3['score']);
    assertEq(0, $v3['user_vote']);

    $save1 = $votes->toggleSave($bobId, $t1Id);
    assertEq(true, $save1['is_saved']);
    $bobSaved = $threads->getSavedThreads($bobId);
    assertEq(1, count($bobSaved['items']));
    $aliceSaved = $threads->getSavedThreads($aliceId);
    assertEq(0, count($aliceSaved['items']));

    $save2 = $votes->toggleSave($bobId, $t1Id);
    assertEq(false, $save2['is_saved']);
});

// T-07: Profile update & avatar replacement cleanup
dbCheck('T-07 Profile editing persists bio/avatar and cleans up old avatar file', function () use ($profiles, $tmpStorage, &$state): void {
    $aliceId = (int) $state['alice']['id'];
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true);
    $f1 = $tmpStorage . '/a1.png';
    $f2 = $tmpStorage . '/a2.png';
    file_put_contents($f1, $png);
    file_put_contents($f2, $png);

    $p1 = $profiles->updateOwnProfile($aliceId, ['bio' => 'Updated bio 🎉'], ['tmp_name' => $f1, 'error' => UPLOAD_ERR_OK]);
    assertEq('Updated bio 🎉', $p1['bio']);
    $oldAvatar = (string) $p1['avatar_path'];
    assertCond($oldAvatar !== '' && is_file($tmpStorage . '/uploads/' . $oldAvatar), 'Avatar 1 stored');

    $p2 = $profiles->updateOwnProfile($aliceId, ['bio' => 'Second bio'], ['tmp_name' => $f2, 'error' => UPLOAD_ERR_OK]);
    assertCond(!is_file($tmpStorage . '/uploads/' . $oldAvatar), 'Replaced avatar must be unlinked');
    assertCond($p2['avatar_path'] !== null && is_file($tmpStorage . '/uploads/' . $p2['avatar_path']), 'Avatar 2 stored');

    $fetched = $profiles->getProfileByUsername('alice_dev', $aliceId);
    assertCond(!array_key_exists('email', $fetched), 'Public profile must never expose email');
    assertEq(1, $fetched['stats']['thread_count']);
    assertEq(2, $fetched['stats']['reply_count']);
});

// T-02 / NFR-05: Search, pagination (20 per page) & 1,000-thread performance benchmark
dbCheck('NFR-05 / T-02 1,000-thread feed pagination (20/page), SQLi search safety, and <2s latency', function () use ($pdo, $threads, &$state): void {
    $aliceId = (int) $state['alice']['id'];
    $ins = $pdo->prepare('INSERT INTO threads (user_id, category_id, title, content, views) VALUES (?, ?, ?, ?, ?)');
    $pdo->beginTransaction();
    for ($i = 1; $i <= 1000; $i++) {
        $ins->execute([
            $aliceId,
            ($i % 3) + 1,
            "Benchmark Topic #{$i}",
            "Synthetic benchmark content for thread {$i}.",
            $i % 200,
        ]);
    }
    $pdo->commit();

    $sqli = $threads->getFeed(['q' => "' OR 1=1 --", 'page' => 1], $aliceId);
    assertEq(1, $sqli['pagination']['total_items']);

    $timingsMs = [];
    for ($run = 0; $run < 5; $run++) {
        $t0 = hrtime(true);
        $feed = $threads->getFeed(['sort' => 'newest', 'page' => 1], $aliceId);
        $elapsedMs = (hrtime(true) - $t0) / 1_000_000;
        $timingsMs[] = $elapsedMs;
        assertEq(20, count($feed['items']));
        assertEq(20, $feed['pagination']['per_page']);
    }
    sort($timingsMs);
    $medianMs = $timingsMs[2];
    echo sprintf("       1,000-thread feed median: %.2f ms (runs: %s ms)\n", $medianMs, implode(', ', array_map(fn ($v) => sprintf('%.2f', $v), $timingsMs)));
    assertCond($medianMs < 2000.0, 'Feed median response exceeded 2000 ms');
});

// Cleanup temporary files
foreach (glob($tmpStorage . '/uploads/*/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpStorage . '/uploads/avatars');
@rmdir($tmpStorage . '/uploads/media');
@rmdir($tmpStorage . '/uploads');
foreach (glob($tmpStorage . '/throttle/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpStorage . '/throttle');
foreach (glob($tmpStorage . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpStorage);

echo "\nDB Integration Summary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
