<?php

declare(strict_types=1);

namespace ThreadHub;

use RuntimeException;

class AppException extends RuntimeException
{
    protected int $statusCode = 500;

    public function __construct(string $message = 'Application error.', int $statusCode = 0, ?\Throwable $previous = null)
    {
        if ($statusCode > 0) {
            $this->statusCode = $statusCode;
        }
        parent::__construct($message, 0, $previous);
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }
}

class IncompatibleSchemaException extends AppException
{
    protected int $statusCode = 503;

    public function __construct(
        string $message = 'Database schema is incompatible or uninitialized. Please run database initialization.',
        int $statusCode = 503,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $statusCode, $previous);
    }
}

class ValidationException extends AppException
{
    protected int $statusCode = 422;

    /** @var array<string, string> */
    private array $errors;

    /**
     * @param array<string, string> $errors
     */
    public function __construct(array $errors, string $message = 'Please check the highlighted fields.')
    {
        $this->errors = $errors;
        parent::__construct($message, 422);
    }

    /**
     * @return array<string, string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}

class AuthenticationException extends AppException
{
    protected int $statusCode = 401;

    public function __construct(string $message = 'Please log in to continue.')
    {
        parent::__construct($message, 401);
    }
}

class AuthorizationException extends AppException
{
    protected int $statusCode = 403;

    public function __construct(string $message = 'You do not have permission to perform this action.')
    {
        parent::__construct($message, 403);
    }
}

class NotFoundException extends AppException
{
    protected int $statusCode = 404;

    public function __construct(string $message = 'The requested resource was not found.')
    {
        parent::__construct($message, 404);
    }
}

class ConflictException extends AppException
{
    protected int $statusCode = 409;

    public function __construct(string $message = 'The request conflicts with the current state.')
    {
        parent::__construct($message, 409);
    }
}

class MethodNotAllowedException extends AppException
{
    protected int $statusCode = 405;

    /** @var list<string> */
    private array $allowedMethods;

    /**
     * @param list<string> $allowedMethods
     */
    public function __construct(array $allowedMethods = ['POST'], string $message = 'HTTP method not allowed.')
    {
        $this->allowedMethods = $allowedMethods;
        parent::__construct($message, 405);
    }

    /**
     * @return list<string>
     */
    public function getAllowedMethods(): array
    {
        return $this->allowedMethods;
    }
}

class RateLimitException extends AppException
{
    protected int $statusCode = 429;

    private int $retryAfter;

    public function __construct(int $retryAfter, string $message = '')
    {
        $this->retryAfter = max(1, $retryAfter);
        $msg = $message !== '' ? $message : "Too many failed login attempts. Try again in {$this->retryAfter} seconds.";
        parent::__construct($msg, 429);
    }

    public function getRetryAfter(): int
    {
        return $this->retryAfter;
    }
}
