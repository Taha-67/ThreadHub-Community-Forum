<?php

declare(strict_types=1);

namespace ThreadHub;

use PDO;
use ThreadHub\Core\Mailer;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Security\Csrf;
use ThreadHub\Security\RateLimiter;
use ThreadHub\Security\Session;
use ThreadHub\Security\Validator;
use ThreadHub\Services\AuthService;
use ThreadHub\Services\BadgeService;
use ThreadHub\Services\CategoryService;
use ThreadHub\Services\GifService;
use ThreadHub\Services\MediaService;
use ThreadHub\Services\PasswordResetService;
use ThreadHub\Services\PreferencesService;
use ThreadHub\Services\ProfileService;
use ThreadHub\Services\ReplyService;
use ThreadHub\Services\ReputationService;
use ThreadHub\Services\SearchService;
use ThreadHub\Services\StatsService;
use ThreadHub\Services\ThreadService;
use ThreadHub\Services\VoteSaveService;

final class App
{
    private ?RateLimiter $rateLimiter = null;
    private ?Mailer $mailer = null;
    private ?AuthService $auth = null;
    private ?PasswordResetService $passwordReset = null;
    private ?CategoryService $categories = null;
    private ?MediaService $media = null;
    private ?GifService $gifs = null;
    private ?ReputationService $reputation = null;
    private ?BadgeService $badges = null;
    private ?ThreadService $threads = null;
    private ?ReplyService $replies = null;
    private ?ProfileService $profiles = null;
    private ?VoteSaveService $votes = null;
    private ?PreferencesService $preferences = null;
    private ?SearchService $search = null;
    private ?StatsService $stats = null;

    public function __construct(
        private readonly Config $config,
        private readonly Database $database
    ) {
    }

    public static function boot(array $configOverrides = [], bool $startSession = true): self
    {
        $boot = threadhub_boot($configOverrides, $startSession);
        return new self($boot['config'], $boot['db']);
    }

    public function config(): Config
    {
        return $this->config;
    }

    public function database(): Database
    {
        return $this->database;
    }

    public function pdo(): PDO
    {
        return $this->database->pdo();
    }

    public function rateLimiter(): RateLimiter
    {
        return $this->rateLimiter ??= new RateLimiter($this->database, $this->config);
    }

    public function mailer(): Mailer
    {
        return $this->mailer ??= new Mailer($this->config);
    }

    public function auth(): AuthService
    {
        return $this->auth ??= new AuthService(
            $this->pdo(),
            $this->config,
            $this->rateLimiter(),
            $this->database
        );
    }

    public function passwordReset(): PasswordResetService
    {
        return $this->passwordReset ??= new PasswordResetService(
            $this->pdo(),
            $this->config,
            $this->mailer(),
            $this->rateLimiter(),
            $this->database
        );
    }

    public function categories(): CategoryService
    {
        return $this->categories ??= new CategoryService($this->pdo());
    }

    public function media(): MediaService
    {
        return $this->media ??= new MediaService($this->config);
    }

    public function gifs(): GifService
    {
        return $this->gifs ??= new GifService($this->config, $this->media());
    }

    public function reputation(): ReputationService
    {
        return $this->reputation ??= new ReputationService($this->pdo());
    }

    public function badges(): BadgeService
    {
        return $this->badges ??= new BadgeService($this->pdo());
    }

    public function threads(): ThreadService
    {
        return $this->threads ??= new ThreadService(
            $this->pdo(),
            $this->config,
            $this->categories(),
            $this->media(),
            $this->reputation(),
            $this->badges(),
            $this->rateLimiter()
        );
    }

    public function replies(): ReplyService
    {
        return $this->replies ??= new ReplyService(
            $this->pdo(),
            $this->config,
            $this->media(),
            $this->reputation(),
            $this->badges(),
            $this->rateLimiter()
        );
    }

    public function profiles(): ProfileService
    {
        return $this->profiles ??= new ProfileService(
            $this->pdo(),
            $this->config,
            $this->media(),
            $this->threads(),
            $this->badges()
        );
    }

    public function votes(): VoteSaveService
    {
        return $this->votes ??= new VoteSaveService($this->pdo(), $this->badges());
    }

    public function preferences(): PreferencesService
    {
        return $this->preferences ??= new PreferencesService($this->pdo());
    }

    public function search(): SearchService
    {
        return $this->search ??= new SearchService(
            $this->pdo(),
            $this->config,
            $this->threads()
        );
    }

