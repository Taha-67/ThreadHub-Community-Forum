<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;

$app = App::boot();
Request::requireMethod(['GET', 'POST']);

$user = $app->auth()->requireAuth();
$userId = (int) $user['id'];

if (Request::method() === 'GET') {
    Response::json([
        'ok' => true,
        'data' => $app->preferences()->getForUser($userId),
    ]);
}

$app->verifyPostCsrf();
$body = Request::body();
$updated = $app->preferences()->updatePartial($userId, $body);

Response::json([
    'ok' => true,
    'data' => $updated,
]);
