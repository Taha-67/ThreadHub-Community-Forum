<?php

declare(strict_types=1);

/**
 * ThreadHub Neon v2.0.0 | CLI Dataset Seeder.
 *
 * Reads database/datasets/hydrogen_dataset.json (or --dataset=<path>).
 * Strictly non-destructive: aborts if dataset is missing, schema is incompatible,
 * or users/threads already contain rows (regardless of environment_marker).
 *
 * Usage:
 *   php database/seed.php [--db=threadhub_v2] [--dataset=database/datasets/hydrogen_dataset.json] [--benchmark]
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    fwrite(STDERR, "database/seed.php is CLI-only.\n");
    exit(1);
}

date_default_timezone_set('UTC');

const SEED_EXPECTED_SCHEMA_VERSION = '2.0.0';
const SEED_PROTECTED_DBS = ['threadhub_db', 'threadhub_test', 'forum_db', 'mysql', 'information_schema', 'performance_schema', 'sys'];

$args = parseSeedArgs(array_slice($argv ?? [], 1));

if ($args['fresh']) {
    fwrite(STDERR, "[ERROR] Destructive --fresh resets are strictly forbidden in database/seed.php.\n");
    exit(1);
}

if ($args['help']) {
    echo "ThreadHub Neon v2.0.0 Dataset Seeder\n\n";
    echo "Usage:\n";
    echo "  php database/seed.php [--db=<name>] [--dataset=<path>] [--benchmark]\n\n";
    echo "Options:\n";
    echo "  --db=<name>        Target database name (defaults to .env DB_NAME, config/local.php, or threadhub_v2)\n";
    echo "  --dataset=<path>   Dataset JSON path (default: database/datasets/hydrogen_dataset.json)\n";
    echo "  --benchmark        Include optional benchmark fixtures from dataset if present\n";
    echo "  --dry-run          Validate and roll back an import in the isolated test database\n";
    echo "  --host=<host>      MariaDB/MySQL host\n";
    echo "  --port=<port>      MariaDB/MySQL port\n";
    echo "  --user=<user>      Database username\n";
    echo "  --pass=<pass>      Database password\n";
    echo "  --help             Show this help message\n";
    exit(0);
}

$rootDir = dirname(__DIR__);
$envConfig = loadSeedDotEnv($rootDir . '/.env');
$appConfig = loadSeedPhpConfig($rootDir . '/config/app.php');
$localConfig = loadSeedPhpConfig($rootDir . '/config/local.php');

$datasetPath = $args['dataset'] ?? ($rootDir . '/database/datasets/hydrogen_dataset.json');
if (!preg_match('/^([a-zA-Z]:[\\\\\\/]|\\/)/', $datasetPath)) {
    $datasetPath = $rootDir . '/' . ltrim($datasetPath, '/\\');
}

if (!is_file($datasetPath)) {
    fwrite(STDERR, "[ABORT] Dataset file not found: {$datasetPath}\n");
    fwrite(STDERR, "Place the Hydrogen dataset at database/datasets/hydrogen_dataset.json or pass --dataset=<path>.\n");
    exit(1);
}

$rawJson = file_get_contents($datasetPath);
if ($rawJson === false) {
    fwrite(STDERR, "[ERROR] Unable to read dataset file: {$datasetPath}\n");
    exit(1);
}

$dataset = json_decode($rawJson, true);
if (!is_array($dataset)) {
    fwrite(STDERR, "[ERROR] Invalid JSON in dataset file: {$datasetPath}\n");
    exit(1);
}

$dbName = $args['db']
    ?? ($envConfig['DB_NAME'] ?? null)
    ?? ($localConfig['db']['database'] ?? null)
    ?? ($appConfig['db']['database'] ?? null)
    ?? 'threadhub_v2';
$dbName = trim((string) $dbName);

if (!preg_match('/^[a-zA-Z0-9_]{1,64}$/', $dbName)) {
    fwrite(STDERR, "[ERROR] Invalid database name '{$dbName}'.\n");
    exit(1);
}

if (in_array(strtolower($dbName), SEED_PROTECTED_DBS, true)) {
    fwrite(STDERR, "[ERROR] Refusing to seed protected or legacy database '{$dbName}'.\n");
    exit(1);
}
if ($args['dry_run'] && $dbName !== 'threadhub_v2_test') {
    fwrite(STDERR, "[ABORT] Dry runs must target threadhub_v2_test.\n");
    exit(1);
}

require_once $rootDir . '/src/bootstrap.php';

$host = trim((string) ($args['host']
    ?? ($envConfig['DB_HOST'] ?? null)
    ?? ($localConfig['db']['host'] ?? null)
    ?? ($appConfig['db']['host'] ?? '127.0.0.1')));

$port = (int) ($args['port']
    ?? ($envConfig['DB_PORT'] ?? null)
    ?? ($localConfig['db']['port'] ?? null)
    ?? ($appConfig['db']['port'] ?? 3306));

$user = (string) ($args['user']
    ?? ($envConfig['DB_USER'] ?? null)
    ?? ($localConfig['db']['username'] ?? null)
    ?? ($appConfig['db']['username'] ?? ''));

$pass = (string) ($args['pass']
    ?? ($envConfig['DB_PASS'] ?? null)
    ?? ($localConfig['db']['password'] ?? null)
    ?? ($appConfig['db']['password'] ?? ''));

if ($user === '') {
    fwrite(STDERR, "[ERROR] Database username is not configured. Check .env or config/local.php.\n");
    exit(1);
}

try {
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $dbName);
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
    ]);
    $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("SET time_zone = '+00:00'");
    $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");

    assertSeedSchemaCompatible($pdo);
    $sourceHash = hash('sha256', $rawJson . ($args['benchmark'] ? ':benchmark' : ''));
    $imported = $pdo->prepare('SELECT 1 FROM community_imports WHERE source_hash = ?');
    $imported->execute([$sourceHash]);
    if ($imported->fetchColumn() !== false) {
        echo "[OK] This dataset is already imported into '{$dbName}'.\n";
        exit(0);
    }

    // Guard: refuse to seed if users or threads already have rows, regardless of environment_marker.
    $userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $threadCount = (int) $pdo->query('SELECT COUNT(*) FROM threads')->fetchColumn();
    if ($userCount > 0 || $threadCount > 0) {
        fwrite(
            STDERR,
            sprintf(
                "[ABORT] Database '%s' is not empty (users=%d, threads=%d). Seeding aborted to protect existing data.\n",
                $dbName,
                $userCount,
                $threadCount
            )
        );
        exit(1);
    }

    $users = is_array($dataset['users'] ?? null) ? $dataset['users'] : [];
    $threads = is_array($dataset['threads'] ?? null) ? $dataset['threads'] : [];
    $replies = is_array($dataset['replies'] ?? null) ? $dataset['replies'] : [];
    $threadVotes = is_array($dataset['thread_votes'] ?? null) ? $dataset['thread_votes'] : [];
    $replyVotes = is_array($dataset['reply_votes'] ?? null) ? $dataset['reply_votes'] : [];
    $savedPosts = is_array($dataset['saved_posts'] ?? null) ? $dataset['saved_posts'] : [];
    $repEvents = is_array($dataset['reputation_events'] ?? null) ? $dataset['reputation_events'] : [];
    $userBadges = is_array($dataset['user_badges'] ?? null) ? $dataset['user_badges'] : [];
    $userPrefs = is_array($dataset['user_preferences'] ?? null) ? $dataset['user_preferences'] : [];

    if ($args['benchmark'] && is_array($dataset['benchmark'] ?? null)) {
        $bm = $dataset['benchmark'];
        $users = array_merge($users, is_array($bm['users'] ?? null) ? $bm['users'] : []);
        $threads = array_merge($threads, is_array($bm['threads'] ?? null) ? $bm['threads'] : []);
        $replies = array_merge($replies, is_array($bm['replies'] ?? null) ? $bm['replies'] : []);
        $threadVotes = array_merge($threadVotes, is_array($bm['thread_votes'] ?? null) ? $bm['thread_votes'] : []);
        $replyVotes = array_merge($replyVotes, is_array($bm['reply_votes'] ?? null) ? $bm['reply_votes'] : []);
        $savedPosts = array_merge($savedPosts, is_array($bm['saved_posts'] ?? null) ? $bm['saved_posts'] : []);
        $repEvents = array_merge($repEvents, is_array($bm['reputation_events'] ?? null) ? $bm['reputation_events'] : []);
        $userBadges = array_merge($userBadges, is_array($bm['user_badges'] ?? null) ? $bm['user_badges'] : []);
        $userPrefs = array_merge($userPrefs, is_array($bm['user_preferences'] ?? null) ? $bm['user_preferences'] : []);
    }

    if ($users === [] || $threads === []) {
        fwrite(STDERR, "[ERROR] Dataset does not contain required 'users' and 'threads' arrays.\n");
        exit(1);
    }

    $pdo->beginTransaction();

    $insUser = $pdo->prepare(
        'INSERT INTO users (id, username, display_name, email, password_hash, avatar_path, bio, username_color, reputation_xp, session_version, username_changed_at, created_at, updated_at)
         VALUES (:id, :username, :display_name, :email, :password_hash, :avatar_path, :bio, :username_color, :reputation_xp, :session_version, :username_changed_at, :created_at, :updated_at)'
    );

    foreach ($users as $u) {
        if (!is_array($u)) {
            continue;
        }
        $username = (string) ($u['username'] ?? '');
        // Imported profiles are content authors. They have no login credential.
        $passwordHash = '!imported';
        $insUser->execute([
            ':id' => (int) $u['id'],
            ':username' => $username,
            ':display_name' => (string) ($u['display_name'] ?? $username),
            ':email' => (string) $u['email'],
            ':password_hash' => $passwordHash,
            ':avatar_path' => bundledAsset($u['avatar_path'] ?? null),
            ':bio' => $u['bio'] ?? null,
            ':username_color' => (string) ($u['username_color'] ?? '#F3ECEE'),
            ':reputation_xp' => max(0, (int) ($u['reputation_xp'] ?? 0)),
            ':session_version' => max(1, (int) ($u['session_version'] ?? 1)),
            ':username_changed_at' => $u['username_changed_at'] ?? null,
            ':created_at' => (string) ($u['created_at'] ?? gmdate('Y-m-d H:i:s')),
            ':updated_at' => $u['updated_at'] ?? null,
        ]);
    }

    if ($userPrefs !== []) {
        $insPref = $pdo->prepare(
            'INSERT INTO user_preferences (user_id, left_sidebar_collapsed, right_sidebar_collapsed)
             VALUES (:user_id, :left_collapsed, :right_collapsed)'
        );
        foreach ($userPrefs as $pref) {
            if (!is_array($pref)) {
                continue;
            }
            $insPref->execute([
                ':user_id' => (int) $pref['user_id'],
                ':left_collapsed' => !empty($pref['left_sidebar_collapsed']) ? 1 : 0,
                ':right_collapsed' => !empty($pref['right_sidebar_collapsed']) ? 1 : 0,
            ]);
        }
    }

    $insThread = $pdo->prepare(
        'INSERT INTO threads (id, user_id, category_id, title, content, media_path, media_kind, views, is_solved, is_featured, vote_score, reply_count, created_at, updated_at, tags)
         VALUES (:id, :user_id, :category_id, :title, :content, :media_path, :media_kind, :views, :is_solved, :is_featured, :vote_score, :reply_count, :created_at, :updated_at, :tags)'
    );

    foreach ($threads as $t) {
        if (!is_array($t)) {
            continue;
        }
        $insThread->execute([
            ':id' => (int) $t['id'],
            ':user_id' => (int) $t['user_id'],
            ':category_id' => (int) $t['category_id'],
            ':title' => (string) $t['title'],
            ':content' => (string) $t['content'],
            ':media_path' => bundledAsset($t['media_path'] ?? null),
            ':media_kind' => $t['media_kind'] ?? null,
            ':views' => max(0, (int) ($t['views'] ?? 0)),
            ':is_solved' => !empty($t['is_solved']) ? 1 : 0,
            ':is_featured' => !empty($t['is_featured']) ? 1 : 0,
            ':vote_score' => (int) ($t['vote_score'] ?? 0),
            ':reply_count' => max(0, (int) ($t['reply_count'] ?? 0)),
            ':created_at' => (string) ($t['created_at'] ?? gmdate('Y-m-d H:i:s')),
            ':updated_at' => $t['updated_at'] ?? null,
            ':tags' => json_encode($t['tags'] ?? [], JSON_THROW_ON_ERROR),
        ]);
    }

    // Insert replies ordered so parent rows always precede children.
    $orderedReplies = orderRepliesTopologically($replies);
    $insReply = $pdo->prepare(
        'INSERT INTO replies (id, thread_id, user_id, parent_id, content, media_path, media_kind, vote_score, deleted_at, created_at, updated_at)
         VALUES (:id, :thread_id, :user_id, :parent_id, :content, :media_path, :media_kind, :vote_score, :deleted_at, :created_at, :updated_at)'
    );

    foreach ($orderedReplies as $r) {
        $insReply->execute([
            ':id' => (int) $r['id'],
            ':thread_id' => (int) $r['thread_id'],
            ':user_id' => (int) $r['user_id'],
            ':parent_id' => isset($r['parent_id']) && $r['parent_id'] !== null ? (int) $r['parent_id'] : null,
            ':content' => $r['content'] ?? null,
            ':media_path' => bundledAsset($r['media_path'] ?? null),
            ':media_kind' => $r['media_kind'] ?? null,
            ':vote_score' => (int) ($r['vote_score'] ?? 0),
            ':deleted_at' => $r['deleted_at'] ?? null,
            ':created_at' => (string) ($r['created_at'] ?? gmdate('Y-m-d H:i:s')),
            ':updated_at' => $r['updated_at'] ?? null,
        ]);
    }

    if ($threadVotes !== []) {
        $insTV = $pdo->prepare('INSERT INTO thread_votes (user_id, thread_id, value) VALUES (:user_id, :thread_id, :value)');
        foreach ($threadVotes as $tv) {
            if (!is_array($tv)) {
                continue;
            }
            $insTV->execute([
                ':user_id' => (int) $tv['user_id'],
                ':thread_id' => (int) $tv['thread_id'],
                ':value' => (int) $tv['value'],
            ]);
        }
    }

    if ($replyVotes !== []) {
        $insRV = $pdo->prepare('INSERT INTO reply_votes (user_id, reply_id, value) VALUES (:user_id, :reply_id, :value)');
        foreach ($replyVotes as $rv) {
            if (!is_array($rv)) {
                continue;
            }
            $insRV->execute([
                ':user_id' => (int) $rv['user_id'],
                ':reply_id' => (int) $rv['reply_id'],
                ':value' => (int) $rv['value'],
            ]);
        }
    }

    if ($savedPosts !== []) {
        $insSave = $pdo->prepare('INSERT INTO saved_posts (user_id, thread_id, created_at) VALUES (:user_id, :thread_id, :created_at)');
        foreach ($savedPosts as $sp) {
            if (!is_array($sp)) {
                continue;
            }
            $insSave->execute([
                ':user_id' => (int) $sp['user_id'],
                ':thread_id' => (int) $sp['thread_id'],
                ':created_at' => (string) ($sp['created_at'] ?? gmdate('Y-m-d H:i:s')),
            ]);
        }
    }

    if ($repEvents !== []) {
        $insRep = $pdo->prepare(
            'INSERT IGNORE INTO reputation_events (user_id, event_type, source_type, source_id, context_thread_id, delta_xp, created_at)
             VALUES (:user_id, :event_type, :source_type, :source_id, :context_thread_id, :delta_xp, :created_at)'
        );
        foreach ($repEvents as $ev) {
            if (!is_array($ev)) {
                continue;
            }
            $insRep->execute([
                ':user_id' => (int) $ev['user_id'],
                ':event_type' => (string) $ev['event_type'],
                ':source_type' => (string) $ev['source_type'],
                ':source_id' => (int) $ev['source_id'],
                ':context_thread_id' => isset($ev['context_thread_id']) ? (int) $ev['context_thread_id'] : null,
                ':delta_xp' => (int) $ev['delta_xp'],
                ':created_at' => (string) ($ev['created_at'] ?? gmdate('Y-m-d H:i:s')),
            ]);
        }
    }

    if ($userBadges !== []) {
        $badgeLookup = $pdo->query('SELECT id, slug FROM badges')->fetchAll(PDO::FETCH_KEY_PAIR);
        $slugToId = [];
        foreach ($badgeLookup as $bId => $bSlug) {
            $slugToId[(string) $bSlug] = (int) $bId;
        }
        $insUb = $pdo->prepare('INSERT IGNORE INTO user_badges (user_id, badge_id, awarded_at) VALUES (:user_id, :badge_id, :awarded_at)');
        foreach ($userBadges as $ub) {
            if (!is_array($ub)) {
                continue;
            }
            $badgeId = isset($ub['badge_id'])
                ? (int) $ub['badge_id']
                : ($slugToId[(string) ($ub['badge_slug'] ?? '')] ?? 0);
            if ($badgeId <= 0) {
                continue;
            }
            $insUb->execute([
                ':user_id' => (int) $ub['user_id'],
                ':badge_id' => $badgeId,
                ':awarded_at' => (string) ($ub['awarded_at'] ?? gmdate('Y-m-d H:i:s')),
            ]);
        }
    }

    // Recompute denormalized counters from inserted votes and active replies.
    $pdo->exec(
        'UPDATE threads t
         SET
           t.vote_score = COALESCE((SELECT SUM(tv.value) FROM thread_votes tv WHERE tv.thread_id = t.id), 0),
           t.reply_count = (SELECT COUNT(*) FROM replies r WHERE r.thread_id = t.id AND r.deleted_at IS NULL)'
    );
    $pdo->exec(
        'UPDATE replies r
         SET r.vote_score = COALESCE((SELECT SUM(rv.value) FROM reply_votes rv WHERE rv.reply_id = r.id), 0)'
    );

    if ($args['dry_run']) {
        $pdo->rollBack();
    } else {
        $recordImport = $pdo->prepare('INSERT INTO community_imports (source_hash) VALUES (?)');
        $recordImport->execute([$sourceHash]);
        $pdo->commit();
    }

    echo sprintf(
        "[OK] %s '%s' from %s (users=%d, threads=%d, replies=%d%s).\n",
        $args['dry_run'] ? 'Validated and rolled back' : 'Seeded',
        $dbName,
        basename($datasetPath),
        count($users),
        count($threads),
        count($orderedReplies),
        $args['benchmark'] ? ', benchmark=on' : ''
    );
    exit(0);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, '[ERROR] ' . $e->getMessage() . "\n");
    exit(1);
}

/**
 * @param list<string> $argv
 * @return array{db: ?string, dataset: ?string, benchmark: bool, fresh: bool, host: ?string, port: ?string, user: ?string, pass: ?string, help: bool}
 */
