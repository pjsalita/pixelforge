<?php

namespace App\Actions\Generations;

use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\PixelforgeClient;
use App\Services\Pixelforge\PixelforgeException;
use App\Services\Pricing\CostCalculator;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateGeneration
{
    public function __construct(
        private PixelforgeClient $client,
        private CostCalculator $costCalculator,
    ) {}

    /**
     * @param  array{
     *     prompt: string,
     *     size: string,
     *     quality: string,
     *     reference_images?: list<string>|null
     * }  $data
     */
    public function handle(User $user, array $data): Generation
    {
        $size = GenerationSize::from($data['size']);
        $quality = GenerationQuality::from($data['quality']);
        $referenceImages = array_values(array_filter(
            $data['reference_images'] ?? [],
            fn (mixed $url): bool => is_string($url) && $url !== '',
        ));

        $estimate = $this->costCalculator->estimate(
            prompt: $data['prompt'],
            size: $size,
            quality: $quality,
            referenceImages: $referenceImages,
        );

        $generation = DB::transaction(function () use ($user, $data, $size, $quality, $referenceImages, $estimate): Generation {
            /** @var User $lockedUser */
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if (! $lockedUser->hasSufficientCredits($estimate['estimated_cost_usd'])) {
                throw ValidationException::withMessages([
                    'prompt' => 'Insufficient credits for this generation. Buy credits and try again.',
                ]);
            }

            $lockedUser->debit($estimate['estimated_cost_usd']);

            return Generation::query()->create([
                'user_id' => $lockedUser->id,
                'uuid' => (string) Str::uuid(),
                'idempotency_key' => (string) Str::uuid(),
                'status' => GenerationStatus::Queued,
                'prompt' => $data['prompt'],
                'size' => $size,
                'quality' => $quality,
                'reference_images' => $referenceImages,
                'estimated_cost_usd' => $estimate['estimated_cost_usd'],
                'held_credits_usd' => $estimate['estimated_cost_usd'],
            ]);
        });

        try {
            $response = $this->client->createGeneration([
                'prompt' => $generation->prompt,
                'size' => $generation->size->value,
                'quality' => $generation->quality->value,
                'reference_images' => $generation->reference_images ?? [],
                'metadata' => [
                    'local_uuid' => $generation->uuid,
                    'user_id' => (string) $user->id,
                ],
            ], $generation->idempotency_key);
        } catch (PixelforgeException $exception) {
            $this->releaseHoldAndDelete($generation);

            throw $this->toValidationException($exception);
        }

        $generation->refresh();

        $updates = [
            'pixelforge_id' => $generation->pixelforge_id ?? $response['id'],
        ];

        if (isset($response['rates']) && is_array($response['rates'])) {
            $updates['rates'] = $response['rates'];
        }

        $apiStatus = GenerationStatus::from($response['status']);

        if ($generation->status->canTransitionTo($apiStatus)) {
            $updates['status'] = $apiStatus;
        }

        $generation->update($updates);

        return $generation->refresh();
    }

    private function releaseHoldAndDelete(Generation $generation): void
    {
        DB::transaction(function () use ($generation): void {
            /** @var Generation $locked */
            $locked = Generation::query()->whereKey($generation->id)->lockForUpdate()->first();

            if ($locked === null) {
                return;
            }

            if ($locked->held_credits_usd !== null) {
                /** @var User $user */
                $user = User::query()->whereKey($locked->user_id)->lockForUpdate()->firstOrFail();
                $user->credit(Money::of($locked->held_credits_usd));
            }

            $locked->delete();
        });
    }

    private function toValidationException(PixelforgeException $exception): ValidationException
    {
        if ($exception->isContentPolicyViolation()) {
            return ValidationException::withMessages([
                'prompt' => $exception->getMessage(),
            ]);
        }

        if ($exception->errors !== []) {
            /** @var array<string, list<string>> $messages */
            $messages = collect($exception->errors)
                ->map(fn (mixed $messages): array => is_array($messages) ? array_values($messages) : [(string) $messages])
                ->all();

            return ValidationException::withMessages($messages);
        }

        $field = $exception->param ?? 'prompt';

        return ValidationException::withMessages([
            $field => $exception->getMessage(),
        ]);
    }
}
