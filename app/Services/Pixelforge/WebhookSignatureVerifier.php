<?php

namespace App\Services\Pixelforge;

class WebhookSignatureVerifier
{
    public function __construct(
        private ?string $secret = null,
        private int $toleranceSeconds = 300,
    ) {
        $this->secret ??= (string) config('services.pixelforge.webhook_secret');
    }

    public function isValid(string $payload, ?string $signatureHeader, ?int $now = null): bool
    {
        if ($signatureHeader === null || $signatureHeader === '' || $this->secret === '') {
            return false;
        }

        $parts = [];

        foreach (explode(',', $signatureHeader) as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
            $parts[$key] = $value;
        }

        $timestamp = (int) ($parts['t'] ?? 0);
        $signature = $parts['v1'] ?? '';

        if ($timestamp === 0 || $signature === '') {
            return false;
        }

        $now ??= time();

        if (abs($now - $timestamp) > $this->toleranceSeconds) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$payload}", $this->secret);

        return hash_equals($expected, $signature);
    }
}
