<?php

namespace App\Support;

/** Amounts in words using the Indian numbering system (thousand, lakh, crore). */
class AmountInWords
{
    private const ONES = [
        '', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
        'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen',
    ];

    private const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    /** "Indian Rupees One Thousand Two Hundred Fifty and Fifty Paise Only" */
    public static function inr($amount): string
    {
        $amount = round(abs((float) $amount), 2);
        $rupees = (int) floor($amount);
        $paise = (int) round(($amount - $rupees) * 100);
        if ($paise === 100) {
            $rupees++;
            $paise = 0;
        }

        $words = 'Indian Rupees ' . ($rupees === 0 ? 'Zero' : static::number($rupees));
        if ($paise > 0) {
            $words .= ' and ' . static::belowHundred($paise) . ' Paise';
        }

        return $words . ' Only';
    }

    public static function number(int $n): string
    {
        if ($n === 0) {
            return 'Zero';
        }
        $parts = [];
        $crore = intdiv($n, 10000000);
        $n %= 10000000;
        $lakh = intdiv($n, 100000);
        $n %= 100000;
        $thousand = intdiv($n, 1000);
        $n %= 1000;
        $hundred = intdiv($n, 100);
        $rest = $n % 100;

        if ($crore) {
            $parts[] = static::number($crore) . ' Crore';
        }
        if ($lakh) {
            $parts[] = static::belowHundred($lakh) . ' Lakh';
        }
        if ($thousand) {
            $parts[] = static::belowHundred($thousand) . ' Thousand';
        }
        if ($hundred) {
            $parts[] = self::ONES[$hundred] . ' Hundred';
        }
        if ($rest) {
            $parts[] = static::belowHundred($rest);
        }

        return implode(' ', $parts);
    }

    private static function belowHundred(int $n): string
    {
        if ($n < 20) {
            return self::ONES[$n];
        }

        return trim(self::TENS[intdiv($n, 10)] . ' ' . self::ONES[$n % 10]);
    }
}
