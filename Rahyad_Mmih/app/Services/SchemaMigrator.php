<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * همگام‌ساز و ارتقادهنده ایمن ساختار پایگاه داده (برای نصب یا بروزرسانی روی دیتابیس نسخه‌های قبلی)
 */
class SchemaMigrator
{
    public static function migrate(PDO $pdo, ?string $schemaFile = null): void
    {
        if ($schemaFile && is_file($schemaFile)) {
            $sql = file_get_contents($schemaFile);
            $statements = preg_split('/;\s*[\r\n]+/', (string)$sql) ?: [];
            foreach ($statements as $stmtSql) {
                $trimmed = trim($stmtSql);
                $cleanLines = array_filter(explode("\n", $trimmed), fn($line) => !str_starts_with(trim($line), '--'));
                $execSql = trim(implode("\n", $cleanLines));
                if ($execSql !== '') {
                    try {
                        $pdo->exec($execSql);
                    } catch (\Throwable $e) {
                        // ادامه مهاجرت حتی اگر یکی از جداول یا محدودیت‌ها از قبل موجود باشد
                    }
                }
            }
        }

        // ستون‌های اضافه‌شده در نسخه‌های 0.2.0.0 تا 0.5.1.0 برای ارتقای ایمن دیتابیس‌های قبلی
        $columns = [
            ['users', 'avatar_path', 'VARCHAR(255) NULL'],
            ['users', 'color_theme', "VARCHAR(32) NOT NULL DEFAULT 'navy_gold'"],
            ['users', 'ui_mode', "VARCHAR(16) NOT NULL DEFAULT 'simple'"],
            ['users', 'dashboard_prefs', 'TEXT NULL'],
            ['users', 'also_teacher', 'TINYINT(1) NOT NULL DEFAULT 0'],
            ['courses', 'thumbnail_path', 'VARCHAR(255) NULL'],
            ['courses', 'meta_title', 'VARCHAR(200) NULL'],
            ['courses', 'meta_description', 'VARCHAR(320) NULL'],
            ['courses', 'meta_keywords', 'VARCHAR(300) NULL'],
            ['courses', 'total_terms', 'INT UNSIGNED NOT NULL DEFAULT 1'],
            ['courses', 'hours_per_term', 'INT UNSIGNED NOT NULL DEFAULT 6'],
            ['posts', 'attachment_path', 'VARCHAR(255) NULL'],
            ['posts', 'attachment_name', 'VARCHAR(200) NULL'],
            ['posts', 'references_text', 'TEXT NULL'],
            ['posts', 'reading_minutes', 'INT UNSIGNED NOT NULL DEFAULT 5'],
            ['posts', 'view_count', 'INT UNSIGNED NOT NULL DEFAULT 0'],
            ['posts', 'is_featured', 'TINYINT(1) NOT NULL DEFAULT 0'],
            ['posts', 'related_course_id', 'BIGINT UNSIGNED NULL'],
            ['study_groups', 'current_term_number', 'INT UNSIGNED NOT NULL DEFAULT 1'],
            ['study_groups', 'current_term_id', 'BIGINT UNSIGNED NULL'],
            ['classes', 'study_group_id', 'BIGINT UNSIGNED NULL'],
            ['terms', 'status', "ENUM('upcoming', 'active', 'archived') NOT NULL DEFAULT 'active'"],
            ['terms', 'archived_at', 'DATETIME NULL'],
            ['sessions', 'is_held', 'TINYINT(1) NOT NULL DEFAULT 1'],
            ['sessions', 'cancelled_by', 'VARCHAR(32) NULL'],
            ['sessions', 'cancel_reason', 'VARCHAR(400) NULL'],
            ['exams', 'class_score_max', 'DECIMAL(5,2) NOT NULL DEFAULT 0.00'],
            ['exams', 'add_to_bank', 'TINYINT(1) NOT NULL DEFAULT 1'],
            ['exam_questions', 'is_bonus', 'TINYINT(1) NOT NULL DEFAULT 0'],
            ['exam_attempts', 'bonus_score', 'DECIMAL(6,2) NOT NULL DEFAULT 0.00'],
            ['exam_attempts', 'class_score', 'DECIMAL(6,2) NOT NULL DEFAULT 0.00'],
            ['attendances', 'justification_text', 'VARCHAR(500) NULL'],
            ['attendances', 'justification_status', "ENUM('none', 'pending', 'approved', 'rejected') NOT NULL DEFAULT 'none'"],
            ['attendances', 'justification_note', 'VARCHAR(300) NULL'],
            ['users', 'gender', "ENUM('male', 'female') NULL DEFAULT NULL"],
            ['users', 'is_primary_admin', 'TINYINT(1) NOT NULL DEFAULT 0'],
            ['courses', 'min_group_size', 'INT UNSIGNED NOT NULL DEFAULT 5'],
            ['terms', 'rules_text', 'TEXT NULL'],
            ['study_groups', 'gender', "ENUM('male', 'female') NULL DEFAULT NULL"],
            ['study_groups', 'alocom_event_id', 'VARCHAR(64) NULL'],
            ['study_groups', 'alocom_slug', 'VARCHAR(120) NULL'],
            ['study_groups', 'alocom_room_url', 'VARCHAR(500) NULL'],
            ['classes', 'start_date', 'VARCHAR(20) NULL'],
            ['classes', 'end_date', 'VARCHAR(20) NULL'],
            ['classes', 'plan_status', "ENUM('draft', 'published') NOT NULL DEFAULT 'published'"],
            ['classes', 'published_at', 'DATETIME NULL'],
            ['student_payments', 'payment_method', "ENUM('receipt', 'gateway') NOT NULL DEFAULT 'receipt'"],
            ['student_payments', 'gateway_ref', 'VARCHAR(100) NULL'],
        ];

        foreach ($columns as [$table, $col, $def]) {
            try {
                $chk = $pdo->prepare("SHOW COLUMNS FROM `{$table}` LIKE ?");
                $chk->execute([$col]);
                if (!$chk->fetch()) {
                    $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$col}` {$def}");
                }
            } catch (\Throwable $e) {
                // جلوگیری از توقف سامانه در صورت وجود ستون یا تفاوت جزئی جدول
            }
        }

        // بروزرسانی ENUM نقش‌ها برای افزودن مدیر فرعی (۰.۸.۰.۰) و نویسنده (۰.۶.۰.۰)
        try {
            $pdo->exec("ALTER TABLE `users` MODIFY COLUMN `role` ENUM('admin', 'sub_admin', 'vice_dean', 'author', 'instructor', 'student') NOT NULL DEFAULT 'student'");
        } catch (\Throwable $e) {
        }

        // علامت‌گذاری مدیر اصلی فعلی (اولین حساب admin) اگر هنوز هیچ مدیر اصلی تعیین نشده باشد
        try {
            $hasPrimary = (int)$pdo->query("SELECT COUNT(*) FROM `users` WHERE `is_primary_admin` = 1")->fetchColumn();
            if ($hasPrimary === 0) {
                $firstAdminId = (int)$pdo->query("SELECT `id` FROM `users` WHERE `role` = 'admin' ORDER BY `id` ASC LIMIT 1")->fetchColumn();
                if ($firstAdminId > 0) {
                    $pdo->prepare("UPDATE `users` SET `is_primary_admin` = 1 WHERE `id` = ?")->execute([$firstAdminId]);
                }
            }
        } catch (\Throwable $e) {
        }
    }
}
