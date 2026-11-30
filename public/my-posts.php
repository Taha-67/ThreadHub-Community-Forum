<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Http\View;

$app = App::boot();
Request::requireMethod(['GET']);

$currentUser = $app->requirePageAuth(Response::appUrl($app->config(), 'my-posts.php'));
$userId = (int) $currentUser['id'];

$tab = strtolower(trim((string) Request::query('tab', 'all')));
if (!in_array($tab, ['all', 'threads', 'replies'], true)) {
    $tab = 'all';
}
$page = max(1, (int) Request::query('page', 1));
$perPage = (int) $app->config()->get('forum.profile_items_per_page', 20);

$threads = $tab === 'replies'
    ? ['items' => [], 'pagination' => ['page' => 1, 'per_page' => $perPage, 'total_items' => 0, 'total_pages' => 1, 'has_prev' => false, 'has_next' => false]]
    : $app->profiles()->getUserThreads($userId, $userId, $page, $perPage);

$replies = $tab === 'threads'
    ? ['items' => [], 'pagination' => ['page' => 1, 'per_page' => $perPage, 'total_items' => 0, 'total_pages' => 1, 'has_prev' => false, 'has_next' => false]]
    : $app->profiles()->getUserReplies($userId, $userId, $page, $perPage);

$data = $app->baseViewData($currentUser) + [
    'tab' => $tab,
    'threads' => $threads,
    'replies' => $replies,
];

View::render('pages/my-posts', $data);
