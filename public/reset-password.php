<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Http\View;
use ThreadHub\Security\Session;
use ThreadHub\ValidationException;

Response::sendNoCacheNoReferrerHeaders();
$app = App::boot();
Request::requireMethod(['GET', 'POST']);

$currentUser = $app->auth()->currentUser();

if (Request::method() === 'GET' && Request::query('token') !== null) {
    $rawToken = trim((string) Request::query('token', ''));
    if ($rawToken !== '') {
        Session::setPendingResetToken($rawToken);
    } else {
        Session::clearPendingResetToken();
    }
    Response::redirect(Response::appUrl($app->config(), 'reset-password.php'), 303);
}

if (Request::isPost()) {
    $app->verifyPostCsrf();
    $body = Request::body();
    $password = (string) ($body['password'] ?? '');
    $passwordConfirm = (string) ($body['password_confirm'] ?? '');

    $pendingToken = Session::getPendingResetToken();
    $token = $pendingToken ?? (is_string($body['token'] ?? null) ? trim((string) $body['token']) : '');

    try {
        $result = $app->passwordReset()->consumeReset($token, $password, $passwordConfirm);

        if (Request::wantsJson()) {
            Response::json(['ok' => true, 'data' => $result]);
        }

        Session::flash('success', $result['message']);
        Response::redirect(Response::appUrl($app->config(), 'login.php'));
    } catch (ValidationException $e) {
        if (Request::wantsJson()) {
            throw $e;
        }
        $errors = $e->getErrors();
        if (isset($errors['token'])) {
            Session::clearPendingResetToken();
        }
        Session::setFormFeedback('reset_password', $errors, []);
        Session::flash('error', $e->getMessage());
        Response::redirect(Response::appUrl($app->config(), 'reset-password.php'));
    }
}

$pendingToken = Session::getPendingResetToken();
$hasToken = $pendingToken !== null;
$tokenValid = $hasToken && $app->passwordReset()->verifyToken($pendingToken);
if ($hasToken && !$tokenValid) {
    Session::clearPendingResetToken();
}

$data = $app->baseViewData($currentUser, 'reset_password') + [
    'hasToken' => $hasToken,
    'tokenValid' => $tokenValid,
];

View::render('pages/reset-password', $data);
