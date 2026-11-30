<?php

declare(strict_types=1);

/**
 * Copy this file to config/local.php and supply local credentials.
 * Never commit config/local.php to version control.
 */
return [
    'app' => [
        'debug' => false,
        // Set explicitly if auto-detection differs under a reverse proxy or alias:
        // 'base_path' => '/ThreadHub-Community-Forum/public',
    ],
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'database' => 'threadhub_db',
        'username' => 'threadhub_app',
        'password' => 'REPLACE_WITH_STRONG_LOCAL_PASSWORD',
    ],
    'gif' => [
        // Disabled by default ('none') to remain API-key-free.
        // Optional keyed providers: 'klipy' or 'giphy' (requires a free developer API key).
        'provider' => 'none',
        'api_key' => '',
        'content_filter' => 'medium',
    ],
];
