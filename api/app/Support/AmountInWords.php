<?php

namespace App\Support;

/** D301: a receipt's total in words (Bangla or English), South Asian grouping (crore / lakh / thousand / hundred); integer paisa only. */
class AmountInWords
{
    private const BN = ['শূন্য', 'এক', 'দুই', 'তিন', 'চার', 'পাঁচ', 'ছয়', 'সাত', 'আট', 'নয়', 'দশ', 'এগারো', 'বারো', 'তেরো', 'চৌদ্দ', 'পনেরো', 'ষোলো', 'সতেরো', 'আঠারো', 'উনিশ',
        'বিশ', 'একুশ', 'বাইশ', 'তেইশ', 'চব্বিশ', 'পঁচিশ', 'ছাব্বিশ', 'সাতাশ', 'আটাশ', 'উনত্রিশ', 'ত্রিশ', 'একত্রিশ', 'বত্রিশ', 'তেত্রিশ', 'চৌত্রিশ', 'পঁয়ত্রিশ', 'ছত্রিশ', 'সাঁইত্রিশ', 'আটত্রিশ', 'উনচল্লিশ',
        'চল্লিশ', 'একচল্লিশ', 'বিয়াল্লিশ', 'তেতাল্লিশ', 'চুয়াল্লিশ', 'পঁয়তাল্লিশ', 'ছেচল্লিশ', 'সাতচল্লিশ', 'আটচল্লিশ', 'উনপঞ্চাশ', 'পঞ্চাশ', 'একান্ন', 'বাহান্ন', 'তিপ্পান্ন', 'চুয়ান্ন', 'পঞ্চান্ন', 'ছাপ্পান্ন', 'সাতান্ন', 'আটান্ন', 'উনষাট',
        'ষাট', 'একষট্টি', 'বাষট্টি', 'তেষট্টি', 'চৌষট্টি', 'পঁয়ষট্টি', 'ছেষট্টি', 'সাতষট্টি', 'আটষট্টি', 'উনসত্তর', 'সত্তর', 'একাত্তর', 'বাহাত্তর', 'তিয়াত্তর', 'চুয়াত্তর', 'পঁচাত্তর', 'ছিয়াত্তর', 'সাতাত্তর', 'আটাত্তর', 'উনআশি',
        'আশি', 'একাশি', 'বিরাশি', 'তিরাশি', 'চুরাশি', 'পঁচাশি', 'ছিয়াশি', 'সাতাশি', 'আটাশি', 'উননব্বই', 'নব্বই', 'একানব্বই', 'বিরানব্বই', 'তিরানব্বই', 'চুরানব্বই', 'পঁচানব্বই', 'ছিয়ানব্বই', 'সাতানব্বই', 'আটানব্বই', 'নিরানব্বই'];

    private const EN = ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
    private const EN_TENS = [2 => 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

    public static function taka(string $amount, string $locale): string
    {
        $paisa = abs(Money::toPaisa($amount));
        $taka = intdiv($paisa, 100);
        $p = $paisa % 100;
        if ($locale === 'bn') {
            $s = self::bn($taka) . ' টাকা' . ($p ? ' ' . self::BN[$p] . ' পয়সা' : '') . ' মাত্র';
        } else {
            $s = self::en($taka) . ' taka' . ($p ? ' and ' . self::en($p) . ' paisa' : '') . ' only';
            $s = ucfirst($s);
        }
        return $s;
    }

    private static function bn(int $n): string
    {
        if ($n < 100) return self::BN[$n];
        $out = [];
        foreach ([[10000000, 'কোটি'], [100000, 'লক্ষ'], [1000, 'হাজার'], [100, 'শত']] as [$unit, $word]) {
            if ($n >= $unit) {
                $q = intdiv($n, $unit);
                $out[] = ($unit === 10000000 ? self::bn($q) : self::BN[$q]) . ($unit === 100 ? $word : ' ' . $word);
                $n %= $unit;
            }
        }
        if ($n) $out[] = self::BN[$n];
        return implode(' ', $out);
    }

    private static function en(int $n): string
    {
        if ($n < 20) return self::EN[$n];
        if ($n < 100) return self::EN_TENS[intdiv($n, 10)] . ($n % 10 ? '-' . self::EN[$n % 10] : '');
        $out = [];
        foreach ([[10000000, 'crore'], [100000, 'lakh'], [1000, 'thousand'], [100, 'hundred']] as [$unit, $word]) {
            if ($n >= $unit) {
                $out[] = self::en(intdiv($n, $unit)) . ' ' . $word;
                $n %= $unit;
            }
        }
        if ($n) $out[] = self::en($n);
        return implode(' ', $out);
    }
}
