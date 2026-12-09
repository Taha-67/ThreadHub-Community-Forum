<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\View;

$app = App::boot();
Request::requireMethod(['GET']);
$currentUser = $app->auth()->currentUser();

// The browser loads the feed through the JSON API after mounting the shared UI.
if (!Request::wantsJson()) {
    View::render('pages/feed', [
        'userPreferences' => $currentUser === null ? null : $app->preferences()->getForUser((int) $currentUser['id']),
    ]);
}

$viewerId = $currentUser['id'] ?? null;

$feed = $app->threads()->getFeed([
    'q' => Request::query('q', ''),
    'tag' => Request::query('tag', ''),
    'category' => Request::query('category', ''),
    'status' => Request::query('status', 'all'),
    'featured' => Request::query('featured'),
    'sort' => Request::query('sort', 'latest'),
    'page' => Request::query('page', 1),
], $viewerId);

$categoryContext = $app->resolveCategoryContext(
    is_string($feed['filters']['category'] ?? null) ? $feed['filters']['category'] : null
);

$data = $app->baseViewData($currentUser) + [
    'feed' => $feed,
    'categoryContext' => $categoryContext,
];

View::render('pages/feed', $data);
