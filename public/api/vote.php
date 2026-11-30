<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Security\Validator;
use ThreadHub\ValidationException;

$app = App::boot();
Request::requireMethod(['POST']);

$user = $app->auth()->requireAuth();
$app->verifyPostCsrf();

$body = Request::body();
$targetType = strtolower(trim((string) ($body['target_type'] ?? '')));
$targetId = Validator::positiveInt($body['target_id'] ?? null) ?? 0;

$rawValue = $body['value'] ?? null;
if (!is_numeric($rawValue) || !in_array((int) $rawValue, [-1, 0, 1], true)) {
    throw new ValidationException(['value' => 'Vote value must be 1, -1, or 0.']);
}
$value = (int) $rawValue;
$userId = (int) $user['id'];

$result = match ($targetType) {
    'thread' => $app->votes()->voteThread($userId, $targetId, $value),
    'reply' => $app->votes()->voteReply($userId, $targetId, $value),
    default => throw new ValidationException(['target_type' => 'Vote target must be thread or reply.']),
};

Response::json(['ok' => true, 'data' => $result]);
