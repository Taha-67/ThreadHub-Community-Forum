<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\AuthenticationException;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Http\View;
use ThreadHub\RateLimitException;
use ThreadHub\Security\Session;
use ThreadHub\ValidationException;

$app = App::boot();
Request::requireMethod(['GET', 'POST']);

$currentUser = $app->auth()->currentUser();
$rawRedirect = Request::isPost() ? Request::input('redirect') : Request::query('redirect');
$safeRedirect = Response::safeRedirectTarget(
    $app->config(),
    is_string($rawRedirect) ? $rawRedirect : null,
    'index.php'
);

if ($currentUser !== null && !Request::isPost()) {
    Response::redirect($safeRedirect);
}

if (Request::isPost()) {
    $app->verifyPostCsrf();
    $body = Request::body();
    $identity = (string) ($body['identity'] ?? ($body['username'] ?? ''));
    $password = (string) ($body['password'] ?? '');

    try {
        $user = $app->auth()->login($identity, $password, Request::clientIp(), true);

        if (Request::wantsJson()) {
            Response::json([
                'ok' => true,
                'data' => [
                    'user' => $user,
                    'csrf_token' => csrf_token(),
                    'redirect' => $safeRedirect,
                ],
            ]);
        }

        Session::flash('success', 'Welcome back, ' . $user['username'] . '.');
        Response::redirect($safeRedirect);
    } catch (ValidationException $e) {
        if (Request::wantsJson()) {
            throw $e;
        }
        Session::setFormFeedback('login', $e->getErrors(), ['identity' => $identity]);
        Session::flash('error', $e->getMessage());
        $query = is_string($rawRedirect) && $rawRedirect !== '' ? ['redirect' => $rawRedirect] : [];
        Response::redirect(Response::appUrl($app->config(), 'login.php', $query));
    } catch (AuthenticationException $e) {
        if (Request::wantsJson()) {
            throw $e;
        }
        Session::setFormFeedback('login', ['general' => $e->getMessage()], ['identity' => $identity]);
        Session::flash('error', $e->getMessage());
        $query = is_string($rawRedirect) && $rawRedirect !== '' ? ['redirect' => $rawRedirect] : [];
        Response::redirect(Response::appUrl($app->config(), 'login.php', $query));
    } catch (RateLimitException $e) {
        if (Request::wantsJson()) {
            throw $e;
        }
        if (!headers_sent()) {
            header('Retry-After: ' . $e->getRetryAfter());
        }
        $data = $app->baseViewData(null) + [
            'errors' => ['general' => $e->getMessage()],
            'old' => ['identity' => $identity],
            'redirect' => is_string($rawRedirect) ? $rawRedirect : '',
            'retryAfter' => $e->getRetryAfter(),
        ];
        View::render('pages/login', $data, 429);
    }
}

$data = $app->baseViewData(null, 'login') + [
    'redirect' => is_string($rawRedirect) ? $rawRedirect : '',
];
View::render('pages/login', $data);
