<?php

declare(strict_types=1);

/**
 * ThreadHub Neon v2.0.0 | CLI Database Initializer & Schema Verifier.
 *
 * Usage:
 *   php database/init.php [--db=threadhub_v2] [--host=127.0.0.1] [--port=3306] [--user=...] [--pass=...]
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    fwrite(STDERR, "database/init.php is CLI-only.\n");
    exit(1);
}

date_default_timezone_set('UTC');

const EXPECTED_SCHEMA_VERSION = '2.0.0';
const EXPECTED_TABLES = [
    'schema_meta',
    'users',
    'user_preferences',
    'categories',
    'threads',
    'replies',
    'thread_votes',
    'reply_votes',
    'saved_posts',
    'password_reset_tokens',
    'reputation_events',
    'badges',
    'user_badges',
    'rate_limits',
    'notifications',
    'community_imports',
];

const SYSTEM_SCHEMAS = ['mysql', 'information_schema', 'performance_schema', 'sys'];

$args = parseCliArgs(array_slice($argv ?? [], 1));
if ($args['help']) {
    echo "ThreadHub Neon v2.0.0 Schema Initializer\n\n";
    echo "Usage:\n";
    echo "  php database/init.php [--db=<name>] [--host=<host>] [--port=<port>] [--user=<user>] [--pass=<pass>]\n\n";
    echo "Options:\n";
    echo "  --db=<name>      Target database name (defaults to .env DB_NAME, config/local.php, or threadhub_v2)\n";
    echo "  --host=<host>    MariaDB/MySQL host (default: config/env or 127.0.0.1)\n";
    echo "  --port=<port>    MariaDB/MySQL port (default: config/env or 3306)\n";
    echo "  --user=<user>    Database username for connection/DDL\n";
    echo "  --pass=<pass>    Database password for connection/DDL\n";
    echo "  --help           Show this help message\n";
    exit(0);
}

$rootDir = dirname(__DIR__);
$envConfig = loadDotEnv($rootDir . '/.env');
$appConfig = loadPhpConfig($rootDir . '/config/app.php');
$localConfig = loadPhpConfig($rootDir . '/config/local.php');

$dbName = $args['db']
    ?? ($envConfig['DB_NAME'] ?? null)
    ?? ($localConfig['db']['database'] ?? null)
    ?? ($appConfig['db']['database'] ?? null)
    ?? 'threadhub_v2';
$dbName = trim((string) $dbName);

if (!preg_match('/^[a-zA-Z0-9_]{1,64}$/', $dbName)) {
    fwrite(STDERR, "[ERROR] Invalid database name '{$dbName}'. Allowed pattern: ^[a-zA-Z0-9_]{1,64}$.\n");
    exit(1);
}

if (in_array(strtolower($dbName), SYSTEM_SCHEMAS, true)) {
    fwrite(STDERR, "[ERROR] Refusing to operate on system schema '{$dbName}'.\n");
    exit(1);
}

$host = trim((string) ($args['host']
    ?? ($envConfig['DB_HOST'] ?? null)
    ?? ($localConfig['db']['host'] ?? null)
    ?? ($appConfig['db']['host'] ?? '127.0.0.1')));

$port = (int) ($args['port']
    ?? ($envConfig['DB_PORT'] ?? null)
    ?? ($localConfig['db']['port'] ?? null)
    ?? ($appConfig['db']['port'] ?? 3306));

$runtimeUser = $args['user']
    ?? ($envConfig['DB_USER'] ?? null)
    ?? ($localConfig['db']['username'] ?? null)
    ?? ($appConfig['db']['username'] ?? '');
$runtimePass = $args['pass']
    ?? ($envConfig['DB_PASS'] ?? null)
    ?? ($localConfig['db']['password'] ?? null)
    ?? ($appConfig['db']['password'] ?? '');

$adminUser = $args['user']
    ?? (getenv('DB_ADMIN_USER') ?: ($envConfig['DB_ADMIN_USER'] ?? 'root'));
$adminPass = $args['pass']
    ?? (getenv('DB_ADMIN_PASS') !== false ? (string) getenv('DB_ADMIN_PASS') : ($envConfig['DB_ADMIN_PASS'] ?? ''));

$schemaPath = __DIR__ . '/schema_v2.sql';
if (!is_file($schemaPath)) {
    fwrite(STDERR, "[ERROR] Missing schema file: {$schemaPath}\n");
    exit(1);
}

try {
    // 1. Connect using configured/explicit user first for non-destructive inspection.
    $pdo = connectServer($host, $port, (string) $runtimeUser !== '' ? (string) $runtimeUser : (string) $adminUser, (string) $runtimeUser !== '' ? (string) $runtimePass : (string) $adminPass);

    $dbExists = schemaExists($pdo, $dbName);

    if ($dbExists) {
        $existingTables = listBaseTables($pdo, $dbName);
        if (count($existingTables) > 0) {
            verifyExistingDatabase($pdo, $dbName, $existingTables);
            echo "[OK] Database '{$dbName}' verified (schema_version=" . EXPECTED_SCHEMA_VERSION . ", tables=" . count($existingTables) . ").\n";
            exit(0);
        }
    }

    // 2. Database is missing or empty: protect legacy database names explicitly and require DDL privileges.
    if (in_array(strtolower($dbName), ['threadhub_db', 'threadhub_test', 'forum_db'], true)) {
        fwrite(STDERR, "[ERROR] Refusing to initialize legacy database name '{$dbName}' with v2 schema.\n");
        exit(1);
    }

    // Ensure we have a connection capable of DDL (CREATE DATABASE / CREATE TABLE).
    if (!hasCreatePrivilege($pdo, $dbName)) {
        if ($args['user'] !== null) {
            fwrite(STDERR, "[ERROR] User '{$args['user']}' lacks privileges to create/initialize '{$dbName}'.\n");
            exit(1);
        }
        $pdo = connectServer($host, $port, (string) $adminUser, (string) $adminPass);
    }

    if (!$dbExists) {
        $pdo->exec(sprintf('CREATE DATABASE `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', $dbName));
        echo "[INIT] Created database '{$dbName}'.\n";
    }

    // Re-check table count on the admin connection before importing.
    $existingTables = listBaseTables($pdo, $dbName);
    if (count($existingTables) > 0) {
        verifyExistingDatabase($pdo, $dbName, $existingTables);
        echo "[OK] Database '{$dbName}' verified (schema_version=" . EXPECTED_SCHEMA_VERSION . ", tables=" . count($existingTables) . ").\n";
        exit(0);
    }

    // Import schema_v2.sql into the selected database.
    $dbPdo = connectDatabase($host, $port, $dbName, $args['user'] ?? (string) $adminUser, $args['pass'] ?? (string) $adminPass);
    $sql = file_get_contents($schemaPath);
    if ($sql === false) {
        throw new RuntimeException("Unable to read {$schemaPath}");
    }

    $migration = file_get_contents(__DIR__ . '/migrations/001_forum.sql');
    if ($migration === false) {
        throw new RuntimeException('Unable to read the forum migration.');
    }
    $statements = splitSqlStatements($sql . "\n" . $migration);
    foreach ($statements as $index => $stmtSql) {
        $upper = strtoupper(ltrim($stmtSql));
        if (preg_match('/^(CREATE\s+DATABASE|USE\s+|DROP\s+|TRUNCATE\s+)/i', $upper) === 1) {
            throw new RuntimeException("Forbidden DDL statement detected in schema_v2.sql at statement #" . ($index + 1));
        }
        $dbPdo->exec($stmtSql);
    }

    $importedTables = listBaseTables($dbPdo, $dbName);
    verifyExistingDatabase($dbPdo, $dbName, $importedTables);
    echo "[OK] Imported schema_v2.sql into '{$dbName}' and verified (schema_version=" . EXPECTED_SCHEMA_VERSION . ", tables=" . count($importedTables) . ").\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, '[ERROR] ' . $e->getMessage() . "\n");
    exit(1);
}

/**
 * @param list<string> $argv
 * @return array{db: ?string, host: ?string, port: ?string, user: ?string, pass: ?string, help: bool}
 */
