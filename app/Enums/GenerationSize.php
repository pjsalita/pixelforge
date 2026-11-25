<?php

namespace App\Enums;

enum GenerationSize: string
{
    case Square = '1024x1024';
    case Landscape = '1536x1024';
    case Portrait = '1024x1536';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::Square => '1024 × 1024',
            self::Landscape => '1536 × 1024',
            self::Portrait => '1024 × 1536',
        };
    }
}
