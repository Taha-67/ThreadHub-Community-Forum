<?php

declare(strict_types=1);

use ThreadHub\AppException;
use ThreadHub\Config;
use ThreadHub\Database;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Http\View;
use ThreadHub\IncompatibleSchemaException;
use ThreadHub\MethodNotAllowedException;
use ThreadHub\RateLimitException;
use ThreadHub\Security\Session;
use ThreadHub\ValidationException;

$composerAutoload = dirname(__DIR__) . '/vendor/autoload.php';
if (is_file($composerAutoload)) {
    require_once $composerAutoload;
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'ThreadHub\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $path = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($path)) {
        require_once $path;
    }
});

require_once __DIR__ . '/Exceptions.php';
require_once __DIR__ . '/helpers.php';

/**
 * Boot application container-free context for web entrypoints or tests.
 *
 * @param array<string, mixed> $configOverrides
 * @return array{config: Config, db: Database}
 */
function threadhub_boot(array $configOverrides = [], bool $startSession = true): array
{
    $config = new Config($configOverrides);
    $GLOBALS['threadhub_config'] = $config;

    $timezone = trim((string) $config->get('app.timezone', 'UTC'));
    if ($timezone === '' || !@date_default_timezone_set($timezone)) {
        date_default_timezone_set('UTC');
    }

    if (PHP_SAPI !== 'cli') {
        $debug = !$config->isProduction() && (bool) $config->get('app.debug', false);
        ini_set('display_errors', $debug ? '1' : '0');
        ini_set('log_errors', '1');
        Response::sendSecurityHeaders();

        set_exception_handler(static function (Throwable $e): void {
            threadhub_log_error($e);

            if ($e instanceof IncompatibleSchemaException) {
                if (Request::wantsJson()) {
                    Response::json([
                        'ok' => false,
                        'error' => $e->getMessage(),
                    ], 503);
                }
                View::renderError(503, $e->getMessage());
            }

            if ($e instanceof ValidationException) {
                if (Request::wantsJson()) {
                    Response::json([
                        'ok' => false,
                        'error' => $e->getMessage(),
                        'errors' => $e->getErrors(),
                    ], 422);
                }
                View::renderError(422, $e->getMessage(), $e->getErrors());
            }

            if ($e instanceof RateLimitException) {
                $headers = ['Retry-After' => (string) $e->getRetryAfter()];
                if (Request::wantsJson()) {
                    Response::json([
                        'ok' => false,
                        'error' => $e->getMessage(),
                        'retry_after' => $e->getRetryAfter(),
                    ], 429, $headers);
                }
                if (!headers_sent()) {
                    header('Retry-After: ' . $e->getRetryAfter());
                }
                View::renderError(429, $e->getMessage());
            }

            if ($e instanceof MethodNotAllowedException) {
                $allow = implode(', ', $e->getAllowedMethods());
                if (Request::wantsJson()) {
                    Response::json(['ok' => false, 'error' => $e->getMessage()], 405, ['Allow' => $allow]);
                }
                if (!headers_sent()) {
                    header('Allow: ' . $allow);
                }
                View::renderError(405, $e->getMessage());
            }

            if ($e instanceof AppException) {
                View::renderError($e->getStatusCode(), $e->getMessage());
            }

            View::renderError(500, 'An unexpected server error occurred. Please try again later.');
        });
    }

    $db = new Database($config);

    if ($startSession && PHP_SAPI !== 'cli') {
        Session::start($config);
        $requiredSchema = trim((string) $config->get('db.require_schema_version', '2.0.0'));
        if ($requiredSchema !== '' && !in_array(strtolower($requiredSchema), ['false', '0', 'off', 'none'], true)) {
            $db->pdo();
        }
    }

    return [
        'config' => $config,
        'db' => $db,
    ];
}

function threadhub_log_error(Throwable $e): void
{
    $logDir = dirname(__DIR__) . '/storage/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0700, true);
    }
    $logFile = $logDir . '/app.log';
    $line = sprintf(
        "[%s] %s: %s in %s:%d\n",
        date('Y-m-d H:i:s'),
        get_class($e),
        $e->getMessage(),
        $e->getFile(),
        $e->getLine()
    );
    @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
}
