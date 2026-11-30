<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Security\Session;
use ThreadHub\Security\Validator;
use ThreadHub\ValidationException;

$app = App::boot();
Request::requireMethod(['POST']);

$currentUser = $app->requirePageAuth();
$app->verifyPostCsrf();

$body = Request::body();
$action = strtolower(trim((string) ($body['action'] ?? 'create')));
$userId = (int) $currentUser['id'];

if ($action === 'create') {
    $threadId = Validator::positiveInt($body['thread_id'] ?? null) ?? 0;
    try {
        $reply = $app->replies()->createReply(
            $threadId,
            $userId,
            $body,
            $app->uploadedMediaFile(),
            Request::clientIp()
        );
        if (Request::wantsJson()) {
            Response::json(['ok' => true, 'data' => $reply], 201);
        }
        Session::flash('success', 'Reply posted.');
        Response::redirect(Response::appUrl($app->config(), 'thread.php', ['id' => $threadId]) . '#reply-' . $reply['id']);
    } catch (ValidationException $e) {
        if (Request::wantsJson()) {
            throw $e;
        }
        Session::setFormFeedback('reply_create', $e->getErrors(), $body);
        Session::flash('error', $e->getMessage());
        $target = $threadId > 0
            ? Response::appUrl($app->config(), 'thread.php', ['id' => $threadId])
            : Response::appUrl($app->config(), 'index.php');
        Response::redirect($target);
    }
}

if ($action === 'edit') {
    $replyId = Validator::positiveInt($body['reply_id'] ?? null) ?? 0;
    $threadIdHint = Validator::positiveInt($body['thread_id'] ?? null) ?? 0;
    try {
        $reply = $app->replies()->updateReply($replyId, $userId, $body, $app->uploadedMediaFile());
        if (Request::wantsJson()) {
            Response::json(['ok' => true, 'data' => $reply]);
        }
        Session::flash('success', 'Reply updated.');
        Response::redirect(Response::appUrl($app->config(), 'thread.php', ['id' => $reply['thread_id']]) . '#reply-' . $reply['id']);
    } catch (ValidationException $e) {
        if (Request::wantsJson()) {
            throw $e;
        }
        Session::setFormFeedback('reply_edit_' . $replyId, $e->getErrors(), $body);
        Session::flash('error', $e->getMessage());
        $query = $threadIdHint > 0 ? ['id' => $threadIdHint, 'edit_reply' => $replyId] : [];
        $target = $threadIdHint > 0
            ? Response::appUrl($app->config(), 'thread.php', $query) . '#reply-' . $replyId
            : Response::appUrl($app->config(), 'my-posts.php');
        Response::redirect($target);
    }
}

if ($action === 'delete') {
    $replyId = Validator::positiveInt($body['reply_id'] ?? null) ?? 0;
    $result = $app->replies()->deleteReply($replyId, $userId);
    if (Request::wantsJson()) {
        Response::json(['ok' => true, 'data' => $result]);
    }
    Session::flash(
        'success',
        $result['mode'] === 'soft_deleted'
            ? 'Reply content removed; placeholder kept for existing replies.'
            : 'Reply deleted.'
    );
    $returnTo = Request::input('return_to');
    $fallback = 'thread.php?id=' . $result['thread_id'];
    Response::redirect(Response::safeRedirectTarget($app->config(), is_string($returnTo) ? $returnTo : null, $fallback));
}

throw new ValidationException(['action' => 'Unsupported reply action.']);
