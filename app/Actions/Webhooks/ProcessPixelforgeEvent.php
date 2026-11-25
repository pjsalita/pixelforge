<?php

namespace App\Actions\Webhooks;

use App\Actions\Credits\SettleGenerationCredits;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Services\Pricing\CostCalculator;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProcessPixelforgeEvent
{
    public function __construct(
        private CostCalculator $costCalculator,
        private SettleGenerationCredits $settleGenerationCredits,
    ) {}

    /**
     * @param  array{
     *     id: string,
     *     type: string,
     *     data?: array{object?: array<string, mixed>},
     *     created_at?: string
     * }  $event
     */
    public function handle(array $event): void
    {
        $eventId = $event['id'] ?? null;
        $type = $event['type'] ?? null;

        if (! is_string($eventId) || ! is_string($type)) {
            return;
        }

        $generationPayload = is_array($event['data']['object'] ?? null)
            ? $event['data']['object']
            : [];
        $pixelforgeId = is_string($generationPayload['id'] ?? null)
            ? $generationPayload['id']
            : null;

        try {
            $webhookEvent = WebhookEvent::query()->create([
                'pixelforge_event_id' => $eventId,
                'type' => $type,
                'generation_pixelforge_id' => $pixelforgeId,
                'payload' => $event,
                'processed_at' => null,
            ]);
        } catch (UniqueConstraintViolationException) {
            return;
        }

        if ($type === 'ping' || $generationPayload === []) {
            $webhookEvent->update(['processed_at' => now()]);

            return;
        }

        $this->applyGenerationUpdate($generationPayload);
        $webhookEvent->update(['processed_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyGenerationUpdate(array $payload): void
    {
        $pixelforgeId = $payload['id'] ?? null;

        if (! is_string($pixelforgeId)) {
            return;
        }

        $settlement = null;

        DB::transaction(function () use ($payload, $pixelforgeId, &$settlement): void {
            $generation = Generation::query()
                ->where('pixelforge_id', $pixelforgeId)
                ->lockForUpdate()
                ->first();

            if ($generation === null) {
                $localUuid = data_get($payload, 'metadata.local_uuid');

                if (is_string($localUuid) && $localUuid !== '') {
                    $generation = Generation::query()
                        ->where('uuid', $localUuid)
                        ->lockForUpdate()
                        ->first();
                }
            }

            if ($generation === null) {
                Log::warning('Pixelforge webhook for unknown generation', [
                    'pixelforge_id' => $pixelforgeId,
                ]);

                return;
            }

            $incomingStatus = GenerationStatus::tryFrom((string) ($payload['status'] ?? ''));

            if ($incomingStatus === null) {
                return;
            }

            if (! $generation->status->canTransitionTo($incomingStatus)) {
                return;
            }

            $attributes = [
                'pixelforge_id' => $pixelforgeId,
                'status' => $incomingStatus,
                'rates' => $payload['rates'] ?? $generation->rates,
            ];

            if (isset($payload['started_at']) && is_string($payload['started_at'])) {
                $attributes['started_at'] = $payload['started_at'];
            }

            if (isset($payload['completed_at']) && is_string($payload['completed_at'])) {
                $attributes['completed_at'] = $payload['completed_at'];
            }

            $customerCost = Money::zero();
            $providerCost = Money::zero();

            if ($incomingStatus === GenerationStatus::Succeeded) {
                $usage = is_array($payload['usage'] ?? null) ? $payload['usage'] : null;
                $rates = is_array($payload['rates'] ?? null) ? $payload['rates'] : ($generation->rates ?? []);

                $attributes['image_url'] = $payload['image_url'] ?? null;
                $attributes['image_url_expires_at'] = $payload['image_url_expires_at'] ?? null;
                $attributes['usage'] = $usage;
                $attributes['error'] = null;

                if ($usage !== null && $rates !== []) {
                    $costs = $this->costCalculator->actualCosts($usage, $rates);
                    $customerCost = $costs['customer_cost_usd'];
                    $providerCost = $costs['provider_cost_usd'];
                    $attributes['actual_cost_usd'] = $customerCost;
                    $attributes['provider_cost_usd'] = $providerCost;
                }
            }

            if ($incomingStatus === GenerationStatus::Failed) {
                $attributes['image_url'] = null;
                $attributes['image_url_expires_at'] = null;
                $attributes['usage'] = null;
                $attributes['actual_cost_usd'] = Money::zero();
                $attributes['provider_cost_usd'] = Money::zero();
                $attributes['error'] = is_array($payload['error'] ?? null) ? $payload['error'] : [
                    'code' => 'generation_failed',
                    'message' => 'Generation failed.',
                ];
            }

            $generation->update($attributes);

            if ($incomingStatus->isTerminal()) {
                $settlement = [
                    'generation' => $generation->fresh(),
                    'status' => $incomingStatus,
                    'customer_cost' => $customerCost,
                    'provider_cost' => $providerCost,
                ];
            }
        });

        if ($settlement !== null) {
            $this->settleGenerationCredits->handle(
                $settlement['generation'],
                $settlement['status'],
                $settlement['customer_cost'],
                $settlement['provider_cost'],
            );
        }
    }
}
