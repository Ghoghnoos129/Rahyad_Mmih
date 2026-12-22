<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\JalaliDate;
use App\Core\Validator;
use RuntimeException;

/**
 * سرویس مدیریت ترم‌ها، بایگانی ترم‌های پایان‌یافته، کلاس‌ها، جلوگیری از تداخل زمانی و ثبت‌نام
 */
class ClassService
{
    /**
     * همگام‌سازی خودکار وضعیت ترم‌ها (بایگانی ترم‌های پایان‌یافته)
     */
    public static function syncTermStatuses(): void
    {
        $pdo = Database::getConnection();
        $today = date('Y-m-d');
        $terms = $pdo->query('SELECT id, start_date, end_date, status FROM terms WHERE status != "archived"')->fetchAll();

        foreach ($terms as $t) {
            $gEnd = JalaliDate::toGregorianDateString((string)$t['end_date']);
            $gStart = JalaliDate::toGregorianDateString((string)$t['start_date']);

            if ($gEnd !== null && $gEnd < $today) {
                $pdo->prepare('UPDATE terms SET status = "archived", is_active = 0, archived_at = NOW() WHERE id = ?')
                    ->execute([(int)$t['id']]);
                $pdo->prepare('UPDATE classes SET status = "archived" WHERE term_id = ? AND status IN ("upcoming", "active")')
                    ->execute([(int)$t['id']]);
            } elseif ($gStart !== null && $gStart <= $today && $t['status'] === 'upcoming') {
                $pdo->prepare('UPDATE terms SET status = "active", is_active = 1 WHERE id = ?')
                    ->execute([(int)$t['id']]);
            }
        }
    }

    public static function listTerms(): array
    {
        self::syncTermStatuses();
        $pdo = Database::getConnection();
        return $pdo->query(
            'SELECT t.*,
                COALESCE(tf.amount, 0) AS tuition_fee,
                (SELECT COUNT(*) FROM classes cl WHERE cl.term_id = t.id) AS classes_count
             FROM terms t
             LEFT JOIN term_fees tf ON tf.term_id = t.id
             ORDER BY t.id DESC'
        )->fetchAll();
    }

