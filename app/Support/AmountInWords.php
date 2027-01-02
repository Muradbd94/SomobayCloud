<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Writes a paisa amount in words using the South Asian grouping (crore, lakh, thousand, hundred).
 * The Bangla wording should be confirmed by the society before receipts are issued to members.
 */
final class AmountInWords
{
    private const BN = [
        'শূন্য', 'এক', 'দুই', 'তিন', 'চার', 'পাঁচ', 'ছয়', 'সাত', 'আট', 'নয়',
        'দশ', 'এগারো', 'বারো', 'তেরো', 'চৌদ্দ', 'পনেরো', 'ষোলো', 'সতেরো', 'আঠারো', 'উনিশ',
        'বিশ', 'একুশ', 'বাইশ', 'তেইশ', 'চব্বিশ', 'পঁচিশ', 'ছাব্বিশ', 'সাতাশ', 'আটাশ', 'ঊনত্রিশ',
        'ত্রিশ', 'একত্রিশ', 'বত্রিশ', 'তেত্রিশ', 'চৌত্রিশ', 'পঁয়ত্রিশ', 'ছত্রিশ', 'সাঁইত্রিশ', 'আটত্রিশ', 'ঊনচল্লিশ',
        'চল্লিশ', 'একচল্লিশ', 'বিয়াল্লিশ', 'তেতাল্লিশ', 'চুয়াল্লিশ', 'পঁয়তাল্লিশ', 'ছেচল্লিশ', 'সাতচল্লিশ', 'আটচল্লিশ', 'ঊনপঞ্চাশ',
        'পঞ্চাশ', 'একান্ন', 'বায়ান্ন', 'তিপ্পান্ন', 'চুয়ান্ন', 'পঞ্চান্ন', 'ছাপ্পান্ন', 'সাতান্ন', 'আটান্ন', 'ঊনষাট',
        'ষাট', 'একষট্টি', 'বাষট্টি', 'তেষট্টি', 'চৌষট্টি', 'পঁয়ষট্টি', 'ছেষট্টি', 'সাতষট্টি', 'আটষট্টি', 'ঊনসত্তর',
        'সত্তর', 'একাত্তর', 'বাহাত্তর', 'তিয়াত্তর', 'চুয়াত্তর', 'পঁচাত্তর', 'ছিয়াত্তর', 'সাতাত্তর', 'আটাত্তর', 'ঊনআশি',
        'আশি', 'একাশি', 'বিরাশি', 'তিরাশি', 'চুরাশি', 'পঁচাশি', 'ছিয়াশি', 'সাতাশি', 'আটাশি', 'ঊননব্বই',
        'নব্বই', 'একানব্বই', 'বিরানব্বই', 'তিরানব্বই', 'চুরানব্বই', 'পঁচানব্বই', 'ছিয়ানব্বই', 'সাতানব্বই', 'আটানব্বই', 'নিরানব্বই',
    ];

    private const EN_ONES = [
        'Zero', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
        'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen',
    ];

    private const EN_TENS = [2 => 'Twenty', 3 => 'Thirty', 4 => 'Forty', 5 => 'Fifty', 6 => 'Sixty', 7 => 'Seventy', 8 => 'Eighty', 9 => 'Ninety'];

    /** @var array<string, array{crore: string, lakh: string, thousand: string, hundred: string, taka: string, paisa: string, and: string, only: string}> */
    private const UNITS = [
        'bn' => ['crore' => 'কোটি', 'lakh' => 'লাখ', 'thousand' => 'হাজার', 'hundred' => 'শত', 'taka' => 'টাকা', 'paisa' => 'পয়সা', 'and' => '', 'only' => 'মাত্র'],
        'en' => ['crore' => 'Crore', 'lakh' => 'Lakh', 'thousand' => 'Thousand', 'hundred' => 'Hundred', 'taka' => 'Taka', 'paisa' => 'Poisha', 'and' => 'and', 'only' => 'Only'],
    ];

    public static function format(int $paisa, string $locale): string
    {
        if ($paisa < 0) {
            throw new InvalidArgumentException('Amounts in words must be nonnegative.');
        }
        $locale = $locale === 'bn' ? 'bn' : 'en';
        $units = self::UNITS[$locale];
        $taka = intdiv($paisa, 100);
        $fraction = $paisa % 100;

        $words = [];
        if ($locale === 'en') {
            $words[] = $units['taka'];
        }
        $words[] = self::integer($taka, $locale);
        if ($locale === 'bn') {
            $words[] = $units['taka'];
        }
        if ($fraction > 0) {
            if ($units['and'] !== '') {
                $words[] = $units['and'];
            }
            $words[] = self::belowHundred($fraction, $locale);
            $words[] = $units['paisa'];
        }
        $words[] = $units['only'];

        return implode(' ', $words);
    }

    private static function integer(int $value, string $locale): string
    {
        if ($value === 0) {
            return self::belowHundred(0, $locale);
        }
        $units = self::UNITS[$locale];
        $parts = [];
        // Amounts of 100 crore or more repeat the crore grouping, as in "এক শত কোটি".
        $crore = intdiv($value, 10_000_000);
        $value %= 10_000_000;
        if ($crore > 0) {
            $parts[] = self::integer($crore, $locale).' '.$units['crore'];
        }
        foreach ([['lakh', 100_000], ['thousand', 1_000], ['hundred', 100]] as [$name, $size]) {
            $count = intdiv($value, $size);
            $value %= $size;
            if ($count > 0) {
                $parts[] = self::belowHundred($count, $locale).' '.$units[$name];
            }
        }
        if ($value > 0) {
            $parts[] = self::belowHundred($value, $locale);
        }

        return implode(' ', $parts);
    }

    private static function belowHundred(int $value, string $locale): string
    {
        if ($locale === 'bn') {
            return self::BN[$value];
        }
        if ($value < 20) {
            return self::EN_ONES[$value];
        }
        $ones = $value % 10;

        return self::EN_TENS[intdiv($value, 10)].($ones > 0 ? '-'.self::EN_ONES[$ones] : '');
    }
}
