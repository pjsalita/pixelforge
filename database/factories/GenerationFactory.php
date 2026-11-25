<?php

namespace Database\Factories;

use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Generation>
 */
class GenerationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'uuid' => (string) Str::uuid(),
            'pixelforge_id' => 'gen_'.Str::lower(Str::random(26)),
            'idempotency_key' => (string) Str::uuid(),
            'status' => GenerationStatus::Queued,
            'prompt' => fake()->sentence(12),
            'size' => GenerationSize::Square,
            'quality' => GenerationQuality::Medium,
            'reference_images' => [],
            'estimated_cost_usd' => '0.055000000',
            'held_credits_usd' => '0.055000000',
            'actual_cost_usd' => null,
            'provider_cost_usd' => null,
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
            'started_at' => null,
            'completed_at' => null,
        ];
    }

    public function processing(): static
    {
        return $this->state(fn (): array => [
            'status' => GenerationStatus::Processing,
            'started_at' => now(),
        ]);
    }

    public function succeeded(): static
    {
        return $this->state(fn (): array => [
            'status' => GenerationStatus::Succeeded,
            'started_at' => now()->subSeconds(20),
            'completed_at' => now(),
            'held_credits_usd' => null,
            'actual_cost_usd' => '0.062500000',
            'provider_cost_usd' => '0.050000000',
            'image_url' => 'https://pixelforge.promptedit.dev/images/example.png',
            'image_url_expires_at' => now()->addDay(),
            'usage' => [
                'input_text_tokens' => 12,
                'input_image_tokens' => 0,
                'output_tokens' => 1100,
                'reasoning_tokens' => 1000,
                'total_tokens' => 2112,
            ],
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (): array => [
            'status' => GenerationStatus::Failed,
            'started_at' => now()->subSeconds(10),
            'completed_at' => now(),
            'held_credits_usd' => null,
            'actual_cost_usd' => '0.000000000',
            'provider_cost_usd' => '0.000000000',
            'error' => [
                'code' => 'generation_failed',
                'message' => 'The model could not produce an image.',
            ],
        ]);
    }
}