function parseCliArgs(array $argv): array
{
    $out = [
        'db' => null,
        'host' => null,
        'port' => null,
        'user' => null,
        'pass' => null,
        'help' => false,
    ];

    foreach ($argv as $arg) {
        if ($arg === '--help' || $arg === '-h') {
            $out['help'] = true;
            continue;
        }
        if (str_starts_with($arg, '--db=')) {
            $out['db'] = substr($arg, 5);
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

/**
 * @return array<string, string>
 */
function loadDotEnv(string $path): array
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
        if ($key === '') {
            continue;
        }
        if (
            (str_starts_with($val, '"') && str_ends_with($val, '"'))
            || (str_starts_with($val, "'") && str_ends_with($val, "'"))
        ) {
            $val = substr($val, 1, -1);
        }
        $vars[$key] = $val;
    }

    return $vars;
}

/**
 * @return array<string, mixed>
 */
function loadPhpConfig(string $path): array
{
    if (!is_file($path)) {
        return [];
    }
    $loaded = require $path;
    return is_array($loaded) ? $loaded : [];
}

function connectServer(string $host, int $port, string $user, string $pass): PDO
{
    $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $host, $port);
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
    ]);
    $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("SET time_zone = '+00:00'");
    $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    return $pdo;
}

function connectDatabase(string $host, int $port, string $dbName, string $user, string $pass): PDO
{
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
    return $pdo;
}

