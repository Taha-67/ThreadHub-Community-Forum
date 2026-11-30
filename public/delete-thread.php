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
$app->threads()->deleteThread($threadId, (int) $currentUser['id']);

if (Request::wantsJson()) {
    Response::json([
        'ok' => true,
        'data' => [
            'deleted_thread_id' => $threadId,
            'redirect' => Response::appUrl($app->config(), 'index.php'),
        ],
    ]);
}

Session::flash('success', 'Thread deleted.');
$returnTo = Request::input('return_to');
Response::redirect(Response::safeRedirectTarget($app->config(), is_string($returnTo) ? $returnTo : null, 'index.php'));
