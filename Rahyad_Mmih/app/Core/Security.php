<?php
declare(strict_types=1);

namespace App\Core;

/**
 * کلاس امنیت: هدرهای امنیتی، CSRF، پاک‌سازی XSS، مدیریت نشست و ثبت لاگ امنیتی
 */
class Security
{
    private static array $config = [];

    public static function init(array $securityConfig): void
    {
        self::$config = $securityConfig;
        self::sendSecurityHeaders();
        self::startSession();
    }

    public static function sendSecurityHeaders(): void
    {
        if (headers_sent()) {
            return;
        }
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('X-XSS-Protection: 1; mode=block');
        header("Content-Security-Policy: default-src 'self' https://cdn.jsdelivr.net https://fonts.googleapis.com https://fonts.gstatic.com; script-src 'self' 'unsafe-inline' https://code.jquery.com https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://fonts.googleapis.com; font-src 'self' https://cdn.jsdelivr.net https://fonts.gstatic.com data:; img-src 'self' data: https:; media-src 'self' blob:; connect-src 'self';");
    }

    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $lifetime = (int)(self::$config['session_lifetime'] ?? 7200);
        $isSecure = (bool)(self::$config['cookie_secure'] ?? false);
        if (!$isSecure && !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            $isSecure = true;
        }

        session_name(self::$config['session_name'] ?? 'GHOGHNOOS_LMS_SESS');
        session_set_cookie_params([
            'lifetime' => $lifetime,
            'path' => '/',
            'domain' => '',
            'secure' => $isSecure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        $savePath = session_save_path();
        if ($savePath === '' || !is_writable($savePath)) {
            session_save_path(sys_get_temp_dir());
        }
        @session_start();

        if (!isset($_SESSION['_created_at'])) {
            $_SESSION['_created_at'] = time();
        } elseif (time() - (int)$_SESSION['_created_at'] > 1800) {
            session_regenerate_id(true);
            $_SESSION['_created_at'] = time();
        }
    }

    public static function getCsrfToken(): string
    {
        if (empty($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf_token'];
    }

    public static function verifyCsrf(?string $token = null): bool
    {
        $sessionToken = $_SESSION['_csrf_token'] ?? '';
        if ($sessionToken === '') {
            return false;
        }

        if ($token === null) {
            $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf_token'] ?? '');
        }

        return is_string($token) && hash_equals($sessionToken, $token);
    }

    public static function e(?string $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function clientIp(): string
    {
        return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
    }

    public static function auditLog(?int $userId, string $action, ?string $entityType = null, ?int $entityId = null, array $details = []): void
    {
        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare(
                'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details_json, ip_address) VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $userId,
                $action,
                $entityType,
                $entityId,
                !empty($details) ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
                self::clientIp(),
            ]);
        } catch (\Throwable $e) {
            // خطای لاگ نباید اجرای عملیات اصلی را متوقف کند
        }
    }
}
