<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\AuthorizationException;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Security\Validator;
use ThreadHub\ValidationException;

$app = App::boot();
Request::requireMethod(['POST']);
$user = $app->auth()->requireAuth();
$app->verifyPostCsrf();
if ($user['role'] !== 'admin') {
    throw new AuthorizationException('Administrator access is required.');
}
$body = Request::body();
$threadId = Validator::positiveInt($body['thread_id'] ?? null) ?? 0;
$replyId = Validator::positiveInt($body['reply_id'] ?? null) ?? 0;
$userId = (int) $user['id'];

switch ($body['action'] ?? '') {
    case 'feature':
        $app->threads()->getThread($threadId);
        $featured = Validator::parseBool($body['is_featured'] ?? null);
        if ($featured === null) {
            throw new ValidationException(['is_featured' => 'Specify whether to feature the thread.']);
        }
        $stmt = $app->pdo()->prepare('UPDATE threads SET is_featured = ? WHERE id = ?');
        $stmt->execute([(int) $featured, $threadId]);
        break;
    case 'delete_thread':
        $app->threads()->deleteThread($threadId, $userId, true);
        break;
    case 'delete_reply':
        $app->replies()->deleteReply($replyId, $userId, true);
        break;
    default:
        throw new ValidationException(['action' => 'Choose a moderation action.']);
}
Response::json(['ok' => true, 'data' => ['thread_id' => $threadId, 'reply_id' => $replyId]]);
