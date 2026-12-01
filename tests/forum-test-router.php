<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli-server' || getenv('DB_NAME') !== 'threadhub_v2_test') {
    http_response_code(403);
    exit;
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (str_starts_with($path, '/ui/')) {
    $_GET['asset'] = substr($path, 4);
    require dirname(__DIR__) . '/public/forum-asset.php';
    return true;
}
return false;
