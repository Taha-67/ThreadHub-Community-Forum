<?php

declare(strict_types=1);

/**
 * Copy this file to config/local.php and supply local credentials.
 * Never commit config/local.php to version control.
 */
return [
    'app' => [
        'env' => 'local',
        'debug' => false,
        // Set explicitly if auto-detection differs under a reverse proxy or alias:
        // 'base_path' => '/ThreadHub-Community-Forum/public',
        // 'url' => 'http://localhost', // Origin only. Set the subdirectory with base_path.
    ],
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'database' => 'threadhub_v2',
        'username' => 'threadhub_app',
        'password' => 'REPLACE_WITH_STRONG_LOCAL_PASSWORD',
        'require_schema_version' => '2.0.0',
    ],
    'mail' => [
        'driver' => 'mailpit', // Local browser inbox. Use capture explicitly for file-based testing.
        'host' => '127.0.0.1',
        'port' => 1025,
        'username' => '',
        'password' => '',
        'encryption' => '',
        'from_address' => 'no-reply@threadhub.local',
        'from_name' => 'ThreadHub',
    ],
    'gif' => [
        // Disabled by default ('none') to remain API-key-free.
        // Optional keyed providers: 'klipy' or 'giphy' (requires a free developer API key).
        'provider' => 'none',
        'api_key' => '',
        'content_filter' => 'medium',
    ],
];
