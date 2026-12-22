<?php
declare(strict_types=1);

namespace App\Core;

/**
 * اعتبارسنجی ورودی‌های کاربر
 */
class Validator
{
    public const USERNAME_REGEX = '/^[a-zA-Z0-9_.-]{4,32}$/';

    public static function required(array $data, array $fields): array
    {
        $missing = [];
        foreach ($fields as $key => $label) {
            $field = is_int($key) ? $label : $key;
            $val = $data[$field] ?? null;
            if ($val === null || (is_string($val) && trim($val) === '')) {
                $missing[$field] = "فیلد «{$label}» الزامی است.";
            }
        }
        return $missing;
    }

    /**
     * تبدیل ارقام فارسی/عربی به انگلیسی در نام کاربری و حذف فاصله‌های ابتدا و انتها
     */
    public static function normalizeUsername(?string $raw): string
    {
        return trim(JalaliDate::toLatinDigits((string)$raw));
    }

    /**
     * بررسی معتبر بودن نام کاربری (فقط حروف انگلیسی و اعداد - به همراه _ . - برای سازگاری)
     */
    public static function isValidUsername(string $username): bool
    {
        return (bool)preg_match(self::USERNAME_REGEX, $username);
    }

    /**
     * بررسی نبود حروف فارسی یا کاراکترهای غیرمجاز در نام کاربری
     */
    public static function containsNonLatinUsernameChars(string $raw): bool
    {
        $converted = trim(JalaliDate::toLatinDigits($raw));
        if ($converted === '') {
            return false;
        }
        return !preg_match('/^[a-zA-Z0-9_.-]+$/', $converted);
    }

    /**
     * نرمال‌سازی شماره تلفن همراه (تبدیل ارقام فارسی/عربی به انگلیسی و حذف فاصله و خط تیره)
     */
    public static function normalizePhone(?string $raw): string
    {
        $latin = JalaliDate::toLatinDigits((string)$raw);
        $clean = preg_replace('/[\s\-().]+/', '', trim($latin)) ?? '';
        if (str_starts_with($clean, '+98')) {
            $clean = '0' . substr($clean, 3);
        } elseif (str_starts_with($clean, '0098')) {
            $clean = '0' . substr($clean, 4);
        } elseif (preg_match('/^9\d{9}$/', $clean)) {
            $clean = '0' . $clean;
        }
        return $clean;
    }

    /**
     * اعتبارسنجی شماره تلفن همراه ایران (۱۱ رقم با پیش‌شماره 09)
     */
    public static function isValidIranMobile(string $phone): bool
    {
        return (bool)preg_match('/^09\d{9}$/', $phone);
    }

    public static function slugify(string $text): string
    {
        $text = trim(mb_strtolower($text, 'UTF-8'));
        $text = preg_replace('/[^\p{L}\p{N}\s-]+/u', '', $text) ?? '';
        $text = preg_replace('/[\s-]+/', '-', $text) ?? '';
        $slug = trim($text, '-');
        return $slug !== '' ? $slug : 'item-' . substr(bin2hex(random_bytes(4)), 0, 8);
    }

    public static function cleanString(?string $value, int $maxLength = 500): string
    {
        $clean = trim((string)$value);
        if (mb_strlen($clean, 'UTF-8') > $maxLength) {
            $clean = mb_substr($clean, 0, $maxLength, 'UTF-8');
        }
        return $clean;
    }

    /**
     * پاک‌سازی ایمن HTML غنی مطالب (حفظ ساختار قالب‌بندی و حذف اسکریپت‌ها و رویدادهای مخرب)
     */
    public static function sanitizeRichHtml(string $html): string
    {
        $allowedTags = '<p><br><h1><h2><h3><h4><h5><h6><strong><b><em><i><u><s><span><div><blockquote><ul><ol><li><a><img><hr><table><thead><tbody><tr><th><td><code><pre>';
        $clean = preg_replace('#<(script|style|iframe|object|embed|svg|form)[^>]*>.*?</\1>#is', '', $html) ?? '';
        $clean = strip_tags($clean, $allowedTags);
        // حذف صفت‌های رویداد on* و لینک‌های javascript:/vbscript:
        $clean = preg_replace('/\son[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/iu', '', $clean) ?? $clean;
        $clean = preg_replace('/\s(href|src)\s*=\s*(["\'])\s*(?:javascript|vbscript|data:(?!image\/(?:png|jpeg|jpg|webp|gif)))[^"\']*\2/iu', '', $clean) ?? $clean;
        return trim($clean);
    }

    /**
     * پاک‌سازی ایمن کد نماد اعتماد الکترونیکی (اینماد / ساماندهی) بدون امکان اجرای اسکریپت
     */
    public static function sanitizeTrustBadgeHtml(string $html): string
    {
        $raw = trim($html);
        if ($raw === '') {
            return '';
        }
        $clean = preg_replace('#<(script|style|iframe|object|embed|svg|form)[^>]*>.*?</\1>#is', '', $raw) ?? '';
        $clean = strip_tags($clean, '<a><img><span><div>');
        $clean = preg_replace('/\son[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/iu', '', $clean) ?? $clean;
        $clean = preg_replace('/\s(href|src)\s*=\s*(["\'])\s*(?:javascript|vbscript|data:(?!image\/(?:png|jpeg|jpg|webp|gif)))[^"\']*\2/iu', '', $clean) ?? $clean;
        // افزودن خودکار rel="noopener noreferrer" به تگ‌های لینک فاقد آن
        $clean = preg_replace_callback('/<a\s+([^>]*)>/iu', function ($m) {
            $attrs = $m[1];
            if (!preg_match('/\brel\s*=/i', $attrs)) {
                $attrs .= ' rel="noopener noreferrer"';
            }
            return '<a ' . $attrs . '>';
        }, $clean) ?? $clean;
        return trim($clean);
    }
}
