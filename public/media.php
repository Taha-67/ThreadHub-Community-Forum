<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use ThreadHub\App;
use ThreadHub\Http\Request;

$app = App::boot([], false);
Request::requireMethod(['GET']);

$file = (string) Request::query('file', '');
$app->media()->streamStoredFile($file);
