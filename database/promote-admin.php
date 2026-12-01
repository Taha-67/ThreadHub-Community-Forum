<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/src/bootstrap.php';

use ThreadHub\App;

$username = $argv[1] ?? '';
if (count($argv) !== 2 || preg_match('/^[A-Za-z0-9_-]{3,50}$/D', $username) !== 1) {
    fwrite(STDERR, "Usage: php database/promote-admin.php <registered-username>\n");
    exit(2);
}
$app = App::boot([], false);
$stmt = $app->pdo()->prepare(
    "UPDATE users SET role = 'admin', session_version = session_version + 1
     WHERE username = ? AND password_hash <> '!imported' AND role = 'member'"
);
$stmt->execute([$username]);
if ($stmt->rowCount() !== 1) {
    fwrite(STDERR, "No eligible member was promoted.\n");
    exit(1);
}
echo "Administrator promoted. Sign in again to activate the new role.\n";
