<?php

declare(strict_types=1);

namespace ThreadHub\Services;

use finfo;
use ThreadHub\Config;
use ThreadHub\Http\Response;
use ThreadHub\Http\ForumAssets;
use ThreadHub\NotFoundException;
use ThreadHub\ValidationException;

final class MediaService
{
    private const SAFE_RELATIVE_PATTERN = '#^(media|avatars)/([a-f0-9]{32})\.(jpg|png|webp|gif)$#';

    private string $storageDir;
    private int $maxBytes;
    private int $maxWidth;
    private int $maxHeight;
    private int $maxPixels;

    /** @var array<string, array{ext: string, imagetype: int, kind: string}> */
    private array $allowedMimes;

    /** @var list<string> */
    private array $allowedGifHosts;

    public function __construct(
        private readonly Config $config,
        private readonly bool $requireHttpUpload = true
    ) {
        $this->storageDir = rtrim((string) $config->get('media.storage_dir', dirname(__DIR__, 2) . '/storage/uploads'), '/\\');
        $this->maxBytes = (int) $config->get('media.max_bytes', 5 * 1024 * 1024);
        $this->maxWidth = (int) $config->get('media.max_width', 10000);
        $this->maxHeight = (int) $config->get('media.max_height', 10000);
        $this->maxPixels = (int) $config->get('media.max_pixels', 40000000);
        $this->allowedMimes = (array) $config->get('media.allowed_mimes', []);
        $this->allowedGifHosts = array_map('strtolower', (array) $config->get('gif.allowed_hosts', []));
    }

    public static function isGdAvailable(): bool
    {
        return extension_loaded('gd');
    }

