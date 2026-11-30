<?php

declare(strict_types=1);

namespace ThreadHub;

use PDO;
use ThreadHub\Http\Request;
use ThreadHub\Http\Response;
use ThreadHub\Security\Csrf;
use ThreadHub\Security\Session;
use ThreadHub\Services\AuthService;
use ThreadHub\Services\CategoryService;
use ThreadHub\Services\GifService;
use ThreadHub\Services\MediaService;
use ThreadHub\Services\ProfileService;
use ThreadHub\Services\ReplyService;
use ThreadHub\Services\ThreadService;
use ThreadHub\Services\VoteSaveService;

final class App
{
    private ?AuthService $auth = null;
    private ?CategoryService $categories = null;
    private ?MediaService $media = null;
    private ?GifService $gifs = null;
    private ?ThreadService $threads = null;
    private ?ReplyService $replies = null;
    private ?ProfileService $profiles = null;
    private ?VoteSaveService $votes = null;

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

    public function pdo(): PDO
    {
        return $this->database->pdo();
    }

    public function auth(): AuthService
    {
        return $this->auth ??= new AuthService($this->pdo(), $this->config);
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

    public function threads(): ThreadService
    {
        return $this->threads ??= new ThreadService(
            $this->pdo(),
            $this->config,
            $this->categories(),
            $this->media()
        );
    }

    public function replies(): ReplyService
    {
        return $this->replies ??= new ReplyService(
            $this->pdo(),
            $this->config,
            $this->media()
        );
    }

    public function profiles(): ProfileService
    {
        return $this->profiles ??= new ProfileService(
            $this->pdo(),
            $this->config,
            $this->media(),
            $this->threads()
        );
    }

    public function votes(): VoteSaveService
    {
        return $this->votes ??= new VoteSaveService($this->pdo());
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

        return [
            'appName' => (string) $this->config->get('app.name', 'ThreadHub'),
            'basePath' => Request::basePath($this->config),
            'currentUser' => $currentUser,
            'isAuthenticated' => $currentUser !== null,
            'csrfToken' => Csrf::token(),
            'flashes' => Session::consumeFlashes(),
            'errors' => $feedback['errors'],
            'old' => $feedback['old'],
            'categories' => $this->categories()->getAll(),
        ];
    }
}
