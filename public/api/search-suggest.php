<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;

$app = App::boot();
Request::requireMethod(['GET']);

$q = (string) Request::query('q', '');
$limit = max(1, min(20, (int) Request::query('limit', 8)));

Response::json([
    'ok' => true,
    'data' => $app->search()->suggest($q, $limit),
]);
