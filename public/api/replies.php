<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Security\Validator;
use ThreadHub\ValidationException;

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
$userId = (int) $user['id'];

if ($action === 'create') {
    $threadId = Validator::positiveInt($body['thread_id'] ?? null) ?? 0;
    $reply = $app->replies()->createReply($threadId, $userId, $body, Request::file('media'));
    Response::json(['ok' => true, 'data' => $reply], 201);
}

if ($action === 'edit') {
    $replyId = Validator::positiveInt($body['reply_id'] ?? $body['id'] ?? null) ?? 0;
    $reply = $app->replies()->updateReply($replyId, $userId, $body, Request::file('media'));
    Response::json(['ok' => true, 'data' => $reply]);
}

if ($action === 'delete') {
    $replyId = Validator::positiveInt($body['reply_id'] ?? $body['id'] ?? null) ?? 0;
    $result = $app->replies()->deleteReply($replyId, $userId);
    Response::json(['ok' => true, 'data' => $result]);
}

throw new ValidationException(['action' => 'Unsupported reply action. Use create, edit, or delete.']);
