<?php
declare(strict_types=1);

use App\Core\Env;

/**
 * پیکربندی اصلی سامانه (کاملاً مبتنی بر متغیرهای محیطی برای پایداری در دیپلوی GitHub)
 * نسخه: 0.8.0.0
 */

$rootDir = dirname(__DIR__);
$customUploadDir = rtrim(Env::getString('UPLOAD_DIR', ''), DIRECTORY_SEPARATOR);
$customStorageDir = rtrim(Env::getString('STORAGE_DIR', ''), DIRECTORY_SEPARATOR);
$uploadBase = $customUploadDir !== '' ? $customUploadDir : ($rootDir . DIRECTORY_SEPARATOR . 'uploads');
$storageBase = $customStorageDir !== '' ? $customStorageDir : ($rootDir . DIRECTORY_SEPARATOR . 'storage');

return [
    'app' => [
        'name' => Env::getString('APP_SITE_NAME', 'سامانه آموزشی'),
        'system_name' => 'رهیاد',
        'version' => '0.8.0.0',
        'version_fa' => '۰.۸.۰.۰',
        'env' => Env::getString('APP_ENV', 'production'),
        'domain' => Env::getString('APP_DOMAIN', ''),
        'timezone' => Env::getString('APP_TIMEZONE', 'Asia/Tehran'),
        'debug' => Env::getBool('APP_DEBUG', false),
        'base_url' => Env::getString('APP_URL', ''),
    ],
    'limits' => [
        'site_title_max' => 45,
        'site_subtitle_max' => 70,
        'site_description_max' => 160,
    ],
    'db' => [
        'host' => Env::getString('DB_HOST', '127.0.0.1'),
        'port' => Env::getInt('DB_PORT', 3306),
        'database' => Env::getString('DB_DATABASE', 'virtual_school_db'),
        'username' => Env::getString('DB_USERNAME', 'root'),
        'password' => Env::getString('DB_PASSWORD', ''),
        'charset' => Env::getString('DB_CHARSET', 'utf8mb4'),
        'collation' => Env::getString('DB_COLLATION', 'utf8mb4_unicode_ci'),
    ],
    'security' => [
        'session_name' => Env::getString('SESSION_NAME', 'GHOGHNOOS_LMS_SESS'),
        'session_lifetime' => Env::getInt('SESSION_LIFETIME', 7200),
        'csrf_token_name' => '_csrf_token',
        'max_login_attempts' => Env::getInt('MAX_LOGIN_ATTEMPTS', 5),
        'lockout_minutes' => Env::getInt('LOCKOUT_MINUTES', 15),
        'cookie_secure' => Env::getBool('COOKIE_SECURE', false),
    ],
    'upload' => [
        'audio_dir' => $storageBase . DIRECTORY_SEPARATOR . 'audio',
        'backup_dir' => $storageBase . DIRECTORY_SEPARATOR . 'backups',
        'max_audio_bytes' => 104857600,
        'allowed_audio_mimes' => [
            'audio/mpeg' => 'mp3',
            'audio/mp3' => 'mp3',
            'audio/ogg' => 'ogg',
            'audio/wav' => 'wav',
            'audio/x-wav' => 'wav',
            'audio/mp4' => 'm4a',
            'audio/x-m4a' => 'm4a',
            'audio/aac' => 'aac',
            'audio/webm' => 'webm',
        ],
        'image_dir' => $uploadBase . DIRECTORY_SEPARATOR . 'images',
        'docs_dir' => $uploadBase . DIRECTORY_SEPARATOR . 'docs',
        'image_url_prefix' => 'uploads/images/',
        'max_image_bytes' => 5242880,
        'allowed_image_mimes' => [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
        ],
    ],
    'alocom' => [
        'base_url' => Env::getString('ALOCOM_BASE_URL', 'https://panel.alocom.co/api/v2/'),
        'api_key' => Env::getString('ALOCOM_API_KEY', ''),
        'access_token' => Env::getString('ALOCOM_ACCESS_TOKEN', ''),
        'timeout' => Env::getInt('ALOCOM_TIMEOUT', 20),
    ],
];
