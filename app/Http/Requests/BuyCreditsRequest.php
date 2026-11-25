<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BuyCreditsRequest extends FormRequest
{
    /**
     * @var list<int>
     */
    public const PACKAGES = [5, 10, 25, 50, 100];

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
            'amount' => ['required', 'numeric', Rule::in(self::PACKAGES)],
        ];
    }

    public function amount(): string
    {
        return (string) $this->validated('amount');
    }
}
