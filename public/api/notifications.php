<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Security\Validator;
use ThreadHub\Services\NotificationService;
use ThreadHub\ValidationException;

$app = App::boot();
Request::requireMethod(['GET', 'POST']);
$userId = (int) $app->auth()->requireAuth()['id'];
$notifications = new NotificationService($app->pdo(), $app->config());
Response::sendNoCacheNoReferrerHeaders();
if (Request::isPost()) {
    $app->verifyPostCsrf();
    $body = Request::body();
    $id = Validator::positiveInt($body['notification_id'] ?? null);
    match ($body['action'] ?? '') {
        'mark_all_read' => $notifications->markRead($userId, null),
        'mark_read' => $notifications->markRead($userId, $id ?? throw new ValidationException(['notification_id' => 'Choose a notification.'])),
        default => throw new ValidationException(['action' => 'Choose a notification action.']),
    };
}
Response::json(['ok' => true, 'data' => $notifications->inbox($userId, Request::query('filter') === 'unread')]);
