<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Security\Validator;

$app = App::boot();
Request::requireMethod(['GET', 'POST']);

$user = $app->auth()->requireAuth();
$userId = (int) $user['id'];

if (Request::method() === 'GET') {
    $page = max(1, (int) Request::query('page', 1));
    $perPage = (int) $app->config()->get('forum.threads_per_page', 20);
    Response::json([
        'ok' => true,
        'data' => $app->threads()->getSavedThreads($userId, $page, $perPage),
    ]);
}

$app->verifyPostCsrf();
$body = Request::body();
$threadId = Validator::positiveInt($body['thread_id'] ?? $body['id'] ?? null) ?? 0;
$desired = Validator::parseBool($body['saved'] ?? null, null);

$result = $app->votes()->toggleSave($userId, $threadId, $desired);
Response::json(['ok' => true, 'data' => $result]);