function schemaExists(PDO $pdo, string $dbName): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ? LIMIT 1');
    $stmt->execute([$dbName]);
    return $stmt->fetchColumn() !== false;
}

/**
 * @return list<string>
 */
function listBaseTables(PDO $pdo, string $dbName): array
{
    $stmt = $pdo->prepare(
        "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME ASC"
    );
    $stmt->execute([$dbName]);
    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);
    return array_values(array_map('strval', $rows));
}

function hasCreatePrivilege(PDO $pdo, string $dbName): bool
{
    try {
        $grants = $pdo->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($grants as $grant) {
            $grantStr = strtoupper((string) $grant);
            if (str_contains($grantStr, 'ALL PRIVILEGES ON *.*') || str_contains($grantStr, 'CREATE ON *.*')) {
                return true;
            }
            $quotedDb = '`' . strtoupper($dbName) . '`.*';
            if (str_contains($grantStr, $quotedDb) && (str_contains($grantStr, 'ALL PRIVILEGES') || str_contains($grantStr, 'CREATE'))) {
                return true;
            }
        }
    } catch (Throwable) {
        return false;
    }

    return false;
}

/**
 * Strictly read-only verification of an existing non-empty database.
 *
 * @param list<string> $existingTables
 */
function verifyExistingDatabase(PDO $pdo, string $dbName, array $existingTables): void
{
    if (!in_array('schema_meta', $existingTables, true)) {
        throw new RuntimeException(
            sprintf(
                "Database '%s' contains %d table(s) without 'schema_meta'. Legacy or incompatible database detected; aborting without modifications.",
                $dbName,
                count($existingTables)
            )
        );
    }

    $stmt = $pdo->query(sprintf("SELECT meta_value FROM `%s`.`schema_meta` WHERE meta_key = 'schema_version' LIMIT 1", $dbName));
    $version = $stmt ? $stmt->fetchColumn() : false;
    if ($version !== EXPECTED_SCHEMA_VERSION) {
        throw new RuntimeException(
            sprintf(
                "Incompatible schema_version in '%s': expected '%s', found '%s'.",
                $dbName,
                EXPECTED_SCHEMA_VERSION,
                $version === false ? 'missing' : (string) $version
            )
        );
    }

    $missingTables = array_values(array_diff(EXPECTED_TABLES, $existingTables));
    if ($missingTables !== []) {
        throw new RuntimeException(
            sprintf(
                "Database '%s' has schema_version '%s' but is missing required table(s): %s.",
                $dbName,
                EXPECTED_SCHEMA_VERSION,
                implode(', ', $missingTables)
            )
        );
    }

    if (count($existingTables) !== count(EXPECTED_TABLES)) {
        $extra = array_values(array_diff($existingTables, EXPECTED_TABLES));
        throw new RuntimeException(
            sprintf(
                "Database '%s' has unexpected table count (%d instead of %d). Extra tables: %s.",
                $dbName,
                count($existingTables),
                count(EXPECTED_TABLES),
                implode(', ', $extra)
            )
        );
    }
}

