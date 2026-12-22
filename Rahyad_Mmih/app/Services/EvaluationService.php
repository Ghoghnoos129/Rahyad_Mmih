<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;

/**
 * سرویس ارزیابی جامع اساتید و دانش‌پژوهان در هر ترم در حیطه‌های گوناگون
 */
class EvaluationService
{
    public static function getTermEvaluations(int $termId): array
    {
        $pdo = Database::getConnection();
        $user = Auth::user();
        $role = $user['role'] ?? '';
        $uid = (int)($user['id'] ?? 0);

        // محدودیت دسترسی معاون آموزشی به دوره‌های تحت مسئولیت خودش
        $courseFilterSql = '';
        $courseParams = [];
        if ($role === Auth::ROLE_VICE_DEAN) {
            $cIds = Auth::getViceDeanCourseIds($uid);
            if (empty($cIds)) {
                return ['instructors' => [], 'students' => [], 'summary' => []];
            }
            $in = implode(',', array_map('intval', $cIds));
            $courseFilterSql = " AND cl.course_id IN ({$in}) ";
        }

        // ۱. ارزیابی اساتید در ترم انتخاب‌شده
        $instStmt = $pdo->prepare(
            "SELECT u.id AS instructor_id, u.full_name, u.username,
                    COUNT(DISTINCT cl.id) AS classes_count,
                    COUNT(DISTINCT e.student_id) AS students_count,
                    COUNT(DISTINCT s.id) AS total_sessions,
                    COUNT(DISTINCT CASE WHEN s.is_held = 1 THEN s.id END) AS held_sessions,
                    COUNT(DISTINCT CASE WHEN att.id IS NOT NULL THEN s.id END) AS attended_sessions,
                    COUNT(DISTINCT ea.id) AS total_attempts,
                    COUNT(DISTINCT CASE WHEN ea.status = 'graded' THEN ea.id END) AS graded_attempts,
                    AVG(CASE WHEN ea.status = 'graded' THEN ea.percentage END) AS avg_student_score
             FROM classes cl
             INNER JOIN users u ON u.id = cl.instructor_id
             LEFT JOIN enrollments e ON e.class_id = cl.id AND e.status = 'active'
             LEFT JOIN sessions s ON s.class_id = cl.id
             LEFT JOIN attendances att ON att.session_id = s.id
             LEFT JOIN exams ex ON ex.session_id = s.id
             LEFT JOIN exam_attempts ea ON ea.exam_id = ex.id
             WHERE cl.term_id = ? {$courseFilterSql}
             GROUP BY u.id, u.full_name, u.username
             ORDER BY u.full_name ASC"
        );
        $instStmt->execute([$termId]);
        $instructors = [];

        foreach ($instStmt->fetchAll() as $row) {
            $totalSess = (int)$row['total_sessions'];
            $heldSess = (int)$row['held_sessions'];
            $attSess = (int)$row['attended_sessions'];
            $totAtt = (int)$row['total_attempts'];
            $gradAtt = (int)$row['graded_attempts'];

            $heldRate = $totalSess > 0 ? round(($heldSess / $totalSess) * 100, 1) : 100.0;
            $attRate = $heldSess > 0 ? round(($attSess / $heldSess) * 100, 1) : 100.0;
            $gradingRate = $totAtt > 0 ? round(($gradAtt / $totAtt) * 100, 1) : 100.0;
            $studentAvg = $row['avg_student_score'] !== null ? round((float)$row['avg_student_score'], 1) : 0.0;

            // امتیاز ترکیبی عملکرد استاد (حیطه برگزاری ۳۰٪، حضورغیاب ۲۵٪، تصحیح ۲۰٪، میانگین علمی کلاس ۲۵٪)
            $overall = round(($heldRate * 0.30) + ($attRate * 0.25) + ($gradingRate * 0.20) + ($studentAvg * 0.25), 1);

            $instructors[] = [
                'instructor_id' => (int)$row['instructor_id'],
                'full_name' => $row['full_name'],
                'username' => $row['username'],
                'classes_count' => (int)$row['classes_count'],
                'students_count' => (int)$row['students_count'],
                'total_sessions' => $totalSess,
                'held_sessions' => $heldSess,
                'held_rate' => $heldRate,
                'attendance_rate' => $attRate,
                'grading_rate' => $gradingRate,
                'student_avg_score' => $studentAvg,
                'overall_score' => $overall,
            ];
        }

        // ۲. ارزیابی دانش‌پژوهان در ترم انتخاب‌شده
        $studStmt = $pdo->prepare(
            "SELECT u.id AS student_id, u.full_name, u.username,
                    COUNT(DISTINCT cl.id) AS classes_count,
                    COUNT(DISTINCT s.id) AS total_sessions,
                    COUNT(DISTINCT CASE WHEN sp.is_completed = 1 THEN sp.session_id END) AS completed_sessions,
                    COUNT(DISTINCT att.id) AS att_records,
                    COUNT(DISTINCT CASE WHEN att.status IN ('present','excused') THEN att.id END) AS att_present,
                    COUNT(DISTINCT CASE WHEN att.status = 'late' THEN att.id END) AS att_late,
                    COUNT(DISTINCT CASE WHEN att.status = 'absent' THEN att.id END) AS att_absent,
                    COUNT(DISTINCT ea.id) AS exam_attempts_count,
                    COUNT(DISTINCT CASE WHEN ea.passed = 1 THEN ea.id END) AS exam_passed_count,
                    AVG(CASE WHEN ea.status = 'graded' THEN ea.percentage END) AS avg_exam_score
             FROM enrollments e
             INNER JOIN classes cl ON cl.id = e.class_id
             INNER JOIN users u ON u.id = e.student_id
             LEFT JOIN sessions s ON s.class_id = cl.id AND s.is_published = 1
             LEFT JOIN session_progress sp ON sp.session_id = s.id AND sp.student_id = u.id
             LEFT JOIN attendances att ON att.session_id = s.id AND att.student_id = u.id
             LEFT JOIN exams ex ON ex.session_id = s.id
             LEFT JOIN exam_attempts ea ON ea.exam_id = ex.id AND ea.student_id = u.id
             WHERE cl.term_id = ? AND e.status IN ('active','completed') {$courseFilterSql}
             GROUP BY u.id, u.full_name, u.username
             ORDER BY u.full_name ASC"
        );
        $studStmt->execute([$termId]);
        $students = [];

        foreach ($studStmt->fetchAll() as $row) {
            $totSess = (int)$row['total_sessions'];
            $compSess = (int)$row['completed_sessions'];
            $attRecs = (int)$row['att_records'];
            $attPres = (int)$row['att_present'];
            $attLate = (int)$row['att_late'];
            $exTot = (int)$row['exam_attempts_count'];
            $exPass = (int)$row['exam_passed_count'];

            $progressRate = $totSess > 0 ? round(($compSess / $totSess) * 100, 1) : 0.0;
            $attRate = $attRecs > 0 ? round((($attPres + ($attLate * 0.5)) / $attRecs) * 100, 1) : 100.0;
            $academicAvg = $row['avg_exam_score'] !== null ? round((float)$row['avg_exam_score'], 1) : 0.0;
            $passRate = $exTot > 0 ? round(($exPass / $exTot) * 100, 1) : 0.0;

            // امتیاز کل دانش‌پژوه (علمی ۴۰٪، پیشرفت جلسات ۳۰٪، حضور و غیاب ۳۰٪)
            $overall = round(($academicAvg * 0.40) + ($progressRate * 0.30) + ($attRate * 0.30), 1);

            $students[] = [
                'student_id' => (int)$row['student_id'],
                'full_name' => $row['full_name'],
                'username' => $row['username'],
                'classes_count' => (int)$row['classes_count'],
                'progress_rate' => $progressRate,
                'attendance_rate' => $attRate,
                'att_absent' => (int)$row['att_absent'],
                'academic_avg' => $academicAvg,
                'exam_pass_rate' => $passRate,
                'overall_score' => $overall,
            ];
        }

        // ۳. خلاصه شاخص‌های کل ترم برای نمودار رادار/میله‌ای
        $iCnt = count($instructors);
        $sCnt = count($students);
        $summary = [
            'instructors_count' => $iCnt,
            'students_count' => $sCnt,
            'avg_instructor_score' => $iCnt > 0 ? round(array_sum(array_column($instructors, 'overall_score')) / $iCnt, 1) : 0,
            'avg_held_rate' => $iCnt > 0 ? round(array_sum(array_column($instructors, 'held_rate')) / $iCnt, 1) : 0,
            'avg_student_score' => $sCnt > 0 ? round(array_sum(array_column($students, 'overall_score')) / $sCnt, 1) : 0,
            'avg_student_attendance' => $sCnt > 0 ? round(array_sum(array_column($students, 'attendance_rate')) / $sCnt, 1) : 0,
            'avg_student_progress' => $sCnt > 0 ? round(array_sum(array_column($students, 'progress_rate')) / $sCnt, 1) : 0,
            'avg_student_academic' => $sCnt > 0 ? round(array_sum(array_column($students, 'academic_avg')) / $sCnt, 1) : 0,
        ];

        return [
            'instructors' => $instructors,
            'students' => $students,
            'summary' => $summary,
        ];
    }
}
