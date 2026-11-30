<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\AuthorizationException;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Http\View;
use ThreadHub\NotFoundException;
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
    $action = strtolower(trim((string) ($body['action'] ?? 'update_profile')));

    if ($action === 'update_profile') {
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

    if ($action === 'change_username') {
        $newUsername = (string) ($body['new_username'] ?? ($body['username'] ?? ''));
        $currentPassword = (string) ($body['current_password'] ?? '');

        try {
            $updated = $app->profiles()->changeUsername(
                (int) $currentUser['id'],
                $newUsername,
                $currentPassword
            );

            if (Request::wantsJson()) {
                Response::json(['ok' => true, 'data' => $updated]);
            }

            Session::flash('success', 'Username updated.');
            Response::redirect(Response::appUrl($app->config(), 'profile.php', ['u' => $updated['username']]));
        } catch (ValidationException $e) {
            if (Request::wantsJson()) {
                throw $e;
            }
            Session::setFormFeedback('username_change', $e->getErrors(), ['new_username' => $newUsername]);
            Session::flash('error', $e->getMessage());
            Response::redirect(Response::appUrl($app->config(), 'profile.php', ['u' => $currentUser['username']]));
        }
    }

    throw new ValidationException(['action' => 'Unsupported profile action.']);
}

$viewerId = $currentUser['id'] ?? null;
$username = trim((string) Request::query('u', ''));
$rawId = Request::query('id');

$tab = strtolower(trim((string) Request::query('tab', 'overview')));
if (!in_array($tab, ['overview', 'threads', 'replies'], true)) {
    $tab = 'overview';
}
$page = max(1, (int) Request::query('page', 1));

if ($username === '' && $rawId !== null && trim((string) $rawId) !== '') {
    $profileId = Validator::positiveInt($rawId);
    if ($profileId === null) {
        throw new NotFoundException('User profile not found.');
    }
    $target = $app->profiles()->getProfileById($profileId, $viewerId);
    $redirectQuery = ['u' => $target['username']];
    if (Request::query('tab') !== null) {
        $redirectQuery['tab'] = $tab;
    }
    if (Request::query('page') !== null) {
        $redirectQuery['page'] = $page;
    }
    Response::redirect(Response::appUrl($app->config(), 'profile.php', $redirectQuery), 302);
}

if ($username !== '') {
    $profile = $app->profiles()->getProfileByUsername($username, $viewerId);
} elseif ($currentUser !== null) {
    $profile = $app->profiles()->getProfileById((int) $currentUser['id'], $viewerId);
} else {
    $currentUser = $app->requirePageAuth(Response::appUrl($app->config(), 'profile.php'));
    $profile = $app->profiles()->getProfileById((int) $currentUser['id'], (int) $currentUser['id']);
}

$perPage = (int) $app->config()->get('forum.profile_items_per_page', 20);
$threads = $app->profiles()->getUserThreads((int) $profile['id'], $viewerId, $tab === 'threads' ? $page : 1, $perPage);
$replies = $app->profiles()->getUserReplies((int) $profile['id'], $viewerId, $tab === 'replies' ? $page : 1, $perPage);
$reputationEvents = $app->reputation()->getRecentEventsForUser((int) $profile['id'], 10);
$usernameChangeFeedback = Session::consumeFormFeedback('username_change');

$data = $app->baseViewData($currentUser, 'profile_edit') + [
    'profile' => $profile,
    'tab' => $tab,
    'threads' => $threads,
    'replies' => $replies,
    'reputationEvents' => $reputationEvents,
    'usernameChangeFeedback' => $usernameChangeFeedback,
];

View::render('pages/profile', $data);
