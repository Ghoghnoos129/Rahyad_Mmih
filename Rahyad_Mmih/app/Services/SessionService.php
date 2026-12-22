<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Validator;
use RuntimeException;

/**
 * سرویس مدیریت جلسات آفلاین (صوتی) و آنلاین (الوکام) با قفل‌گذاری مرحله‌ای
 */
class SessionService
{
    public static function getById(int $sessionId): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT s.*, cl.course_id, cl.term_id, cl.study_group_id, cl.instructor_id, cl.title AS class_title, c.title AS course_title,
                    sg.title AS group_title, sg.alocom_event_id AS group_alocom_event_id,
                    sg.alocom_slug AS group_alocom_slug, sg.alocom_room_url AS group_alocom_room_url
             FROM sessions s
             INNER JOIN classes cl ON cl.id = s.class_id
             INNER JOIN courses c ON c.id = cl.course_id
             LEFT JOIN study_groups sg ON sg.id = cl.study_group_id
             WHERE s.id = ? LIMIT 1'
        );
        $stmt->execute([$sessionId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * لیست جلسات یک کلاس برای دانش‌پژوه به همراه وضعیت قفل، امتحان و پیشرفت
     */
    public static function getClassSessionsForStudent(int $classId, int $studentId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT s.*,
                    ex.id AS exam_id, ex.title AS exam_title, ex.pass_score, ex.time_limit_minutes, ex.max_attempts, ex.is_active AS exam_active,
                    sp.audio_listened_percent, sp.is_completed,
                    (SELECT MAX(ea.passed) FROM exam_attempts ea WHERE ea.exam_id = ex.id AND ea.student_id = ?) AS exam_passed,
                    (SELECT MAX(ea.percentage) FROM exam_attempts ea WHERE ea.exam_id = ex.id AND ea.student_id = ?) AS best_score,
                    (SELECT COUNT(*) FROM exam_attempts ea WHERE ea.exam_id = ex.id AND ea.student_id = ? AND ea.status = "pending_review") AS pending_review_count,
                    att.status AS attendance_status
             FROM sessions s
             LEFT JOIN exams ex ON ex.session_id = s.id AND ex.is_active = 1
             LEFT JOIN session_progress sp ON sp.session_id = s.id AND sp.student_id = ?
             LEFT JOIN attendances att ON att.session_id = s.id AND att.student_id = ?
             WHERE s.class_id = ? AND s.is_published = 1
             ORDER BY s.sort_order ASC, s.id ASC'
        );
        $stmt->execute([$studentId, $studentId, $studentId, $studentId, $studentId, $classId]);
        $sessions = $stmt->fetchAll();

        $previousChainPassed = true;
        $lockReason = null;

        foreach ($sessions as &$s) {
            $s['is_unlocked'] = $previousChainPassed;
            $s['lock_reason'] = $previousChainPassed ? null : $lockReason;
            $s['has_audio'] = !empty($s['audio_file_path']);
            $s['exam_passed'] = (int)($s['exam_passed'] ?? 0) === 1;
            $s['is_completed'] = (int)($s['is_completed'] ?? 0) === 1;

            // بررسی شرط قفل برای جلسات بعدی:
            // جلسه آفلاین دارای الزام قبولی امتحان تا زمان قبولی امتحان، جلسات بعدی را قفل نگه می‌دارد
            if ($s['session_type'] === 'offline_audio' && (int)$s['require_exam_pass'] === 1) {
                if (!empty($s['exam_id']) && !$s['exam_passed']) {
                    $previousChainPassed = false;
                    $lockReason = "ابتدا باید امتحان ارزیابی «{$s['title']}» را با موفقیت بگذرانید.";
                } elseif (empty($s['exam_id']) && !$s['is_completed']) {
                    // اگر هنوز امتحانی تعریف نشده، با شنیدن کامل/تکمیل جلسه باز می‌شود
                    $previousChainPassed = false;
                    $lockReason = "ابتدا باید «{$s['title']}» را تکمیل نمایید.";
                }
            }
        }

        return $sessions;
    }

    /**
     * لیست جلسات برای مدیر، معاون و استاد
     */
    public static function getClassSessionsForStaff(int $classId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT s.*,
                    ex.id AS exam_id, ex.title AS exam_title, ex.pass_score,
                    (SELECT COUNT(*) FROM exam_questions eq WHERE eq.exam_id = ex.id) AS questions_count,
                    (SELECT COUNT(*) FROM attendances att WHERE att.session_id = s.id AND att.status = "present") AS present_count
             FROM sessions s
             LEFT JOIN exams ex ON ex.session_id = s.id
             WHERE s.class_id = ?
             ORDER BY s.sort_order ASC, s.id ASC'
        );
        $stmt->execute([$classId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['has_audio'] = !empty($r['audio_file_path']);
        }
        return $rows;
    }

    /**
     * کنترل دسترسی قطعی سمت سرور برای مشاهده/پخش/آزمون یک جلسه
     */
    public static function canUserAccessSession(int $sessionId): array
    {
        $user = Auth::user();
        if (!$user) {
            return ['allowed' => false, 'reason' => 'لطفاً ابتدا وارد شوید.'];
        }

        $session = self::getById($sessionId);
        if (!$session) {
            return ['allowed' => false, 'reason' => 'جلسه مورد نظر یافت نشد.'];
        }

        $role = $user['role'];
        $uid = (int)$user['id'];

        if (Auth::isAdmin($role)) {
            return ['allowed' => true, 'session' => $session];
        }
        if ($role === Auth::ROLE_VICE_DEAN) {
            if (Auth::viceDeanManagesCourse($uid, (int)$session['course_id'])) {
                return ['allowed' => true, 'session' => $session];
            }
            return ['allowed' => false, 'reason' => 'شما به این دوره دسترسی ندارید.'];
        }
        if ($role === Auth::ROLE_INSTRUCTOR) {
            if ((int)$session['instructor_id'] === $uid) {
                return ['allowed' => true, 'session' => $session];
            }
            return ['allowed' => false, 'reason' => 'شما مدرس این کلاس نیستید.'];
        }

        // دانش‌پژوه
        if (!Auth::isStudentEnrolledInClass($uid, (int)$session['class_id'])) {
            return ['allowed' => false, 'reason' => 'شما در این کلاس ثبت‌نام نشده‌اید.'];
        }

        // گیت ۱: بررسی پرداخت شهریه ترم (در صورت غیررایگان بودن)
        $pay = FinanceService::hasStudentPaidTerm($uid, (int)$session['term_id']);
        if (!$pay['paid']) {
            $statusMsg = $pay['status'] === 'pending'
                ? 'رسید پرداخت شهریه شما در انتظار تایید مدیریت است.'
                : 'برای دسترسی به درس‌های این ترم ابتدا باید شهریه (' . number_format($pay['fee']) . ' تومان) را پرداخت نمایید.';
            return ['allowed' => false, 'reason' => $statusMsg, 'gate' => 'payment'];
        }

        // گیت ۲: بررسی قبولی در تمامی امتحانات ترم قبلی برای ورود به ترم بعد
        $prog = ExamService::checkStudentPreviousTermProgression($uid, (int)$session['course_id'], (int)$session['term_id']);
        if (!$prog['eligible']) {
            return ['allowed' => false, 'reason' => $prog['message'], 'gate' => 'progression'];
        }

        $list = self::getClassSessionsForStudent((int)$session['class_id'], $uid);
        foreach ($list as $item) {
            if ((int)$item['id'] === $sessionId) {
                if (!empty($item['is_unlocked'])) {
                    return ['allowed' => true, 'session' => $item];
                }
                return ['allowed' => false, 'reason' => $item['lock_reason'] ?? 'این جلسه هنوز باز نشده است.'];
            }
        }

        return ['allowed' => false, 'reason' => 'جلسه در دسترس نیست.'];
    }

    public static function saveSession(array $data): int
    {
        $pdo = Database::getConnection();
        $id = (int)($data['id'] ?? 0);
        $classId = (int)($data['class_id'] ?? 0);
        $sortOrder = max(1, (int)($data['sort_order'] ?? 1));
        $title = Validator::cleanString($data['title'] ?? '', 200);
        $description = trim((string)($data['description'] ?? ''));
        $sessionType = in_array(($data['session_type'] ?? ''), ['offline_audio', 'online_alocom'], true)
            ? $data['session_type'] : 'offline_audio';
        $requireExamPass = !empty($data['require_exam_pass']) ? 1 : 0;
        $scheduledAt = !empty($data['scheduled_at']) ? str_replace('T', ' ', (string)$data['scheduled_at']) : null;
        $durationMinutes = max(5, (int)($data['duration_minutes'] ?? 60));
        $isPublished = isset($data['is_published']) ? (!empty($data['is_published']) ? 1 : 0) : 1;

        if ($id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE sessions SET sort_order = ?, title = ?, description = ?, session_type = ?,
                 require_exam_pass = ?, scheduled_at = ?, duration_minutes = ?, is_published = ?
                 WHERE id = ?'
            );
            $stmt->execute([
                $sortOrder, $title, $description, $sessionType,
                $requireExamPass, $scheduledAt, $durationMinutes, $isPublished, $id
            ]);
            return $id;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO sessions (class_id, sort_order, title, description, session_type, require_exam_pass, scheduled_at, duration_minutes, is_published)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $classId, $sortOrder, $title, $description, $sessionType,
            $requireExamPass, $scheduledAt, $durationMinutes, $isPublished
        ]);
        return (int)$pdo->lastInsertId();
    }

    /**
     * بارگذاری امن فایل صوتی جلسه آفلاین
     */
    public static function uploadAudio(int $sessionId, array $file, array $uploadConfig): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('خطا در دریافت فایل صوتی.');
        }

        $maxBytes = (int)($uploadConfig['max_audio_bytes'] ?? 104857600);
        if ((int)$file['size'] <= 0 || (int)$file['size'] > $maxBytes) {
            throw new RuntimeException('حجم فایل صوتی مجاز نیست (حداکثر ۱۰۰ مگابایت).');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file($file['tmp_name']);
        $allowed = $uploadConfig['allowed_audio_mimes'] ?? [];

        if (!isset($allowed[$mime])) {
            throw new RuntimeException("فرمت فایل ({$mime}) مجاز نیست. فرمت‌های مجاز: MP3, OGG, WAV, M4A, AAC");
        }

        $ext = $allowed[$mime];
        $audioDir = rtrim((string)$uploadConfig['audio_dir'], DIRECTORY_SEPARATOR);
        if (!is_dir($audioDir) && !mkdir($audioDir, 0750, true) && !is_dir($audioDir)) {
            throw new RuntimeException('امکان ایجاد پوشه ذخیره‌سازی صوت وجود ندارد.');
        }

        $safeName = sprintf('session_%d_%s.%s', $sessionId, bin2hex(random_bytes(8)), $ext);
        $destPath = $audioDir . DIRECTORY_SEPARATOR . $safeName;

        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            throw new RuntimeException('خطا در ذخیره فایل صوتی روی سرور.');
        }

        // حذف فایل قبلی در صورت وجود
        $pdo = Database::getConnection();
        $oldStmt = $pdo->prepare('SELECT audio_file_path FROM sessions WHERE id = ?');
        $oldStmt->execute([$sessionId]);
        $oldFile = $oldStmt->fetchColumn();
        if ($oldFile) {
            $oldFull = $audioDir . DIRECTORY_SEPARATOR . basename((string)$oldFile);
            if (is_file($oldFull)) {
                @unlink($oldFull);
            }
        }

        $originalName = Validator::cleanString(basename((string)($file['name'] ?? $safeName)), 255);
        $upd = $pdo->prepare('UPDATE sessions SET audio_file_path = ?, audio_original_name = ? WHERE id = ?');
        $upd->execute([$safeName, $originalName, $sessionId]);

        return ['filename' => $safeName, 'original_name' => $originalName];
    }

    public static function updateStudentProgress(int $sessionId, int $studentId, int $percent, bool $markComplete = false): void
    {
        $pdo = Database::getConnection();
        $percent = max(0, min(100, $percent));
        $completed = ($markComplete || $percent >= 90) ? 1 : 0;

        $stmt = $pdo->prepare(
            'INSERT INTO session_progress (session_id, student_id, audio_listened_percent, is_completed, completed_at)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
               audio_listened_percent = GREATEST(audio_listened_percent, VALUES(audio_listened_percent)),
               is_completed = GREATEST(is_completed, VALUES(is_completed)),
               completed_at = COALESCE(completed_at, VALUES(completed_at))'
        );
        $stmt->execute([$sessionId, $studentId, $percent, $completed, $completed ? date('Y-m-d H:i:s') : null]);
    }

    public static function deleteSession(int $sessionId): void
    {
        $pdo = Database::getConnection();
        $pdo->prepare('DELETE FROM sessions WHERE id = ?')->execute([$sessionId]);
    }
}
