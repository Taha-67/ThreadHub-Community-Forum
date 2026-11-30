<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;

$app = App::boot();
Request::requireMethod(['GET']);

$user = $app->auth()->requireAuth();
$userId = (int) $user['id'];

$tab = strtolower(trim((string) Request::query('tab', 'all')));
if (!in_array($tab, ['all', 'threads', 'replies'], true)) {
    $tab = 'all';
}
$page = max(1, (int) Request::query('page', 1));
$perPage = (int) $app->config()->get('forum.profile_items_per_page', 20);

$data = ['tab' => $tab];
if ($tab !== 'replies') {
    $data['threads'] = $app->profiles()->getUserThreads($userId, $userId, $page, $perPage);
}
if ($tab !== 'threads') {
    $data['replies'] = $app->profiles()->getUserReplies($userId, $userId, $page, $perPage);
}

Response::json(['ok' => true, 'data' => $data]);
