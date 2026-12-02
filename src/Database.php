<?php

declare(strict_types=1);

namespace ThreadHub;

use PDO;
use PDOException;

final class Database
{
    private ?PDO $pdo = null;
    private ?PDO $rateLimitPdo = null;
    private bool $schemaVerified = false;

    public function __construct(private readonly Config $config)
    {
    }

    public function pdo(): PDO
    {
        if ($this->pdo instanceof PDO) {
            return $this->pdo;
        }

        $pdo = $this->createConnection();

        if (!$this->schemaVerified) {
            $required = trim((string) $this->config->get('db.require_schema_version', '2.0.0'));
            if ($required !== '' && !in_array(strtolower($required), ['false', '0', 'off', 'none'], true)) {
                $this->checkSchemaOnConnection($pdo, $required);
            }
            $this->schemaVerified = true;
        }

        $this->pdo = $pdo;
        return $this->pdo;
    }

    /**
     * Separate PDO connection exclusively for RateLimiter transactions so throttling
     * state commits/rolls back independently of the primary request transaction.
     */
    public function rateLimitPdo(): PDO
    {
        if ($this->rateLimitPdo instanceof PDO) {
            return $this->rateLimitPdo;
        }

        $this->rateLimitPdo = $this->createConnection();
        return $this->rateLimitPdo;
    }

    public function assertCompatibleSchema(string $expected = '2.0.0'): void
    {
        $pdo = $this->pdo instanceof PDO ? $this->pdo : $this->createConnection();
        $this->checkSchemaOnConnection($pdo, $expected);
    }

    private function createConnection(): PDO
    {
        $host = (string) $this->config->get('db.host', '127.0.0.1');
        $port = (int) $this->config->get('db.port', 3306);
        $dbname = (string) $this->config->get('db.database', 'threadhub_v2');
        $username = (string) $this->config->get('db.username', '');
        $password = (string) $this->config->get('db.password', '');
        $charset = (string) $this->config->get('db.charset', 'utf8mb4');
        $collation = (string) $this->config->get('db.collation', 'utf8mb4_unicode_ci');

        if ($dbname === '' || $username === '') {
            throw new AppException('Database configuration is incomplete. Check .env or config/local.php.', 500);
        }

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $dbname, $charset);

        try {
            $pdo = new PDO($dsn, $username, $password, self::connectionOptions($this->config));
            $pdo->exec(sprintf('SET NAMES %s COLLATE %s', $charset, $collation));
            $pdo->exec("SET time_zone = '+00:00'");
            $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
            return $pdo;
        } catch (PDOException $e) {
            // Wrap without leaking credentials, DSN, or server paths.
            throw new AppException('Database service is temporarily unavailable.', 500, $e);
        }
    }

    /** @return array<int, mixed> */
    public static function connectionOptions(Config $config): array
    {
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ];

        $ca = trim((string) $config->get('db.tls_ca', ''));
        if ($ca !== '') {
            if (!is_file($ca) || !is_readable($ca)) {
                throw new PDOException('The configured database TLS CA file is unreadable.');
            }
            $options[PDO::MYSQL_ATTR_SSL_CA] = $ca;
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }

        return $options;
    }

    private function checkSchemaOnConnection(PDO $pdo, string $expected): void
    {
        try {
            $stmt = $pdo->prepare("SELECT meta_value FROM schema_meta WHERE meta_key = 'schema_version' LIMIT 1");
            $stmt->execute();
            $actual = $stmt->fetchColumn();
        } catch (PDOException) {
            throw new IncompatibleSchemaException(
                'Database schema is uninitialized or incompatible with this application version.'
            );
        }

        if (!is_string($actual) || trim($actual) !== $expected) {
            throw new IncompatibleSchemaException(
                'Database schema version does not match the expected application schema.'
            );
        }
    }
}
