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

$currentUser = $app->requirePageAuth(Response::appUrl($app->config(), 'create-thread.php'));

if (Request::isPost()) {
    $app->verifyPostCsrf();
    $body = Request::body();

    try {
        $thread = $app->createThreadWithMedia(
            (int) $currentUser['id'],
            $body,
            $app->uploadedMediaFile(),
            Request::clientIp()
        );

        if (Request::wantsJson()) {
            Response::json(['ok' => true, 'data' => $thread], 201);
        }

        Session::flash('success', 'Thread created.');
        Response::redirect(Response::appUrl($app->config(), 'thread.php', ['id' => $thread['id']]));
    } catch (ValidationException $e) {
        if (Request::wantsJson()) {
            throw $e;
        }
        Session::setFormFeedback('thread_create', $e->getErrors(), $body);
        Session::flash('error', $e->getMessage());
        Response::redirect(Response::appUrl($app->config(), 'create-thread.php'));
    }
}

$data = $app->baseViewData($currentUser, 'thread_create');
View::render('pages/create-thread', $data);
