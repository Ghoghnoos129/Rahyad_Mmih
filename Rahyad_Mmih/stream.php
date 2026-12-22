<?php
declare(strict_types=1);

/**
 * پخش امن فایل‌های صوتی جلسات آفلاین (با بررسی دسترسی، قفل مرحله‌ای و پشتیبانی از HTTP Range)
 */

use App\Services\SessionService;

$config = require __DIR__ . '/app/Bootstrap.php';

if (!APP_INSTALLED) {
    http_response_code(503);
    exit('سامانه هنوز نصب نشده است.');
}

$sessionId = (int)($_GET['session_id'] ?? 0);
if ($sessionId <= 0) {
    http_response_code(400);
    exit('شناسه جلسه نامعتبر است.');
}

$access = SessionService::canUserAccessSession($sessionId);
if (!$access['allowed']) {
    http_response_code(403);
    exit($access['reason'] ?? 'دسترسی مجاز نیست.');
}

$session = $access['session'];
if (empty($session['audio_file_path'])) {
    http_response_code(404);
    exit('فایل صوتی برای این جلسه بارگذاری نشده است.');
}

$audioDir = rtrim((string)$config['upload']['audio_dir'], DIRECTORY_SEPARATOR);
$filePath = $audioDir . DIRECTORY_SEPARATOR . basename((string)$session['audio_file_path']);

if (!is_file($filePath) || !is_readable($filePath)) {
    http_response_code(404);
    exit('فایل صوتی در سرور یافت نشد.');
}

$fileSize = filesize($filePath);
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mimeType = (string)$finfo->file($filePath);
if (strpos($mimeType, 'audio/') !== 0 && $mimeType !== 'application/ogg') {
    $mimeType = 'audio/mpeg';
}

$start = 0;
$end = $fileSize - 1;
$statusCode = 200;

if (!empty($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/i', $_SERVER['HTTP_RANGE'], $matches)) {
    $rangeStart = $matches[1] !== '' ? (int)$matches[1] : 0;
    $rangeEnd = $matches[2] !== '' ? (int)$matches[2] : ($fileSize - 1);
    if ($rangeStart <= $rangeEnd && $rangeEnd < $fileSize) {
        $start = $rangeStart;
        $end = $rangeEnd;
        $statusCode = 206;
    }
}

$length = ($end - $start) + 1;

http_response_code($statusCode);
header('Content-Type: ' . $mimeType);
header('Accept-Ranges: bytes');
header('Content-Length: ' . $length);
header('Content-Disposition: inline; filename="lesson-' . $sessionId . '.mp3"');
header('Cache-Control: private, no-store');

if ($statusCode === 206) {
    header("Content-Range: bytes {$start}-{$end}/{$fileSize}");
}

$fp = fopen($filePath, 'rb');
if ($fp === false) {
    exit;
}
fseek($fp, $start);
$bytesLeft = $length;
$chunkSize = 8192;
while ($bytesLeft > 0 && !feof($fp)) {
    $readLen = min($chunkSize, $bytesLeft);
    echo fread($fp, $readLen);
    $bytesLeft -= $readLen;
    flush();
}
fclose($fp);
