<?php

namespace App\Support;

use App\Services\Accounting\Money;

/** "Rupees One Lakh Twenty Thousand and Fifty Paisa Only" for vouchers, payslips and cheques. */
final class AmountInWords
{
    private const ONES = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve',
        'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];

    private const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    public static function of(string $amount, string $currency = 'PKR'): string
    {
        [$whole, $part] = explode('.', ltrim(Money::of($amount), '-'));
        $rupees = $currency === 'PKR';
        $words = ($rupees ? 'Rupees ' : $currency.' ').(self::words((int) $whole, $rupees) ?: 'Zero');
        if ((int) $part > 0) {
            $words .= ' and '.self::words((int) $part, $rupees).($rupees ? ' Paisa' : ' Cents');
        }

        return $words.' Only';
    }

    private static function words(int $n, bool $southAsian): string
    {
        $units = $southAsian
            ? [10_000_000 => 'Crore', 100_000 => 'Lakh', 1000 => 'Thousand', 100 => 'Hundred']
            : [1_000_000_000_000 => 'Trillion', 1_000_000_000 => 'Billion', 1_000_000 => 'Million', 1000 => 'Thousand', 100 => 'Hundred'];
        foreach ($units as $size => $name) {
            if ($n >= $size) {
                return trim(self::words(intdiv($n, $size), $southAsian)." {$name} ".self::words($n % $size, $southAsian));
            }
        }

        return $n < 20 ? self::ONES[$n] : trim(self::TENS[intdiv($n, 10)].' '.self::ONES[$n % 10]);
    }
}
