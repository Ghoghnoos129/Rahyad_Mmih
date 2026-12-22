<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\JalaliDate;
use App\Core\Validator;
use RuntimeException;

/**
 * سرویس ابزارهای مدیریت پیشرفته (تعطیلات رسمی، درخواست بازیابی رمز، لاگ امنیتی، سهمیه فضا و بازنشانی سامانه)
 * الهام‌گرفته از امکانات نسخه راهنما برای مدیریت کامل سامانه
 */
class SystemToolsService
{
    // ==================== مدیریت تقویم تعطیلات ====================
    public static function listHolidays(): array
    {
        $pdo = Database::getConnection();
        return $pdo->query(
            'SELECT h.*, u.full_name AS creator_name
             FROM holidays h
             LEFT JOIN users u ON u.id = h.created_by
             ORDER BY h.holiday_date DESC, h.id DESC'
        )->fetchAll();
    }

    public static function saveHoliday(array $data, int $actorId): int
    {
        $pdo = Database::getConnection();
        $date = Validator::cleanString($data['holiday_date'] ?? '', 20);
        $title = Validator::cleanString($data['title'] ?? '', 160);
        $cancelSessions = !empty($data['cancel_sessions']) ? 1 : 0;

        if ($title === '' || $date === '') {
            throw new RuntimeException('تاریخ و عنوان تعطیلی الزامی است.');
        }
        $gDate = JalaliDate::toGregorianDateString($date);
        if ($gDate === null) {
            throw new RuntimeException('فرمت تاریخ شمسی معتبر نیست (مثال: 1405/07/15).');
        }

        $stmt = $pdo->prepare(
            'INSERT INTO holidays (holiday_date, title, cancel_sessions, created_by) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$date, $title, $cancelSessions, $actorId]);
        $hid = (int)$pdo->lastInsertId();

        if ($cancelSessions === 1) {
            $sStmt = $pdo->prepare(
                'UPDATE sessions SET is_held = 0, cancelled_by = "holiday", cancel_reason = ?
                 WHERE scheduled_at IS NOT NULL AND DATE(scheduled_at) = ?'
            );
            $sStmt->execute(["تعطیل رسمی: {$title}", $gDate]);
        }

        return $hid;
    }

    public static function deleteHoliday(int $id): void
    {
        $pdo = Database::getConnection();
        $pdo->prepare('DELETE FROM holidays WHERE id = ?')->execute([$id]);
    }

    // ==================== درخواست‌های فراموشی و بازیابی رمز عبور ====================
    public static function submitPasswordResetRequest(string $identifier, ?string $phone = null): int
    {
        $pdo = Database::getConnection();
        $cleanId = Validator::normalizeUsername($identifier);
        $cleanPhone = Validator::cleanString($phone ?? '', 32) ?: null;
        if ($cleanId === '' || Validator::containsNonLatinUsernameChars($identifier)) {
            throw new RuntimeException('لطفاً نام کاربری معتبر (حروف انگلیسی و اعداد) وارد کنید.');
        }

        $uStmt = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
        $uStmt->execute([$cleanId]);
        $userId = $uStmt->fetchColumn() ?: null;

        $stmt = $pdo->prepare(
            'INSERT INTO password_reset_requests (user_id, identifier, phone, status) VALUES (?, ?, ?, "pending")'
        );
        $stmt->execute([$userId ? (int)$userId : null, $cleanId, $cleanPhone]);
        return (int)$pdo->lastInsertId();
    }

    public static function listPasswordResetRequests(): array
    {
        $pdo = Database::getConnection();
        return $pdo->query(
            'SELECT r.*, u.full_name, u.role, u.phone AS user_phone
             FROM password_reset_requests r
             LEFT JOIN users u ON u.id = r.user_id
             ORDER BY CASE WHEN r.status = "pending" THEN 0 ELSE 1 END, r.id DESC
             LIMIT 100'
        )->fetchAll();
    }

    public static function resolvePasswordReset(int $requestId, ?string $newPassword, string $adminNote, int $actorId): void
    {
        $pdo = Database::getConnection();
        $st = $pdo->prepare('SELECT * FROM password_reset_requests WHERE id = ? LIMIT 1');
        $st->execute([$requestId]);
        $req = $st->fetch();
        if (!$req) {
            throw new RuntimeException('درخواست یافت نشد.');
        }

        if ($newPassword !== null && trim($newPassword) !== '') {
            if (mb_strlen($newPassword) < 6) {
                throw new RuntimeException('رمز عبور جدید باید حداقل ۶ کاراکتر باشد.');
            }
            if (!empty($req['user_id'])) {
                $hash = password_hash($newPassword, PASSWORD_BCRYPT);
                $pdo->prepare('UPDATE users SET password_hash = ?, failed_login_attempts = 0, locked_until = NULL WHERE id = ?')
                    ->execute([$hash, (int)$req['user_id']]);
            }
        }

        $pdo->prepare('UPDATE password_reset_requests SET status = "resolved", admin_note = ? WHERE id = ?')
            ->execute([Validator::cleanString($adminNote, 300) ?: "رسیدگی توسط مدیر #{$actorId}", $requestId]);
    }

    // ==================== لاگ امنیتی و سهمیه فضای دیسک ====================
    public static function listAuditLogs(int $limit = 120): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT a.*, u.username, u.full_name, u.role
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.user_id
             ORDER BY a.id DESC
             LIMIT ' . max(10, min(500, $limit))
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function getStorageStats(array $config): array
    {
        $dirs = [
            dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads',
            dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage',
        ];
        $usedBytes = 0;
        $fileCount = 0;
        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($it as $file) {
                if ($file->isFile()) {
                    $usedBytes += $file->getSize();
                    $fileCount++;
                }
            }
        }

        $quotaMb = max(50, (int)(SettingsService::get('quota_mb', '2048') ?? 2048));
        $quotaBytes = $quotaMb * 1024 * 1024;
        $usedMb = round($usedBytes / (1024 * 1024), 2);
        $percent = min(100, round(($usedBytes / max(1, $quotaBytes)) * 100, 1));

        return [
            'used_bytes' => $usedBytes,
            'used_mb' => $usedMb,
            'quota_mb' => $quotaMb,
            'percent' => $percent,
            'file_count' => $fileCount,
            'max_file_kb' => (int)(SettingsService::get('max_file_kb', '5120') ?? 5120),
            'max_audio_mb' => (int)(SettingsService::get('max_audio_mb', '100') ?? 100),
        ];
    }