/**
 * Splits an SQL script into individual statements while respecting quotes and comments.
 *
 * @return list<string>
 */
function splitSqlStatements(string $sql): array
{
    $statements = [];
    $buffer = '';
    $len = strlen($sql);
    $inSingleQuote = false;
    $inDoubleQuote = false;
    $inBacktick = false;
    $inLineComment = false;
    $inBlockComment = false;

    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $next = $i + 1 < $len ? $sql[$i + 1] : '';

        if ($inLineComment) {
            if ($ch === "\n") {
                $inLineComment = false;
            }
            continue;
        }

        if ($inBlockComment) {
            if ($ch === '*' && $next === '/') {
                $inBlockComment = false;
                $i++;
            }
            continue;
        }

        if (!$inSingleQuote && !$inDoubleQuote && !$inBacktick) {
            if ($ch === '-' && $next === '-' && ($i + 2 >= $len || $sql[$i + 2] === ' ' || $sql[$i + 2] === "\t" || $sql[$i + 2] === "\r" || $sql[$i + 2] === "\n")) {
                $inLineComment = true;
                $i++;
                continue;
            }
            if ($ch === '#') {
                $inLineComment = true;
                continue;
            }
            if ($ch === '/' && $next === '*') {
                $inBlockComment = true;
                $i++;
                continue;
            }
        }

        if ($ch === "'" && !$inDoubleQuote && !$inBacktick) {
            if ($inSingleQuote) {
                if ($next === "'") {
                    $buffer .= "''";
                    $i++;
                    continue;
                }
                if (!isEscapedByBackslash($sql, $i)) {
                    $inSingleQuote = false;
                }
            } else {
                $inSingleQuote = true;
            }
            $buffer .= $ch;
            continue;
        }

        if ($ch === '"' && !$inSingleQuote && !$inBacktick) {
            if ($inDoubleQuote && !isEscapedByBackslash($sql, $i)) {
                $inDoubleQuote = false;
            } elseif (!$inDoubleQuote) {
                $inDoubleQuote = true;
            }
            $buffer .= $ch;
            continue;
        }

        if ($ch === '`' && !$inSingleQuote && !$inDoubleQuote) {
            $inBacktick = !$inBacktick;
            $buffer .= $ch;
            continue;
        }

        if ($ch === ';' && !$inSingleQuote && !$inDoubleQuote && !$inBacktick) {
            $trimmed = trim($buffer);
            if ($trimmed !== '') {
                $statements[] = $trimmed;
            }
            $buffer = '';
            continue;
        }

        $buffer .= $ch;
    }

    $trimmed = trim($buffer);
    if ($trimmed !== '') {
        $statements[] = $trimmed;
    }

    return $statements;
}

function isEscapedByBackslash(string $sql, int $index): bool
{
    $backslashes = 0;
    for ($j = $index - 1; $j >= 0 && $sql[$j] === '\\'; $j--) {
        $backslashes++;
    }
    return ($backslashes % 2) === 1;
}