    public function stats(): StatsService
    {
        return $this->stats ??= new StatsService(
            $this->pdo(),
            $this->config,
            $this->categories(),
            $this->badges()
        );
    }

    /**
     * Resolve uploaded post media from either `media` or `media_file` multipart fields.
     *
     * @return array<string, mixed>|null
     */
    public function uploadedMediaFile(): ?array
    {
        return Request::file('media') ?? Request::file('media_file');
    }

    /**
     * Create a thread supporting standard uploads, remote GIFs, or base64 clipboard_media payloads.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $mediaFile
     * @return array<string, mixed>
     */
    public function createThreadWithMedia(int $userId, array $input, ?array $mediaFile = null, ?string $clientIp = null): array
    {
        $clipboardDataUri = is_string($input['clipboard_media'] ?? null)
            ? trim((string) $input['clipboard_media'])
            : '';

        if ($clipboardDataUri === '') {
            return $this->threads()->createThread($userId, $input, $mediaFile, $clientIp);
        }

        $hasFile = $mediaFile !== null && ((int) ($mediaFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE);
        $gifUrl = is_string($input['gif_url'] ?? null) ? trim((string) $input['gif_url']) : '';
        if ($hasFile || $gifUrl !== '') {
            throw new ValidationException([
                'media' => 'Provide either an uploaded file, pasted image data, or a remote GIF, not multiple.',
            ]);
        }

        $stored = $this->media()->storeClipboardOrUpload(null, $clipboardDataUri, 'media', 'media');
        if ($stored === null) {
            return $this->threads()->createThread($userId, $input, null, $clientIp);
        }

        try {
            $created = $this->threads()->createThread($userId, $input, null, $clientIp);
            $stmt = $this->pdo()->prepare('UPDATE threads SET media_path = ?, media_kind = ? WHERE id = ? AND user_id = ?');
            $stmt->execute([$stored['path'], $stored['kind'], (int) $created['id'], $userId]);
            return $this->threads()->getThread((int) $created['id'], $userId, false);
        } catch (\Throwable $e) {
            $this->media()->deleteLocalFile($stored['path']);
            throw $e;
        }
    }

    /**
     * Update a thread supporting standard uploads, remote GIFs, or base64 clipboard_media payloads.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $mediaFile
     * @return array<string, mixed>
     */
    public function updateThreadWithMedia(int $threadId, int $userId, array $input, ?array $mediaFile = null): array
    {
        $clipboardDataUri = is_string($input['clipboard_media'] ?? null)
            ? trim((string) $input['clipboard_media'])
            : '';

        if ($clipboardDataUri === '') {
            return $this->threads()->updateThread($threadId, $userId, $input, $mediaFile);
        }

        $hasFile = $mediaFile !== null && ((int) ($mediaFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE);
        $gifUrl = is_string($input['gif_url'] ?? null) ? trim((string) $input['gif_url']) : '';
        if ($hasFile || $gifUrl !== '') {
            throw new ValidationException([
                'media' => 'Provide either an uploaded file, pasted image data, or a remote GIF, not multiple.',
            ]);
        }

        $existing = $this->threads()->getThread($threadId, $userId, false);
        if (empty($existing['is_owner'])) {
            throw new AuthorizationException('You can only edit your own threads.');
        }

        $stored = $this->media()->storeClipboardOrUpload($mediaFile, $clipboardDataUri, 'media', 'media');
        if ($stored === null) {
            return $this->threads()->updateThread($threadId, $userId, $input, null);
        }

        $sanitizedInput = $input;
        $sanitizedInput['remove_media'] = '0';

        try {
            $updated = $this->threads()->updateThread($threadId, $userId, $sanitizedInput, null);
            $oldPath = is_string($updated['media_path'] ?? null) ? $updated['media_path'] : null;
            $oldKind = is_string($updated['media_kind'] ?? null) ? $updated['media_kind'] : null;

            $stmt = $this->pdo()->prepare(
                'UPDATE threads SET media_path = ?, media_kind = ?, updated_at = NOW() WHERE id = ? AND user_id = ?'
            );
            $stmt->execute([$stored['path'], $stored['kind'], $threadId, $userId]);

            if ($oldPath !== null && $oldKind !== 'gif_remote' && $oldPath !== $stored['path']) {
                $this->media()->deleteLocalFile($oldPath);
            }

            return $this->threads()->getThread($threadId, $userId, false);
        } catch (\Throwable $e) {
            $this->media()->deleteLocalFile($stored['path']);
            throw $e;
        }
    }

    /**
     * Dispatch reply create/edit/delete POST actions uniformly across reply API endpoints.
     *
     * @param array<string, mixed> $body
     * @param array<string, mixed>|null $mediaFile
     * @return array{status: int, data: array<string, mixed>}
     */
    public function dispatchReplyAction(
        int $userId,
        string $action,
        array $body,
        ?array $mediaFile = null,
        ?string $clientIp = null
    ): array {
        if ($action === 'create') {
            $threadId = Validator::positiveInt($body['thread_id'] ?? null) ?? 0;
            $reply = $this->replies()->createReply($threadId, $userId, $body, $mediaFile, $clientIp);
            return ['status' => 201, 'data' => $reply];
        }

        if ($action === 'edit') {
            $replyId = Validator::positiveInt($body['reply_id'] ?? $body['id'] ?? null) ?? 0;
            $reply = $this->replies()->updateReply($replyId, $userId, $body, $mediaFile);
            return ['status' => 200, 'data' => $reply];
        }

        if ($action === 'delete') {
            $replyId = Validator::positiveInt($body['reply_id'] ?? $body['id'] ?? null) ?? 0;
            $result = $this->replies()->deleteReply($replyId, $userId);
            return ['status' => 200, 'data' => $result];
        }

        throw new ValidationException(['action' => 'Unsupported reply action. Use create, edit, or delete.']);
    }

    /**
     * Resolve category context summary when a category filter is active.
     *
     * @return array<string, mixed>|null
     */
    public function resolveCategoryContext(int|string|null $categoryIdentifier): ?array
    {
        if ($categoryIdentifier === null || trim((string) $categoryIdentifier) === '') {
            return null;
        }
        $category = $this->categories()->findByIdOrSlug($categoryIdentifier);
        if ($category === null) {
            return null;
        }
        return $this->stats()->getCategoryContext((int) $category['id']);
    }

    /**
     * Validate POST request body size and CSRF token before handling state changes.
     */
    public function verifyPostCsrf(): void
    {
        if (Request::isPostTooLarge()) {
            throw new ValidationException([
                'media' => 'Uploaded payload exceeds the maximum server limit (5 MB max per file).',
            ]);
        }
        Csrf::requireValid(Request::csrfTokenFromRequest());
    }

    /**
     * Require authenticated user for HTML page or JSON action.
     * For HTML GET/POST without JSON expectation, redirects guests to login.
     *
     * @return array<string, mixed>
     */
    public function requirePageAuth(?string $returnPath = null): array
    {
        $user = $this->auth()->currentUser();
        if ($user !== null) {
            return $user;
        }

        if (Request::wantsJson()) {
            throw new AuthenticationException('Please log in to continue.');
        }

        $query = [];
        if ($returnPath !== null && $returnPath !== '') {
            $query['redirect'] = $returnPath;
        }
        Session::flash('error', 'Please log in to continue.');
        Response::redirect(Response::appUrl($this->config, 'login.php', $query));
    }

    /**
     * Shared view data contract passed to all page templates / JSON view responses.
     *
     * @return array<string, mixed>
     */
    public function baseViewData(?array $currentUser, ?string $formKey = null): array
    {
        $feedback = $formKey !== null
            ? Session::consumeFormFeedback($formKey)
            : ['errors' => [], 'old' => []];

        $communityStats = $this->stats()->getCommunityStats();
        $userPreferences = $currentUser !== null
            ? $this->preferences()->getForUser((int) $currentUser['id'])
            : null;

        return [
            'appName' => (string) $this->config->get('app.name', 'ThreadHub'),
            'basePath' => Request::basePath($this->config),
            'currentUser' => $currentUser,
            'isAuthenticated' => $currentUser !== null,
            'csrfToken' => Csrf::token(),
            'flashes' => Session::consumeFlashes(),
            'errors' => $feedback['errors'],
            'old' => $feedback['old'],
            'categories' => $communityStats['categories'],
            'communityStats' => $communityStats,
            'userPreferences' => $userPreferences,
            'usernameColorPalette' => Validator::palette(),
            'replyVisualDepth' => [
                'desktop' => (int) $this->config->get('forum.reply_visual_depth_desktop', 4),
                'mobile' => (int) $this->config->get('forum.reply_visual_depth_mobile', 2),
            ],
        ];
    }
}
