<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\AuthorizationException;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Http\View;
use ThreadHub\Security\Session;
use ThreadHub\Security\Validator;
use ThreadHub\ValidationException;

$app = App::boot();
Request::requireMethod(['GET', 'POST']);

$currentUser = $app->auth()->currentUser();

if (Request::isPost()) {
    $currentUser = $app->requirePageAuth(Response::appUrl($app->config(), 'profile.php'));
    $app->verifyPostCsrf();
    $body = Request::body();

    if (isset($body['user_id']) && $body['user_id'] !== '' && (int) $body['user_id'] !== (int) $currentUser['id']) {
        throw new AuthorizationException('You can only edit your own profile.');
    }

    try {
        $updated = $app->profiles()->updateOwnProfile(
            (int) $currentUser['id'],
            $body,
            Request::file('avatar')
        );

        if (Request::wantsJson()) {
            Response::json(['ok' => true, 'data' => $updated]);
        }

        Session::flash('success', 'Profile updated.');
        Response::redirect(Response::appUrl($app->config(), 'profile.php', ['u' => $updated['username']]));
    } catch (ValidationException $e) {
        if (Request::wantsJson()) {
            throw $e;
        }
        Session::setFormFeedback('profile_edit', $e->getErrors(), $body);
        Session::flash('error', $e->getMessage());
        Response::redirect(Response::appUrl($app->config(), 'profile.php', ['u' => $currentUser['username']]));
    }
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
    $currentUser = $app->requirePageAuth(Response::appUrl($app->config(), 'profile.php'));
    $profile = $app->profiles()->getProfileById((int) $currentUser['id'], (int) $currentUser['id']);
}

$tab = strtolower(trim((string) Request::query('tab', 'threads')));
if (!in_array($tab, ['threads', 'replies'], true)) {
    $tab = 'threads';
}
$page = max(1, (int) Request::query('page', 1));
$perPage = (int) $app->config()->get('forum.profile_items_per_page', 20);

$threads = $app->profiles()->getUserThreads((int) $profile['id'], $viewerId, $tab === 'threads' ? $page : 1, $perPage);
$replies = $app->profiles()->getUserReplies((int) $profile['id'], $viewerId, $tab === 'replies' ? $page : 1, $perPage);

$data = $app->baseViewData($currentUser, 'profile_edit') + [
    'profile' => $profile,
    'tab' => $tab,
    'threads' => $threads,
    'replies' => $replies,
];

View::render('pages/profile', $data);
