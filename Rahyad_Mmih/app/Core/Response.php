<?php
declare(strict_types=1);

namespace App\Core;

/**
 * خروجی استاندارد JSON برای درخواست‌های AJAX
 */
class Response
{
    public static function json(array $payload, int $statusCode = 200): never
    {
        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function success(string $message = 'عملیات با موفقیت انجام شد.', array $data = [], int $statusCode = 200): never
    {
        self::json([
            'ok' => true,
            'message' => $message,
            'data' => $data,
        ], $statusCode);
    }

    public static function error(string $message, int $statusCode = 400, array $errors = []): never
    {
        self::json([
            'ok' => false,
            'message' => $message,
            'errors' => $errors,
        ], $statusCode);
    }
}
