<?php

declare(strict_types=1);

return [
    'app' => [
        'name' => 'ThreadHub',
        'env' => 'local',
        'debug' => false,
        'base_path' => null, // Auto-detected from SCRIPT_NAME when null.
        'url' => 'http://localhost',
        'timezone' => 'UTC',
    ],
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'database' => 'threadhub_v2',
        'username' => '',
        'password' => '',
        'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
        'require_schema_version' => '2.0.0',
    ],
    'session' => [
        'name' => 'THREADHUB_SESSID',
        'idle_timeout_seconds' => 7200,
        'absolute_timeout_seconds' => 86400,
        'cookie_samesite' => 'Lax',
        'save_path' => dirname(__DIR__) . '/storage/sessions',
    ],
    'security' => [
        'password_min_length' => 12,
        'local_password_min_length' => 8,
        'username_change_cooldown_days' => 14,
        'reset_token_ttl_seconds' => 1800,
        'login_throttle' => [
            'max_attempts' => 5,
            'window_seconds' => 900,
            'lockout_seconds' => 60,
            'max_lockout_seconds' => 900,
            'ip_max_attempts' => 25,
        ],
        'rate_limits' => [
            'login' => [
                'max_attempts' => 5,
                'window_seconds' => 900,
                'lockout_seconds' => 60,
                'max_lockout_seconds' => 900,
                'ip_max_attempts' => 25,
            ],
            'forgot_password' => [
                'max_attempts' => 3,
                'window_seconds' => 900,
                'lockout_seconds' => 120,
                'max_lockout_seconds' => 900,
                'ip_max_attempts' => 15,
            ],
            'thread_create' => [
                'max_attempts' => 10,
                'window_seconds' => 3600,
                'lockout_seconds' => 60,
                'max_lockout_seconds' => 600,
                'ip_max_attempts' => 30,
            ],
            'reply_create' => [
                'max_attempts' => 30,
                'window_seconds' => 3600,
                'lockout_seconds' => 30,
                'max_lockout_seconds' => 300,
                'ip_max_attempts' => 60,
            ],
        ],
    ],
    'forum' => [
        'threads_per_page' => 20,
        'profile_items_per_page' => 20,
        'title_max_length' => 200,
        'thread_content_max_length' => 20000,
        'reply_content_max_length' => 10000,
        'bio_max_length' => 1000,
        'display_name_min_length' => 2,
        'display_name_max_length' => 60,
        'reply_visual_depth_desktop' => 4,
        'reply_visual_depth_mobile' => 2,
    ],
    'mail' => [
        'driver' => 'mailpit', // 'mailpit' | 'smtp' | 'capture' (local loopback) | 'log' (local/demo diagnostic)
        'host' => '127.0.0.1',
        'port' => 1025,
        'username' => '',
        'password' => '',
        'encryption' => '', // '' | 'tls' | 'ssl'
        'from_address' => 'no-reply@threadhub.local',
        'from_name' => 'ThreadHub',
        'log_path' => dirname(__DIR__) . '/storage/logs/mail.log',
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
