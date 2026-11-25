<?php

use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Services\Pricing\CostCalculator;
use App\Services\Pricing\PricingCatalog;
use App\Support\Money;

function samplePricing(): array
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
    config(['services.pixelforge.markup' => '0.25']);
});

it('estimates customer cost with markup using midpoint reasoning tokens', function () {
    $catalog = Mockery::mock(PricingCatalog::class);
    $catalog->shouldReceive('current')->andReturn(samplePricing());

    $calculator = new CostCalculator($catalog);

    $prompt = str_repeat('a', 400);
    $estimate = $calculator->estimate(
        prompt: $prompt,
        size: GenerationSize::Landscape,
        quality: GenerationQuality::High,
        referenceImages: [
            'https://example.com/a.png',
            'https://example.com/b.png',
        ],
        pricing: samplePricing(),
    );

    // text: 100, image: 1530, output: 6450, reasoning midpoint: 4500
    expect($estimate['tokens'])->toMatchArray([
        'input_text_tokens' => 100,
        'input_image_tokens' => 1530,
        'output_tokens' => 6450,
        'reasoning_tokens' => 4500,
    ]);

    $provider = Money::zero();
    $provider = Money::add($provider, Money::costForTokens(100, '5.00'));
    $provider = Money::add($provider, Money::costForTokens(1530, '10.00'));
    $provider = Money::add($provider, Money::costForTokens(6450, '40.00'));
    $provider = Money::add($provider, Money::costForTokens(4500, '12.50'));

    expect($estimate['provider_cost_usd'])->toBe($provider)
        ->and($estimate['estimated_cost_usd'])->toBe(Money::withMarkup($provider, '0.25'));
});

it('calculates the actual customer cost from usage and rates', function () {
    $catalog = Mockery::mock(PricingCatalog::class);
    $calculator = new CostCalculator($catalog);

    $cost = $calculator->actualCustomerCost(
        usage: [
            'input_text_tokens' => 12,
            'input_image_tokens' => 765,
            'output_tokens' => 6450,
            'reasoning_tokens' => 3184,
        ],
        rates: samplePricing()['rates'],
    );

    $provider = Money::zero();
    $provider = Money::add($provider, Money::costForTokens(12, '5.00'));
    $provider = Money::add($provider, Money::costForTokens(765, '10.00'));
    $provider = Money::add($provider, Money::costForTokens(6450, '40.00'));
    $provider = Money::add($provider, Money::costForTokens(3184, '12.50'));

    expect($cost)->toBe(Money::withMarkup($provider, '0.25'));
});

it('matches the docs maximum provider cost example without markup', function () {
    // Docs example: high 1536x1024, 400 chars (+15% text), 2 images, max reasoning.
    $provider = Money::zero();
    $provider = Money::add($provider, Money::costForTokens(115, '5.00'));
    $provider = Money::add($provider, Money::costForTokens(1530, '10.00'));
    $provider = Money::add($provider, Money::costForTokens(6450, '40.00'));
    $provider = Money::add($provider, Money::costForTokens(8000, '12.50'));

    expect($provider)->toBe('0.373875000');
});
