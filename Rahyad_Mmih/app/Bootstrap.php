<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;
use App\Core\Security;
use App\Services\SchemaMigrator;

$rootDir = dirname(__DIR__);
$configFile = $rootDir . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.php';
$lockFile = $rootDir . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'installed.lock';
$schemaLock = $rootDir . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'schema_0800.lock';

define('APP_ROOT', $rootDir);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'Autoloader.php';

// بارگذاری متغیرهای محیطی (.env و سرور) پیش از خواندن پیکربندی
Env::load($rootDir);

$config = require $configFile;

date_default_timezone_set($config['app']['timezone'] ?? 'Asia/Tehran');

if (!empty($config['app']['debug'])) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
    ini_set('display_errors', '0');
}

Database::init($config['db']);
Security::init($config['security']);

// بررسی نصب بودن از طریق قفل محلی OR متغیرهای محیطی (برای جلوگیری از نصب مجدد پس از دیپلوی GitHub)
$isInstalled = false;
$shouldProbeDb = is_file($lockFile) || Env::getBool('APP_INSTALLED', false) || Env::hasEnvConfiguredDb();

if ($shouldProbeDb) {
    try {
        $pdo = Database::getConnection();
        $hasUsers = (bool)$pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();
        $hasSettings = (bool)$pdo->query("SHOW TABLES LIKE 'settings'")->fetchColumn();
        $hasAdminOrUsers = $hasUsers ? ((int)$pdo->query('SELECT COUNT(*) FROM `users`')->fetchColumn() > 0) : false;

        if ($hasUsers && $hasSettings && $hasAdminOrUsers) {
            $isInstalled = true;
            // اگر پس از دیپلوی گیتهاب قفل محلی نبود اما دیتابیس از env موجود بود، بازآفرینی خودکار قفل
            if (!is_file($lockFile) && is_writable(dirname($lockFile))) {
                @file_put_contents($lockFile, 'auto_detected_via_env_at=' . date('c') . "\n", LOCK_EX);
            }
        } elseif (is_file($lockFile)) {
            @unlink($lockFile);
            @unlink($schemaLock);
        }
    } catch (\Throwable $e) {
        $msg = $e->getMessage();
        if (
            is_file($lockFile)
            && (
                str_contains($msg, '1049')
                || stripos($msg, 'Unknown database') !== false
                || str_contains($msg, '42S02')
                || str_contains($msg, '1045')
            )
        ) {
            @unlink($lockFile);
            @unlink($schemaLock);
        }
        $isInstalled = false;
    }
}

define('APP_INSTALLED', $isInstalled);

// ارتقای خودکار ساختار جداول در اولین اجرا روی دیتابیس نسخه‌های قبلی
if (APP_INSTALLED && !is_file($schemaLock)) {
    try {
        SchemaMigrator::migrate(
            Database::getConnection(),
            $rootDir . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema.sql'
        );
        @file_put_contents($schemaLock, date('c'));
    } catch (\Throwable $e) {
        // جلوگیری از توقف سامانه در صورت خطای جزئی مهاجرت
    }
}

return $config;
