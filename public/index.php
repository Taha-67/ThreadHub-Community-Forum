<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\View;

$app = App::boot();
Request::requireMethod(['GET']);

$currentUser = $app->auth()->currentUser();
$viewerId = $currentUser['id'] ?? null;

$feed = $app->threads()->getFeed([
    'q' => Request::query('q', ''),
    'category' => Request::query('category', ''),
    'sort' => Request::query('sort', 'newest'),
    'page' => Request::query('page', 1),
], $viewerId);

$data = $app->baseViewData($currentUser) + [
    'feed' => $feed,
];

View::render('pages/feed', $data);
