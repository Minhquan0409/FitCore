<?php

namespace App\Support;

/** Đọc số tiền VND thành chữ: "1050000.00" → "Một triệu không trăm năm mươi nghìn đồng". */
class VietnameseMoney
{
    private const DIGITS = ['không', 'một', 'hai', 'ba', 'bốn', 'năm', 'sáu', 'bảy', 'tám', 'chín'];

    /** $amount là số không âm có tối đa hai chữ số thập phân, đúng như cột DECIMAL(12,2). */
    public static function inWords(string $amount): string
    {
        [$whole, $fraction] = array_pad(explode('.', $amount), 2, '');
        $words = (int) $whole === 0 ? self::DIGITS[0] : self::read((int) $whole);
        $fraction = rtrim($fraction, '0');

        if ($fraction !== '') {
            $leading = str_starts_with($fraction, '0') ? self::DIGITS[0].' ' : '';
            $words .= ' phẩy '.$leading.self::read((int) $fraction);
        }

        return mb_strtoupper(mb_substr($words, 0, 1)).mb_substr($words, 1).' đồng';
    }

    /** $padded: phía trước đã có hàng lớn hơn nên phải đọc đủ "không trăm", "linh". */
    private static function read(int $number, bool $padded = false): string
    {
        if ($number >= 1_000_000_000) {
            $words = self::read(intdiv($number, 1_000_000_000), $padded).' tỷ';
            $rest = $number % 1_000_000_000;

            return $rest ? $words.' '.self::read($rest, true) : $words;
        }

        $words = [];

        foreach ([1_000_000 => ' triệu', 1_000 => ' nghìn', 1 => ''] as $unit => $name) {
            $group = intdiv($number, $unit) % 1000;

            if ($group) {
                $words[] = self::group($group, $padded || $words !== []).$name;
            }
        }

        return implode(' ', $words);
    }

    /** Một nhóm ba chữ số (1–999). */
    private static function group(int $group, bool $padded): string
    {
        [$hundreds, $tens, $units] = [intdiv($group, 100), intdiv($group, 10) % 10, $group % 10];
        $words = $padded || $hundreds ? [self::DIGITS[$hundreds].' trăm'] : [];

        if ($tens > 1) {
            $words[] = self::DIGITS[$tens].' mươi';
        } elseif ($tens === 1) {
            $words[] = 'mười';
        } elseif ($units && $words) {
            $words[] = 'linh';
        }

        if ($units) {
            $words[] = match (true) {
                $units === 1 && $tens > 1 => 'mốt',
                $units === 5 && $tens > 0 => 'lăm',
                default => self::DIGITS[$units],
            };
        }

        return implode(' ', $words);
    }
}
