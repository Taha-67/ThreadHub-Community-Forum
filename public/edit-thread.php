<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\AuthorizationException;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Http\View;
use ThreadHub\Security\Session;
use ThreadHub\Security\Validator;
use ThreadHub\ValidationException;

$app = App::boot();
Request::requireMethod(['GET', 'POST']);

$rawId = Request::isPost()
    ? (Request::input('id') ?? Request::query('id'))
    : Request::query('id');
$threadId = Validator::positiveInt($rawId) ?? 0;

$currentUser = $app->requirePageAuth(
    Response::appUrl($app->config(), 'edit-thread.php', $threadId > 0 ? ['id' => $threadId] : [])
);

$thread = $app->threads()->getThread($threadId, (int) $currentUser['id'], false);
if (!$thread['is_owner']) {
    throw new AuthorizationException('You can only edit your own threads.');
}

$formKey = 'thread_edit_' . $threadId;

if (Request::isPost()) {
    $app->verifyPostCsrf();
    $body = Request::body();

    try {
        $updated = $app->updateThreadWithMedia(
            $threadId,
            (int) $currentUser['id'],
            $body,
            $app->uploadedMediaFile()
        );

        if (Request::wantsJson()) {
            Response::json(['ok' => true, 'data' => $updated]);
        }

        Session::flash('success', 'Thread updated.');
        Response::redirect(Response::appUrl($app->config(), 'thread.php', ['id' => $threadId]));
    } catch (ValidationException $e) {
        if (Request::wantsJson()) {
            throw $e;
        }
        Session::setFormFeedback($formKey, $e->getErrors(), $body);
        Session::flash('error', $e->getMessage());
        Response::redirect(Response::appUrl($app->config(), 'edit-thread.php', ['id' => $threadId]));
    }
}

$data = $app->baseViewData($currentUser, $formKey) + [
    'thread' => $thread,
];

View::render('pages/edit-thread', $data);
