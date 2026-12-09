<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\AuthorizationException;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\NotFoundException;
use ThreadHub\Security\Validator;
use ThreadHub\ValidationException;

$app = App::boot();
Request::requireMethod(['GET', 'POST']);

$currentUser = $app->auth()->currentUser();

if (Request::method() === 'POST') {
    $user = $app->auth()->requireAuth();
    $app->verifyPostCsrf();
    $body = Request::body();
    $action = strtolower(trim((string) (Request::query('action') ?? $body['action'] ?? 'update_profile')));

    if ($action === 'update_profile') {
        if (isset($body['user_id']) && $body['user_id'] !== '' && (int) $body['user_id'] !== (int) $user['id']) {
            throw new AuthorizationException('You can only edit your own profile.');
        }

        $updated = $app->profiles()->updateOwnProfile((int) $user['id'], $body, Request::file('avatar'));
        Response::json(['ok' => true, 'data' => $updated]);
    }

    if ($action === 'change_username') {
        $newUsername = (string) ($body['new_username'] ?? ($body['username'] ?? ''));
        $currentPassword = (string) ($body['current_password'] ?? '');
        $updated = $app->profiles()->changeUsername((int) $user['id'], $newUsername, $currentPassword);
        Response::json(['ok' => true, 'data' => $updated]);
    }

    if ($action === 'change_password') {
        $app->auth()->changePassword(
            (int) $user['id'],
            (string) ($body['current_password'] ?? ''),
            (string) ($body['password'] ?? ''),
            (string) ($body['password_confirm'] ?? ''),
            Request::clientIp()
        );
        Response::sendNoCacheNoReferrerHeaders();
        Response::json(['ok' => true, 'data' => ['csrf_token' => csrf_token()]]);
    }

    throw new ValidationException(['action' => 'Unsupported profile action.']);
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

$data = [
    'profile' => $profile,
    'tab' => $tab,
];
if ($tab === 'threads' || $tab === 'all' || $tab === 'overview') {
    $data['threads'] = $app->profiles()->getUserThreads((int) $profile['id'], $viewerId, $tab === 'threads' ? $page : 1, $perPage);
}
if ($tab === 'replies' || $tab === 'all' || $tab === 'overview') {
    $data['replies'] = $app->profiles()->getUserReplies((int) $profile['id'], $viewerId, $tab === 'replies' ? $page : 1, $perPage);
}
if ($tab === 'overview') {
    $data['reputation_events'] = $app->reputation()->getRecentEventsForUser((int) $profile['id'], 10);
}

Response::json(['ok' => true, 'data' => $data]);