function parseSeedArgs(array $argv): array
{
    $out = [
        'db' => null,
        'dataset' => null,
        'benchmark' => false,
        'fresh' => false,
        'dry_run' => false,
        'host' => null,
        'port' => null,
        'user' => null,
        'pass' => null,
        'help' => false,
    ];

    foreach ($argv as $arg) {
        if ($arg === '--help' || $arg === '-h') {
            $out['help'] = true;
        } elseif ($arg === '--benchmark') {
            $out['benchmark'] = true;
        } elseif ($arg === '--dry-run') {
            $out['dry_run'] = true;
        } elseif ($arg === '--fresh') {
            $out['fresh'] = true;
        } elseif (str_starts_with($arg, '--db=')) {
            $out['db'] = substr($arg, 5);
        } elseif (str_starts_with($arg, '--dataset=')) {
            $out['dataset'] = substr($arg, 10);
        } elseif (str_starts_with($arg, '--host=')) {
            $out['host'] = substr($arg, 7);
        } elseif (str_starts_with($arg, '--port=')) {
            $out['port'] = substr($arg, 7);
        } elseif (str_starts_with($arg, '--user=')) {
            $out['user'] = substr($arg, 7);
        } elseif (str_starts_with($arg, '--pass=')) {
            $out['pass'] = substr($arg, 7);
        } else {
            fwrite(STDERR, "[ERROR] Unknown argument: {$arg}\n");
            exit(1);
        }
    }

    return $out;
}

