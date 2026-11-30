<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Security\Validator;

$app = App::boot();
Request::requireMethod(['GET', 'POST']);

$currentUser = $app->auth()->currentUser();
$viewerId = $currentUser['id'] ?? null;

if (Request::method() === 'GET') {
    $threadId = Validator::positiveInt(Request::query('thread_id')) ?? 0;
    $sort = (string) Request::query('sort', 'top');
    $replies = $app->replies()->getThreadReplies($threadId, $viewerId, $sort);
    Response::json(['ok' => true, 'data' => $replies]);
}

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
