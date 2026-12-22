<?php
declare(strict_types=1);

namespace App\Core;

/**
 * بارگذاری و مدیریت متغیرهای محیطی (.env و متغیرهای سرور)
 * جهت حفظ تنظیمات اتصال پایگاه داده و وضعیت نصب هنگام دیپلوی از طریق GitHub
 */
class Env
{
    private static bool $loaded = false;
    private static ?string $loadedPath = null;

    public static function resolveEnvPath(string $rootDir): string
    {
        $custom = getenv('RAHYAD_ENV_FILE');
        if (is_string($custom) && trim($custom) !== '') {
            return trim($custom);
        }
        $local = rtrim($rootDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '.env';
        if (is_file($local)) {
            return $local;
        }
        $parent = dirname(rtrim($rootDir, DIRECTORY_SEPARATOR)) . DIRECTORY_SEPARATOR . '.env';
        if (is_file($parent)) {
            return $parent;
        }
        return $local;
    }

    public static function load(string $rootDir, bool $force = false): void
    {
        if (self::$loaded && !$force) {
            return;
        }
        self::$loaded = true;

        $path = self::resolveEnvPath($rootDir);
        self::$loadedPath = $path;

        if (!is_file($path) || !is_readable($path)) {
            return;
        }

        $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            if (str_starts_with($trimmed, 'export ')) {
                $trimmed = trim(substr($trimmed, 7));
            }
            $eqPos = strpos($trimmed, '=');
            if ($eqPos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $eqPos));
            if ($key === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
                continue;
            }
            $rawVal = trim(substr($trimmed, $eqPos + 1));
            $val = self::parseValue($rawVal);

            // متغیرهای محیطی سیستم/هاست اولویت بالاتری از فایل .env دارند
            if (getenv($key) !== false || array_key_exists($key, $_ENV)) {
                continue;
            }
            $_ENV[$key] = $val;
            $_SERVER[$key] = $val;
            @putenv("{$key}={$val}");
        }
    }

    private static function parseValue(string $raw): string
    {
        $len = strlen($raw);
        if ($len >= 2 && (($raw[0] === '"' && $raw[$len - 1] === '"') || ($raw[0] === "'" && $raw[$len - 1] === "'"))) {
            $quote = $raw[0];
            $inner = substr($raw, 1, -1);
            if ($quote === '"') {
                return str_replace(['\\n', '\\r', '\\"', '\\\\'], ["\n", "\r", '"', '\\'], $inner);
            }
            return $inner;
        }
        // حذف کامنت انتهای خط فقط اگر با فاصله قبل از # باشد
        $commentPos = strpos($raw, ' #');
        if ($commentPos !== false) {
            $raw = trim(substr($raw, 0, $commentPos));
        }
        return $raw;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $_ENV)) {
            return $_ENV[$key];
        }
        if (array_key_exists($key, $_SERVER)) {
            return $_SERVER[$key];
        }
        $val = getenv($key);
        return $val !== false ? $val : $default;
    }

    public static function getString(string $key, string $default = ''): string
    {
        $val = self::get($key, null);
        return $val === null ? $default : (string)$val;
    }

    public static function getInt(string $key, int $default = 0): int
    {
        $val = self::get($key, null);
        if ($val === null || $val === '') {
            return $default;
        }
        return (int)$val;
    }

    public static function getBool(string $key, bool $default = false): bool
    {
        $val = self::get($key, null);
        if ($val === null || $val === '') {
            return $default;
        }
        $lower = strtolower(trim((string)$val));
        return match ($lower) {
            '1', 'true', 'yes', 'on' => true,
            '0', 'false', 'no', 'off' => false,
            default => $default,
        };
    }

    public static function hasEnvConfiguredDb(): bool
    {
        $host = trim(self::getString('DB_HOST', ''));
        $db = trim(self::getString('DB_DATABASE', ''));
        $user = trim(self::getString('DB_USERNAME', ''));
        return $host !== '' && $db !== '' && $user !== '';
    }

    public static function loadedPath(): ?string
    {
        return self::$loadedPath;
    }

    /**
     * ذخیره یا به‌روزرسانی مقادیر در فایل .env بدون حذف سایر متغیرهای موجود
     */
    public static function writeEnvFile(string $rootDir, array $pairs): bool
    {
        $target = self::resolveEnvPath($rootDir);
        $existing = [];
        $order = [];

        if (is_file($target) && is_readable($target)) {
            $lines = @file($target, FILE_IGNORE_NEW_LINES);
            if (is_array($lines)) {
                foreach ($lines as $line) {
                    $trimmed = trim($line);
                    if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
                        $order[] = ['raw' => $line];
                        continue;
                    }
                    [$k, $v] = explode('=', $trimmed, 2);
                    $k = trim($k);
                    $existing[$k] = $v;
                    $order[] = ['key' => $k];
                }
            }
        }

        foreach ($pairs as $k => $v) {
            $key = (string)$k;
            $strVal = (string)$v;
            $escaped = self::formatEnvValue($strVal);
            if (!array_key_exists($key, $existing)) {
                $order[] = ['key' => $key];
            }
            $existing[$key] = $escaped;
            $_ENV[$key] = $strVal;
            $_SERVER[$key] = $strVal;
            @putenv("{$key}={$strVal}");
        }

        $outLines = [];
        if (empty($order)) {
            $outLines[] = '# پیکربندی محیطی سامانه (در Git ذخیره نشود)';
        }
        foreach ($order as $entry) {
            if (isset($entry['raw'])) {
                $outLines[] = $entry['raw'];
            } else {
                $k = $entry['key'];
                $outLines[] = $k . '=' . ($existing[$k] ?? '');
            }
        }

        $content = implode("\n", $outLines) . "\n";
        $dir = dirname($target);
        if (!is_dir($dir) || !is_writable($dir)) {
            if (!is_file($target) || !is_writable($target)) {
                return false;
            }
        }
        $ok = @file_put_contents($target, $content, LOCK_EX) !== false;
        if ($ok) {
            @chmod($target, 0600);
        }
        return $ok;
    }

    private static function formatEnvValue(string $value): string
    {
        if ($value === '') {
            return '';
        }
        if (preg_match('/[\s#"\'\\\\]/', $value)) {
            $escaped = str_replace(['\\', '"', "\n", "\r"], ['\\\\', '\\"', '\\n', '\\r'], $value);
            return '"' . $escaped . '"';
        }
        return $value;
    }
}
