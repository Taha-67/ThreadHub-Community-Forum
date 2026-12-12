<?php

declare(strict_types=1);

namespace ThreadHub;

use RuntimeException;
use ThreadHub\Http\ForumAssets;

final class CommunityDataset
{
    public static function checksum(string $json, bool $benchmark = false): string
    {
        // Existing import receipts use the original asset prefix. Leave all other bytes significant.
        $receiptJson = preg_replace(
            '~"(?:avatar_path|media_path)"[ \t\r\n]*:[ \t\r\n]*"\Kfrontend/forum/(?=shared/assets/)~',
            'frontend/prototype/',
            $json
        );
        if ($receiptJson === null) {
            throw new RuntimeException('Unable to calculate the dataset checksum.');
        }
        return hash('sha256', $receiptJson . ($benchmark ? ':benchmark' : ''));
    }

    public static function bundledMedia(?string $path): ?string
    {
        if ($path === null) {
            return null;
        }
        $asset = preg_replace('~^frontend/(?:forum|prototype)/~', '', $path);
        if ($asset === null || !ForumAssets::packagedMedia($asset)) {
            throw new RuntimeException('Dataset references an unavailable bundled asset.');
        }
        return 'bundled:' . $asset;
    }
}
