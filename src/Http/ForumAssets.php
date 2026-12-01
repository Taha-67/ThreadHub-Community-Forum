<?php

declare(strict_types=1);

namespace ThreadHub\Http;

final class ForumAssets
{
    private const FILES = [
        'concepts/obsidian-bordeaux/app.js',
        'concepts/obsidian-bordeaux/overlays.js',
        'concepts/obsidian-bordeaux/styles.css',
        'shared/base.css',
        'shared/overlay-kit.js',
        'shared/ui-helpers.js',
        'shared/views-kit.js',
        'shared/living-thread.js',
        'shared/presentation.js',
        'shared/threadhub.svg',
        'shared/gif-catalog.js',
        'shared/data/emoji-mart-native.json',
        'shared/data/EMOJI_MART_LICENSE.txt',
        'shared/ASSET_LICENSING.md',
    ];

    public static function packagedMedia(string $path): bool
    {
        return preg_match('~^shared/assets/(?:(?:avatars|gifs|media)/)?[a-z0-9_-]+\.(?:jpg|jpeg|png|webp|gif)$~iD', $path) === 1
            && self::file($path) !== null;
    }

    public static function resolve(string $path): ?string
    {
        return (in_array($path, self::FILES, true) || self::packagedMedia($path)) ? self::file($path) : null;
    }

    private static function file(string $path): ?string
    {
        $base = realpath(dirname(__DIR__, 2) . '/frontend/prototype');
        $target = $base === false ? false : realpath($base . '/' . $path);
        return $target !== false && str_starts_with($target, $base . DIRECTORY_SEPARATOR) && is_file($target)
            ? $target : null;
    }
}
