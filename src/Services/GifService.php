<?php

declare(strict_types=1);

namespace ThreadHub\Services;

use ThreadHub\Config;
use ThreadHub\Security\Escape;
use ThreadHub\Security\Validator;
use ThreadHub\ValidationException;

final class GifService
{
    private const KEYLESS_PROVIDERS = ['wikimedia'];

    public function __construct(
        private readonly Config $config,
        private readonly MediaService $media
    ) {
    }

    /**
     * Search GIFs server-side when an administrator explicitly configures a provider.
     * Disabled by default ('none') so the application remains API-key-free and avoids unrated/unattributed media;
     * local GIF uploads and emoji remain available in all states.
     *
     * @return array{
     *   enabled: bool,
     *   available: bool,
     *   provider: ?string,
     *   attribution: ?array{text: string, required: bool},
     *   results: list<array<string, mixed>>,
     *   next_cursor: ?string,
     *   message: ?string
     * }
     */
    public function search(string $rawQuery, int $limit = 18, string $cursor = ''): array
    {
        $provider = strtolower(trim((string) $this->config->get('gif.provider', 'none')));
        $apiKey = trim((string) $this->config->get('gif.api_key', ''));

        if ($provider === 'none' || $provider === '') {
            return $this->unavailableResponse(
                false,
                null,
                null,
                'External GIF search is disabled by default. Local image/GIF uploads and emoji remain available.'
            );
        }

        if ($provider === 'tenor') {
            return $this->unavailableResponse(
                false,
                null,
                null,
                'Tenor third-party API was retired on June 30, 2026. Switch gif.provider to wikimedia (keyless) or klipy/giphy.'
            );
        }

        $isKeyless = in_array($provider, self::KEYLESS_PROVIDERS, true);
        if (!$isKeyless && $apiKey === '') {
            return $this->unavailableResponse(
                false,
                null,
                null,
                'External GIF API key is not configured. Local image/GIF uploads and emoji remain available.'
            );
        }

        $query = mb_substr(Validator::cleanText($rawQuery), 0, 100, 'UTF-8');
        $limit = max(1, min(24, $limit));
        $cursor = trim(mb_substr($cursor, 0, 64, 'UTF-8'));
        $attribution = $this->providerAttribution($provider);

        try {
            if (!function_exists('curl_init')) {
                throw new \RuntimeException('cURL extension is not available.');
            }

            $response = match ($provider) {
                'wikimedia' => $this->queryWikimedia($query, $limit, $cursor),
                'klipy' => $this->queryKlipy($apiKey, $query, $limit, $cursor),
                'giphy' => $this->queryGiphy($apiKey, $query, $limit, $cursor),
                default => throw new \RuntimeException('Unsupported GIF provider.'),
            };

            return [
                'enabled' => true,
                'available' => true,
                'provider' => $provider,
                'attribution' => $attribution,
                'results' => $response['results'],
                'next_cursor' => $response['next_cursor'],
                'message' => null,
            ];
        } catch (\Throwable $e) {
            $safeMsg = $apiKey !== ''
                ? str_replace(array_values(array_unique([$apiKey, rawurlencode($apiKey)])), '[REDACTED]', $e->getMessage())
                : $e->getMessage();
            @file_put_contents(
                dirname(__DIR__, 2) . '/storage/logs/app.log',
                sprintf("[%s] GifService (%s): %s\n", date('Y-m-d H:i:s'), $provider, $safeMsg),
                FILE_APPEND | LOCK_EX
            );

            return $this->unavailableResponse(
                true,
                $provider,
                $attribution,
                'GIF search is temporarily unreachable. Local image/GIF uploads and emoji remain available.'
            );
        }
    }