    /**
     * Resolve at most one media item (uploaded image/GIF OR approved remote GIF URL) for a thread/reply.
     *
     * @param array<string, mixed>|null $uploadedFile
     * @return array{path: string, kind: string, url: ?string}|null
     */
    public function resolvePostMedia(?array $uploadedFile, ?string $remoteGifUrl, string $field = 'media'): ?array
    {
        $hasFile = $uploadedFile !== null && ((int) ($uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE);
        $gifUrl = is_string($remoteGifUrl) ? trim($remoteGifUrl) : '';
        $hasRemoteGif = $gifUrl !== '';

        if ($hasFile && $hasRemoteGif) {
            throw new ValidationException([
                $field => 'Attach either an uploaded image/GIF or a remote GIF, not both.',
            ]);
        }

        if ($hasFile) {
            return $this->storeUpload($uploadedFile, 'media', $field);
        }

        if ($hasRemoteGif) {
            $validatedUrl = $this->validateRemoteGifUrl($gifUrl, $field);
            return [
                'path' => $validatedUrl,
                'kind' => 'gif_remote',
                'url' => $validatedUrl,
            ];
        }

        return null;
    }

    /**
     * Accept either a standard multipart upload or a clipboard base64 data URI image.
     *
     * @param array<string, mixed>|null $uploadedFile
     * @return array{path: string, kind: string, url: ?string}|null
     */
    public function storeClipboardOrUpload(
        ?array $uploadedFile,
        ?string $clipboardDataUri = null,
        string $bucket = 'media',
        string $field = 'media'
    ): ?array {
        $hasFile = $uploadedFile !== null && ((int) ($uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE);
        $dataUri = is_string($clipboardDataUri) ? trim($clipboardDataUri) : '';
        $hasClipboard = $dataUri !== '';

        if ($hasFile && $hasClipboard) {
            throw new ValidationException([
                $field => 'Provide either an uploaded file or pasted image data, not both.',
            ]);
        }

        if ($hasFile) {
            return $this->storeUpload($uploadedFile, $bucket, $field);
        }

        if (!$hasClipboard) {
            return null;
        }

        if (!in_array($bucket, ['media', 'avatars'], true)) {
            throw new ValidationException([$field => 'Invalid upload target.']);
        }

        if (preg_match('#^data:image/(png|jpeg|jpg|webp|gif);base64,([A-Za-z0-9+/=\r\n]+)$#i', $dataUri, $matches) !== 1) {
            throw new ValidationException([$field => 'Pasted image data must be a valid base64 PNG, JPEG, WebP, or GIF image.']);
        }

        $b64 = preg_replace('/\s+/', '', $matches[2]);
        if (!is_string($b64) || $b64 === '') {
            throw new ValidationException([$field => 'Pasted image data is empty.']);
        }

        // Quick pre-decode upper bound check (~4/3 expansion + padding).
        if (strlen($b64) > (int) ceil(($this->maxBytes * 4) / 3) + 16) {
            throw new ValidationException([$field => 'File exceeds the 5 MB maximum upload size.']);
        }

        $binary = base64_decode($b64, true);
        if (!is_string($binary) || $binary === '') {
            throw new ValidationException([$field => 'Pasted image data could not be decoded.']);
        }

        if (strlen($binary) > $this->maxBytes) {
            throw new ValidationException([$field => 'File exceeds the 5 MB maximum upload size.']);
        }

        $tmpPath = tempnam(sys_get_temp_dir(), 'th_clip_');
        if ($tmpPath === false) {
            throw new \RuntimeException('Failed to allocate temporary file for clipboard image.');
        }

        try {
            if (@file_put_contents($tmpPath, $binary) === false) {
                throw new \RuntimeException('Failed to write clipboard image data.');
            }
            return $this->storeValidatedPath($tmpPath, $bucket, $field, false);
        } finally {
            if (is_file($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }

    /**
     * Validate actual file size, MIME, image dimensions, and magic bytes, then save outside webroot.
     *
     * @param array<string, mixed> $file
     * @return array{path: string, kind: string, url: ?string}
     */
    public function storeUpload(array $file, string $bucket = 'media', string $field = 'media'): array
    {
        $originalName = $file['name'] ?? null;
        if ($originalName !== null && (!is_string($originalName) || strlen($originalName) > 255
            || trim($originalName) === ''
            || preg_match('/[\x00-\x1f\x7f]/', $originalName) === 1)) {
            throw new ValidationException([$field => 'The attachment filename is invalid.']);
        }
        if (!in_array($bucket, ['media', 'avatars'], true)) {
            throw new ValidationException([$field => 'Invalid upload target.']);
        }

        $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errorCode !== UPLOAD_ERR_OK) {
            throw new ValidationException([$field => $this->uploadErrorMessage($errorCode)]);
        }

        $tmpPath = isset($file['tmp_name']) && is_string($file['tmp_name']) ? $file['tmp_name'] : '';
        if ($tmpPath === '' || !is_file($tmpPath)) {
            throw new ValidationException([$field => 'Uploaded file could not be read.']);
        }

        if ($this->requireHttpUpload && !is_uploaded_file($tmpPath)) {
            throw new ValidationException([$field => 'Invalid file upload source.']);
        }

        return $this->storeValidatedPath($tmpPath, $bucket, $field, $this->requireHttpUpload);
    }

    /**
     * Allowlist remote GIF URLs strictly to HTTPS and approved CDN hosts (NFR-03, T-08).
     */
    public function validateRemoteGifUrl(string $rawUrl, string $field = 'gif_url'): string
    {
        $url = trim($rawUrl);
        if ($url === '' || strlen($url) > 2048 || preg_match('/[\x00-\x20\x7F]/', $url) === 1) {
            throw new ValidationException([$field => 'Invalid GIF URL.']);
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new ValidationException([$field => 'Invalid GIF URL format.']);
        }

        $parts = parse_url($url);
        if (!is_array($parts)) {
            throw new ValidationException([$field => 'Invalid GIF URL.']);
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');

        if ($scheme !== 'https') {
            throw new ValidationException([$field => 'Remote GIF URLs must use HTTPS.']);
        }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['fragment'])) {
            throw new ValidationException([$field => 'Remote GIF URL contains disallowed components.']);
        }
        if ($host === '' || !in_array($host, $this->allowedGifHosts, true)) {
            throw new ValidationException([$field => 'GIF URL host is not in the approved provider allowlist.']);
        }
        if ($path === '' || preg_match('/\.gif$/i', $path) !== 1) {
            throw new ValidationException([$field => 'Remote GIF URL must point to a GIF resource.']);
        }

        return $url;
    }

    public function deleteLocalFile(?string $relativePath): void
    {
        if (!is_string($relativePath) || $relativePath === '') {
            return;
        }
        if (preg_match(self::SAFE_RELATIVE_PATTERN, $relativePath) !== 1) {
            return;
        }
        $resolved = $this->resolveStoredFilePath($relativePath);
        if ($resolved !== null && is_file($resolved)) {
            @unlink($resolved);
        }
    }

    public function streamStoredFile(string $relativePath): never
    {
        if (preg_match(self::SAFE_RELATIVE_PATTERN, $relativePath, $matches) !== 1) {
            throw new NotFoundException('Media file not found.');
        }

        $fullPath = $this->resolveStoredFilePath($relativePath);
        if ($fullPath === null || !is_file($fullPath)) {
            throw new NotFoundException('Media file not found.');
        }

        $mimeMap = [
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
        ];
        $ext = strtolower($matches[3]);
        $mime = $mimeMap[$ext] ?? 'application/octet-stream';

        $size = filesize($fullPath);
        if (!headers_sent()) {
            header('Content-Type: ' . $mime);
            if ($size !== false) {
                header('Content-Length: ' . $size);
            }
            header('X-Content-Type-Options: nosniff');
            header("Content-Security-Policy: default-src 'none'; sandbox");
            header('Cache-Control: public, max-age=86400');
        }

        readfile($fullPath);
        exit;
    }

    public static function publicUrl(Config $config, ?string $path, ?string $kind = null): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }
        if (str_starts_with($path, 'bundled:')) {
            $asset = substr($path, strlen('bundled:'));
            return ForumAssets::packagedMedia($asset) ? Response::appUrl($config, 'ui/' . $asset) : null;
        }
        if ($kind === 'gif_remote' || str_starts_with($path, 'https://')) {
            return $path;
        }
        return Response::appUrl($config, 'media.php', ['file' => $path]);
    }

    public function resolveAttachment(array $input, ?array $upload): ?array
    {
        $gif = $input['catalog_gif'] ?? '';
        $url = is_string($input['gif_url'] ?? null) ? $input['gif_url'] : null;
        $clipboard = is_string($input['clipboard_media'] ?? null) ? trim($input['clipboard_media']) : '';
        $hasUpload = $upload !== null && (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if ($clipboard !== '') {
            if ($gif !== '' || $url || $hasUpload) {
                throw new ValidationException(['media' => 'Provide only one attachment.']);
            }
            return $this->storeClipboardOrUpload(null, $clipboard);
        }
        if ($gif === '') {
            return $this->resolvePostMedia($upload, $url);
        }
        $asset = is_string($gif) ? "shared/assets/gifs/$gif.gif" : '';
        if ($hasUpload || $url || !is_string($gif)
            || preg_match('/^gif_[a-z0-9_]+$/D', $gif) !== 1 || !ForumAssets::packagedMedia($asset)) {
            throw new ValidationException(['media' => 'Choose one valid GIF from the library.']);
        }
        $path = 'bundled:' . $asset;
        return ['path' => $path, 'kind' => 'gif_upload', 'url' => self::publicUrl($this->config, $path)];
    }

    /**
     * @return array{path: string, kind: string, url: ?string}
     */
    private function storeValidatedPath(string $tmpPath, string $bucket, string $field, bool $moveUploaded): array
    {
        $size = filesize($tmpPath);
        if ($size === false || $size <= 0) {
            throw new ValidationException([$field => 'Uploaded file is empty.']);
        }
        if ($size > $this->maxBytes) {
            throw new ValidationException([$field => 'File exceeds the 5 MB maximum upload size.']);
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->file($tmpPath);
        if (!isset($this->allowedMimes[$detectedMime])) {
            throw new ValidationException([$field => 'Only JPEG, PNG, WebP, and GIF images are allowed.']);
        }

        $meta = $this->allowedMimes[$detectedMime];
        $imageInfo = @getimagesize($tmpPath);
        if (!is_array($imageInfo) || !isset($imageInfo[0], $imageInfo[1], $imageInfo[2])) {
            throw new ValidationException([$field => 'File is not a valid image.']);
        }

        $width = (int) $imageInfo[0];
        $height = (int) $imageInfo[1];
        $imageType = (int) $imageInfo[2];

        if ($imageType !== (int) $meta['imagetype']) {
            throw new ValidationException([$field => 'Image contents do not match the detected file format.']);
        }
        if ($width <= 0 || $height <= 0 || $width > $this->maxWidth || $height > $this->maxHeight || ($width * $height) > $this->maxPixels) {
            throw new ValidationException([$field => 'Image dimensions exceed supported limits.']);
        }

        if (!$this->verifyMagicBytes($tmpPath, $detectedMime)) {
            throw new ValidationException([$field => 'Image header verification failed.']);
        }

        if (self::isGdAvailable()) {
            $memoryLimit = ini_parse_quantity((string) ini_get('memory_limit'));
            $decodeBudget = $width * $height * 8 + 16 * 1024 * 1024;
            if ($memoryLimit > 0 && $decodeBudget > $memoryLimit - memory_get_usage(true)) {
                throw new ValidationException([$field => 'Image is too large to decode safely.']);
            }
        }

        if ($detectedMime === 'image/gif') {
            if (!$this->hasCompleteGif($tmpPath, $width, $height)
                || (function_exists('imagecreatefromgif') && @imagecreatefromgif($tmpPath) === false)) {
                throw new ValidationException([$field => 'GIF image data is incomplete or invalid.']);
            }
        }

        $bucketDir = $this->storageDir . DIRECTORY_SEPARATOR . $bucket;
        if (!is_dir($bucketDir) && !@mkdir($bucketDir, 0750, true) && !is_dir($bucketDir)) {
            throw new \RuntimeException('Failed to initialize media storage directory.');
        }

        $filename = bin2hex(random_bytes(16)) . '.' . $meta['ext'];
        $relativePath = $bucket . '/' . $filename;
        $destPath = $bucketDir . DIRECTORY_SEPARATOR . $filename;

        $storedViaGd = false;
        if ($detectedMime !== 'image/gif' && self::isGdAvailable()) {
            $storedViaGd = $this->reencodeWithGd($tmpPath, $destPath, $detectedMime, $field);
        }

        if (!$storedViaGd) {
            $moved = $moveUploaded
                ? move_uploaded_file($tmpPath, $destPath)
                : copy($tmpPath, $destPath);

            if (!$moved) {
                throw new \RuntimeException('Failed to persist uploaded media file.');
            }
        }

        @chmod($destPath, 0640);

        return [
            'path' => $relativePath,
            'kind' => (string) $meta['kind'],
            'url' => self::publicUrl($this->config, $relativePath, (string) $meta['kind']),
        ];
    }

    /**
     * Strip EXIF/metadata and neutralize potential polyglot payloads via GD re-encoding when ext-gd is available.
     * Returns false when the loaded GD build lacks support for the specific format (e.g. WebP) so the caller
     * falls back cleanly to storing the already-validated image file.
     */
    private function reencodeWithGd(string $sourcePath, string $destPath, string $mime, string $field): bool
    {
        if ($mime === 'image/webp' && (!function_exists('imagecreatefromwebp') || !function_exists('imagewebp'))) {
            return false;
        }
        if ($mime === 'image/jpeg' && (!function_exists('imagecreatefromjpeg') || !function_exists('imagejpeg'))) {
            return false;
        }
        if ($mime === 'image/png' && (!function_exists('imagecreatefrompng') || !function_exists('imagepng'))) {
            return false;
        }

        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($sourcePath),
            'image/png' => @imagecreatefrompng($sourcePath),
            'image/webp' => @imagecreatefromwebp($sourcePath),
            default => false,
        };

        if ($image === false) {
            throw new ValidationException([$field => 'Image could not be decoded safely.']);
        }

        try {
            if ($mime === 'image/png' || $mime === 'image/webp') {
                imagealphablending($image, false);
                imagesavealpha($image, true);
            }

            $ok = match ($mime) {
                'image/jpeg' => @imagejpeg($image, $destPath, 90),
                'image/png' => @imagepng($image, $destPath, 6),
                'image/webp' => @imagewebp($image, $destPath, 88),
                default => false,
            };
        } finally {
            imagedestroy($image);
        }

        if (!$ok || !is_file($destPath)) {
            @unlink($destPath);
            throw new ValidationException([$field => 'Failed to sanitize and store uploaded image.']);
        }

        $reencodedSize = filesize($destPath);
        if ($reencodedSize === false || $reencodedSize <= 0 || $reencodedSize > $this->maxBytes) {
            @unlink($destPath);
            throw new ValidationException([$field => 'Processed image exceeds allowed size limits.']);
        }

        return true;
    }

    private function hasCompleteGif(string $path, int $width, int $height): bool
    {
        $data = file_get_contents($path);
        if ($data === false || strlen($data) < 14) {
            return false;
        }

        $length = strlen($data);
        $offset = 13;
        $screenFlags = ord($data[10]);
        if ($screenFlags & 0x80) {
            $offset += 3 * (2 ** (($screenFlags & 7) + 1));
        }
        $hasFrame = false;

        while ($offset < $length) {
            $block = ord($data[$offset++]);
            if ($block === 0x3b) {
                return $hasFrame && $offset === $length;
            }
            if ($block === 0x2c && $offset + 9 < $length) {
                $frame = unpack('vleft/vtop/vwidth/vheight/Cflags', $data, $offset);
                if ($frame['width'] === 0 || $frame['height'] === 0
                    || $frame['left'] + $frame['width'] > $width || $frame['top'] + $frame['height'] > $height) {
                    return false;
                }
                $offset += 9;
                if ($frame['flags'] & 0x80) {
                    $offset += 3 * (2 ** (($frame['flags'] & 7) + 1));
                }
                $offset++; // LZW minimum code size.
                $hasFrame = true;
            } elseif ($block === 0x21) {
                $offset++; // Extension label.
            } else {
                return false;
            }

            while ($offset < $length) {
                $size = ord($data[$offset++]);
                if ($size === 0) {
                    break;
                }
                $offset += $size;
            }
        }

        return false;
    }

    private function resolveStoredFilePath(string $relativePath): ?string
    {
        $baseReal = realpath($this->storageDir);
        if ($baseReal === false) {
            return null;
        }

        $candidate = $baseReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $real = realpath($candidate);
        if ($real === false) {
            return null;
        }

        $prefix = rtrim($baseReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($real, $prefix)) {
            return null;
        }

        return $real;
    }

    private function verifyMagicBytes(string $path, string $mime): bool
    {
        $fp = @fopen($path, 'rb');
        if ($fp === false) {
            return false;
        }
        $head = fread($fp, 12);
        fclose($fp);

        if (!is_string($head)) {
            return false;
        }

        return match ($mime) {
            'image/jpeg' => strlen($head) >= 3 && str_starts_with($head, "\xFF\xD8\xFF"),
            'image/png' => strlen($head) >= 8 && str_starts_with($head, "\x89PNG\r\n\x1A\n"),
            'image/webp' => strlen($head) >= 12 && substr($head, 0, 4) === 'RIFF' && substr($head, 8, 4) === 'WEBP',
            'image/gif' => strlen($head) >= 6 && (str_starts_with($head, 'GIF87a') || str_starts_with($head, 'GIF89a')),
            default => false,
        };
    }

    private function uploadErrorMessage(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'File exceeds the 5 MB maximum upload size.',
            UPLOAD_ERR_PARTIAL => 'File upload was interrupted. Please try again.',
            UPLOAD_ERR_NO_FILE => 'Please choose an image or GIF file.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION => 'Server storage could not process the upload.',
            default => 'Invalid file upload.',
        };
    }
}
