<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Security\Session;
use ThreadHub\ValidationException;

$app = App::boot();
Request::requireMethod(['GET', 'POST']);
Response::sendNoCacheNoReferrerHeaders();

if (Request::method() === 'GET') {
    $user = $app->auth()->currentUser();
    Response::json([
        'ok' => true,
        'data' => [
            'authenticated' => $user !== null,
            'user' => $user,
            'csrf_token' => csrf_token(),
            'palette' => require dirname(__DIR__, 2) . '/src/Config/palette.php',
        ],
    ]);
}

$app->verifyPostCsrf();
$body = Request::body();
$action = strtolower(trim((string) (Request::query('action') ?? $body['action'] ?? '')));

if ($action === 'register') {
    $displayName = isset($body['display_name']) ? (string) $body['display_name'] : null;
    $user = $app->auth()->register(
        (string) ($body['username'] ?? ''),
        (string) ($body['email'] ?? ''),
        (string) ($body['password'] ?? ''),
        (string) ($body['password_confirm'] ?? ''),
        $displayName
    );
    Response::json(['ok' => true, 'data' => $user], 201);
}

if ($action === 'login') {
    $user = $app->auth()->login(
        (string) ($body['identity'] ?? ($body['username'] ?? '')),
        (string) ($body['password'] ?? ''),
        Request::clientIp(),
        true
    );
    Response::json([
        'ok' => true,
        'data' => [
            'authenticated' => true,
            'user' => $user,
            'csrf_token' => csrf_token(),
        ],
    ]);
}

if ($action === 'logout') {
    $app->auth()->logout();
    Session::start($app->config());
    Response::json([
        'ok' => true,
        'data' => [
            'authenticated' => false,
            'user' => null,
            'csrf_token' => csrf_token(),
        ],
    ]);
}

throw new ValidationException(['action' => 'Unsupported auth action. Use register, login, or logout.']);