    /**
     * Optional Wikimedia Commons search (disabled by default due to lack of safe-search rating
     * filters and per-file CC attribution requirements). Includes per-file author, license, and source metadata.
     *
     * @return array{results: list<array<string, mixed>>, next_cursor: ?string}
     */
    private function queryWikimedia(string $query, int $limit, string $cursor): array
    {
        $offset = ctype_digit($cursor) ? max(0, (int) $cursor) : 0;
        $searchExpr = $query !== ''
            ? $query . ' filemime:image/gif'
            : 'incategory:"Animated_GIF_files" filemime:image/gif';

        $params = [
            'action' => 'query',
            'generator' => 'search',
            'gsrnamespace' => 6,
            'gsrsearch' => $searchExpr,
            'gsrlimit' => $limit,
            'gsroffset' => $offset,
            'prop' => 'imageinfo',
            'iiprop' => 'url|mime|size|dimensions|extmetadata',
            'iiurlwidth' => 240,
            'format' => 'json',
        ];

        $json = $this->httpGetJson('https://commons.wikimedia.org/w/api.php?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
        $maxBytes = (int) $this->config->get('media.max_bytes', 5 * 1024 * 1024);

        $pages = array_values((array) ($json['query']['pages'] ?? []));
        usort($pages, static fn (array $a, array $b): int => ((int) ($a['index'] ?? 0)) <=> ((int) ($b['index'] ?? 0)));

        $items = [];
        foreach ($pages as $page) {
            if (!is_array($page)) {
                continue;
            }
            $info = $page['imageinfo'][0] ?? null;
            if (!is_array($info) || ($info['mime'] ?? '') !== 'image/gif') {
                continue;
            }
            $fileSize = (int) ($info['size'] ?? 0);
            if ($fileSize <= 0 || $fileSize > $maxBytes) {
                continue;
            }

            $gifUrl = $this->safeGifOrNull((string) ($info['url'] ?? ''));
            if ($gifUrl === null) {
                continue;
            }

            $previewUrl = $this->safeGifOrNull((string) ($info['thumburl'] ?? '')) ?? $gifUrl;
            $rawTitle = (string) ($page['title'] ?? 'GIF');
            $cleanTitle = preg_replace('/^File:|\.(gif)$/i', '', $rawTitle) ?? $rawTitle;

            $meta = (array) ($info['extmetadata'] ?? []);
            $authorRaw = strip_tags((string) ($meta['Artist']['value'] ?? 'Unknown'));
            $licenseName = trim(strip_tags((string) ($meta['LicenseShortName']['value'] ?? 'See source')));
            $licenseUrl = Escape::safeUrl(trim((string) ($meta['LicenseUrl']['value'] ?? '')), '');
            $sourceUrl = Escape::safeUrl(trim((string) ($info['descriptionurl'] ?? '')), '');

            $items[] = [
                'id' => (string) ($page['pageid'] ?? ''),
                'title' => trim(str_replace('_', ' ', $cleanTitle)),
                'preview_url' => $previewUrl,
                'gif_url' => $gifUrl,
                'width' => (int) ($info['width'] ?? 0),
                'height' => (int) ($info['height'] ?? 0),
                'attribution' => [
                    'author' => trim(preg_replace('/\s+/', ' ', $authorRaw) ?? 'Unknown'),
                    'license' => $licenseName !== '' ? $licenseName : 'See source',
                    'license_url' => ($licenseUrl !== '' && $licenseUrl !== '#') ? $licenseUrl : null,
                    'source_url' => ($sourceUrl !== '' && $sourceUrl !== '#') ? $sourceUrl : null,
                ],
            ];
        }

        $nextOffset = $json['continue']['gsroffset'] ?? null;
        return [
            'results' => $items,
            'next_cursor' => is_int($nextOffset) || is_string($nextOffset) ? (string) $nextOffset : null,
        ];
    }

    /**
     * @return array{results: list<array{id: string, title: string, preview_url: string, gif_url: string, width: int, height: int}>, next_cursor: ?string}
     */
    private function queryKlipy(string $apiKey, string $query, int $limit, string $cursor): array
    {
        $page = ctype_digit($cursor) ? max(1, (int) $cursor) : 1;
        $action = $query === '' ? 'trending' : 'search';
        $endpoint = sprintf('https://api.klipy.com/api/v1/%s/gifs/%s', rawurlencode($apiKey), $action);

        $params = [
            'per_page' => $limit,
            'page' => $page,
            'rating' => $this->normalizeRating((string) $this->config->get('gif.content_filter', 'medium')),
        ];
        if ($query !== '') {
            $params['q'] = $query;
        }

        $json = $this->httpGetJson($endpoint . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
        $rows = (array) ($json['data']['data'] ?? []);
        $items = [];

        foreach ($rows as $row) {
            if (!is_array($row) || (($row['type'] ?? 'gif') === 'ad')) {
                continue;
            }
            $gifMeta = (array) ($row['file']['gif'] ?? []);
            $gifUrl = $this->safeGifOrNull((string) ($gifMeta['url'] ?? ''));
            if ($gifUrl === null) {
                continue;
            }
            $previewUrl = $this->safeGifOrNull((string) ($row['preview']['url'] ?? '')) ?? $gifUrl;

            $items[] = [
                'id' => (string) ($row['id'] ?? ''),
                'title' => (string) ($row['title'] ?? 'GIF'),
                'preview_url' => $previewUrl,
                'gif_url' => $gifUrl,
                'width' => (int) ($gifMeta['width'] ?? 0),
                'height' => (int) ($gifMeta['height'] ?? 0),
            ];
        }

        $hasNext = (bool) ($json['data']['has_next'] ?? false);
        return [
            'results' => $items,
            'next_cursor' => $hasNext ? (string) ($page + 1) : null,
        ];
    }

    /**
     * @return array{results: list<array{id: string, title: string, preview_url: string, gif_url: string, width: int, height: int}>, next_cursor: ?string}
     */
    private function queryGiphy(string $apiKey, string $query, int $limit, string $cursor): array
    {
        $endpoint = $query === '' ? 'https://api.giphy.com/v1/gifs/trending' : 'https://api.giphy.com/v1/gifs/search';
        $offset = ctype_digit($cursor) ? (int) $cursor : 0;
        $params = [
            'api_key' => $apiKey,
            'limit' => $limit,
            'offset' => max(0, $offset),
            'rating' => $this->normalizeRating((string) $this->config->get('gif.content_filter', 'medium')),
        ];
        if ($query !== '') {
            $params['q'] = $query;
        }

        $json = $this->httpGetJson($endpoint . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
        $items = [];
        foreach ((array) ($json['data'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $images = (array) ($row['images'] ?? []);
            $orig = (array) ($images['downsized_medium'] ?? $images['original'] ?? []);
            $preview = (array) ($images['fixed_width'] ?? $orig);

            $gifUrl = $this->safeGifOrNull((string) ($orig['url'] ?? ''));
            if ($gifUrl === null) {
                continue;
            }
            $previewUrl = $this->safeGifOrNull((string) ($preview['url'] ?? '')) ?? $gifUrl;

            $items[] = [
                'id' => (string) ($row['id'] ?? ''),
                'title' => (string) ($row['title'] ?? 'GIF'),
                'preview_url' => $previewUrl,
                'gif_url' => $gifUrl,
                'width' => (int) ($orig['width'] ?? 0),
                'height' => (int) ($orig['height'] ?? 0),
            ];
        }

        $pagination = (array) ($json['pagination'] ?? []);
        $total = (int) ($pagination['total_count'] ?? 0);
        $nextOffset = $offset + count($items);
        $nextCursor = ($items !== [] && $nextOffset < $total) ? (string) $nextOffset : null;

        return ['results' => $items, 'next_cursor' => $nextCursor];
    }

    /**
     * @return array<string, mixed>
     */
    private function httpGetJson(string $url): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new \RuntimeException('Failed to initialize HTTP request.');
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => (int) $this->config->get('gif.connect_timeout_seconds', 3),
            CURLOPT_TIMEOUT => (int) $this->config->get('gif.timeout_seconds', 5),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'ThreadHub/1.0 (Local Academic PHP Forum)',
        ]);

        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);

        if (!is_string($body) || $status !== 200) {
            throw new \RuntimeException('GIF provider returned HTTP ' . $status . ($err !== '' ? ': ' . $err : ''));
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('Invalid JSON from GIF provider.');
        }

        return $decoded;
    }

    private function safeGifOrNull(string $url): ?string
    {
        if ($url === '') {
            return null;
        }
        try {
            return $this->media->validateRemoteGifUrl($url);
        } catch (ValidationException) {
            return null;
        }
    }

    /**
     * @param array{text: string, required: bool}|null $attribution
     * @return array{
     *   enabled: bool,
     *   available: bool,
     *   provider: ?string,
     *   attribution: ?array{text: string, required: bool},
     *   results: list<array<string, mixed>>,
     *   next_cursor: ?string,
     *   message: ?string
     * }
     */
    private function unavailableResponse(bool $enabled, ?string $provider, ?array $attribution, string $message): array
    {
        return [
            'enabled' => $enabled,
            'available' => false,
            'provider' => $provider,
            'attribution' => $attribution,
            'results' => [],
            'next_cursor' => null,
            'message' => $message,
        ];
    }

    /**
     * @return array{text: string, required: bool}
     */
    private function providerAttribution(string $provider): array
    {
        return match ($provider) {
            'wikimedia' => ['text' => 'Media via Wikimedia Commons', 'required' => true],
            'klipy' => ['text' => 'Powered By KLIPY', 'required' => true],
            'giphy' => ['text' => 'Powered By GIPHY', 'required' => true],
            default => ['text' => 'Powered By GIF Provider', 'required' => true],
        };
    }

    private function normalizeRating(string $filter): string
    {
        return match (strtolower($filter)) {
            'high', 'g' => 'g',
            'low', 'pg-13' => 'pg-13',
            default => 'pg',
        };
    }
}
