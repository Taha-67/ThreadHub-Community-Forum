<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli-server' || !preg_match('/^threadhub_v2_test(?:_[a-z0-9]+)?$/D', (string) getenv('DB_NAME'))) {
    http_response_code(403);
    exit;
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($path === '/__threadhub/test-schema') {
    require_once dirname(__DIR__) . '/src/bootstrap.php';
    $config = new \ThreadHub\Config();
    $pdo = (new \ThreadHub\Database($config))->pdo();
    header('Content-Type: application/json');
    echo json_encode(['database' => $pdo->query('SELECT DATABASE()')->fetchColumn()], JSON_THROW_ON_ERROR);
    return true;
}
if (str_starts_with($path, '/ui/')) {
    $_GET['asset'] = substr($path, 4);
    require dirname(__DIR__) . '/public/forum-asset.php';
    return true;
}
return false;
