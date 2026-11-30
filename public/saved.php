<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Http\View;

$app = App::boot();
Request::requireMethod(['GET']);

$currentUser = $app->requirePageAuth(Response::appUrl($app->config(), 'saved.php'));
$userId = (int) $currentUser['id'];
$page = max(1, (int) Request::query('page', 1));
$perPage = (int) $app->config()->get('forum.threads_per_page', 20);

$saved = $app->threads()->getSavedThreads($userId, $page, $perPage);

$data = $app->baseViewData($currentUser) + [
    'saved' => $saved,
];

View::render('pages/saved', $data);
