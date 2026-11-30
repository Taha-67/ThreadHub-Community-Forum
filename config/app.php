<?php

declare(strict_types=1);

return [
    'app' => [
        'name' => 'ThreadHub',
        'debug' => false,
        'base_path' => null, // Auto-detected from SCRIPT_NAME when null.
        'timezone' => 'Asia/Kolkata',
    ],
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'database' => 'threadhub_db',
        'username' => '',
        'password' => '',
        'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
    ],
    'session' => [
        'name' => 'THREADHUB_SESSID',
        'idle_timeout_seconds' => 7200,
        'cookie_samesite' => 'Lax',
        'save_path' => dirname(__DIR__) . '/storage/sessions',
    ],
    'security' => [
        'password_min_length' => 12,
        'login_throttle' => [
            'max_attempts' => 5,
            'window_seconds' => 900,
            'lockout_seconds' => 60,
            'max_lockout_seconds' => 900,
            'ip_max_attempts' => 25,
        ],
    ],
    'forum' => [
        'threads_per_page' => 20,
        'profile_items_per_page' => 20,
        'title_max_length' => 200,
        'thread_content_max_length' => 20000,
        'reply_content_max_length' => 10000,
        'bio_max_length' => 1000,
    ],
    'media' => [
        'max_bytes' => 5 * 1024 * 1024, // 5 MiB per SRS NFR-03
        'max_width' => 10000,
        'max_height' => 10000,
        'max_pixels' => 40000000,
        'storage_dir' => dirname(__DIR__) . '/storage/uploads',
        'allowed_mimes' => [
            'image/jpeg' => ['ext' => 'jpg', 'imagetype' => IMAGETYPE_JPEG, 'kind' => 'image'],
            'image/png' => ['ext' => 'png', 'imagetype' => IMAGETYPE_PNG, 'kind' => 'image'],
            'image/webp' => ['ext' => 'webp', 'imagetype' => IMAGETYPE_WEBP, 'kind' => 'image'],
            'image/gif' => ['ext' => 'gif', 'imagetype' => IMAGETYPE_GIF, 'kind' => 'gif_upload'],
        ],
    ],
    'gif' => [
        // External GIF search is disabled by default so the app stays API-key-free
        // and avoids unrated/unattributed media; local GIF uploads and emoji stay active.
        // Optional keyed providers: 'klipy' or 'giphy' (requires a free API key in config/local.php).
        'provider' => 'none',
        'api_key' => '',
        'client_key' => 'threadhub',
        'content_filter' => 'medium', // KLIPY/GIPHY: high/g | medium/pg | low/pg-13
        'timeout_seconds' => 5,
        'connect_timeout_seconds' => 3,
        'allowed_hosts' => [
            'media.giphy.com',
            'media0.giphy.com',
            'media1.giphy.com',
            'media2.giphy.com',
            'media3.giphy.com',
            'media4.giphy.com',
            'i.giphy.com',
            'static.klipy.com',
        ],
    ],
];
