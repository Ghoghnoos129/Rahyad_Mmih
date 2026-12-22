<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Validator;
use RuntimeException;

/**
 * سرویس مدیریت گروه‌های دانش‌پژوهان (ساختار ۴ سطحی: دوره -> گروه -> ترم -> درس)
 * گروه در ترم اول تشکیل شده و ترم به ترم ارتقا می‌یابد؛ دانش‌پژوه مردود با تایید مدیر/آموزش به گروه پایین‌تر منتقل می‌شود.
 */
class StudyGroupService
{
    public static function listGroups(?int $courseId = null): array
    {
        $actor = Auth::user();
        if (!$actor) {
            return [];
        }
        $pdo = Database::getConnection();

        $sql = 'SELECT sg.*, c.title AS course_title, c.code AS course_code,
                       c.total_terms AS course_total_terms, c.hours_per_term AS course_hours_per_term,
                       ct.title AS current_term_title,
                       u.full_name AS supervisor_name,
                       (SELECT COUNT(*) FROM study_group_students sgs WHERE sgs.study_group_id = sg.id) AS students_count,
                       (SELECT COUNT(*) FROM classes cl WHERE cl.study_group_id = sg.id) AS classes_count
                FROM study_groups sg
                INNER JOIN courses c ON c.id = sg.course_id
                LEFT JOIN terms ct ON ct.id = sg.current_term_id
                LEFT JOIN users u ON u.id = sg.supervisor_id';
        $params = [];
        $where = [];

        if ($actor['role'] === Auth::ROLE_VICE_DEAN) {
            $vdCourses = Auth::getViceDeanCourseIds((int)$actor['id']);
            if (empty($vdCourses)) {
                return [];
            }
            $placeholders = implode(',', array_fill(0, count($vdCourses), '?'));
            $where[] = "sg.course_id IN ({$placeholders})";
            $params = array_merge($params, $vdCourses);
        } elseif ($actor['role'] === Auth::ROLE_INSTRUCTOR) {
            $where[] = 'EXISTS (SELECT 1 FROM classes cl2 WHERE cl2.study_group_id = sg.id AND cl2.instructor_id = ?)';
            $params[] = (int)$actor['id'];
        } elseif ($actor['role'] === Auth::ROLE_STUDENT) {
            $where[] = 'EXISTS (SELECT 1 FROM study_group_students sgs2 WHERE sgs2.study_group_id = sg.id AND sgs2.student_id = ?)';
            $params[] = (int)$actor['id'];
        }

        if ($courseId !== null && $courseId > 0) {
            $where[] = 'sg.course_id = ?';
            $params[] = $courseId;
        }

        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY sg.course_id ASC, sg.current_term_number DESC, sg.id DESC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $groups = $stmt->fetchAll();

        foreach ($groups as &$g) {
            $sStmt = $pdo->prepare(
                'SELECT u.id, u.full_name, u.username, u.gender
                 FROM study_group_students sgs
                 INNER JOIN users u ON u.id = sgs.student_id
                 WHERE sgs.study_group_id = ?
                 ORDER BY u.full_name ASC'
            );
            $sStmt->execute([(int)$g['id']]);
            $g['students'] = $sStmt->fetchAll();
            $g['student_ids'] = array_map(fn($r) => (int)$r['id'], $g['students']);
        }
        return $groups;
    }

