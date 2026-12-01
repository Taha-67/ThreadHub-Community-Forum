<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Security\Validator;
use ThreadHub\ValidationException;

$app = App::boot();
Request::requireMethod(['GET', 'POST']);

$currentUser = $app->auth()->currentUser();
$viewerId = $currentUser['id'] ?? null;

if (Request::method() === 'GET') {
    $idParam = Request::query('id');
    if ($idParam !== null && $idParam !== '') {
        $threadId = Validator::positiveInt($idParam) ?? 0;
        $countView = Validator::parseBool(Request::query('count_view', false), false) ?? false;
        $includeReplies = Validator::parseBool(Request::query('include_replies', true), true) ?? true;
        $replySort = (string) Request::query('reply_sort', 'top');

        $thread = $app->threads()->getThread($threadId, $viewerId, $countView);
        $payload = [
            'thread' => $thread,
            'threadContext' => $app->stats()->getThreadContext($threadId),
        ];
        if ($includeReplies) {
            $payload['replies'] = $app->replies()->getThreadReplies($threadId, $viewerId, $replySort);
        }
        Response::json(['ok' => true, 'data' => $payload]);
    }

    $feed = $app->threads()->getFeed([
        'q' => Request::query('q', ''),
        'tag' => Request::query('tag', ''),
        'category' => Request::query('category', ''),
        'status' => Request::query('status', 'all'),
        'featured' => Request::query('featured'),
        'sort' => Request::query('sort', 'latest'),
        'page' => Request::query('page', 1),
    ], $viewerId);

    $communityStats = $app->stats()->getCommunityStats();
    $categoryContext = $app->resolveCategoryContext(
        is_string($feed['filters']['category'] ?? null) ? $feed['filters']['category'] : null
    );

    Response::json([
        'ok' => true,
        'data' => [
            'feed' => $feed,
            'categories' => $communityStats['categories'],
            'communityStats' => $communityStats,
            'categoryContext' => $categoryContext,
            'active' => array_slice($app->threads()->getFeed([
                'category' => $feed['filters']['category'] ?? '',
                'sort' => 'most_replied',
            ], $viewerId)['items'], 0, 4),
        ],
    ]);
}

$user = $app->auth()->requireAuth();
$app->verifyPostCsrf();
$body = Request::body();
$action = strtolower(trim((string) (Request::query('action') ?? $body['action'] ?? 'create')));
$userId = (int) $user['id'];

if ($action === 'create') {
    $created = $app->createThreadWithMedia($userId, $body, $app->uploadedMediaFile(), Request::clientIp());
    Response::json(['ok' => true, 'data' => $created], 201);
}

if ($action === 'update') {
    $threadId = Validator::positiveInt($body['thread_id'] ?? $body['id'] ?? Request::query('id')) ?? 0;
    $updated = $app->updateThreadWithMedia($threadId, $userId, $body, $app->uploadedMediaFile());
    Response::json(['ok' => true, 'data' => $updated]);
}

if ($action === 'delete') {
    $threadId = Validator::positiveInt($body['thread_id'] ?? $body['id'] ?? Request::query('id')) ?? 0;
    $app->threads()->deleteThread($threadId, $userId);
    Response::json(['ok' => true, 'data' => ['deleted_thread_id' => $threadId]]);
}

if ($action === 'solved') {
    $threadId = Validator::positiveInt($body['thread_id'] ?? $body['id'] ?? Request::query('id')) ?? 0;
    $desired = Validator::parseBool($body['is_solved'] ?? null, null);
    $result = $app->threads()->setSolved($threadId, $userId, $desired);
    Response::json(['ok' => true, 'data' => $result]);
}

throw new ValidationException(['action' => 'Unsupported thread action. Use create, update, delete, or solved.']);
