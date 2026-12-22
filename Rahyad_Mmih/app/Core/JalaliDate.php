<?php
declare(strict_types=1);

namespace App\Core;

/**
 * تبدیل تاریخ میلادی و شمسی، مقایسه بازه ترم‌ها و تبدیل ارقام فارسی
 */
class JalaliDate
{
    private const PERSIAN_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

    public static function toPersianDigits(string|int|float $input): string
    {
        return str_replace(['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], self::PERSIAN_DIGITS, (string)$input);
    }

    public static function toLatinDigits(string $input): string
    {
        $ar = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $fa = self::PERSIAN_DIGITS;
        $en = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        return str_replace(array_merge($fa, $ar), array_merge($en, $en), $input);
    }

    public static function gregorianToJalali(int $gy, int $gm, int $gd): array
    {
        $g_d_m = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
        $days = 355666 + (365 * $gy) + (int)(($gy2 + 3) / 4) - (int)(($gy2 + 99) / 100) + (int)(($gy2 + 399) / 400) + $gd + $g_d_m[$gm - 1];
        $jy = -1595 + (33 * (int)($days / 12053));
        $days %= 12053;
        $jy += 4 * (int)($days / 1461);
        $days %= 1461;
        if ($days > 365) {
            $jy += (int)(($days - 1) / 365);
            $days = ($days - 1) % 365;
        }
        if ($days < 186) {
            $jm = 1 + (int)($days / 31);
            $jd = 1 + ($days % 31);
        } else {
            $jm = 7 + (int)(($days - 186) / 30);
            $jd = 1 + (($days - 186) % 30);
        }
        return [$jy, $jm, $jd];
    }

    public static function jalaliToGregorian(int $jy, int $jm, int $jd): array
    {
        $jy += 1595;
        $days = -355668 + (365 * $jy) + (((int)($jy / 33)) * 8) + ((int)((($jy % 33) + 3) / 4)) + $jd + (($jm < 7) ? (($jm - 1) * 31) : ((($jm - 7) * 30) + 186));
        $gy = 400 * (int)($days / 146097);
        $days %= 146097;
        if ($days > 36524) {
            $gy += 100 * (int)(--$days / 36524);
            $days %= 36524;
            if ($days >= 365) {
                $days++;
            }
        }
        $gy += 4 * (int)($days / 1461);
        $days %= 1461;
        if ($days > 365) {
            $gy += (int)(($days - 1) / 365);
            $days = ($days - 1) % 365;
        }
        $gd = $days + 1;
        $sal_a = [0, 31, (($gy % 4 === 0 && $gy % 100 !== 0) || ($gy % 400 === 0)) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
        $gm = 0;
        for ($gm = 1; $gm <= 12 && $gd > $sal_a[$gm]; $gm++) {
            $gd -= $sal_a[$gm];
        }
        return [$gy, $gm, $gd];
    }

    /**
     * تبدیل تاریخ شمسی (1405/07/01) یا میلادی (2026-09-23) به تاریخ میلادی Y-m-d
     */
    public static function toGregorianDateString(string $dateStr): ?string
    {
        $clean = trim(self::toLatinDigits($dateStr));
        if (!preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $clean, $m)) {
            return null;
        }
        $y = (int)$m[1];
        $mon = (int)$m[2];
        $d = (int)$m[3];
        if ($mon < 1 || $mon > 12 || $d < 1 || $d > 31) {
            return null;
        }
        // سال‌های شمسی بین ۱۳۰۰ تا ۱۵۵۰
        if ($y >= 1300 && $y <= 1550) {
            [$gy, $gm, $gd] = self::jalaliToGregorian($y, $mon, $d);
            return sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
        }
        return sprintf('%04d-%02d-%02d', $y, $mon, $d);
    }

    public static function currentYearFa(): string
    {
        [$jy] = self::gregorianToJalali((int)date('Y'), (int)date('n'), (int)date('j'));
        return self::toPersianDigits($jy);
    }

    public static function format(?string $datetime, bool $withTime = true): string
    {
        if (empty($datetime)) {
            return '—';
        }
        $ts = strtotime($datetime);
        if ($ts === false) {
            return self::toPersianDigits($datetime);
        }
        [$jy, $jm, $jd] = self::gregorianToJalali((int)date('Y', $ts), (int)date('n', $ts), (int)date('j', $ts));
        $dateStr = sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
        if ($withTime) {
            $dateStr .= ' ساعت ' . date('H:i', $ts);
        }
        return self::toPersianDigits($dateStr);
    }
}