function bundledAsset(?string $path): ?string
{
    if ($path === null || $path === '') {
        return null;
    }
    $asset = str_replace('frontend/prototype/', '', $path);
    if (!\ThreadHub\Http\ForumAssets::packagedMedia($asset)) {
        throw new RuntimeException('Dataset references an unavailable bundled asset.');
    }
    return 'bundled:' . $asset;
}

/**
 * @return array<string, string>
 */
function loadSeedDotEnv(string $path): array
{
    if (!is_file($path)) {
        return [];
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) {
        return [];
    }
    $vars = [];
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }
        $eqPos = strpos($trimmed, '=');
        if ($eqPos === false) {
            continue;
        }
        $key = trim(substr($trimmed, 0, $eqPos));
        $val = trim(substr($trimmed, $eqPos + 1));
        if (
            (str_starts_with($val, '"') && str_ends_with($val, '"'))
            || (str_starts_with($val, "'") && str_ends_with($val, "'"))
        ) {
            $val = substr($val, 1, -1);
        }
        if ($key !== '') {
            $vars[$key] = $val;
        }
    }
    return $vars;
}

/**
 * @return array<string, mixed>
 */
function loadSeedPhpConfig(string $path): array
{
    if (!is_file($path)) {
        return [];
    }
    $loaded = require $path;
    return is_array($loaded) ? $loaded : [];
}

