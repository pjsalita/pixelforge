<?php

namespace App\Services\Pixelforge;

use Exception;
use Illuminate\Http\Client\Response;

class PixelforgeException extends Exception
{
    /**
     * @param  array<string, mixed>  $errors
     */
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly string $errorType,
        public readonly ?Response $response = null,
        public readonly array $errors = [],
        public readonly ?string $param = null,
        int $code = 0,
    ) {
        parent::__construct($message, $code);
    }

    public static function fromResponse(Response $response): self
    {
        /** @var array{error?: array{message?: string, code?: string, type?: string, param?: string, errors?: array<string, mixed>}} $body */
        $body = $response->json() ?? [];
        $error = $body['error'] ?? [];

        return new self(
            message: $error['message'] ?? 'Pixelforge request failed.',
            errorCode: $error['code'] ?? 'unknown',
            errorType: $error['type'] ?? 'api_error',
            response: $response,
            errors: $error['errors'] ?? [],
            param: $error['param'] ?? null,
            code: $response->status(),
        );
    }

    public function isRetryable(): bool
    {
        return in_array($this->errorCode, ['overloaded', 'rate_limit_exceeded', 'concurrency_limit_exceeded'], true);
    }

    public function isContentPolicyViolation(): bool
    {
        return $this->errorCode === 'content_policy_violation';
    }
}
