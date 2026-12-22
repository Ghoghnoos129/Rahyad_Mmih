<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * سرویس بارگذاری امن تصاویر (تامبنیل دوره‌ها، پست‌ها و تصاویر اسلایدر)
 */
class MediaService
{
    public static function uploadImage(array $file, array $uploadConfig, string $prefix = 'img'): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('خطا در دریافت فایل تصویر.');
        }

        $maxBytes = (int)($uploadConfig['max_image_bytes'] ?? 5242880);
        try {
            $customKb = (int)(SettingsService::get('max_file_kb', '0') ?? 0);
            if ($customKb > 0) {
                $maxBytes = $customKb * 1024;
            }
        } catch (\Throwable $e) {
            // پیش از نصب یا بدون جدول تنظیمات از پیش‌فرض استفاده می‌شود
        }
        if ((int)$file['size'] <= 0 || (int)$file['size'] > $maxBytes) {
            $maxMbLabel = round($maxBytes / (1024 * 1024), 1);
            throw new RuntimeException("حجم تصویر مجاز نیست (حداکثر {$maxMbLabel} مگابایت).");
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file($file['tmp_name']);
        $allowed = $uploadConfig['allowed_image_mimes'] ?? [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
        ];

        if (!isset($allowed[$mime])) {
            throw new RuntimeException("فرمت تصویر ({$mime}) مجاز نیست. فرمت‌های مجاز: JPG, PNG, WebP, GIF");
        }

        $ext = $allowed[$mime];
        $imageDir = rtrim((string)($uploadConfig['image_dir'] ?? ''), DIRECTORY_SEPARATOR);
        if ($imageDir === '' || (!is_dir($imageDir) && !mkdir($imageDir, 0755, true) && !is_dir($imageDir))) {
            throw new RuntimeException('امکان ایجاد پوشه تصاویر وجود ندارد.');
        }

        $safePrefix = preg_replace('/[^a-zA-Z0-9_-]/', '', $prefix) ?: 'img';
        $filename = sprintf('%s_%s.%s', $safePrefix, bin2hex(random_bytes(8)), $ext);
        $destPath = $imageDir . DIRECTORY_SEPARATOR . $filename;

        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            throw new RuntimeException('خطا در ذخیره فایل تصویر روی سرور.');
        }

        $urlPrefix = rtrim((string)($uploadConfig['image_url_prefix'] ?? 'uploads/images/'), '/') . '/';
        return $urlPrefix . $filename;
    }

    /**
     * بارگذاری ایمن فایل ضمیمه مطلب (PDF یا سند متنی)
     */
    public static function uploadDocument(array $file, array $uploadConfig, string $prefix = 'doc'): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('خطا در دریافت فایل ضمیمه.');
        }

        $maxBytes = max(10 * 1024 * 1024, (int)($uploadConfig['max_image_bytes'] ?? 5242880) * 3);
        if ((int)$file['size'] <= 0 || (int)$file['size'] > $maxBytes) {
            $maxMbLabel = round($maxBytes / (1024 * 1024), 1);
            throw new RuntimeException("حجم فایل ضمیمه مجاز نیست (حداکثر {$maxMbLabel} مگابایت).");
        }

        $origName = basename((string)($file['name'] ?? 'attachment'));
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowedExts = ['pdf', 'doc', 'docx', 'txt', 'zip'];
        if (!in_array($ext, $allowedExts, true)) {
            throw new RuntimeException('فرمت فایل ضمیمه مجاز نیست. فرمت‌های مجاز: PDF, DOCX, DOC, TXT, ZIP');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file($file['tmp_name']);
        $allowedMimes = [
            'application/pdf', 'application/x-pdf',
            'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'text/plain', 'application/zip', 'application/x-zip-compressed', 'application/octet-stream',
        ];
        if (!in_array($mime, $allowedMimes, true)) {
            throw new RuntimeException("نوع فایل ({$mime}) برای ضمیمه مجاز نیست.");
        }

        $docDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'docs';
        if (!is_dir($docDir) && !mkdir($docDir, 0755, true) && !is_dir($docDir)) {
            throw new RuntimeException('امکان ایجاد پوشه فایل‌های ضمیمه وجود ندارد.');
        }

        $safePrefix = preg_replace('/[^a-zA-Z0-9_-]/', '', $prefix) ?: 'doc';
        $filename = sprintf('%s_%s.%s', $safePrefix, bin2hex(random_bytes(8)), $ext);
        $destPath = $docDir . DIRECTORY_SEPARATOR . $filename;

        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            throw new RuntimeException('خطا در ذخیره فایل ضمیمه روی سرور.');
        }

        return [
            'url' => 'uploads/docs/' . $filename,
            'name' => mb_substr($origName, 0, 180, 'UTF-8'),
        ];
    }
}
