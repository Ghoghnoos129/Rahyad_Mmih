<?php
declare(strict_types=1);

namespace App\Core;

/**
 * مدیریت نشانی‌های نسبی/محلی و دامنه ثبت‌شده برای سئو، نقشه سایت و نام‌گذاری پشتیبان
 */
class Url
{
    /**
     * استخراج دامنه تمیز (بدون پروتکل و مسیر) برای ذخیره یا استفاده در نام فایل پشتیبان
     */
    public static function normalizeDomain(string $raw): string
    {
        $val = trim(JalaliDate::toLatinDigits($raw));
        if ($val === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $val)) {
            $parsed = parse_url($val);
            $host = (string)($parsed['host'] ?? '');
            $port = isset($parsed['port']) ? (':' . $parsed['port']) : '';
            $val = $host . $port;
        } else {
            $val = preg_split('~[/?#]~', $val)[0] ?? $val;
        }
        $val = strtolower(trim($val));
        $val = preg_replace('/[^a-z0-9._:-]/', '', $val) ?? '';
        return trim($val, '.-');
    }

    /**
     * استخراج دامنه امن برای استفاده در نام فایل پشتیبان (.rahyad)
     */
    public static function domainForFilename(?array $settings = null): string
    {
        $raw = trim((string)($settings['site_domain'] ?? ''));
        if ($raw === '') {
            $raw = Env::getString('APP_DOMAIN', '');
        }
        if ($raw === '') {
            $raw = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
        }
        $domain = self::normalizeDomain($raw);
        if ($domain === '') {
            $domain = 'localhost';
        }
        // جایگزینی دونقطه پورت (مثلاً localhost:8080) برای سازگاری با نام فایل در همه سیستم‌عامل‌ها
        return str_replace(':', '_', $domain);
    }

    /**
     * نشانی پایه مطلق فقط برای متاتگ‌های Canonical/OpenGraph/Sitemap
     * لینک‌های داخلی سامانه همواره به صورت نسبی (لوکال) تولید می‌شوند.
     */
    public static function canonicalBase(?array $settings = null): string
    {
        $configuredDomain = trim((string)($settings['site_domain'] ?? ''));
        if ($configuredDomain === '') {
            $configuredDomain = Env::getString('APP_DOMAIN', Env::getString('APP_URL', ''));
        }

        $scriptDir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? ''))), '/');
        if ($scriptDir === '.') {
            $scriptDir = '';
        }

        if ($configuredDomain !== '') {
            if (preg_match('#^https?://#i', $configuredDomain)) {
                return rtrim($configuredDomain, '/');
            }
            $cleanHost = self::normalizeDomain($configuredDomain);
            if ($cleanHost !== '') {
                $isLocal = str_starts_with($cleanHost, 'localhost') || str_starts_with($cleanHost, '127.0.0.1');
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : ($isLocal ? 'http' : 'https');
                return $scheme . '://' . $cleanHost . $scriptDir;
            }
        }

        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
        return $scheme . '://' . $host . $scriptDir;
    }

    /**
     * پاک‌سازی آدرس لینک فوتر/اسلایدر: پشتیبانی از مسیرهای نسبی محلی و نشانی‌های امن http/https
     */
    public static function sanitizeHref(?string $raw, bool $allowHash = true): string
    {
        $href = trim((string)$raw);
        if ($href === '') {
            return '';
        }
        if (preg_match('/^\s*(?:javascript|vbscript|data):/i', $href)) {
            return '';
        }
        if ($allowHash && str_starts_with($href, '#')) {
            return $href;
        }
        if (preg_match('#^https?://#i', $href)) {
            return $href;
        }
        // مسیر نسبی محلی (مانند posts.php، index.php#courses-section، course.php?slug=...)
        if (str_starts_with($href, '/') || preg_match('/^[a-zA-Z0-9._\-\/#?=&%+]+$/', $href)) {
            return $href;
        }
        return '';
    }
}
