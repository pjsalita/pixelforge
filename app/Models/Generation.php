<?php

namespace App\Models;

use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Enums\GenerationStatus;
use Database\Factories\GenerationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $user_id
 * @property string $uuid
 * @property string|null $pixelforge_id
 * @property string $idempotency_key
 * @property GenerationStatus $status
 * @property string $prompt
 * @property GenerationSize $size
 * @property GenerationQuality $quality
 * @property list<string>|null $reference_images
 * @property string $estimated_cost_usd
 * @property string|null $held_credits_usd
 * @property string|null $actual_cost_usd
 * @property string|null $provider_cost_usd
 * @property string|null $image_url
 * @property Carbon|null $image_url_expires_at
 * @property array<string, mixed>|null $usage
 * @property array<string, string>|null $rates
 * @property array{code?: string, message?: string}|null $error
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id',
    'uuid',
    'pixelforge_id',
    'idempotency_key',
    'status',
    'prompt',
    'size',
    'quality',
    'reference_images',
    'estimated_cost_usd',
    'held_credits_usd',
    'actual_cost_usd',
    'provider_cost_usd',
    'image_url',
    'image_url_expires_at',
    'usage',
    'rates',
    'error',
    'started_at',
    'completed_at',
])]
class Generation extends Model
{
    /** @use HasFactory<GenerationFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Generation $generation): void {
            if ($generation->uuid === null) {
                $generation->uuid = (string) Str::uuid();
            }

            if ($generation->idempotency_key === null) {
                $generation->idempotency_key = (string) Str::uuid();
            }
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function isPending(): bool
    {
        return ! $this->status->isTerminal();
    }

    /**
     * @return array<string, mixed>
     */
    public function toInertia(): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'pixelforge_id' => $this->pixelforge_id,
            'user_id' => $this->user_id,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'prompt' => $this->prompt,
            'size' => $this->size->value,
            'quality' => $this->quality->value,
            'reference_images' => $this->reference_images ?? [],
            'estimated_cost_usd' => $this->estimated_cost_usd,
            'held_credits_usd' => $this->held_credits_usd,
            'actual_cost_usd' => $this->actual_cost_usd,
            'provider_cost_usd' => $this->provider_cost_usd,
            'image_url' => $this->image_url,
            'image_url_expires_at' => $this->image_url_expires_at?->toIso8601String(),
            'usage' => $this->usage,
            'error' => $this->error,
            'created_at' => $this->created_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class,
            'size' => GenerationSize::class,
            'quality' => GenerationQuality::class,
            'reference_images' => 'array',
            'usage' => 'array',
            'rates' => 'array',
            'error' => 'array',
            'estimated_cost_usd' => 'decimal:9',
            'held_credits_usd' => 'decimal:9',
            'actual_cost_usd' => 'decimal:9',
            'provider_cost_usd' => 'decimal:9',
            'image_url_expires_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }
}
