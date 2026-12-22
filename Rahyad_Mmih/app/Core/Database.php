<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

/**
 * مدیریت اتصال یگانه (Singleton) و امن به MariaDB از طریق PDO
 */
class Database
{
    private static ?PDO $pdo = null;
    private static array $config = [];

    public static function init(array $config): void
    {
        self::$config = $config;
    }

    public static function getConnection(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        if (empty(self::$config)) {
            throw new RuntimeException('تنظیمات پایگاه داده مقداردهی نشده است.');
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            self::$config['host'] ?? '127.0.0.1',
            (int)(self::$config['port'] ?? 3306),
            self::$config['database'] ?? 'virtual_school_db',
            self::$config['charset'] ?? 'utf8mb4'
        );

        try {
            self::$pdo = new PDO(
                $dsn,
                self::$config['username'] ?? 'root',
                self::$config['password'] ?? '',
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_TIMEOUT => 4,
                    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
                ]
            );
        } catch (PDOException $e) {
            throw new RuntimeException('خطا در اتصال به پایگاه داده MariaDB: ' . $e->getMessage());
        }

        return self::$pdo;
    }
}
