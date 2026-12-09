<?php

declare(strict_types=1);

namespace ThreadHub;

final class Config
{
    /** @var array<string, mixed> */
    private array $data;

    /**
     * Load configuration in precedence order:
     * config/app.php < optional .env < optional config/local.php < environment < constructor overrides.
     *
     * @param array<string, mixed> $overrides
     */
    public function __construct(array $overrides = [], ?string $rootDir = null)
    {
        $root = $rootDir ?? dirname(__DIR__);
        $defaultsPath = $root . '/config/app.php';
        $envPath = $root . '/.env';
        $localPath = $root . '/config/local.php';

        $base = is_file($defaultsPath) ? require $defaultsPath : [];
        $env = self::loadDotEnvConfig($envPath);
        $local = is_file($localPath) ? require $localPath : [];

        if (!is_array($base)) {
            $base = [];
        }
        if (!is_array($local)) {
            $local = [];
        }

        $merged = self::mergeRecursive($base, $env);
        $merged = self::mergeRecursive($merged, $local);
        $merged = self::mergeRecursive($merged, self::mapEnvVarsToConfig(getenv()));
        $this->data = self::mergeRecursive($merged, $overrides);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $segments = explode('.', $key);
        $cursor = $this->data;

        foreach ($segments as $segment) {
            if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
                return $default;
            }
            $cursor = $cursor[$segment];
        }

