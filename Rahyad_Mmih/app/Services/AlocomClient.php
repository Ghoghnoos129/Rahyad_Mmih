<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Validator;

/**
 * کلاینت اختصاصی وب‌سرویس الوکام (Alocom Panel API v2)
 * مستندات رسمی: https://panel.alocom.co/api/v2/organizer/docs/
 */
class AlocomClient
{
    private string $baseUrl;
    private string $apiKey;
    private string $accessToken;
    private int $timeout;

    public function __construct(array $config = [])
    {
        $dbBase = SettingsService::get('alocom_base_url');
        $dbKey = SettingsService::get('alocom_api_key');
        $dbToken = SettingsService::get('alocom_access_token');

        $this->baseUrl = rtrim($dbBase ?: ($config['base_url'] ?? 'https://panel.alocom.co/api/v2/'), '/') . '/';
        $this->apiKey = trim((string)($dbKey !== '' && $dbKey !== null ? $dbKey : ($config['api_key'] ?? '')));
        $this->accessToken = trim((string)($dbToken !== '' && $dbToken !== null ? $dbToken : ($config['access_token'] ?? '')));
        $this->timeout = (int)($config['timeout'] ?? 20);
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '' || $this->accessToken !== '';
    }

    /**
     * ارسال درخواست HTTP به API v2 الوکام
     */
    private function request(string $method, string $endpoint, ?array $body = null): array
    {
        if (!$this->isConfigured()) {
            return [
                'ok' => false,
                'status' => 0,
                'message' => 'کلید API یا توکن دسترسی سرویس کلاس آنلاین در تنظیمات سامانه وارد نشده است.',
            ];
        }

        if (!function_exists('curl_init')) {
            return [
                'ok' => false,
                'status' => 0,
                'message' => 'افزونه PHP cURL روی سرور فعال نیست.',
            ];
        }

        $url = $this->baseUrl . ltrim($endpoint, '/');
        $headers = [
            'Accept: application/json',
            'Content-Type: application/json; charset=utf-8',
        ];

        if ($this->apiKey !== '') {
            $headers[] = 'X-API-KEY: ' . $this->apiKey;
        } elseif ($this->accessToken !== '') {
            $headers[] = 'Authorization: Bearer ' . $this->accessToken;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
        }

        $raw = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return [
                'ok' => false,
                'status' => 0,
                'message' => 'خطا در ارتباط با سرور کلاس آنلاین: ' . $curlErr,
            ];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            $decoded = ['raw' => $raw];
        }

        if ($httpCode >= 200 && $httpCode < 300) {
            return [
                'ok' => true,
                'status' => $httpCode,
                'data' => $decoded,
            ];
        }

        $reqId = $decoded['request_id'] ?? null;
        $detail = $decoded['detail'] ?? ($decoded['message'] ?? 'خطای وب‌سرویس کلاس آنلاین');
        if (is_array($detail)) {
            $detail = json_encode($detail, JSON_UNESCAPED_UNICODE);
        }

        return [
            'ok' => false,
            'status' => $httpCode,
            'message' => (string)$detail . ($reqId ? " (کد پیگیری: {$reqId})" : ''),
            'data' => $decoded,
        ];
    }

    /**
     * ایجاد رویداد (کلاس آنلاین) در الوکام
     * POST /api/v2/event/events/
     */
    public function createEvent(string $title, int $durationMinutes = 60, ?string $slug = null, bool $startByAdmin = true): array
    {
        $slug = $slug ?: (Validator::slugify($title) . '-' . substr(bin2hex(random_bytes(3)), 0, 6));
        $payload = [
            'title' => $title,
            'slug' => $slug,
            'status' => 'active',
            'start_by_admin' => $startByAdmin,
            'duration' => max(15, $durationMinutes),
        ];

        return $this->request('POST', 'event/events/', $payload);
    }

    /**
     * بروزرسانی رویداد در الوکام
     * PATCH /api/v2/event/events/{id}/
     */
    public function updateEvent(string $eventUuid, array $fields): array
    {
        return $this->request('PATCH', "event/events/{$eventUuid}/", $fields);
    }

    /**
     * ثبت‌نام یا عضویت مستقیم کاربر در رویداد و دریافت لینک ورود خودکار (Auto-login)
     * POST /api/v2/event/events/{id}/enroll/
     */
    public function enrollUserInEvent(string $eventUuid, array $user, string $role = 'participant'): array
    {
        $fullName = trim((string)($user['full_name'] ?? 'کاربر'));
        $parts = preg_split('/\s+/', $fullName, 2);
        $firstName = $parts[0] ?? $fullName;
        $lastName = $parts[1] ?? 'دانش‌پژوه';

        $payload = [
            'username' => (string)$user['username'],
            'first_name' => $firstName,
            'last_name' => $lastName,
            'role' => $role,
        ];
        if (!empty($user['phone'])) {
            $payload['phone'] = (string)$user['phone'];
        }
        if (!empty($user['email'])) {
            $payload['email'] = (string)$user['email'];
        }

        return $this->request('POST', "event/events/{$eventUuid}/enroll/", $payload);
    }

    /**
     * دریافت لیست نوبت‌های حضور و غیاب یک رویداد
     * GET /api/v2/event/events/{id}/attendance/
     */
    public function getEventAttendanceRounds(string $eventUuid): array
    {
        return $this->request('GET', "event/events/{$eventUuid}/attendance/");
    }

    /**
     * دریافت جزئیات حاضرین و غایبین یک نوبت حضور و غیاب
     * GET /api/v2/event/events/{id}/attendance/{attendance_id}/
     */
    public function getAttendanceDetail(string $eventUuid, string $attendanceId): array
    {
        return $this->request('GET', "event/events/{$eventUuid}/attendance/{$attendanceId}/");
    }

    /**
     * دریافت آمار درصد حضور و تمرکز کاربران رویداد
     * GET /api/v2/event/events/{id}/attendance-stats/
     */
    public function getAttendanceStats(string $eventUuid): array
    {
        return $this->request('GET', "event/events/{$eventUuid}/attendance-stats/");
    }

    /**
     * بررسی اتصال به سرور الوکام
     */
    public function testConnection(): array
    {
        return $this->request('GET', 'event/events/?limit=1');
    }
}
