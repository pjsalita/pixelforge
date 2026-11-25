<?php

namespace App\Support;

/**
 * Exact USD decimal arithmetic using BCMath.
 * Amounts are decimal strings with up to 9 fractional digits (matching Pixelforge).
 */
final class Money
{
    public const SCALE = 9;

    public static function of(string|int|float $amount): string
    {
        return self::normalize((string) $amount);
    }

    public static function add(string $left, string $right): string
    {
        return self::normalize(bcadd($left, $right, self::SCALE));
    }

    public static function subtract(string $left, string $right): string
    {
        return self::normalize(bcsub($left, $right, self::SCALE));
    }

    public static function multiply(string $amount, string $factor): string
    {
        return self::normalize(bcmul($amount, $factor, self::SCALE));
    }

    public static function greaterThanOrEqual(string $left, string $right): bool
    {
        return bccomp($left, $right, self::SCALE) >= 0;
    }

    public static function compare(string $left, string $right): int
    {
        return bccomp($left, $right, self::SCALE);
    }

    /**
     * Cost for a token count billed at $rate per 1M tokens.
     */
    public static function costForTokens(int $tokens, string $ratePerMillion): string
    {
        if ($tokens === 0) {
            return self::zero();
        }

        $tokenShare = bcdiv((string) $tokens, '1000000', self::SCALE + 3);

        return self::normalize(bcmul($tokenShare, $ratePerMillion, self::SCALE));
    }

    public static function withMarkup(string $providerCost, string $markupRate): string
    {
        $multiplier = bcadd('1', $markupRate, self::SCALE);

        return self::multiply($providerCost, $multiplier);
    }

    public static function zero(): string
    {
        return '0.000000000';
    }

    public static function format(string $amount, int $decimals = 6): string
    {
        return number_format((float) $amount, $decimals, '.', '');
    }

    public static function normalize(string $amount): string
    {
        if (! is_numeric($amount)) {
            return self::zero();
        }

        return bcadd($amount, '0', self::SCALE);
    }
}