    public static function saveGroup(array $data): int
    {
        $pdo = Database::getConnection();
        $id = (int)($data['id'] ?? 0);
        $courseId = (int)($data['course_id'] ?? 0);
        $title = Validator::cleanString($data['title'] ?? '', 160);
        $code = Validator::cleanString($data['code'] ?? '', 40);
        $genderRaw = trim((string)($data['gender'] ?? ''));
        $gender = in_array($genderRaw, ['male', 'female'], true) ? $genderRaw : null;
        $currentTermNumber = max(1, (int)($data['current_term_number'] ?? 1));
        $currentTermId = !empty($data['current_term_id']) ? (int)$data['current_term_id'] : null;
        $supervisorId = !empty($data['supervisor_id']) ? (int)$data['supervisor_id'] : null;
        $alocomRoomUrl = Validator::cleanString($data['alocom_room_url'] ?? '', 500) ?: null;
        $alocomEventId = Validator::cleanString($data['alocom_event_id'] ?? '', 64) ?: null;
        $description = Validator::cleanString($data['description'] ?? '', 400) ?: null;
        $isActive = isset($data['is_active']) ? (!empty($data['is_active']) ? 1 : 0) : 1;

        if ($courseId <= 0 || $title === '' || $code === '') {
            throw new RuntimeException('دوره، عنوان گروه و کد گروه الزامی است.');
        }
        if ($id === 0 && $gender === null) {
            throw new RuntimeException('انتخاب جنسیت گروه (برادران یا خواهران) الزامی است.');
        }
        if (!Auth::canManageCourse($courseId)) {
            throw new RuntimeException('شما مجوز مدیریت این دوره و گروه‌های آن را ندارید.');
        }

        if ($alocomRoomUrl !== null && !preg_match('#^https?://#i', $alocomRoomUrl)) {
            throw new RuntimeException('آدرس اتاق الوکام گروه باید با http:// یا https:// شروع شود.');
        }

        if ($id > 0) {
            $oldStmt = $pdo->prepare('SELECT gender, alocom_room_url, alocom_event_id FROM study_groups WHERE id = ? LIMIT 1');
            $oldStmt->execute([$id]);
            $old = $oldStmt->fetch() ?: [];
            if ($gender === null && !empty($old['gender'])) {
                $gender = (string)$old['gender'];
            }
            if ($alocomRoomUrl === null && array_key_exists('alocom_room_url', $data)) {
                $alocomRoomUrl = null;
            } elseif ($alocomRoomUrl === null) {
                $alocomRoomUrl = $old['alocom_room_url'] ?? null;
            }
            if ($alocomEventId === null && !array_key_exists('alocom_event_id', $data)) {
                $alocomEventId = $old['alocom_event_id'] ?? null;
            }

            $stmt = $pdo->prepare(
                'UPDATE study_groups SET course_id = ?, title = ?, code = ?, gender = ?, current_term_number = ?, current_term_id = ?, supervisor_id = ?, alocom_event_id = ?, alocom_room_url = ?, description = ?, is_active = ? WHERE id = ?'
            );
            $stmt->execute([$courseId, $title, $code, $gender, $currentTermNumber, $currentTermId, $supervisorId, $alocomEventId, $alocomRoomUrl, $description, $isActive, $id]);
            $groupId = $id;
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO study_groups (course_id, title, code, gender, current_term_number, current_term_id, supervisor_id, alocom_event_id, alocom_room_url, description, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$courseId, $title, $code, $gender, $currentTermNumber, $currentTermId, $supervisorId, $alocomEventId, $alocomRoomUrl, $description, $isActive]);
            $groupId = (int)$pdo->lastInsertId();
        }

