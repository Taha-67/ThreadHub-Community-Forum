<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;

$app = App::boot();
Request::requireMethod(['POST']);

$user = $app->auth()->requireAuth();
$app->verifyPostCsrf();

$body = Request::body();
$action = strtolower(trim((string) (Request::query('action') ?? $body['action'] ?? 'create')));

$result = $app->dispatchReplyAction(
    (int) $user['id'],
    $action,
    $body,
    $app->uploadedMediaFile(),
    Request::clientIp()
);

Response::json(['ok' => true, 'data' => $result['data']], $result['status']);
