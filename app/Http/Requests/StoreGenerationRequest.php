<?php

namespace App\Http\Requests;

use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGenerationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, list<string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'prompt' => ['required', 'string', 'max:4000'],
            'size' => ['required', 'string', Rule::enum(GenerationSize::class)],
            'quality' => ['required', 'string', Rule::enum(GenerationQuality::class)],
            'reference_images' => ['nullable', 'array', 'max:4'],
            'reference_images.*' => ['required', 'string', 'url', 'max:2048', 'starts_with:http://,https://'],
        ];
    }

    /**
     * @return array{
     *     prompt: string,
     *     size: string,
     *     quality: string,
     *     reference_images: list<string>
     * }
     */
    public function generationData(): array
    {
        /** @var array{prompt: string, size: string, quality: string, reference_images?: list<string>|null} $validated */
        $validated = $this->validated();

        return [
            'prompt' => $validated['prompt'],
            'size' => $validated['size'],
            'quality' => $validated['quality'],
            'reference_images' => array_values($validated['reference_images'] ?? []),
        ];
    }
}
