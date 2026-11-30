<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Security\Validator;

$app = App::boot();
Request::requireMethod(['POST']);

$user = $app->auth()->requireAuth();
$app->verifyPostCsrf();

$body = Request::body();
$threadId = Validator::positiveInt($body['thread_id'] ?? $body['id'] ?? Request::query('id')) ?? 0;

$app->threads()->deleteThread($threadId, (int) $user['id']);
Response::json([
    'ok' => true,
    'data' => [
        'deleted_thread_id' => $threadId,
        'redirect' => Response::appUrl($app->config(), 'index.php'),
    ],
]);
