<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use ThreadHub\Http\ForumAssets;
use ThreadHub\Http\Request;

$method = Request::method();
if (!in_array($method, ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}
$asset = Request::query('asset', '');
$path = is_string($asset) ? ForumAssets::resolve($asset) : null;
if ($path === null) {
    http_response_code(404);
    exit;
}
$mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
    'js' => 'text/javascript; charset=utf-8',
    'css' => 'text/css; charset=utf-8',
    'json' => 'application/json; charset=utf-8',
    'jpg', 'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
    'webp' => 'image/webp',
    'svg' => 'image/svg+xml',
    default => 'text/plain; charset=utf-8',
};
$etag = '"' . filemtime($path) . '-' . filesize($path) . '"';
header('Content-Type: ' . $mime);
header('X-Content-Type-Options: nosniff');
header(str_starts_with($mime, 'image/')
    ? 'Cache-Control: public, max-age=3600'
    : 'Cache-Control: public, max-age=0, must-revalidate');
header('ETag: ' . $etag);
if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
    http_response_code(304);
    exit;
}
header('Content-Length: ' . filesize($path));
if ($method !== 'HEAD') {
    readfile($path);
}
