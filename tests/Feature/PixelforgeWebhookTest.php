<?php

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Support\Money;

beforeEach(function () {
    config([
        'services.pixelforge.webhook_secret' => 'whsec_test',
        'services.pixelforge.markup' => '0.25',
    ]);
});

function signedWebhook(array $event, ?int $timestamp = null): array
{
    $timestamp ??= time();
    $payload = json_encode($event, JSON_THROW_ON_ERROR);
    $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", 'whsec_test');

    return [
        'payload' => $payload,
        'headers' => [
            'Content-Type' => 'application/json',
            'Pixelforge-Signature' => "t={$timestamp},v1={$signature}",
            'Pixelforge-Event-Id' => $event['id'],
            'Pixelforge-Event-Type' => $event['type'],
        ],
    ];
}

function generationPayload(string $status, array $overrides = []): array
{
    return array_merge([
        'id' => 'gen_abc123',
        'object' => 'generation',
        'status' => $status,
        'prompt' => 'A lighthouse',
        'size' => '1024x1024',
        'quality' => 'medium',
        'reference_images' => [],
        'metadata' => ['local_uuid' => 'will-be-replaced'],
        'image_url' => null,
        'image_url_expires_at' => null,
        'usage' => null,
        'rates' => [
            'input_text_tokens' => '5.00',
            'input_image_tokens' => '10.00',
            'output_tokens' => '40.00',
            'reasoning_tokens' => '12.50',
        ],
        'error' => null,
        'created_at' => now()->subSeconds(30)->toIso8601String(),
        'started_at' => now()->subSeconds(20)->toIso8601String(),
        'completed_at' => null,
    ], $overrides);
}

test('webhooks with invalid signatures are rejected', function () {
    $this->postJson(route('webhooks.pixelforge'), ['id' => 'evt_1', 'type' => 'ping'], [
        'Pixelforge-Signature' => 't=1,v1=invalid',
    ])->assertStatus(400);
});

test('duplicate webhook events are recorded once', function () {
    $user = User::factory()->create();
    $generation = Generation::factory()->for($user)->create([
        'pixelforge_id' => 'gen_abc123',
        'status' => GenerationStatus::Queued,
    ]);

    $event = [
        'id' => 'evt_duplicate',
        'object' => 'event',
        'type' => 'generation.processing',
        'created_at' => now()->toIso8601String(),
        'data' => [
            'object' => generationPayload('processing', [
                'metadata' => ['local_uuid' => $generation->uuid],
            ]),
        ],
    ];

    $signed = signedWebhook($event);

    $this->call('POST', route('webhooks.pixelforge'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PIXELFORGE_SIGNATURE' => $signed['headers']['Pixelforge-Signature'],
    ], $signed['payload'])->assertNoContent();

    $this->call('POST', route('webhooks.pixelforge'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PIXELFORGE_SIGNATURE' => $signed['headers']['Pixelforge-Signature'],
    ], $signed['payload'])->assertNoContent();

    expect(WebhookEvent::query()->count())->toBe(1)
        ->and($generation->fresh()->status)->toBe(GenerationStatus::Processing);
});

test('out of order processing events do not overwrite succeeded generations', function () {
    $user = User::factory()->create();
    $generation = Generation::factory()->for($user)->succeeded()->create([
        'pixelforge_id' => 'gen_abc123',
    ]);

    $event = [
        'id' => 'evt_late_processing',
        'object' => 'event',
        'type' => 'generation.processing',
        'created_at' => now()->toIso8601String(),
        'data' => [
            'object' => generationPayload('processing', [
                'metadata' => ['local_uuid' => $generation->uuid],
            ]),
        ],
    ];

    $signed = signedWebhook($event);

    $this->call('POST', route('webhooks.pixelforge'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PIXELFORGE_SIGNATURE' => $signed['headers']['Pixelforge-Signature'],
    ], $signed['payload'])->assertNoContent();

    expect($generation->fresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->fresh()->actual_cost_usd)->not->toBeNull();
});

