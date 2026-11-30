<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Security\Session;
use ThreadHub\Security\Validator;

$app = App::boot();
Request::requireMethod(['POST']);

$currentUser = $app->requirePageAuth();
$app->verifyPostCsrf();

$body = Request::body();
$threadId = Validator::positiveInt($body['thread_id'] ?? $body['id'] ?? null) ?? 0;
$desired = Validator::parseBool($body['saved'] ?? null, null);

$result = $app->votes()->toggleSave((int) $currentUser['id'], $threadId, $desired);

if (Request::wantsJson()) {
    Response::json(['ok' => true, 'data' => $result]);
}

Session::flash('success', $result['is_saved'] ? 'Thread saved to your list.' : 'Thread removed from saved posts.');
$returnTo = Request::input('return_to');
Response::redirect(Response::safeRedirectTarget(
    $app->config(),
    is_string($returnTo) ? $returnTo : null,
    'thread.php?id=' . $threadId
));
