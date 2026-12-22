<?php
declare(strict_types=1);

/**
 * دانلود پشتیبان پایگاه داده در قالب فایل .rahyad (فقط مدیر کل اصلی)
 * الگوی نام‌گذاری: Backup(domain) – date – time – version - PassOff/On.rahyad
 */

use App\Core\Auth;
use App\Core\Security;
use App\Services\BackupService;
use App\Services\SettingsService;

$config = require __DIR__ . '/app/Bootstrap.php';

if (!APP_INSTALLED || !Auth::check() || Auth::role() !== Auth::ROLE_ADMIN) {
    http_response_code(403);
    exit('فقط مدیر کل اصلی مجاز به دریافت فایل پشتیبان است.');
}

try {
    $scopesRaw = trim((string)($_REQUEST['scopes'] ?? ''));
    $selectedScopes = $scopesRaw !== '' ? array_values(array_filter(array_map('trim', explode(',', $scopesRaw)))) : null;
    $backupPassword = (string)($_POST['backup_password'] ?? '');
    $version = (string)($config['app']['version'] ?? BackupService::BACKUP_VERSION);
    $settings = [];
    try {
        $settings = SettingsService::getAll();
    } catch (\Throwable $e) {
    }

    $bin = BackupService::exportDatabaseBackup($selectedScopes, $backupPassword, $version);
    $filename = BackupService::buildBackupFilename($settings, $backupPassword !== '', $version);
    $asciiFallback = preg_replace('/[^\x20-\x7E]/', '-', $filename) ?: ('Backup_' . date('Ymd_His') . '.rahyad');

    Security::auditLog(Auth::id(), 'backup_export', 'system', null, [
        'scopes' => $selectedScopes ?: 'all',
        'encrypted' => $backupPassword !== '',
        'filename' => $filename,
    ]);

    header_remove('Content-Security-Policy');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', $asciiFallback) . "\"; filename*=UTF-8''" . rawurlencode($filename));
    header('Content-Length: ' . strlen($bin));
    header('Cache-Control: private, no-store');
    echo $bin;
} catch (\Throwable $e) {
    http_response_code(500);
    exit('خطا در تولید پشتیبان: ' . $e->getMessage());
}
