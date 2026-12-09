<?php

declare(strict_types=1);

$legacyViews = [
    'pages/thread' => 'thread', 'pages/profile' => 'profile',
    'pages/saved' => 'saved', 'pages/my-posts' => 'my-posts',
];
$authModes = [
    'pages/login' => 'login', 'pages/register' => 'signup',
    'pages/forgot-password' => 'forgot', 'pages/reset-password' => 'reset',
];
$assetBase = app_url('ui/');
$returnTo = !empty($redirect) ? \ThreadHub\Http\Response::safeRedirectTarget($GLOBALS['threadhub_config'], $redirect) : '';
$savedTheme = $userPreferences['theme'] ?? '';
$theme = in_array($savedTheme, ['oled', 'dark', 'light'], true) ? $savedTheme : 'oled';
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data: blob: https:; connect-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
?>
<!doctype html>
<html lang="en" data-theme="<?= e($theme) ?>" data-saved-theme="<?= e($savedTheme) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>ThreadHub</title>
    <script src="<?= e(app_url('theme-init.js')) ?>"></script>
    <link rel="icon" type="image/svg+xml" href="<?= e($assetBase . 'shared/threadhub.svg') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;family=JetBrains+Mono:wght@400;500;600&amp;family=Space+Grotesk:wght@500;600;700&amp;display=swap">
    <link rel="stylesheet" href="<?= e($assetBase . 'shared/base.css') ?>">
    <link rel="stylesheet" href="<?= e($assetBase . 'concepts/obsidian-bordeaux/styles.css') ?>">
</head>
<body>
    <a href="#main-feed" class="skip-link">Skip to discussions</a>
    <div id="app"
         data-forum-root="<?= e(app_url()) ?>"
         data-forum-store="<?= e(app_url('forum-store.js')) ?>"
         data-password-min-length="<?= e((string) $GLOBALS['threadhub_config']->passwordMinLength()) ?>"
         data-initial-view="<?= e($legacyViews[$safeTemplate] ?? '') ?>"
         data-initial-thread="<?= e($thread['id'] ?? '') ?>"
         data-initial-user="<?= e($profile['username'] ?? '') ?>"
         data-return-to="<?= e($returnTo ?? '') ?>"
         data-auth-mode="<?= e($authModes[$safeTemplate] ?? '') ?>"><p role="status">Loading discussions…</p></div>
    <script type="module" src="<?= e($assetBase . 'concepts/obsidian-bordeaux/app.js') ?>"></script>
</body>
</html>
