<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Validator;
use RuntimeException;

/**
 * سرویس مدیریت درخواست‌های شرکت در دوره (پس از ثبت‌نام در سایت)
 * با تفکیک جنسیت و صدور اعلان خودکار هنگام رسیدن به حداقل نفرات تشکیل گروه
 */
class CourseRequestService
{
    public static function genderLabel(?string $gender): string
    {
        return match ($gender) {
            'male' => 'برادران',
            'female' => 'خواهران',
            default => 'نامشخص',
        };
    }

    /**
     * ثبت درخواست شرکت دانش‌پژوه در دوره
     */
    public static function submitRequest(int $courseId, int $studentId, string $note = ''): array
    {
        $pdo = Database::getConnection();

        $cStmt = $pdo->prepare('SELECT id, title, min_group_size, is_published FROM courses WHERE id = ? LIMIT 1');
        $cStmt->execute([$courseId]);
        $course = $cStmt->fetch();
        if (!$course || !(int)$course['is_published']) {
            throw new RuntimeException('دوره مورد نظر یافت نشد یا در حال حاضر فعال نیست.');
        }

        $uStmt = $pdo->prepare('SELECT id, full_name, gender, role FROM users WHERE id = ? LIMIT 1');
        $uStmt->execute([$studentId]);
        $user = $uStmt->fetch();
        if (!$user) {
            throw new RuntimeException('کاربر یافت نشد.');
        }
        $gender = (string)($user['gender'] ?? '');
        if (!in_array($gender, ['male', 'female'], true)) {
            throw new RuntimeException('جنسیت شما در سامانه ثبت نشده است. برای درخواست شرکت در دوره، با مدیریت تماس بگیرید.');
        }

        // بررسی عضویت قبلی در گروه فعال همین دوره
        $grpChk = $pdo->prepare(
            'SELECT sg.title FROM study_group_students sgs
             INNER JOIN study_groups sg ON sg.id = sgs.study_group_id
             WHERE sg.course_id = ? AND sgs.student_id = ? AND sg.is_active = 1 LIMIT 1'
        );
        $grpChk->execute([$courseId, $studentId]);
        $existingGrp = $grpChk->fetchColumn();
        if ($existingGrp) {
            throw new RuntimeException("شما هم‌اکنون عضو گروه «{$existingGrp}» در این دوره هستید.");
        }

        $cleanNote = Validator::cleanString($note, 400) ?: null;

        $existStmt = $pdo->prepare('SELECT id, status FROM course_requests WHERE course_id = ? AND student_id = ? LIMIT 1');
        $existStmt->execute([$courseId, $studentId]);
        $existing = $existStmt->fetch();

        if ($existing) {
            if ($existing['status'] === 'pending') {
                throw new RuntimeException('درخواست شرکت شما در این دوره قبلاً ثبت شده و در انتظار تشکیل گروه است.');
            }
            if ($existing['status'] === 'grouped') {
                throw new RuntimeException('شما قبلاً برای این دوره گروه‌بندی شده‌اید.');
            }
            // اگر قبلاً رد شده بود، امکان ارسال مجدد
            $pdo->prepare('UPDATE course_requests SET status = "pending", gender = ?, note = ?, reviewed_by = NULL, study_group_id = NULL WHERE id = ?')
                ->execute([$gender, $cleanNote, (int)$existing['id']]);
            $reqId = (int)$existing['id'];
        } else {
            $pdo->prepare('INSERT INTO course_requests (course_id, student_id, gender, status, note) VALUES (?, ?, ?, "pending", ?)')
                ->execute([$courseId, $studentId, $gender, $cleanNote]);
            $reqId = (int)$pdo->lastInsertId();
        }

        // بررسی رسیدن به حداقل نفرات تشکیل گروه به تفکیک جنسیت و صدور اعلان برای مدیر/معاون مربوطه
        $minSize = max(1, (int)($course['min_group_size'] ?? 5));
        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM course_requests WHERE course_id = ? AND gender = ? AND status = "pending"');
        $cntStmt->execute([$courseId, $gender]);
        $pendingCount = (int)$cntStmt->fetchColumn();
        $thresholdReached = false;

        if ($pendingCount >= $minSize) {
            $thresholdReached = true;
            $gLabel = self::genderLabel($gender);
            $recipients = self::getCourseManagerIds($courseId);
            foreach ($recipients as $mgrId) {
                NotificationService::notify(
                    $mgrId,
                    "تکمیل حد نصاب تشکیل گروه ({$gLabel})",
                    "تعداد متقاضیان در انتظار برای دوره «{$course['title']}» (بخش {$gLabel}) به {$pendingCount} نفر رسیده است (حداقل گروه: {$minSize} نفر). لطفاً گروه جدید را تشکیل دهید.",
                    'task',
                    'panel.php#study_groups'
                );
            }
        }

        return [
            'id' => $reqId,
            'status' => 'pending',
            'gender' => $gender,
            'pending_count' => $pendingCount,
            'min_group_size' => $minSize,
            'threshold_reached' => $thresholdReached,
        ];
    }

    /**
     * فهرست مدیران و معاونین مربوط به یک دوره برای دریافت اعلان حد نصاب گروه
     */
    public static function getCourseManagerIds(int $courseId): array
    {
        $pdo = Database::getConnection();
        $admins = $pdo->query("SELECT id FROM users WHERE role IN ('admin', 'sub_admin') AND is_active = 1")
            ->fetchAll(\PDO::FETCH_COLUMN);
        $vdStmt = $pdo->prepare('SELECT user_id FROM course_vice_deans WHERE course_id = ?');
        $vdStmt->execute([$courseId]);
        $vds = $vdStmt->fetchAll(\PDO::FETCH_COLUMN);

        return array_values(array_unique(array_filter(array_map('intval', array_merge($admins, $vds)), fn($v) => $v > 0)));
    }