    public static function saveTerm(array $data): int
    {
        $pdo = Database::getConnection();
        $id = (int)($data['id'] ?? 0);
        $title = Validator::cleanString($data['title'] ?? '', 140);
        $code = Validator::cleanString($data['code'] ?? '', 40);
        $startDate = Validator::cleanString($data['start_date'] ?? '', 20);
        $endDate = Validator::cleanString($data['end_date'] ?? '', 20);
        $rulesText = trim((string)($data['rules_text'] ?? ''));
        $tuitionFee = array_key_exists('tuition_fee', $data) ? max(0.0, (float)$data['tuition_fee']) : null;

        $today = date('Y-m-d');
        $gStart = JalaliDate::toGregorianDateString($startDate);
        $gEnd = JalaliDate::toGregorianDateString($endDate);

        if ($gStart === null || $gEnd === null) {
            throw new RuntimeException('فرمت تاریخ شروع یا پایان معتبر نیست (مثال: 1405/07/01).');
        }
        if ($gEnd < $gStart) {
            throw new RuntimeException('تاریخ پایان ترم نمی‌تواند قبل از تاریخ شروع باشد.');
        }

        $requestedStatus = (string)($data['status'] ?? '');
        if (!in_array($requestedStatus, ['upcoming', 'active', 'archived'], true)) {
            if ($gEnd < $today) {
                $requestedStatus = 'archived';
            } elseif ($gStart > $today) {
                $requestedStatus = 'upcoming';
            } else {
                $requestedStatus = 'active';
            }
        }

        $isActive = ($requestedStatus === 'active') ? 1 : 0;
        $archivedAt = ($requestedStatus === 'archived') ? date('Y-m-d H:i:s') : null;

        if ($id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE terms SET title = ?, code = ?, start_date = ?, end_date = ?, rules_text = ?, status = ?, is_active = ?, archived_at = COALESCE(?, archived_at) WHERE id = ?'
            );
            $stmt->execute([$title, $code, $startDate, $endDate, $rulesText !== '' ? $rulesText : null, $requestedStatus, $isActive, $archivedAt, $id]);
            if ($requestedStatus === 'archived') {
                $pdo->prepare('UPDATE classes SET status = "archived" WHERE term_id = ?')->execute([$id]);
            }
            if ($tuitionFee !== null) {
                FinanceService::setTermFee($id, $tuitionFee);
            }
            return $id;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO terms (title, code, start_date, end_date, rules_text, status, is_active, archived_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$title, $code, $startDate, $endDate, $rulesText !== '' ? $rulesText : null, $requestedStatus, $isActive, $archivedAt]);
        $newTermId = (int)$pdo->lastInsertId();
        if ($tuitionFee !== null) {
            FinanceService::setTermFee($newTermId, $tuitionFee);
        }
        return $newTermId;
    }

    public static function archiveTerm(int $termId): void
    {
        $pdo = Database::getConnection();
        $pdo->prepare('UPDATE terms SET status = "archived", is_active = 0, archived_at = NOW() WHERE id = ?')
            ->execute([$termId]);
        $pdo->prepare('UPDATE classes SET status = "archived" WHERE term_id = ? AND status != "archived"')
            ->execute([$termId]);
    }

    public static function restoreTerm(int $termId): void
    {
        $pdo = Database::getConnection();
        $pdo->prepare('UPDATE terms SET status = "active", is_active = 1, archived_at = NULL WHERE id = ?')
            ->execute([$termId]);
        $pdo->prepare('UPDATE classes SET status = "active" WHERE term_id = ? AND status = "archived"')
            ->execute([$termId]);
    }

    public static function getTermArchiveDetail(int $termId): array
    {
        $pdo = Database::getConnection();
        $tStmt = $pdo->prepare('SELECT * FROM terms WHERE id = ? LIMIT 1');
        $tStmt->execute([$termId]);
        $term = $tStmt->fetch();
        if (!$term) {
            throw new RuntimeException('ترم یافت نشد.');
        }

        $cStmt = $pdo->prepare(
            'SELECT cl.id, cl.title AS class_title, cl.schedule_text, cl.status,
                    c.title AS course_title, u.full_name AS instructor_name,
                    (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = cl.id AND e.status = "active") AS students_count,
                    (SELECT COUNT(*) FROM sessions s WHERE s.class_id = cl.id) AS sessions_count,
                    (SELECT COUNT(*) FROM exams ex INNER JOIN sessions s2 ON s2.id = ex.session_id WHERE s2.class_id = cl.id) AS exams_count
             FROM classes cl
             INNER JOIN courses c ON c.id = cl.course_id
             LEFT JOIN users u ON u.id = cl.instructor_id
             WHERE cl.term_id = ?
             ORDER BY cl.id DESC'
        );
        $cStmt->execute([$termId]);
        $classes = $cStmt->fetchAll();

        $pStmt = $pdo->prepare("SELECT COALESCE(SUM(final_amount), 0) FROM student_payments WHERE term_id = ? AND status = 'approved'");
        $pStmt->execute([$termId]);
        $approvedTuition = (int)$pStmt->fetchColumn();

        $summary = [
            'classes_count' => count($classes),
            'enrollments_count' => array_sum(array_map(fn($c) => (int)($c['students_count'] ?? 0), $classes)),
            'sessions_count' => array_sum(array_map(fn($c) => (int)($c['sessions_count'] ?? 0), $classes)),
            'approved_tuition' => $approvedTuition,
        ];

        return ['term' => $term, 'classes' => $classes, 'summary' => $summary];
    }

    public static function listClassesForCurrentUser(): array
    {
        self::syncTermStatuses();
        $user = Auth::user();
        if (!$user) {
            return [];
        }
        $pdo = Database::getConnection();
        $role = $user['role'];
        $uid = (int)$user['id'];

        $baseSql = 'SELECT cl.*, c.title AS course_title, c.code AS course_code, c.cover_color, c.thumbnail_path,
                           sg.title AS group_title, sg.code AS group_code, sg.gender AS group_gender, sg.alocom_room_url AS group_alocom_room_url,
                           t.title AS term_title, t.status AS term_status, t.start_date AS term_start, t.end_date AS term_end, t.rules_text AS term_rules,
                           COALESCE(tf.amount, 0) AS term_fee,
                           u.full_name AS instructor_name,
                           (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = cl.id AND e.status = "active") AS enrolled_count,
                           (SELECT COUNT(*) FROM sessions s WHERE s.class_id = cl.id) AS sessions_count
                    FROM classes cl
                    INNER JOIN courses c ON c.id = cl.course_id
                    LEFT JOIN study_groups sg ON sg.id = cl.study_group_id
                    INNER JOIN terms t ON t.id = cl.term_id
                    LEFT JOIN term_fees tf ON tf.term_id = t.id
                    LEFT JOIN users u ON u.id = cl.instructor_id';

        if (Auth::isAdmin($role)) {
            return $pdo->query($baseSql . ' ORDER BY cl.id DESC')->fetchAll();
        }

        if ($role === Auth::ROLE_VICE_DEAN) {
            $stmt = $pdo->prepare(
                $baseSql . ' INNER JOIN course_vice_deans cvd ON cvd.course_id = cl.course_id WHERE cvd.user_id = ? ORDER BY cl.id DESC'
            );
            $stmt->execute([$uid]);
            return $stmt->fetchAll();
        }

        if ($role === Auth::ROLE_INSTRUCTOR) {
            $stmt = $pdo->prepare($baseSql . ' WHERE cl.instructor_id = ? ORDER BY cl.id DESC');
            $stmt->execute([$uid]);
            return $stmt->fetchAll();
        }

        $stmt = $pdo->prepare(
            'SELECT cl.*, c.title AS course_title, c.code AS course_code, c.cover_color, c.thumbnail_path,
                    sg.title AS group_title, sg.code AS group_code, sg.gender AS group_gender, sg.alocom_room_url AS group_alocom_room_url,
                    t.title AS term_title, t.status AS term_status, t.start_date AS term_start, t.end_date AS term_end, t.rules_text AS term_rules,
                    COALESCE(tf.amount, 0) AS term_fee,
                    u.full_name AS instructor_name, e.status AS enrollment_status,
                    (SELECT COUNT(*) FROM sessions s WHERE s.class_id = cl.id AND s.is_published = 1) AS sessions_count,
                    (SELECT COUNT(*) FROM session_progress sp
                     INNER JOIN sessions s2 ON s2.id = sp.session_id
                     WHERE s2.class_id = cl.id AND sp.student_id = e.student_id AND sp.is_completed = 1) AS completed_sessions
             FROM enrollments e
             INNER JOIN classes cl ON cl.id = e.class_id
             INNER JOIN courses c ON c.id = cl.course_id
             LEFT JOIN study_groups sg ON sg.id = cl.study_group_id
             INNER JOIN terms t ON t.id = cl.term_id
             LEFT JOIN term_fees tf ON tf.term_id = t.id
             LEFT JOIN users u ON u.id = cl.instructor_id
             WHERE e.student_id = ? AND cl.plan_status = "published"
             ORDER BY cl.id DESC'
        );
        $stmt->execute([$uid]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $pay = FinanceService::hasStudentPaidTerm($uid, (int)$row['term_id']);
            $row['payment_status'] = $pay['status'];
            $row['is_term_paid'] = $pay['paid'];
            $prog = ExamService::checkStudentPreviousTermProgression($uid, (int)$row['course_id'], (int)$row['term_id']);
            $row['progression_eligible'] = $prog['eligible'];
            $row['progression_message'] = $prog['message'];
        }
        return $rows;
    }

    public static function saveClass(array $data): int
    {
        self::syncTermStatuses();
        $pdo = Database::getConnection();
        $id = (int)($data['id'] ?? 0);
        $courseId = (int)($data['course_id'] ?? 0);
        $studyGroupId = !empty($data['study_group_id']) ? (int)$data['study_group_id'] : null;
        $termId = (int)($data['term_id'] ?? 0);
        $instructorId = !empty($data['instructor_id']) ? (int)$data['instructor_id'] : null;
        $title = Validator::cleanString($data['title'] ?? '', 200);
        $scheduleText = Validator::cleanString($data['schedule_text'] ?? '', 200);
        $startDate = Validator::cleanString($data['start_date'] ?? '', 20) ?: null;
        $endDate = Validator::cleanString($data['end_date'] ?? '', 20) ?: null;
        $daysOfWeek = Validator::cleanString($data['days_of_week'] ?? '', 100);
        $startTime = !empty($data['start_time']) ? substr((string)$data['start_time'], 0, 5) . ':00' : null;
        $endTime = !empty($data['end_time']) ? substr((string)$data['end_time'], 0, 5) . ':00' : null;
        $capacity = max(1, (int)($data['capacity'] ?? 40));
        $status = in_array(($data['status'] ?? ''), ['upcoming', 'active', 'completed', 'archived'], true)
            ? $data['status'] : 'active';
        $planStatus = (($data['plan_status'] ?? 'published') === 'draft') ? 'draft' : 'published';

        $tStmt = $pdo->prepare('SELECT id, title, start_date, end_date, status FROM terms WHERE id = ? LIMIT 1');
        $tStmt->execute([$termId]);
        $term = $tStmt->fetch();
        if (!$term) {
            throw new RuntimeException('ترم آموزشی انتخاب‌شده یافت نشد.');
        }

        if ($id === 0 && $term['status'] === 'archived') {
            throw new RuntimeException("ترم «{$term['title']}» پایان یافته و بایگانی شده است.");
        }

        // اگر زمان شروع و پایان وارد شده باشد باید معتبر باشد
        if ($startTime !== null && $endTime !== null && $endTime <= $startTime) {
            throw new RuntimeException('ساعت پایان کلاس باید بعد از ساعت شروع باشد.');
        }

        $newDays = $daysOfWeek !== '' ? array_filter(array_map('trim', preg_split('/[,،]+/u', $daysOfWeek) ?: [])) : [];

        // قاعده ۱: در یک گروه هیچ درسی نباید موازی (دارای تداخل زمانی) باشد
        if ($studyGroupId !== null && !empty($newDays) && $startTime !== null && $endTime !== null) {
            $gCheck = $pdo->prepare(
                'SELECT id, title, days_of_week, start_time, end_time FROM classes
                 WHERE study_group_id = ? AND term_id = ? AND id != ? AND status != "archived"'
            );
            $gCheck->execute([$studyGroupId, $termId, $id]);
            foreach ($gCheck->fetchAll() as $other) {
                if (empty($other['days_of_week']) || empty($other['start_time']) || empty($other['end_time'])) {
                    continue;
                }
                $otherDays = array_filter(array_map('trim', preg_split('/[,،]+/u', (string)$other['days_of_week']) ?: []));
                $commonDays = array_intersect($newDays, $otherDays);
                if (!empty($commonDays) && $startTime < $other['end_time'] && $endTime > $other['start_time']) {
                    $dayStr = implode('، ', $commonDays);
                    throw new RuntimeException("در یک گروه هیچ درسی نمی‌تواند موازی باشد. تداخل زمانی با درس «{$other['title']}» در روز ({$dayStr}) ساعت {$other['start_time']} تا {$other['end_time']}.");
                }
            }
        }

        // قاعده ۲: جلوگیری از تداخل زمانی کلاس‌های استاد در همان ترم
        if ($instructorId !== null && !empty($newDays) && $startTime !== null && $endTime !== null) {
            $cStmt = $pdo->prepare(
                'SELECT id, title, days_of_week, start_time, end_time FROM classes
                 WHERE instructor_id = ? AND term_id = ? AND id != ? AND status != "archived"'
            );
            $cStmt->execute([$instructorId, $termId, $id]);
            foreach ($cStmt->fetchAll() as $other) {
                if (empty($other['days_of_week']) || empty($other['start_time']) || empty($other['end_time'])) {
                    continue;
                }
                $otherDays = array_filter(array_map('trim', preg_split('/[,،]+/u', (string)$other['days_of_week']) ?: []));
                $commonDays = array_intersect($newDays, $otherDays);
                if (!empty($commonDays) && $startTime < $other['end_time'] && $endTime > $other['start_time']) {
                    $dayStr = implode('، ', $commonDays);
                    throw new RuntimeException("تداخل زمانی استاد با کلاس «{$other['title']}» در روز ({$dayStr}) ساعت {$other['start_time']} تا {$other['end_time']}.");
                }
            }
        }

        $wasDraft = false;
        if ($id > 0) {
            $oldPlanStmt = $pdo->prepare('SELECT plan_status FROM classes WHERE id = ? LIMIT 1');
            $oldPlanStmt->execute([$id]);
            $wasDraft = ((string)$oldPlanStmt->fetchColumn() === 'draft');

            $stmt = $pdo->prepare(
                'UPDATE classes SET course_id = ?, study_group_id = ?, term_id = ?, instructor_id = ?, title = ?, schedule_text = ?,
                 start_date = ?, end_date = ?, days_of_week = ?, start_time = ?, end_time = ?, capacity = ?, status = ?,
                 plan_status = ?, published_at = IF(? = "published", COALESCE(published_at, NOW()), NULL) WHERE id = ?'
            );
            $stmt->execute([
                $courseId, $studyGroupId, $termId, $instructorId, $title, $scheduleText,
                $startDate, $endDate, $daysOfWeek, $startTime, $endTime, $capacity, $status,
                $planStatus, $planStatus, $id
            ]);
            $classId = $id;
        } else {
            $publishedAt = ($planStatus === 'published') ? date('Y-m-d H:i:s') : null;
            $stmt = $pdo->prepare(
                'INSERT INTO classes (course_id, study_group_id, term_id, instructor_id, title, schedule_text, start_date, end_date, days_of_week, start_time, end_time, capacity, status, plan_status, published_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $courseId, $studyGroupId, $termId, $instructorId, $title, $scheduleText,
                $startDate, $endDate, $daysOfWeek, $startTime, $endTime, $capacity, $status,
                $planStatus, $publishedAt
            ]);
            $classId = (int)$pdo->lastInsertId();
            $wasDraft = true;
        }

        if ($studyGroupId !== null && ($planStatus === 'published' || !empty($data['sync_group_students']))) {
            StudyGroupService::syncGroupToClass($studyGroupId, $classId, Auth::id());
        }

        if ($planStatus === 'published' && $wasDraft) {
            self::notifyClassPublished($classId);
        }

        return $classId;
    }

    /**
     * تایید نهایی یک درس پیش‌نویس و صدور اعلان برای اعضای گروه و استاد
     */
    public static function publishClass(int $classId): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT id, course_id, study_group_id, plan_status FROM classes WHERE id = ? LIMIT 1');
        $stmt->execute([$classId]);
        $cl = $stmt->fetch();
        if (!$cl) {
            throw new RuntimeException('درس مورد نظر یافت نشد.');
        }
        if (!Auth::canManageCourse((int)$cl['course_id'])) {
            throw new RuntimeException('مجوز تایید نهایی این درس را ندارید.');
        }

        $pdo->prepare('UPDATE classes SET plan_status = "published", published_at = NOW() WHERE id = ?')->execute([$classId]);
        if (!empty($cl['study_group_id'])) {
            StudyGroupService::syncGroupToClass((int)$cl['study_group_id'], $classId, Auth::id());
        }
        self::notifyClassPublished($classId);
    }

    /**
     * تایید نهایی همه دروس پیش‌نویس یک گروه در یک ترم و ارسال اعلان یکجا
     */
    public static function publishGroupTermClasses(int $groupId, int $termId): int
    {
        $pdo = Database::getConnection();
        $gStmt = $pdo->prepare('SELECT id, course_id, title FROM study_groups WHERE id = ? LIMIT 1');
        $gStmt->execute([$groupId]);
        $grp = $gStmt->fetch();
        if (!$grp || !Auth::canManageCourse((int)$grp['course_id'])) {
            throw new RuntimeException('گروه یافت نشد یا مجوز تایید نهایی ندارید.');
        }

        $cStmt = $pdo->prepare('SELECT id FROM classes WHERE study_group_id = ? AND term_id = ? AND plan_status = "draft"');
        $cStmt->execute([$groupId, $termId]);
        $classIds = array_map('intval', $cStmt->fetchAll(\PDO::FETCH_COLUMN));
        if (empty($classIds)) {
            throw new RuntimeException('هیچ درس پیش‌نویسی برای این گروه در ترم انتخاب‌شده وجود ندارد.');
        }

        $in = implode(',', array_fill(0, count($classIds), '?'));
        $pdo->prepare("UPDATE classes SET plan_status = 'published', published_at = NOW() WHERE id IN ({$in})")->execute($classIds);
        foreach ($classIds as $cid) {
            StudyGroupService::syncGroupToClass($groupId, $cid, Auth::id());
        }

        $tStmt = $pdo->prepare('SELECT t.title, COALESCE(tf.amount, 0) AS fee FROM terms t LEFT JOIN term_fees tf ON tf.term_id = t.id WHERE t.id = ? LIMIT 1');
        $tStmt->execute([$termId]);
        $term = $tStmt->fetch() ?: ['title' => 'ترم جدید', 'fee' => 0];
        $feeTxt = (float)$term['fee'] > 0
            ? 'هزینه ترم: ' . number_format((float)$term['fee']) . ' تومان. لطفاً جهت دسترسی به درس‌ها شهریه را پرداخت کنید.'
            : 'این ترم رایگان است و می‌توانید وارد درس‌ها شوید.';

        $sStmt = $pdo->prepare('SELECT student_id FROM study_group_students WHERE study_group_id = ?');
        $sStmt->execute([$groupId]);
        foreach ($sStmt->fetchAll(\PDO::FETCH_COLUMN) as $sid) {
            NotificationService::notify(
                (int)$sid,
                "تایید نهایی برنامه {$term['title']}",
                "برنامه درسی گروه «{$grp['title']}» شامل " . count($classIds) . " درس تایید نهایی شد. {$feeTxt}",
                'task',
                'panel.php#student_finance'
            );
        }

        return count($classIds);
    }

    private static function notifyClassPublished(int $classId): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT cl.title, cl.schedule_text, cl.study_group_id, cl.instructor_id,
                    t.title AS term_title, COALESCE(tf.amount, 0) AS fee,
                    sg.title AS group_title
             FROM classes cl
             INNER JOIN terms t ON t.id = cl.term_id
             LEFT JOIN term_fees tf ON tf.term_id = t.id
             LEFT JOIN study_groups sg ON sg.id = cl.study_group_id
             WHERE cl.id = ? LIMIT 1'
        );
        $stmt->execute([$classId]);
        $cl = $stmt->fetch();
        if (!$cl) {
            return;
        }

        if (!empty($cl['instructor_id'])) {
            NotificationService::notify(
                (int)$cl['instructor_id'],
                'تایید نهایی درس جدید',
                "درس «{$cl['title']}» در {$cl['term_title']} ({$cl['schedule_text']}) تایید نهایی و فعال شد.",
                'info',
                'panel.php#classes'
            );
        }

        if (!empty($cl['study_group_id'])) {
            $feeTxt = (float)$cl['fee'] > 0
                ? 'برای دسترسی به جلسات، هزینه ترم (' . number_format((float)$cl['fee']) . ' تومان) را پرداخت نمایید.'
                : '';
            $sStmt = $pdo->prepare('SELECT student_id FROM study_group_students WHERE study_group_id = ?');
            $sStmt->execute([(int)$cl['study_group_id']]);
            foreach ($sStmt->fetchAll(\PDO::FETCH_COLUMN) as $sid) {
                NotificationService::notify(
                    (int)$sid,
                    "انتشار برنامه درس «{$cl['title']}»",
                    "درس «{$cl['title']}» برای گروه «{$cl['group_title']}» در {$cl['term_title']} ({$cl['schedule_text']}) تایید نهایی شد. {$feeTxt}",
                    'task',
                    'panel.php#student_finance'
                );
            }
        }
    }

    public static function getClassEnrollments(int $classId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT e.*, u.full_name, u.username, u.email, u.phone
             FROM enrollments e
             INNER JOIN users u ON u.id = e.student_id
             WHERE e.class_id = ?
             ORDER BY e.enrolled_at DESC'
        );
        $stmt->execute([$classId]);
        return $stmt->fetchAll();
    }

    public static function enrollStudent(int $classId, int $studentId, string $status = 'active', ?int $approvedBy = null): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO enrollments (class_id, student_id, status, approved_by)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE status = VALUES(status), approved_by = VALUES(approved_by)'
        );
        $stmt->execute([$classId, $studentId, $status, $approvedBy]);
    }

    public static function updateEnrollmentStatus(int $enrollmentId, string $status, int $actorId): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('UPDATE enrollments SET status = ?, approved_by = ? WHERE id = ?');
        $stmt->execute([$status, $actorId, $enrollmentId]);
    }
}
