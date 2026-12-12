<?php

declare(strict_types=1);

/**
 * ThreadHub offline unit & security test suite (no database mutations).
 * Run: php tests/unit_tests.php
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

use ThreadHub\CommunityDataset;
use ThreadHub\Config;
use ThreadHub\Http\Response;
use ThreadHub\RateLimitException;
use ThreadHub\Security\Csrf;
use ThreadHub\Security\Escape;
use ThreadHub\Security\LoginThrottle;
use ThreadHub\Security\Session;
use ThreadHub\Security\Validator;
use ThreadHub\Services\GifService;
use ThreadHub\Services\MediaService;
use ThreadHub\ValidationException;

$passed = 0;
$failed = 0;

function check(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo "[PASS] {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "[FAIL] {$name}: {$e->getMessage()}\n";
    }
}

function assertTrue(bool $cond, string $msg = 'Assertion failed'): void
{
    if (!$cond) {
        throw new RuntimeException($msg);
    }
}

function assertSameValue(mixed $expected, mixed $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        $prefix = $msg !== '' ? $msg . ' — ' : '';
        throw new RuntimeException($prefix . 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

check('Community import receipts preserve bundled path compatibility', function (): void {
    $oldPath = 'frontend/prototype/shared/assets/avatars/alex.jpg';
    $newPath = 'frontend/forum/shared/assets/avatars/alex.jpg';
    $oldJson = json_encode(['avatar_path' => $oldPath, 'content' => $oldPath], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $newJson = json_encode(['avatar_path' => $newPath, 'content' => $oldPath], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $checksum = hash('sha256', $oldJson);
    assertSameValue($checksum, CommunityDataset::checksum($oldJson));
    assertSameValue($checksum, CommunityDataset::checksum($newJson));
    assertSameValue(hash('sha256', $oldJson . ':benchmark'), CommunityDataset::checksum($newJson, true));
    assertTrue($checksum !== CommunityDataset::checksum(str_replace($oldPath, $newPath, $newJson)));
    assertTrue($checksum !== CommunityDataset::checksum(str_replace('alex.jpg', 'mira.jpg', $newJson)));
    $asset = 'bundled:shared/assets/avatars/alex.jpg';
    assertSameValue($asset, CommunityDataset::bundledMedia($oldPath));
    assertSameValue($asset, CommunityDataset::bundledMedia($newPath));
});

// 1. Config & Validator checks
check('Config defaults enforce 20 threads/page and 5 MB max upload', function (): void {
    $cfg = new Config();
    assertSameValue(20, $cfg->get('forum.threads_per_page'));
    assertSameValue(5 * 1024 * 1024, $cfg->get('media.max_bytes'));
    assertSameValue(12, $cfg->get('security.password_min_length'));
});

check('Validator enforces >= 12 character password and rejects null bytes', function (): void {
    assertTrue(Validator::validatePassword('Short123!', 12) !== null);
    assertTrue(Validator::validatePassword('ElevenChars', 12) !== null);
    assertSameValue(null, Validator::validatePassword('TwelveChars!', 12));
    assertTrue(Validator::validatePassword("ValidPassword123\0", 12) !== null);
});

check('Only the local environment permits eight-character passwords', function (): void {
    $local = new Config(['app' => ['env' => 'local']]);
    assertSameValue(8, $local->passwordMinLength());
    assertSameValue(null, Validator::validatePassword('classday', $local->passwordMinLength()));
    assertTrue(Validator::validatePassword('classda', $local->passwordMinLength()) !== null);
    $production = new Config(['app' => ['env' => 'production'], 'security' => ['password_min_length' => 8]]);
    assertSameValue(12, $production->passwordMinLength());
});

check('Validator rejects invalid usernames including @ and HTML', function (): void {
    [$u1, $e1] = Validator::validateUsername('alex_01-dev');
    assertSameValue('alex_01-dev', $u1);
    assertSameValue(null, $e1);

    [, $e2] = Validator::validateUsername('alex@example.com');
    assertTrue($e2 !== null, 'Username with @ must be rejected');

    [, $e3] = Validator::validateUsername('<script>');
    assertTrue($e3 !== null, 'Username with <script> must be rejected');

    [, $e4] = Validator::validateUsername('ab');
    assertTrue($e4 !== null, 'Username < 3 chars must be rejected');
});

check('Validator normalizes email and preserves Unicode emoji', function (): void {
    [$email, $err] = Validator::validateEmail('  Alex.Test@Example.ORG ');
    assertSameValue('alex.test@example.org', $email);
    assertSameValue(null, $err);

    $cleaned = Validator::cleanText("  Hello 🎉🚀\r\nNext line  ");
    assertSameValue("Hello 🎉🚀\nNext line", $cleaned);
});

// 2. Output escaping & Open Redirect protection
check('Escape::html neutralizes XSS payloads and Escape::escapeLike escapes SQL wildcards', function (): void {
    $xss = '<script>alert("xss")</script>\'&';
    $escaped = Escape::html($xss);
    assertTrue(!str_contains($escaped, '<script>'), 'Script tag must be escaped');
    assertTrue(str_contains($escaped, '&lt;script&gt;'));

    assertSameValue('100\\%\\_test\\\\', Escape::escapeLike('100%_test\\'));
    assertSameValue('#', Escape::safeUrl('javascript:alert(1)'));
    assertSameValue('#', Escape::safeUrl('data:text/html,<script>'));
    assertSameValue('https://example.com/a', Escape::safeUrl('https://example.com/a'));
});

check('Response::safeRedirectTarget rejects open redirects', function (): void {
    $cfg = new Config(['app' => ['base_path' => '/threadhub']]);
    assertSameValue('/threadhub/index.php', Response::safeRedirectTarget($cfg, 'https://evil.com/phish'));
    assertSameValue('/threadhub/index.php', Response::safeRedirectTarget($cfg, '//evil.com/phish'));
    assertSameValue('/threadhub/index.php', Response::safeRedirectTarget($cfg, '\\\\evil.com'));
    assertSameValue('/threadhub/index.php', Response::safeRedirectTarget($cfg, '/otherapp/admin.php'));
    assertSameValue('/threadhub/thread.php?id=5', Response::safeRedirectTarget($cfg, '/threadhub/thread.php?id=5'));
});

// 3. CSRF token verification
check('CSRF token generation, verification, and rotation work via hash_equals', function (): void {
    $_SESSION = [];
    $tok1 = Csrf::token();
    assertTrue(strlen($tok1) === 64);
    assertTrue(Csrf::verify($tok1));
    assertTrue(!Csrf::verify('wrong-token'));
    assertTrue(!Csrf::verify(null));

    $tok2 = Csrf::rotate();
    assertTrue($tok1 !== $tok2);
    assertTrue(!Csrf::verify($tok1));
    assertTrue(Csrf::verify($tok2));
});

check('Session cookies use the app path and stay Secure behind HTTPS termination', function (): void {
    $server = $_SERVER;
    try {
        $_SERVER['HTTPS'] = 'off';
        $_SERVER['SERVER_PORT'] = 80;
        $localHttp = new Config(['app' => ['env' => 'local', 'url' => 'http://localhost', 'base_path' => '/threadhub']]);
        $localHttps = new Config(['app' => ['env' => 'local', 'url' => 'https://forum.example.test']]);
        $production = new Config(['app' => ['env' => 'production', 'url' => 'https://forum.example.test']]);
        $params = Session::cookieParams($localHttp);

        assertSameValue('/threadhub/', $params['path']);
        assertSameValue(true, $params['httponly']);
        assertSameValue('Lax', $params['samesite']);
        assertSameValue(false, $params['secure']);
        assertSameValue(true, Session::cookieParams($localHttps)['secure']);
        assertSameValue(true, Session::cookieParams($production)['secure']);

        $_SERVER['HTTPS'] = 'on';
        assertSameValue(true, Session::cookieParams($localHttp)['secure']);
    } finally {
        $_SERVER = $server;
    }
});

check('A session counts each discussion once after more than 500 different views', function (): void {
    $_SESSION = [];
    assertSameValue(false, Session::markThreadViewedIfNew(0));
    for ($threadId = 1000; $threadId <= 1500; $threadId++) {
        assertSameValue(true, Session::markThreadViewedIfNew($threadId));
    }
    assertSameValue(false, Session::markThreadViewedIfNew(1000));
    assertSameValue(false, Session::markThreadViewedIfNew(1499));
    assertSameValue(false, Session::markThreadViewedIfNew(1500));
});

// 4. Login throttling (isolated temp cache dir + injectable clock)
check('LoginThrottle blocks repeated failures and clears on success', function (): void {
    $tmpThrottleDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'th_throttle_' . bin2hex(random_bytes(4));
    $now = 1700000000;
    $cfg = new Config([
        'security' => [
            'login_throttle' => [
                'max_attempts' => 3,
                'window_seconds' => 300,
                'lockout_seconds' => 60,
                'max_lockout_seconds' => 300,
                'ip_max_attempts' => 10,
            ],
        ],
    ]);

    $throttle = new LoginThrottle($cfg, $tmpThrottleDir, static function () use (&$now): int {
        return $now;
    });

    try {
        $throttle->assertAllowed('alex', '127.0.0.1');
        $throttle->recordFailure('alex', '127.0.0.1');
        $throttle->recordFailure('alex', '127.0.0.1');
        $throttle->assertAllowed('alex', '127.0.0.1');
        $throttle->recordFailure('alex', '127.0.0.1'); // 3rd failure -> locked for 60s

        $blocked = false;
        try {
            $throttle->assertAllowed('alex', '127.0.0.1');
        } catch (RateLimitException $e) {
            $blocked = true;
            assertSameValue(60, $e->getRetryAfter());
        }
        assertTrue($blocked, 'Expected RateLimitException after threshold');

        // Another user on same IP is still allowed until IP bucket hits 10
        $throttle->assertAllowed('riley', '127.0.0.1');

        // Advance clock past lockout & clear on success
        $now += 61;
        $throttle->assertAllowed('alex', '127.0.0.1');
        $throttle->clearSuccess('alex', '127.0.0.1');
        $throttle->recordFailure('alex', '127.0.0.1');
        $throttle->assertAllowed('alex', '127.0.0.1');
    } finally {
        array_map('unlink', glob($tmpThrottleDir . '/*.json') ?: []);
        @rmdir($tmpThrottleDir);
    }
});

// 5. Media validation & storage security
check('MediaService rejects PHP/HTML/SVG/oversized files and stores valid PNG safely', function (): void {
    $tmpBase = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'th_media_' . bin2hex(random_bytes(4));
    mkdir($tmpBase, 0750, true);
    $storageDir = $tmpBase . DIRECTORY_SEPARATOR . 'uploads';
    $cfg = new Config(['media' => ['storage_dir' => $storageDir]]);
    $media = new MediaService($cfg, requireHttpUpload: false);

    try {
        // Fake PHP file pretending to be image/jpeg
        $phpTmp = $tmpBase . DIRECTORY_SEPARATOR . 'evil.jpg';
        file_put_contents($phpTmp, "<?php echo 'pwned'; ?>");
        $rejectedPhp = false;
        try {
            $media->storeUpload(['tmp_name' => $phpTmp, 'error' => UPLOAD_ERR_OK, 'type' => 'image/jpeg'], 'media');
        } catch (ValidationException) {
            $rejectedPhp = true;
        }
        assertTrue($rejectedPhp, 'PHP payload disguised as .jpg must be rejected');

        // SVG XML file (XSS vector)
        $svgTmp = $tmpBase . DIRECTORY_SEPARATOR . 'xss.svg';
        file_put_contents($svgTmp, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $rejectedSvg = false;
        try {
            $media->storeUpload(['tmp_name' => $svgTmp, 'error' => UPLOAD_ERR_OK], 'media');
        } catch (ValidationException) {
            $rejectedSvg = true;
        }
        assertTrue($rejectedSvg, 'SVG upload must be rejected');

        // Oversized (> 5 MB) file
        $bigTmp = $tmpBase . DIRECTORY_SEPARATOR . 'big.png';
        $valid1x1Png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true);
        file_put_contents($bigTmp, $valid1x1Png . str_repeat("\0", (5 * 1024 * 1024) + 10));
        $rejectedBig = false;
        try {
            $media->storeUpload(['tmp_name' => $bigTmp, 'error' => UPLOAD_ERR_OK], 'media');
        } catch (ValidationException) {
            $rejectedBig = true;
        }
        assertTrue($rejectedBig, 'File > 5 MB must be rejected');

        // Valid 1x1 PNG
        $pngTmp = $tmpBase . DIRECTORY_SEPARATOR . 'pixel.png';
        file_put_contents($pngTmp, $valid1x1Png);
        $stored = $media->storeUpload(['tmp_name' => $pngTmp, 'error' => UPLOAD_ERR_OK, 'name' => '../evil.php.png'], 'media');
        assertSameValue('image', $stored['kind']);
        assertTrue(preg_match('#^media/[a-f0-9]{32}\.png$#', $stored['path']) === 1, 'Filename must be randomized 32-hex');
        assertTrue(is_file($storageDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $stored['path'])));

        // Reject simultaneous upload + gif_url
        $rejectedBoth = false;
        try {
            $media->resolvePostMedia(['tmp_name' => $pngTmp, 'error' => UPLOAD_ERR_OK], 'https://media.tenor.com/abc/demo.gif');
        } catch (ValidationException) {
            $rejectedBoth = true;
        }
        assertTrue($rejectedBoth, 'Simultaneous upload + remote GIF must be rejected');

        $media->deleteLocalFile($stored['path']);
        assertTrue(!is_file($storageDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $stored['path'])));

        // Valid 1x1 GIF89a
        $gifTmp = $tmpBase . DIRECTORY_SEPARATOR . 'anim.gif';
        $valid1x1Gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', true);
        foreach ([substr($valid1x1Gif, 0, 13), substr($valid1x1Gif, 0, -1)] as $brokenGif) {
            file_put_contents($gifTmp, $brokenGif);
            $rejected = false;
            try {
                $media->storeUpload(['tmp_name' => $gifTmp, 'error' => UPLOAD_ERR_OK], 'media');
            } catch (ValidationException) {
                $rejected = true;
            }
            assertTrue($rejected, 'Truncated GIF must be rejected');
        }
        file_put_contents($gifTmp, $valid1x1Gif);
        $storedGif = $media->storeUpload(['tmp_name' => $gifTmp, 'error' => UPLOAD_ERR_OK], 'media');
        assertSameValue('gif_upload', $storedGif['kind']);
        assertTrue(preg_match('#^media/[a-f0-9]{32}\.gif$#', $storedGif['path']) === 1);
        $media->deleteLocalFile($storedGif['path']);
    } finally {
        foreach (glob($tmpBase . '/uploads/media/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($tmpBase . '/uploads/media');
        @rmdir($tmpBase . '/uploads');
        foreach (glob($tmpBase . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($tmpBase);
    }
});

check('MediaService remote GIF allowlist enforces HTTPS and approved hosts', function (): void {
    $cfg = new Config();
    $media = new MediaService($cfg, requireHttpUpload: false);

    assertSameValue(
        'https://media0.giphy.com/media/abc/giphy.gif?cid=123',
        $media->validateRemoteGifUrl('https://media0.giphy.com/media/abc/giphy.gif?cid=123')
    );
    assertSameValue(
        'https://static.klipy.com/gifs/demo/sample.gif',
        $media->validateRemoteGifUrl('https://static.klipy.com/gifs/demo/sample.gif')
    );

    foreach ([
        'http://media0.giphy.com/media/abc/giphy.gif',
        'https://upload.wikimedia.org/wikipedia/commons/8/81/Cat_funny_gif.gif',
        'https://evil.example/payload.gif',
        'https://media0.giphy.com/media/abc/not-a-gif.png',
        'https://user:pass@media0.giphy.com/media/abc/giphy.gif',
        'javascript:alert(1)',
    ] as $badUrl) {
        $rejected = false;
        try {
            $media->validateRemoteGifUrl($badUrl);
        } catch (ValidationException) {
            $rejected = true;
        }
        assertTrue($rejected, "Expected rejection for GIF URL: {$badUrl}");
    }
});

check('GifService defaults to disabled (API-key-free) and handles retired/unconfigured providers safely', function (): void {
    $cfgDefault = new Config([], dirname(__DIR__));
    assertSameValue('none', $cfgDefault->get('gif.provider'));
    $resDefault = (new GifService($cfgDefault, new MediaService($cfgDefault, false)))->search('coding');
    assertSameValue(false, $resDefault['enabled']);
    assertSameValue(false, $resDefault['available']);
    assertSameValue([], $resDefault['results']);
    assertTrue(is_string($resDefault['message']) && $resDefault['message'] !== '');

    $cfgKeyedMissing = new Config(['gif' => ['provider' => 'klipy', 'api_key' => '']]);
    $resMissingKey = (new GifService($cfgKeyedMissing, new MediaService($cfgKeyedMissing, false)))->search('coding');
    assertSameValue(false, $resMissingKey['enabled']);
    assertSameValue(false, $resMissingKey['available']);

    $cfgRetired = new Config(['gif' => ['provider' => 'tenor', 'api_key' => '']]);
    $resRetired = (new GifService($cfgRetired, new MediaService($cfgRetired, false)))->search('coding');
    assertSameValue(false, $resRetired['enabled']);
    assertTrue(str_contains((string) $resRetired['message'], 'retired'));
});

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