function assertSeedSchemaCompatible(PDO $pdo): void
{
    $stmt = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_meta'");
    if ($stmt->fetchColumn() === false) {
        throw new RuntimeException('Target database is missing schema_meta. Run database/init.php first.');
    }

    $ver = $pdo->query("SELECT meta_value FROM schema_meta WHERE meta_key = 'schema_version' LIMIT 1")->fetchColumn();
    if ($ver !== SEED_EXPECTED_SCHEMA_VERSION) {
        throw new RuntimeException(sprintf(
            "Incompatible schema_version '%s'; expected '%s'.",
            $ver === false ? 'missing' : (string) $ver,
            SEED_EXPECTED_SCHEMA_VERSION
        ));
    }
}

/**
 * @param list<mixed> $replies
 * @return list<array<string, mixed>>
 */
function orderRepliesTopologically(array $replies): array
{
    $remaining = [];
    foreach ($replies as $r) {
        if (is_array($r) && isset($r['id'])) {
            $remaining[(int) $r['id']] = $r;
        }
    }

    $inserted = [];
    $ordered = [];
    while ($remaining !== []) {
        $progressed = false;
        foreach ($remaining as $id => $row) {
            $parentId = isset($row['parent_id']) && $row['parent_id'] !== null ? (int) $row['parent_id'] : null;
            if ($parentId === null || isset($inserted[$parentId])) {
                $ordered[] = $row;
                $inserted[$id] = true;
                unset($remaining[$id]);
                $progressed = true;
            }
        }
        if (!$progressed) {
            throw new RuntimeException('Cycle or missing parent_id detected in dataset replies.');
        }
    }

    return $ordered;
}
