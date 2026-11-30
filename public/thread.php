<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\View;
use ThreadHub\Security\Session;
use ThreadHub\Security\Validator;

$app = App::boot();
Request::requireMethod(['GET']);

$currentUser = $app->auth()->currentUser();
$viewerId = $currentUser['id'] ?? null;

$threadId = Validator::positiveInt(Request::query('id')) ?? 0;
$replySort = (string) Request::query('reply_sort', 'top');
$highlightId = Validator::positiveInt(Request::query('highlight'));

$thread = $app->threads()->getThread($threadId, $viewerId, true);
$replies = $app->replies()->getThreadReplies($threadId, $viewerId, $replySort);
$threadContext = $app->stats()->getThreadContext($threadId);

$replyEditFeedback = null;
$editReplyId = Validator::positiveInt(Request::query('edit_reply'));
if ($editReplyId !== null) {
    $replyEditFeedback = Session::consumeFormFeedback('reply_edit_' . $editReplyId);
}

$data = $app->baseViewData($currentUser, 'reply_create') + [
    'thread' => $thread,
    'replies' => $replies,
    'threadContext' => $threadContext,
    'highlightReplyId' => $highlightId,
    'editReplyId' => $editReplyId,
    'replyEditFeedback' => $replyEditFeedback,
];

View::render('pages/thread', $data);
