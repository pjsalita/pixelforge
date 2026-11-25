<?php

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Http;

function fakePricingResponse(): array
{
    return [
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
                'low' => [
                    '1024x1024' => 280,
                    '1536x1024' => 420,
                    '1024x1536' => 420,
                ],
                'medium' => [
                    '1024x1024' => 1100,
                    '1536x1024' => 1650,
                    '1024x1536' => 1650,
                ],
                'high' => [
                    '1024x1024' => 4300,
                    '1536x1024' => 6450,
                    '1024x1536' => 6450,
                ],
            ],
            'reasoning' => [
                'low' => ['min' => 0, 'max' => 500],
                'medium' => ['min' => 200, 'max' => 2000],
                'high' => ['min' => 1000, 'max' => 8000],
            ],
        ],
    ];
}

beforeEach(function () {
    config([
        'services.pixelforge.key' => 'pk_test',
        'services.pixelforge.webhook_secret' => 'whsec_test',
        'services.pixelforge.base_url' => 'https://pixelforge.promptedit.dev/v1',
        'services.pixelforge.markup' => '0.25',
    ]);
});

test('guests cannot view generation pages', function () {
    $this->get(route('generations.index'))->assertRedirect(route('login'));
    $this->get(route('generations.create'))->assertRedirect(route('login'));
});

test('authenticated users can view the create page with pricing', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(fakePricingResponse()),
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('generations.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('generations/Create')
            ->has('pricing.rates')
            ->has('sizes')
            ->has('qualities'));
});

test('users can create a generation through pixelforge', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(fakePricingResponse()),
        'https://pixelforge.promptedit.dev/v1/generations' => Http::response([
            'id' => 'gen_test123',
            'object' => 'generation',
            'status' => 'queued',
            'prompt' => 'A lighthouse on a cliff at dawn',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'metadata' => [],
            'image_url' => null,
            'rates' => fakePricingResponse()['rates'],
            'usage' => null,
            'error' => null,
            'created_at' => now()->toIso8601String(),
            'started_at' => null,
            'completed_at' => null,
        ], 202),
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('generations.store'), [
            'prompt' => 'A lighthouse on a cliff at dawn',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
        ])
        ->assertRedirect(route('generations.index'));

    $generation = Generation::query()->first();

    expect($generation)->not->toBeNull()
        ->and($generation->user_id)->toBe($user->id)
        ->and($generation->pixelforge_id)->toBe('gen_test123')
        ->and($generation->status)->toBe(GenerationStatus::Queued)
        ->and($generation->estimated_cost_usd)->not->toBeNull();

    Http::assertSent(fn ($request) => $request->hasHeader('Idempotency-Key')
        && $request->url() === 'https://pixelforge.promptedit.dev/v1/generations');
});

test('content policy violations are returned as prompt validation errors', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(fakePricingResponse()),
        'https://pixelforge.promptedit.dev/v1/generations' => Http::response([
            'error' => [
                'type' => 'invalid_request_error',
                'code' => 'content_policy_violation',
                'message' => 'The prompt was rejected.',
            ],
        ], 400),
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('generations.store'), [
            'prompt' => 'something [blocked]',
            'size' => '1024x1024',
            'quality' => 'medium',
        ])
        ->assertSessionHasErrors('prompt');

    expect(Generation::query()->count())->toBe(0);
});

test('users only see their own generations', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    Generation::factory()->for($user)->create(['prompt' => 'Mine']);
    Generation::factory()->for($other)->create(['prompt' => 'Theirs']);

    $this->actingAs($user)
        ->get(route('generations.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('generations/Index')
            ->where('filters.status', null)
            ->has('generations.data', 1)
            ->where('generations.data.0.prompt', 'Mine'));
});

test('users can filter generation history by status', function () {
    $user = User::factory()->create();

    Generation::factory()->for($user)->succeeded()->create(['prompt' => 'Done']);
    Generation::factory()->for($user)->failed()->create(['prompt' => 'Broken']);
    Generation::factory()->for($user)->processing()->create(['prompt' => 'Working']);

    $this->actingAs($user)
        ->get(route('generations.index', ['status' => 'failed']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('generations/Index')
            ->where('filters.status', 'failed')
            ->has('generations.data', 1)
            ->where('generations.data.0.prompt', 'Broken')
            ->where('generations.data.0.status', 'failed'));

    $this->actingAs($user)
        ->get(route('generations.index', ['status' => 'not-a-status']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.status', null)
            ->has('generations.data', 3));
});

test('store validates generation input', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(fakePricingResponse()),
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('generations.store'), [
            'prompt' => '',
            'size' => 'invalid',
            'quality' => 'invalid',
            'reference_images' => ['not-a-url'],
        ])
        ->assertSessionHasErrors(['prompt', 'size', 'quality', 'reference_images.0']);
});
