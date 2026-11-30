<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Http\View;
use ThreadHub\RateLimitException;
use ThreadHub\Security\Session;
use ThreadHub\ValidationException;

Response::sendNoCacheNoReferrerHeaders();
$app = App::boot();
Request::requireMethod(['GET', 'POST']);

$currentUser = $app->auth()->currentUser();

if (Request::isPost()) {
    $app->verifyPostCsrf();
    $body = Request::body();
    $email = (string) ($body['email'] ?? '');

    try {
        $result = $app->passwordReset()->requestReset($email, Request::clientIp());

        if (Request::wantsJson()) {
            Response::json(['ok' => true, 'data' => $result]);
        }

        Session::flash('success', $result['message']);
        Response::redirect(Response::appUrl($app->config(), 'forgot-password.php'));
    } catch (ValidationException $e) {
        if (Request::wantsJson()) {
            throw $e;
        }
        Session::setFormFeedback('forgot_password', $e->getErrors(), ['email' => $email]);
        Session::flash('error', $e->getMessage());
        Response::redirect(Response::appUrl($app->config(), 'forgot-password.php'));
    } catch (RateLimitException $e) {
        if (Request::wantsJson()) {
            throw $e;
        }
        if (!headers_sent()) {
            header('Retry-After: ' . $e->getRetryAfter());
        }
        $data = $app->baseViewData($currentUser) + [
            'errors' => ['general' => $e->getMessage()],
            'old' => ['email' => $email],
            'retryAfter' => $e->getRetryAfter(),
        ];
        View::render('pages/forgot-password', $data, 429);
    }
}

$data = $app->baseViewData($currentUser, 'forgot_password');
View::render('pages/forgot-password', $data);