        if (isset($data['student_ids']) && is_array($data['student_ids'])) {
            self::setGroupStudents($groupId, $data['student_ids'], Auth::id());
        }
        return $groupId;
    }

    public static function setAlocomRoom(int $groupId, string $eventId, string $slug, string $roomUrl): void
    {
        $pdo = Database::getConnection();
        $pdo->prepare('UPDATE study_groups SET alocom_event_id = ?, alocom_slug = ?, alocom_room_url = ? WHERE id = ?')
            ->execute([
                Validator::cleanString($eventId, 64) ?: null,
                Validator::cleanString($slug, 120) ?: null,
                Validator::cleanString($roomUrl, 500) ?: null,
                $groupId,
            ]);
    }

    public static function setGroupStudents(int $groupId, array $studentIds, ?int $actorId = null): void
    {
        $pdo = Database::getConnection();
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $studentIds), fn($v) => $v > 0)));

        $gStmt = $pdo->prepare('SELECT sg.id, sg.course_id, sg.title, sg.gender, c.title AS course_title FROM study_groups sg INNER JOIN courses c ON c.id = sg.course_id WHERE sg.id = ? LIMIT 1');
        $gStmt->execute([$groupId]);
        $grp = $gStmt->fetch();
        if (!$grp) {
            throw new RuntimeException('گروه مورد نظر یافت نشد.');
        }

        // اعتبارسنجی تفکیک جنسیت
        $grpGender = (string)($grp['gender'] ?? '');
        if ($grpGender !== '' && !empty($cleanIds)) {
            $in = implode(',', array_fill(0, count($cleanIds), '?'));
            $uStmt = $pdo->prepare("SELECT id, full_name, gender FROM users WHERE id IN ({$in})");
            $uStmt->execute($cleanIds);
            foreach ($uStmt->fetchAll() as $u) {
                if ((string)($u['gender'] ?? '') !== $grpGender) {
                    $gLabel = CourseRequestService::genderLabel($grpGender);
                    throw new RuntimeException("عدم تطابق جنسیت: «{$u['full_name']}» مجاز به عضویت در گروه {$gLabel} نیست.");
                }
            }
        }

        $oldStmt = $pdo->prepare('SELECT student_id FROM study_group_students WHERE study_group_id = ?');
        $oldStmt->execute([$groupId]);
        $oldIds = array_map('intval', $oldStmt->fetchAll(\PDO::FETCH_COLUMN));
        $addedIds = array_values(array_diff($cleanIds, $oldIds));

        $pdo->prepare('DELETE FROM study_group_students WHERE study_group_id = ?')->execute([$groupId]);
        $ins = $pdo->prepare('INSERT IGNORE INTO study_group_students (study_group_id, student_id) VALUES (?, ?)');
        foreach ($cleanIds as $sid) {
            $ins->execute([$groupId, $sid]);
        }

        // بروزرسانی وضعیت درخواست‌های دوره و ارسال اعلان به مخاطبین جدید گروه
        if (!empty($addedIds)) {
            try {
                CourseRequestService::markRequestsGrouped((int)$grp['course_id'], $groupId, $addedIds, $actorId);
            } catch (\Throwable $e) {
            }
            $gLabel = $grpGender !== '' ? ' (' . CourseRequestService::genderLabel($grpGender) . ')' : '';
            foreach ($addedIds as $sid) {
                NotificationService::notify(
                    $sid,
                    'تشکیل گروه و عضویت شما',
                    "شما در گروه «{$grp['title']}»{$gLabel} برای دوره «{$grp['course_title']}» عضو شدید. پس از تایید نهایی برنامه ترم، اعلان پرداخت و شروع کلاس‌ها ارسال می‌شود.",
                    'info',
                    'panel.php#classes'
                );
            }
        }
    }

    public static function syncGroupToClass(int $groupId, int $classId, ?int $actorId = null): int
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT student_id FROM study_group_students WHERE study_group_id = ?');
        $stmt->execute([$groupId]);
        $studentIds = $stmt->fetchAll(\PDO::FETCH_COLUMN);

        $count = 0;
        foreach ($studentIds as $sid) {
            ClassService::enrollStudent($classId, (int)$sid, 'active', $actorId);
            $count++;
        }
        return $count;
    }

    /**
     * ارتقای گروه به ترم بعدی در مسیر ترم‌های دوره
     */
    public static function promoteGroup(int $groupId, ?int $nextTermId, int $actorId): array
    {
        $pdo = Database::getConnection();
        $st = $pdo->prepare(
            'SELECT sg.*, c.total_terms FROM study_groups sg INNER JOIN courses c ON c.id = sg.course_id WHERE sg.id = ? LIMIT 1'
        );
        $st->execute([$groupId]);
        $grp = $st->fetch();
        if (!$grp || !Auth::canManageCourse((int)$grp['course_id'])) {
            throw new RuntimeException('گروه یافت نشد یا مجوز ارتقای آن را ندارید.');
        }

        $curNum = (int)($grp['current_term_number'] ?? 1);
        $maxTerms = max(1, (int)($grp['total_terms'] ?? 1));
        if ($curNum >= $maxTerms) {
            throw new RuntimeException("این گروه به آخرین ترم دوره (ترم {$maxTerms}) رسیده است.");
        }

        $newNum = $curNum + 1;
        $termIdToSet = ($nextTermId && $nextTermId > 0) ? $nextTermId : $grp['current_term_id'];
        $pdo->prepare('UPDATE study_groups SET current_term_number = ?, current_term_id = ? WHERE id = ?')
            ->execute([$newNum, $termIdToSet, $groupId]);

        $stStmt = $pdo->prepare('SELECT student_id FROM study_group_students WHERE study_group_id = ?');
        $stStmt->execute([$groupId]);
        foreach ($stStmt->fetchAll(\PDO::FETCH_COLUMN) as $sid) {
            NotificationService::notify(
                (int)$sid,
                'ارتقای گروه به ترم جدید',
                "گروه «{$grp['title']}» با موفقیت به ترم {$newNum} از {$maxTerms} ارتقا یافت.",
                'info'
            );
        }

        return ['new_term_number' => $newNum, 'total_terms' => $maxTerms];
    }

    /**
     * انتقال دانش‌پژوه به گروه دیگر (مثلاً به گروه پایین‌تر در صورت عدم قبولی ترم با تایید مدیر یا معاون آموزش)
     */
    public static function transferStudent(int $studentId, int $fromGroupId, int $toGroupId, string $reason, int $actorId): void
    {
        if ($studentId <= 0 || $fromGroupId <= 0 || $toGroupId <= 0 || $fromGroupId === $toGroupId) {
            throw new RuntimeException('انتخاب دانش‌پژوه، گروه مبدا و گروه مقصد الزامی است.');
        }
        $pdo = Database::getConnection();
        $gStmt = $pdo->prepare('SELECT id, course_id, title, gender, current_term_number FROM study_groups WHERE id IN (?, ?)');
        $gStmt->execute([$fromGroupId, $toGroupId]);
        $groups = [];
        foreach ($gStmt->fetchAll() as $row) {
            $groups[(int)$row['id']] = $row;
        }
        if (empty($groups[$fromGroupId]) || empty($groups[$toGroupId])) {
            throw new RuntimeException('گروه مبدا یا مقصد یافت نشد.');
        }
        if (!Auth::canManageCourse((int)$groups[$fromGroupId]['course_id']) || !Auth::canManageCourse((int)$groups[$toGroupId]['course_id'])) {
            throw new RuntimeException('شما مجوز انتقال دانش‌پژوه بین این گروه‌ها را ندارید.');
        }

        $targetGender = (string)($groups[$toGroupId]['gender'] ?? '');
        if ($targetGender !== '') {
            $uStmt = $pdo->prepare('SELECT full_name, gender FROM users WHERE id = ? LIMIT 1');
            $uStmt->execute([$studentId]);
            $stuRow = $uStmt->fetch();
            if ($stuRow && (string)($stuRow['gender'] ?? '') !== $targetGender) {
                $gLabel = CourseRequestService::genderLabel($targetGender);
                throw new RuntimeException("عدم تطابق جنسیت: انتقال «{$stuRow['full_name']}» به گروه {$gLabel} مجاز نیست.");
            }
        }

        $pdo->prepare('DELETE FROM study_group_students WHERE study_group_id = ? AND student_id = ?')
            ->execute([$fromGroupId, $studentId]);
        $pdo->prepare('INSERT IGNORE INTO study_group_students (study_group_id, student_id) VALUES (?, ?)')
            ->execute([$toGroupId, $studentId]);

        $cleanReason = Validator::cleanString($reason, 300) ?: 'تصمیم آموزشی (انتقال گروه)';
        NotificationService::notify(
            $studentId,
            'تغییر گروه تحصیلی',
            "با تایید آموزش، شما از گروه «{$groups[$fromGroupId]['title']}» (ترم {$groups[$fromGroupId]['current_term_number']}) به گروه «{$groups[$toGroupId]['title']}» (ترم {$groups[$toGroupId]['current_term_number']}) منتقل شدید. علت: {$cleanReason}",
            'info'
        );
    }

    /**
     * ارزیابی وضعیت قبولی/مردودی اعضای گروه برای تصمیم‌گیری ارتقا یا انتقال به گروه پایین‌تر
     */
    public static function getGroupReadiness(int $groupId): array
    {
        $pdo = Database::getConnection();
        $st = $pdo->prepare('SELECT course_id FROM study_groups WHERE id = ? LIMIT 1');
        $st->execute([$groupId]);
        $courseId = (int)$st->fetchColumn();
        if ($courseId <= 0 || !Auth::canManageCourse($courseId)) {
            throw new RuntimeException('دسترسی مجاز نیست.');
        }

        $stmt = $pdo->prepare(
            'SELECT u.id AS student_id, u.full_name, u.username,
                    (SELECT COUNT(DISTINCT ea.exam_id) FROM exam_attempts ea
                     INNER JOIN exams ex ON ex.id = ea.exam_id
                     INNER JOIN sessions s ON s.id = ex.session_id
                     INNER JOIN classes cl ON cl.id = s.class_id
                     WHERE cl.study_group_id = sgs.study_group_id AND ea.student_id = u.id AND ea.passed = 1) AS passed_exams,
                    (SELECT COUNT(DISTINCT ex2.id) FROM exams ex2
                     INNER JOIN sessions s2 ON s2.id = ex2.session_id
                     INNER JOIN classes cl2 ON cl2.id = s2.class_id
                     WHERE cl2.study_group_id = sgs.study_group_id AND ex2.is_active = 1) AS total_exams,
                    (SELECT AVG(ea2.percentage) FROM exam_attempts ea2
                     INNER JOIN exams ex3 ON ex3.id = ea2.exam_id
                     INNER JOIN sessions s3 ON s3.id = ex3.session_id
                     INNER JOIN classes cl3 ON cl3.id = s3.class_id
                     WHERE cl3.study_group_id = sgs.study_group_id AND ea2.student_id = u.id AND ea2.status = "graded") AS avg_score
             FROM study_group_students sgs
             INNER JOIN users u ON u.id = sgs.student_id
             WHERE sgs.study_group_id = ?
             ORDER BY u.full_name ASC'
        );
        $stmt->execute([$groupId]);
        return $stmt->fetchAll();
    }

    public static function deleteGroup(int $groupId): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT course_id FROM study_groups WHERE id = ? LIMIT 1');
        $stmt->execute([$groupId]);
        $courseId = (int)$stmt->fetchColumn();
        if ($courseId <= 0 || !Auth::canManageCourse($courseId)) {
            throw new RuntimeException('مجوز حذف این گروه را ندارید.');
        }
        $pdo->prepare('DELETE FROM study_groups WHERE id = ?')->execute([$groupId]);
    }
}