    public static function listRequests(array $actor, ?int $courseId = null, ?string $status = null, ?string $gender = null): array
    {
        $pdo = Database::getConnection();
        $sql = 'SELECT cr.*, c.title AS course_title, c.code AS course_code, c.min_group_size,
                       u.full_name AS student_name, u.username AS student_username, u.phone AS student_phone,
                       sg.title AS group_title
                FROM course_requests cr
                INNER JOIN courses c ON c.id = cr.course_id
                INNER JOIN users u ON u.id = cr.student_id
                LEFT JOIN study_groups sg ON sg.id = cr.study_group_id';
        $where = [];
        $params = [];

        if ($actor['role'] === Auth::ROLE_STUDENT) {
            $where[] = 'cr.student_id = ?';
            $params[] = (int)$actor['id'];
        } elseif ($actor['role'] === Auth::ROLE_VICE_DEAN) {
            $vdCourses = Auth::getViceDeanCourseIds((int)$actor['id']);
            if (empty($vdCourses)) {
                return [];
            }
            $in = implode(',', array_fill(0, count($vdCourses), '?'));
            $where[] = "cr.course_id IN ({$in})";
            $params = array_merge($params, $vdCourses);
        } elseif (!Auth::isAdmin($actor['role'])) {
            return [];
        }

        if ($courseId !== null && $courseId > 0) {
            $where[] = 'cr.course_id = ?';
            $params[] = $courseId;
        }
        if ($status !== null && in_array($status, ['pending', 'grouped', 'rejected'], true)) {
            $where[] = 'cr.status = ?';
            $params[] = $status;
        }
        if ($gender !== null && in_array($gender, ['male', 'female'], true)) {
            $where[] = 'cr.gender = ?';
            $params[] = $gender;
        }

        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY FIELD(cr.status, "pending", "grouped", "rejected"), cr.id DESC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function getPendingSummaryByCourse(array $actor): array
    {
        $pdo = Database::getConnection();
        $sql = 'SELECT cr.course_id, c.title AS course_title, c.min_group_size,
                       SUM(CASE WHEN cr.gender = "male" THEN 1 ELSE 0 END) AS pending_male,
                       SUM(CASE WHEN cr.gender = "female" THEN 1 ELSE 0 END) AS pending_female
                FROM course_requests cr
                INNER JOIN courses c ON c.id = cr.course_id
                WHERE cr.status = "pending"';
        $params = [];
        if ($actor['role'] === Auth::ROLE_VICE_DEAN) {
            $vdCourses = Auth::getViceDeanCourseIds((int)$actor['id']);
            if (empty($vdCourses)) {
                return [];
            }
            $in = implode(',', array_fill(0, count($vdCourses), '?'));
            $sql .= " AND cr.course_id IN ({$in})";
            $params = $vdCourses;
        } elseif (!Auth::isAdmin($actor['role'])) {
            return [];
        }
        $sql .= ' GROUP BY cr.course_id, c.title, c.min_group_size ORDER BY cr.course_id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function getMyRequestForCourse(int $studentId, int $courseId): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT cr.*, sg.title AS group_title
             FROM course_requests cr
             LEFT JOIN study_groups sg ON sg.id = cr.study_group_id
             WHERE cr.course_id = ? AND cr.student_id = ? LIMIT 1'
        );
        $stmt->execute([$courseId, $studentId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function rejectRequest(int $requestId, int $actorId, string $reason = ''): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT cr.*, c.title AS course_title FROM course_requests cr INNER JOIN courses c ON c.id = cr.course_id WHERE cr.id = ? LIMIT 1');
        $stmt->execute([$requestId]);
        $req = $stmt->fetch();
        if (!$req) {
            throw new RuntimeException('درخواست مورد نظر یافت نشد.');
        }
        if (!Auth::canManageCourse((int)$req['course_id'])) {
            throw new RuntimeException('شما مجوز بررسی این درخواست را ندارید.');
        }

        $cleanReason = Validator::cleanString($reason, 300);
        $pdo->prepare('UPDATE course_requests SET status = "rejected", reviewed_by = ?, note = COALESCE(NULLIF(?, ""), note) WHERE id = ?')
            ->execute([$actorId, $cleanReason, $requestId]);

        NotificationService::notify(
            (int)$req['student_id'],
            'نتیجه درخواست شرکت در دوره',
            "درخواست شرکت شما در دوره «{$req['course_title']}» تایید نشد." . ($cleanReason !== '' ? " علت: {$cleanReason}" : ''),
            'info'
        );
    }

    public static function markRequestsGrouped(int $courseId, int $groupId, array $studentIds, ?int $actorId = null): void
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $studentIds), fn($v) => $v > 0)));
        if (empty($cleanIds)) {
            return;
        }
        $pdo = Database::getConnection();
        $in = implode(',', array_fill(0, count($cleanIds), '?'));
        $params = array_merge([$groupId, $actorId, $courseId], $cleanIds);
        $pdo->prepare(
            "UPDATE course_requests SET status = 'grouped', study_group_id = ?, reviewed_by = ?
             WHERE course_id = ? AND student_id IN ({$in}) AND status = 'pending'"
        )->execute($params);
    }
}
