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

$threadId = Validator::positiveInt(Request::input('thread_id') ?? Request::input('id')) ?? 0;
$desiredSolved = Validator::parseBool(Request::input('is_solved'), null);

$result = $app->threads()->setSolved($threadId, (int) $currentUser['id'], $desiredSolved);

if (Request::wantsJson()) {
    Response::json(['ok' => true, 'data' => $result]);
}

Session::flash('success', $result['is_solved'] ? 'Thread marked as solved.' : 'Thread marked as unsolved.');
$fallback = 'thread.php?id=' . $threadId;
$returnTo = Request::input('return_to');
Response::redirect(Response::safeRedirectTarget($app->config(), is_string($returnTo) ? $returnTo : null, $fallback));
