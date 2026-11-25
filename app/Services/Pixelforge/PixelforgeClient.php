<?php

namespace App\Services\Pixelforge;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class PixelforgeClient
{
    /**
     * @param  array{
     *     prompt: string,
     *     size?: string,
     *     quality?: string,
     *     reference_images?: list<string>,
     *     metadata?: array<string, string>
     * }  $payload
     * @return array<string, mixed>
     */
    public function createGeneration(array $payload, string $idempotencyKey): array
    {
        $response = $this->request()
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->retry([100, 500, 1000], 0, function (\Throwable $exception): bool {
                if ($exception instanceof ConnectionException) {
                    return true;
                }

                if (! $exception instanceof RequestException || $exception->response === null) {
                    return false;
                }

                $status = $exception->response->status();

                return $status === 429 || $status === 503;
            }, throw: false)
            ->post('/generations', $this->withoutEmpty($payload));

        if (! $response->successful()) {
            throw PixelforgeException::fromResponse($response);
        }

        /** @var array<string, mixed> */
        return $response->json();
    }

    /**
     * @return array<string, mixed>
     */
    public function getGeneration(string $id): array
    {
        $response = $this->request()
            ->retry([100, 500], 0, fn (\Throwable $e): bool => $e instanceof ConnectionException, throw: false)
            ->get('/generations/'.$id);

        if (! $response->successful()) {
            throw PixelforgeException::fromResponse($response);
        }

        /** @var array<string, mixed> */
        return $response->json();
    }

    /**
     * @return array{
     *     object: string,
     *     currency: string,
     *     unit: string,
     *     rates: array<string, string>,
     *     tokens: array<string, mixed>
     * }
     */
    public function pricing(): array
    {
        $response = Http::baseUrl((string) config('services.pixelforge.base_url'))
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(10)
            ->retry([100, 500], 0, fn (\Throwable $e): bool => $e instanceof ConnectionException, throw: false)
            ->get('/pricing');

        if (! $response->successful()) {
            throw PixelforgeException::fromResponse($response);
        }

        /** @var array{object: string, currency: string, unit: string, rates: array<string, string>, tokens: array<string, mixed>} */
        return $response->json();
    }

    /**
     * @return array{
     *     object: string,
     *     start_date: string,
     *     end_date: string,
     *     data: list<array{
     *         date: string,
     *         generations: int,
     *         input_text_tokens: int,
     *         input_image_tokens: int,
     *         output_tokens: int,
     *         reasoning_tokens: int,
     *         cost_usd: string
     *     }>,
     *     total: array{
     *         generations: int,
     *         input_text_tokens: int,
     *         input_image_tokens: int,
     *         output_tokens: int,
     *         reasoning_tokens: int,
     *         cost_usd: string
     *     }
     * }
     */
    public function usage(?string $startDate = null, ?string $endDate = null): array
    {
        $query = array_filter([
            'start_date' => $startDate,
            'end_date' => $endDate,
        ], fn (mixed $value): bool => is_string($value) && $value !== '');

        $response = $this->request()
            ->retry([100, 500], 0, fn (\Throwable $e): bool => $e instanceof ConnectionException, throw: false)
            ->get('/usage', $query);

        if (! $response->successful()) {
            throw PixelforgeException::fromResponse($response);
        }

        /** @var array{object: string, start_date: string, end_date: string, data: list<array<string, mixed>>, total: array<string, mixed>} */
        return $response->json();
    }

    private function request(): PendingRequest
    {
        $apiKey = config('services.pixelforge.key');

        if (! is_string($apiKey) || Str::of($apiKey)->trim()->isEmpty()) {
            throw new PixelforgeException(
                message: 'Pixelforge API key is not configured.',
                errorCode: 'invalid_api_key',
                errorType: 'authentication_error',
            );
        }

        return Http::baseUrl((string) config('services.pixelforge.base_url'))
            ->withToken($apiKey)
            ->acceptJson()
            ->asJson()
            ->connectTimeout(3)
            ->timeout(15);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function withoutEmpty(array $payload): array
    {
        return collect($payload)
            ->reject(fn (mixed $value): bool => $value === null || $value === [] || $value === '')
            ->all();
    }
}
