<?php

namespace App\Services\Pricing;

use App\Services\Pixelforge\PixelforgeClient;
use Illuminate\Support\Facades\Cache;

class PricingCatalog
{
    public function __construct(private PixelforgeClient $client) {}

    /**
     * @return array{
     *     object: string,
     *     currency: string,
     *     unit: string,
     *     rates: array<string, string>,
     *     tokens: array<string, mixed>
     * }
     */
    public function current(): array
    {
        return Cache::remember('pixelforge.pricing', now()->addMinutes(10), function () {
            return $this->client->pricing();
        });
    }

    /**
     * Shape safe to pass to the Inertia generate form.
     *
     * @return array{
     *     rates: array<string, string>,
     *     markup_rate: string,
     *     tokens: array{
     *         characters_per_text_token: int,
     *         text_token_variance: float,
     *         per_reference_image: int,
     *         output: array<string, array<string, int>>,
     *         reasoning: array<string, array{min: int, max: int}>
     *     }
     * }
     */
    public function forFrontend(): array
    {
        $pricing = $this->current();

        return [
            'rates' => $pricing['rates'],
            'markup_rate' => (string) config('services.pixelforge.markup'),
            'tokens' => [
                'characters_per_text_token' => (int) $pricing['tokens']['characters_per_text_token'],
                'text_token_variance' => (float) $pricing['tokens']['text_token_variance'],
                'per_reference_image' => (int) $pricing['tokens']['per_reference_image'],
                'output' => $pricing['tokens']['output'],
                'reasoning' => $pricing['tokens']['reasoning'],
            ],
        ];
    }
}
