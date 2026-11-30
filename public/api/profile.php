<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\AuthorizationException;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\NotFoundException;
use ThreadHub\Security\Validator;

$app = App::boot();
Request::requireMethod(['GET', 'POST']);

$currentUser = $app->auth()->currentUser();

if (Request::method() === 'POST') {
    $user = $app->auth()->requireAuth();
    $app->verifyPostCsrf();
    $body = Request::body();

    if (isset($body['user_id']) && $body['user_id'] !== '' && (int) $body['user_id'] !== (int) $user['id']) {
        throw new AuthorizationException('You can only edit your own profile.');
    }

    $updated = $app->profiles()->updateOwnProfile((int) $user['id'], $body, Request::file('avatar'));
    Response::json(['ok' => true, 'data' => $updated]);
}

$viewerId = $currentUser['id'] ?? null;
$username = trim((string) Request::query('u', ''));
$profileId = Validator::positiveInt(Request::query('id'));

if ($username !== '') {
    $profile = $app->profiles()->getProfileByUsername($username, $viewerId);
} elseif ($profileId !== null) {
    $profile = $app->profiles()->getProfileById($profileId, $viewerId);
} elseif ($currentUser !== null) {
    $profile = $app->profiles()->getProfileById((int) $currentUser['id'], $viewerId);
} else {
    throw new NotFoundException('User profile not found.');
}

$page = max(1, (int) Request::query('page', 1));
$perPage = (int) $app->config()->get('forum.profile_items_per_page', 20);
$tab = strtolower(trim((string) Request::query('tab', 'all')));

$data = ['profile' => $profile];
if ($tab === 'threads' || $tab === 'all') {
    $data['threads'] = $app->profiles()->getUserThreads((int) $profile['id'], $viewerId, $page, $perPage);
}
if ($tab === 'replies' || $tab === 'all') {
    $data['replies'] = $app->profiles()->getUserReplies((int) $profile['id'], $viewerId, $page, $perPage);
}

Response::json(['ok' => true, 'data' => $data]);
