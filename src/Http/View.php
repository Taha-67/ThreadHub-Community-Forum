<?php

declare(strict_types=1);

namespace ThreadHub\Http;

use ThreadHub\Security\Escape;

final class View
{
    /**
     * Render a mounted view template under views/, or fall back to clean JSON contract output
     * when the visual frontend templates have not yet been integrated.
     *
     * @param array<string, mixed> $data
     */
    public static function render(string $template, array $data = [], int $status = 200): never
    {
        $safeTemplate = ltrim(str_replace(['..', '\\'], ['', '/'], $template), '/');
        $viewFile = dirname(__DIR__, 2) . '/views/' . $safeTemplate . '.php';
        if (!is_file($viewFile) && in_array($safeTemplate, [
            'pages/feed', 'pages/thread', 'pages/profile', 'pages/saved', 'pages/my-posts',
            'pages/login', 'pages/register', 'pages/forgot-password', 'pages/reset-password',
        ], true)) {
            $viewFile = dirname(__DIR__, 2) . '/views/forum.php';
            $data['safeTemplate'] = $safeTemplate;
        }

        if (!Request::wantsJson() && is_file($viewFile)) {
            Response::sendSecurityHeaders();
            if (!headers_sent()) {
                http_response_code($status);
                header('Content-Type: text/html; charset=utf-8');
            }

            (static function (string $__file, array $__vars): void {
                extract($__vars, EXTR_SKIP);
                require $__file;
            })($viewFile, $data);
            exit;
        }

        Response::json([
            'ok' => $status < 400,
            'status' => is_file($viewFile) ? 'ok' : 'backend_ready',
            'page' => $safeTemplate,
            'data' => $data,
        ], $status);
    }

    public static function renderError(int $status, string $message, array $errors = []): never
    {
        if (Request::wantsJson()) {
            $payload = ['ok' => false, 'error' => $message];
            if ($errors !== []) {
                $payload['errors'] = $errors;
            }
            Response::json($payload, $status);
        }

        $errorView = dirname(__DIR__, 2) . '/views/pages/error.php';
        if (is_file($errorView)) {
            self::render('pages/error', [
                'statusCode' => $status,
                'message' => $message,
                'errors' => $errors,
            ], $status);
        }

        Response::sendSecurityHeaders();
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'ok' => false,
            'status_code' => $status,
            'error' => $message,
            'errors' => $errors,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function e(mixed $value): string
    {
        return Escape::html($value);
    }
}
