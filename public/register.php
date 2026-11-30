<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Http\View;
use ThreadHub\Security\Session;
use ThreadHub\ValidationException;

$app = App::boot();
Request::requireMethod(['GET', 'POST']);

$currentUser = $app->auth()->currentUser();
if ($currentUser !== null && !Request::isPost()) {
    Response::redirect(Response::appUrl($app->config(), 'index.php'));
}

if (Request::isPost()) {
    $app->verifyPostCsrf();
    $body = Request::body();

    if ($currentUser !== null) {
        Response::redirect(Response::appUrl($app->config(), 'index.php'));
    }

    try {
        $displayName = isset($body['display_name']) ? (string) $body['display_name'] : null;
        $user = $app->auth()->register(
            (string) ($body['username'] ?? ''),
            (string) ($body['email'] ?? ''),
            (string) ($body['password'] ?? ''),
            (string) ($body['password_confirm'] ?? ''),
            $displayName
        );

        if (Request::wantsJson()) {
            Response::json(['ok' => true, 'data' => $user], 201);
        }

        Session::flash('success', 'Account created. Please log in with your credentials.');
        Response::redirect(Response::appUrl($app->config(), 'login.php'));
    } catch (ValidationException $e) {
        if (Request::wantsJson()) {
            throw $e;
        }
        Session::setFormFeedback('register', $e->getErrors(), $body);
        Session::flash('error', $e->getMessage());
        Response::redirect(Response::appUrl($app->config(), 'register.php'));
    }
}

$data = $app->baseViewData(null, 'register');
View::render('pages/register', $data);