        return $cursor;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->data;
    }

    public function isProduction(): bool
    {
        $environment = strtolower(trim((string) $this->get('app.env', 'local')));
        return in_array($environment, ['production', 'prod'], true);
    }

    public function passwordMinLength(): int
    {
        if (strtolower(trim((string) $this->get('app.env'))) === 'local') {
            return max(8, (int) $this->get('security.local_password_min_length', 8));
        }

        return max(12, (int) $this->get('security.password_min_length', 12));
    }

    /**
     * Parse an optional .env file safely without shell execution or external dependencies,
     * mapping recognized environment keys onto config paths.
     *
     * @return array<string, mixed>
     */
    private static function loadDotEnvConfig(string $envPath): array
    {
        if (!is_file($envPath) || !is_readable($envPath)) {
            return [];
        }

        $lines = @file($envPath, FILE_IGNORE_NEW_LINES);
        if (!is_array($lines)) {
            return [];
        }

        $vars = [];
        foreach ($lines as $rawLine) {
            $line = trim((string) $rawLine);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (str_starts_with($line, 'export ')) {
                $line = ltrim(substr($line, 7));
            }
            $eqPos = strpos($line, '=');
            if ($eqPos === false || $eqPos === 0) {
                continue;
            }

            $key = trim(substr($line, 0, $eqPos));
            if (preg_match('/^[A-Z0-9_]+$/', $key) !== 1) {
                continue;
            }

            $rawValue = ltrim(substr($line, $eqPos + 1));
            $vars[$key] = self::parseEnvValue($rawValue);
        }

        return self::mapEnvVarsToConfig($vars);
    }

    private static function parseEnvValue(string $rawValue): string
    {
        if ($rawValue === '') {
            return '';
        }

        $quote = $rawValue[0];
        if ($quote === '"' || $quote === "'") {
            $len = strlen($rawValue);
            $buf = '';
            $escaped = false;
            for ($i = 1; $i < $len; $i++) {
                $ch = $rawValue[$i];
                if ($quote === '"' && !$escaped && $ch === '\\') {
                    $escaped = true;
                    continue;
                }
                if ($escaped) {
                    $buf .= match ($ch) {
                        'n' => "\n",
                        'r' => "\r",
                        't' => "\t",
                        default => $ch,
                    };
                    $escaped = false;
                    continue;
                }
                if ($ch === $quote) {
                    return $buf;
                }
                $buf .= $ch;
            }
            return $buf;
        }

        $hashPos = strpos($rawValue, ' #');
        if ($hashPos !== false) {
            $rawValue = substr($rawValue, 0, $hashPos);
        }

        return trim($rawValue);
    }

    /**
     * @param array<string, string> $vars
     * @return array<string, mixed>
     */
    private static function mapEnvVarsToConfig(array $vars): array
    {
        $mapped = [];

        $assign = static function (array &$target, string $dotKey, mixed $value): void {
            $segments = explode('.', $dotKey);
            $cursor = &$target;
            foreach ($segments as $i => $segment) {
                if ($i === count($segments) - 1) {
                    $cursor[$segment] = $value;
                    return;
                }
                if (!isset($cursor[$segment]) || !is_array($cursor[$segment])) {
                    $cursor[$segment] = [];
                }
                $cursor = &$cursor[$segment];
            }
        };

        $stringMap = [
            'APP_NAME' => 'app.name',
            'APP_ENV' => 'app.env',
            'APP_URL' => 'app.url',
            'APP_BASE_PATH' => 'app.base_path',
            'APP_TIMEZONE' => 'app.timezone',
            'DB_HOST' => 'db.host',
            'DB_NAME' => 'db.database',
            'DB_DATABASE' => 'db.database',
            'DB_USER' => 'db.username',
            'DB_USERNAME' => 'db.username',
            'DB_PASS' => 'db.password',
            'DB_PASSWORD' => 'db.password',
            'DB_CHARSET' => 'db.charset',
            'DB_COLLATION' => 'db.collation',
            'DB_TLS_CA' => 'db.tls_ca',
            'MAIL_DRIVER' => 'mail.driver',
            'MAIL_HOST' => 'mail.host',
            'MAIL_USERNAME' => 'mail.username',
            'MAIL_PASSWORD' => 'mail.password',
            'MAIL_ENCRYPTION' => 'mail.encryption',
            'MAIL_FROM_ADDRESS' => 'mail.from_address',
            'MAIL_FROM_NAME' => 'mail.from_name',
            'GIF_API_KEY' => 'gif.api_key',
            'GIF_CONTENT_FILTER' => 'gif.content_filter',
        ];

        foreach ($stringMap as $envKey => $configKey) {
            $canClear = in_array($envKey, ['DB_PASS', 'DB_PASSWORD', 'MAIL_USERNAME', 'MAIL_PASSWORD', 'MAIL_ENCRYPTION', 'GIF_API_KEY'], true);
            if (array_key_exists($envKey, $vars) && ($vars[$envKey] !== '' || $canClear)) {
                $assign($mapped, $configKey, $vars[$envKey]);
            }
        }

        if (array_key_exists('APP_DEBUG', $vars)) {
            $bool = filter_var($vars['APP_DEBUG'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($bool !== null) {
                $assign($mapped, 'app.debug', $bool);
            }
        }

        foreach (['DB_PORT' => 'db.port', 'MAIL_PORT' => 'mail.port'] as $envKey => $configKey) {
            if (array_key_exists($envKey, $vars) && ctype_digit($vars[$envKey])) {
                $assign($mapped, $configKey, (int) $vars[$envKey]);
            }
        }

        if (array_key_exists('DB_REQUIRE_SCHEMA_VERSION', $vars)) {
            $ver = trim($vars['DB_REQUIRE_SCHEMA_VERSION']);
            $lower = strtolower($ver);
            $assign(
                $mapped,
                'db.require_schema_version',
                in_array($lower, ['', 'false', '0', 'off', 'none'], true) ? '' : $ver
            );
        }

        if (array_key_exists('GIF_PROVIDER', $vars) && $vars['GIF_PROVIDER'] !== '') {
            $provider = strtolower(trim($vars['GIF_PROVIDER']));
            $assign($mapped, 'gif.provider', $provider === 'disabled' ? 'none' : $provider);
        }

        return $mapped;
    }

    /**
     * Deep-merge associative arrays while replacing indexed lists cleanly.
     *
     * @param array<mixed, mixed> $base
     * @param array<mixed, mixed> $override
     * @return array<mixed, mixed>
     */
    private static function mergeRecursive(array $base, array $override): array
    {
        foreach ($override as $key => $value) {
            if (
                is_array($value)
                && array_key_exists($key, $base)
                && is_array($base[$key])
                && !array_is_list($value)
                && !array_is_list($base[$key])
            ) {
                $base[$key] = self::mergeRecursive($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }

        return $base;
    }
}