    // ==================== بازنشانی ایمن سامانه با پشتیبان خودکار ====================
    public static function systemReset(string $adminPassword, string $confirmPhrase, int $actorId): array
    {
        $pdo = Database::getConnection();
        $st = $pdo->prepare('SELECT password_hash, role, is_primary_admin FROM users WHERE id = ? LIMIT 1');
        $st->execute([$actorId]);
        $actor = $st->fetch();
        if (!$actor || $actor['role'] !== 'admin' || !password_verify($adminPassword, (string)$actor['password_hash'])) {
            throw new RuntimeException('رمز عبور مدیر کل اصلی اشتباه است.');
        }

        if (trim($confirmPhrase) !== 'بازنشانی کامل') {
            throw new RuntimeException('عبارت تایید «بازنشانی کامل» به درستی وارد نشده است.');
        }

        // ذخیره نسخه پشتیبان پیش از پاک‌سازی در قالب .rahyad
        $backupDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups';
        if (!is_dir($backupDir)) {
            @mkdir($backupDir, 0755, true);
        }
        $settings = [];
        try {
            $settings = SettingsService::getAll();
        } catch (\Throwable $e) {
        }
        $snapshotName = 'PreReset_' . BackupService::buildBackupFilename($settings, false, BackupService::BACKUP_VERSION);
        $backupBinary = BackupService::exportDatabaseBackup();
        @file_put_contents($backupDir . DIRECTORY_SEPARATOR . $snapshotName, $backupBinary);

        $tablesToClear = [
            'exam_answers', 'exam_attempts', 'exam_questions', 'exams', 'question_bank',
            'attendances', 'session_progress', 'sessions',
            'enrollments', 'classes', 'study_group_students', 'study_groups',
            'course_vice_deans', 'course_tags', 'post_tags', 'post_comments', 'tags',
            'teacher_finances', 'student_payments', 'discount_codes', 'term_fees',
            'issued_certificates', 'certificate_templates',
            'ticket_messages', 'tickets',
            'terms', 'courses', 'posts', 'sliders', 'holidays',
            'notifications', 'survey_responses', 'survey_questions', 'surveys',
            'password_reset_requests',
        ];

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($tablesToClear as $tbl) {
                $pdo->exec("TRUNCATE TABLE `{$tbl}`");
            }
            $pdo->prepare('DELETE FROM users WHERE id != ? AND (role != "admin" OR is_primary_admin = 0)')->execute([$actorId]);
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }

        return ['snapshot_file' => $snapshotName];
    }
}
