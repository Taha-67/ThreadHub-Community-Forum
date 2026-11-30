<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Security\Session;

$app = App::boot();
Request::requireMethod(['POST']);

$app->verifyPostCsrf();
$app->auth()->logout();

if (Request::wantsJson()) {
    Session::start($app->config());
    Response::json([
        'ok' => true,
        'data' => [
            'authenticated' => false,
            'csrf_token' => csrf_token(),
            'redirect' => Response::appUrl($app->config(), 'index.php'),
        ],
    ]);
}

Session::start($app->config());
Session::flash('success', 'You have been logged out.');
Response::redirect(Response::appUrl($app->config(), 'index.php'));