test('succeeded webhooks record the actual customer cost', function () {
    $user = User::factory()->create(['credit_balance' => '5.000000000']);
    $generation = Generation::factory()->for($user)->create([
        'pixelforge_id' => 'gen_abc123',
        'status' => GenerationStatus::Processing,
        'actual_cost_usd' => null,
        'held_credits_usd' => '1.000000000',
        'estimated_cost_usd' => '1.000000000',
    ]);

    $usage = [
        'input_text_tokens' => 12,
        'input_image_tokens' => 0,
        'output_tokens' => 1100,
        'reasoning_tokens' => 1000,
        'total_tokens' => 2112,
    ];

    $event = [
        'id' => 'evt_succeeded',
        'object' => 'event',
        'type' => 'generation.succeeded',
        'created_at' => now()->toIso8601String(),
        'data' => [
            'object' => generationPayload('succeeded', [
                'metadata' => ['local_uuid' => $generation->uuid],
                'image_url' => 'https://pixelforge.promptedit.dev/images/gen_abc123.png',
                'image_url_expires_at' => now()->addDay()->toIso8601String(),
                'usage' => $usage,
                'completed_at' => now()->toIso8601String(),
            ]),
        ],
    ];

    $signed = signedWebhook($event);

    $this->call('POST', route('webhooks.pixelforge'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PIXELFORGE_SIGNATURE' => $signed['headers']['Pixelforge-Signature'],
    ], $signed['payload'])->assertNoContent();

    $generation->refresh();

    $provider = Money::zero();
    $provider = Money::add($provider, Money::costForTokens(12, '5.00'));
    $provider = Money::add($provider, Money::costForTokens(0, '10.00'));
    $provider = Money::add($provider, Money::costForTokens(1100, '40.00'));
    $provider = Money::add($provider, Money::costForTokens(1000, '12.50'));
    $expected = Money::withMarkup($provider, '0.25');

    expect($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->image_url)->not->toBeNull()
        ->and($generation->actual_cost_usd)->toBe($expected)
        ->and($generation->provider_cost_usd)->toBe($provider)
        ->and($generation->held_credits_usd)->toBeNull()
        ->and($user->fresh()->credit_balance)->toBe(
            Money::subtract(Money::add('5.000000000', '1.000000000'), $expected),
        );
});

test('failed generations cost nothing', function () {
    $user = User::factory()->create();
    $generation = Generation::factory()->for($user)->create([
        'pixelforge_id' => 'gen_abc123',
        'status' => GenerationStatus::Processing,
    ]);

    $event = [
        'id' => 'evt_failed',
        'object' => 'event',
        'type' => 'generation.failed',
        'created_at' => now()->toIso8601String(),
        'data' => [
            'object' => generationPayload('failed', [
                'metadata' => ['local_uuid' => $generation->uuid],
                'error' => [
                    'code' => 'generation_failed',
                    'message' => 'Could not generate.',
                ],
                'completed_at' => now()->toIso8601String(),
            ]),
        ],
    ];

    $signed = signedWebhook($event);

    $this->call('POST', route('webhooks.pixelforge'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PIXELFORGE_SIGNATURE' => $signed['headers']['Pixelforge-Signature'],
    ], $signed['payload'])->assertNoContent();

    expect($generation->fresh()->status)->toBe(GenerationStatus::Failed)
        ->and($generation->fresh()->actual_cost_usd)->toBe(Money::zero());
});

test('webhooks can resolve a generation by local uuid before pixelforge id is stored', function () {
    $user = User::factory()->create();
    $generation = Generation::factory()->for($user)->create([
        'pixelforge_id' => null,
        'status' => GenerationStatus::Queued,
    ]);

    $event = [
        'id' => 'evt_early',
        'object' => 'event',
        'type' => 'generation.processing',
        'created_at' => now()->toIso8601String(),
        'data' => [
            'object' => generationPayload('processing', [
                'id' => 'gen_early',
                'metadata' => ['local_uuid' => $generation->uuid],
            ]),
        ],
    ];

    $signed = signedWebhook($event);

    $this->call('POST', route('webhooks.pixelforge'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PIXELFORGE_SIGNATURE' => $signed['headers']['Pixelforge-Signature'],
    ], $signed['payload'])->assertNoContent();

    expect($generation->fresh()->pixelforge_id)->toBe('gen_early')
        ->and($generation->fresh()->status)->toBe(GenerationStatus::Processing);
});
