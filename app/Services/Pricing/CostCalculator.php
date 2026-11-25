<?php

namespace App\Services\Pricing;

use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Support\Money;
use Illuminate\Support\Str;

class CostCalculator
{
    public function __construct(private PricingCatalog $catalog) {}

    /**
     * Estimate customer-facing cost (provider + markup) before submission.
     * Uses base text-token estimate and midpoint reasoning tokens.
     *
     * @param  list<string>  $referenceImages
     * @return array{
     *     estimated_cost_usd: string,
     *     provider_cost_usd: string,
     *     tokens: array{
     *         input_text_tokens: int,
     *         input_image_tokens: int,
     *         output_tokens: int,
     *         reasoning_tokens: int
     *     }
     * }
     */
    public function estimate(
        string $prompt,
        GenerationSize $size,
        GenerationQuality $quality,
        array $referenceImages = [],
        ?array $pricing = null,
    ): array {
        $pricing ??= $this->catalog->current();
        $tokens = $this->estimatedTokens($prompt, $size, $quality, $referenceImages, $pricing);
        $providerCost = $this->providerCostFromTokens($tokens, $pricing['rates']);

        return [
            'estimated_cost_usd' => Money::withMarkup(
                $providerCost,
                (string) config('services.pixelforge.markup'),
            ),
            'provider_cost_usd' => $providerCost,
            'tokens' => $tokens,
        ];
    }

    /**
     * Exact provider and customer costs from a succeeded generation's usage and rates.
     *
     * @param  array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int}  $usage
     * @param  array{input_text_tokens: string, input_image_tokens: string, output_tokens: string, reasoning_tokens: string}  $rates
     * @return array{provider_cost_usd: string, customer_cost_usd: string}
     */
    public function actualCosts(array $usage, array $rates): array
    {
        $providerCost = $this->providerCostFromTokens([
            'input_text_tokens' => (int) $usage['input_text_tokens'],
            'input_image_tokens' => (int) $usage['input_image_tokens'],
            'output_tokens' => (int) $usage['output_tokens'],
            'reasoning_tokens' => (int) $usage['reasoning_tokens'],
        ], $rates);

        return [
            'provider_cost_usd' => $providerCost,
            'customer_cost_usd' => Money::withMarkup(
                $providerCost,
                (string) config('services.pixelforge.markup'),
            ),
        ];
    }

    /**
     * Exact customer cost from a succeeded generation's usage and rates.
     *
     * @param  array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int}  $usage
     * @param  array{input_text_tokens: string, input_image_tokens: string, output_tokens: string, reasoning_tokens: string}  $rates
     */
    public function actualCustomerCost(array $usage, array $rates): string
    {
        return $this->actualCosts($usage, $rates)['customer_cost_usd'];
    }

    /**
     * @param  list<string>  $referenceImages
     * @param  array<string, mixed>  $pricing
     * @return array{
     *     input_text_tokens: int,
     *     input_image_tokens: int,
     *     output_tokens: int,
     *     reasoning_tokens: int
     * }
     */
    public function estimatedTokens(
        string $prompt,
        GenerationSize $size,
        GenerationQuality $quality,
        array $referenceImages,
        array $pricing,
    ): array {
        $charsPerToken = (int) $pricing['tokens']['characters_per_text_token'];
        $perImage = (int) $pricing['tokens']['per_reference_image'];
        $characters = Str::length($prompt);
        $textTokens = (int) ceil($characters / max($charsPerToken, 1));

        $reasoning = $pricing['tokens']['reasoning'][$quality->value];
        $reasoningTokens = (int) floor(((int) $reasoning['min'] + (int) $reasoning['max']) / 2);

        return [
            'input_text_tokens' => $textTokens,
            'input_image_tokens' => count($referenceImages) * $perImage,
            'output_tokens' => (int) $pricing['tokens']['output'][$quality->value][$size->value],
            'reasoning_tokens' => $reasoningTokens,
        ];
    }

    /**
     * @param  array{
     *     input_text_tokens: int,
     *     input_image_tokens: int,
     *     output_tokens: int,
     *     reasoning_tokens: int
     * }  $tokens
     * @param  array{input_text_tokens: string, input_image_tokens: string, output_tokens: string, reasoning_tokens: string}  $rates
     */
    public function providerCostFromTokens(array $tokens, array $rates): string
    {
        $cost = Money::zero();
        $cost = Money::add($cost, Money::costForTokens($tokens['input_text_tokens'], $rates['input_text_tokens']));
        $cost = Money::add($cost, Money::costForTokens($tokens['input_image_tokens'], $rates['input_image_tokens']));
        $cost = Money::add($cost, Money::costForTokens($tokens['output_tokens'], $rates['output_tokens']));
        $cost = Money::add($cost, Money::costForTokens($tokens['reasoning_tokens'], $rates['reasoning_tokens']));

        return $cost;
    }
}
