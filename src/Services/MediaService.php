<?php

declare(strict_types=1);

namespace ThreadHub\Services;

use finfo;
use ThreadHub\Config;
use ThreadHub\Http\Response;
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
     * Validate actual file size, MIME, image dimensions, and magic bytes, then save outside webroot.
     *
     * @param array<string, mixed> $file
     * @return array{path: string, kind: string, url: ?string}
     */
    public function storeUpload(array $file, string $bucket = 'media', string $field = 'media'): array
    {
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

        $bucketDir = $this->storageDir . DIRECTORY_SEPARATOR . $bucket;
        if (!is_dir($bucketDir) && !@mkdir($bucketDir, 0750, true) && !is_dir($bucketDir)) {
            throw new \RuntimeException('Failed to initialize media storage directory.');
        }

        $filename = bin2hex(random_bytes(16)) . '.' . $meta['ext'];
        $relativePath = $bucket . '/' . $filename;
        $destPath = $bucketDir . DIRECTORY_SEPARATOR . $filename;

        $moved = $this->requireHttpUpload
            ? move_uploaded_file($tmpPath, $destPath)
            : copy($tmpPath, $destPath);

        if (!$moved) {
            throw new \RuntimeException('Failed to persist uploaded media file.');
        }

        @chmod($destPath, 0640);

        return [
            'path' => $relativePath,
            'kind' => (string) $meta['kind'],
            'url' => self::publicUrl($this->config, $relativePath, (string) $meta['kind']),
        ];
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
        if ($kind === 'gif_remote' || str_starts_with($path, 'https://')) {
            return $path;
        }
        return Response::appUrl($config, 'media.php', ['file' => $path]);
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
