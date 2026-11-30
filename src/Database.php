<?php

declare(strict_types=1);

namespace ThreadHub;

use PDO;
use PDOException;

final class Database
{
    private ?PDO $pdo = null;

    public function __construct(private readonly Config $config)
    {
    }

    public function pdo(): PDO
    {
        if ($this->pdo instanceof PDO) {
            return $this->pdo;
        }

        $host = (string) $this->config->get('db.host', '127.0.0.1');
        $port = (int) $this->config->get('db.port', 3306);
        $dbname = (string) $this->config->get('db.database', 'threadhub_db');
        $username = (string) $this->config->get('db.username', '');
        $password = (string) $this->config->get('db.password', '');
        $charset = (string) $this->config->get('db.charset', 'utf8mb4');
        $collation = (string) $this->config->get('db.collation', 'utf8mb4_unicode_ci');

        if ($dbname === '' || $username === '') {
            throw new AppException('Database configuration is incomplete. Check config/local.php.', 500);
        }

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $dbname, $charset);

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ];

        try {
            $pdo = new PDO($dsn, $username, $password, $options);
            $pdo->exec(sprintf("SET NAMES %s COLLATE %s", $charset, $collation));
            $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
            $this->pdo = $pdo;
            return $this->pdo;
        } catch (PDOException $e) {
            // Wrap without leaking credentials, DSN, or server paths.
            throw new AppException('Database service is temporarily unavailable.', 500, $e);
        }
    }
}
