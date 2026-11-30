<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;

$app = App::boot();
Request::requireMethod(['GET']);

$app->auth()->requireAuth();

$query = (string) Request::query('q', '');
$limit = max(1, min(24, (int) Request::query('limit', 18)));
$cursor = (string) Request::query('cursor', '');

$result = $app->gifs()->search($query, $limit, $cursor);
Response::json(['ok' => true, 'data' => $result]);
