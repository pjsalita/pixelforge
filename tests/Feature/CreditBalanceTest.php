<?php

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'services.pixelforge.key' => 'pk_test',
        'services.pixelforge.webhook_secret' => 'whsec_test',
        'services.pixelforge.base_url' => 'https://pixelforge.promptedit.dev/v1',
        'services.pixelforge.markup' => '0.25',
    ]);
});

test('users can buy credits', function () {
    $user = User::factory()->withoutCredits()->create();

    $this->actingAs($user)
        ->post(route('credits.store'), ['amount' => 25])
        ->assertRedirect();

    expect($user->fresh()->credit_balance)->toBe(Money::of('25'));
});

test('users cannot generate without enough credits', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response([
            'object' => 'pricing',
            'currency' => 'usd',
            'unit' => 'per_1m_tokens',
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
            'tokens' => [
                'characters_per_text_token' => 4,
                'text_token_variance' => 0.15,
                'per_reference_image' => 765,
                'output' => [
                    'medium' => [
                        '1024x1024' => 1100,
                        '1536x1024' => 1650,
                        '1024x1536' => 1650,
                    ],
                ],
                'reasoning' => [
                    'medium' => ['min' => 200, 'max' => 2000],
                ],
            ],
        ]),
    ]);

    $user = User::factory()->withoutCredits()->create();

    $this->actingAs($user)
        ->post(route('generations.store'), [
            'prompt' => 'A lighthouse on a cliff at dawn',
            'size' => '1024x1024',
            'quality' => 'medium',
        ])
        ->assertSessionHasErrors('prompt');

    expect(Generation::query()->count())->toBe(0)
        ->and($user->fresh()->credit_balance)->toBe(Money::zero());
});

test('creating a generation holds estimated credits', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response([
            'object' => 'pricing',
            'currency' => 'usd',
            'unit' => 'per_1m_tokens',
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
            'tokens' => [
                'characters_per_text_token' => 4,
                'text_token_variance' => 0.15,
                'per_reference_image' => 765,
                'output' => [
                    'medium' => [
                        '1024x1024' => 1100,
                        '1536x1024' => 1650,
                        '1024x1536' => 1650,
                    ],
                ],
                'reasoning' => [
                    'medium' => ['min' => 200, 'max' => 2000],
                ],
            ],
        ]),
        'https://pixelforge.promptedit.dev/v1/generations' => Http::response([
            'id' => 'gen_hold',
            'object' => 'generation',
            'status' => 'queued',
            'prompt' => 'hold credits',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'metadata' => [],
            'image_url' => null,
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
            'usage' => null,
            'error' => null,
            'created_at' => now()->toIso8601String(),
            'started_at' => null,
            'completed_at' => null,
        ], 202),
    ]);

    $user = User::factory()->create(['credit_balance' => '10.000000000']);

    $this->actingAs($user)
        ->post(route('generations.store'), [
            'prompt' => 'hold credits',
            'size' => '1024x1024',
            'quality' => 'medium',
        ])
        ->assertRedirect(route('generations.index'));

    $generation = Generation::query()->first();

    expect($generation->held_credits_usd)->not->toBeNull()
        ->and($user->fresh()->credit_balance)->toBe(
            Money::subtract('10.000000000', $generation->held_credits_usd),
        );
});

test('failed generations refund held credits', function () {
    $user = User::factory()->create(['credit_balance' => '1.000000000']);
    $generation = Generation::factory()->for($user)->create([
        'pixelforge_id' => 'gen_refund',
        'status' => GenerationStatus::Processing,
        'held_credits_usd' => '0.500000000',
        'estimated_cost_usd' => '0.500000000',
    ]);

    $event = [
        'id' => 'evt_refund',
        'object' => 'event',
        'type' => 'generation.failed',
        'created_at' => now()->toIso8601String(),
        'data' => [
            'object' => [
                'id' => 'gen_refund',
                'object' => 'generation',
                'status' => 'failed',
                'prompt' => 'fail',
                'size' => '1024x1024',
                'quality' => 'medium',
                'reference_images' => [],
                'metadata' => ['local_uuid' => $generation->uuid],
                'image_url' => null,
                'usage' => null,
                'rates' => [
                    'input_text_tokens' => '5.00',
                    'input_image_tokens' => '10.00',
                    'output_tokens' => '40.00',
                    'reasoning_tokens' => '12.50',
                ],
                'error' => ['code' => 'generation_failed', 'message' => 'Nope'],
                'created_at' => now()->toIso8601String(),
                'started_at' => now()->toIso8601String(),
                'completed_at' => now()->toIso8601String(),
            ],
        ],
    ];

    $payload = json_encode($event, JSON_THROW_ON_ERROR);
    $timestamp = time();
    $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", 'whsec_test');

    $this->call('POST', route('webhooks.pixelforge'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PIXELFORGE_SIGNATURE' => "t={$timestamp},v1={$signature}",
    ], $payload)->assertNoContent();

    expect($generation->fresh()->held_credits_usd)->toBeNull()
        ->and($generation->fresh()->actual_cost_usd)->toBe(Money::zero())
        ->and($user->fresh()->credit_balance)->toBe(Money::of('1.500000000'));
});
