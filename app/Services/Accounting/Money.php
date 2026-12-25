<?php

namespace App\Services\Accounting;

use App\Exceptions\AccountingException;

/** Decimal-string arithmetic for money (bcmath, 2 decimals, half away from zero). Never PHP floats. */
final class Money
{
    public const SCALE = 2;

    /** Validate and normalise a value to a 2-decimal string. */
    public static function of(string|int|float|null $value): string
    {
        return self::round(self::raw($value));
    }

    /** A plain decimal string for bcmath (rates keep their decimals). */
    public static function raw(string|int|float|null $value): string
    {
        if ($value === null || $value === '') {
            return '0';
        }
        if (is_float($value)) {
            $value = number_format($value, 6, '.', '');
        }
        $value = trim((string) $value);
        if (! preg_match('/^[+-]?(\d+(\.\d*)?|\.\d+)$/', $value)) {
            throw new AccountingException("\"{$value}\" is not a valid amount.");
        }

        return ltrim($value, '+');
    }

    public static function round(string $value, int $scale = self::SCALE): string
    {
        $half = '0.'.str_repeat('0', $scale).'5';
        $rounded = bcadd($value, str_starts_with($value, '-') ? '-'.$half : $half, $scale);
        if (strlen(ltrim(strtok($rounded, '.'), '-')) > 13) {
            throw new AccountingException('An amount is too large. Check the amounts, quantities and exchange rate.');
        }

        return bccomp($rounded, '0', $scale) === 0 ? bcadd('0', '0', $scale) : $rounded;
    }

    public static function add(string|int|null ...$values): string
    {
        return self::round(array_reduce($values, fn ($sum, $v) => bcadd($sum, self::of($v), self::SCALE), '0.00'));
    }

    public static function sub(string|int|null $a, string|int|null ...$b): string
    {
        return bcsub(self::of($a), self::add(...$b), self::SCALE);
    }

    public static function neg(string $a): string
    {
        return self::sub('0', $a);
    }

    /** a × b, rounded once at the end. */
    public static function mul(string|int|null $a, string|int|null $b, int $scale = self::SCALE): string
    {
        return self::round(bcmul(self::raw($a), self::raw($b), 14), $scale);
    }

    /** a ÷ b, rounded once at the end. */
    public static function div(string|int|null $a, string|int|null $b, int $scale = self::SCALE): string
    {
        return self::round(bcdiv(self::raw($a), self::raw($b), 14), $scale);
    }

    /** a × b ÷ c, rounded once at the end. */
    public static function share(string|int|null $a, string|int|null $b, string|int|null $c, int $scale = self::SCALE): string
    {
        return self::round(bcdiv(bcmul(self::raw($a), self::raw($b), 14), self::raw($c), 14), $scale);
    }

    public static function cmp(string|int|null $a, string|int|null $b): int
    {
        return bccomp(self::of($a), self::of($b), self::SCALE);
    }

    public static function isZero(string|int|null $a): bool
    {
        return self::cmp($a, '0') === 0;
    }

    public static function isPositive(string|int|null $a): bool
    {
        return self::cmp($a, '0') > 0;
    }

    public static function isNegative(string|int|null $a): bool
    {
        return self::cmp($a, '0') < 0;
    }

    public static function min(string $a, string $b): string
    {
        return self::cmp($a, $b) <= 0 ? self::of($a) : self::of($b);
    }

    public static function max(string $a, string $b): string
    {
        return self::cmp($a, $b) >= 0 ? self::of($a) : self::of($b);
    }

    public static function sum(iterable $values): string
    {
        $sum = '0.00';
        foreach ($values as $v) {
            $sum = self::add($sum, $v);
        }

        return $sum;
    }

    /** For screens and prints: 1,234.50 (negative in brackets when asked), from a string, never a float. */
    public static function format(string|int|null $value, bool $brackets = false): string
    {
        $value = self::of($value);
        $negative = str_starts_with($value, '-');
        [$int, $dec] = explode('.', ltrim($value, '-'));
        $out = strrev(implode(',', str_split(strrev($int), 3))).'.'.$dec;

        return $negative ? ($brackets ? "({$out})" : "-{$out}") : $out;
    }

    /** A debits-minus-credits balance as an accountant writes it: "1,500.00 Dr", "200.00 Cr", "0.00". */
    public static function drCr(string|int|null $balance): string
    {
        return self::isZero($balance) ? '0.00' : self::format(ltrim(self::of($balance), '-')).(self::isNegative($balance) ? ' Cr' : ' Dr');
    }
}
