<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Validator;
use RuntimeException;

/**
 * سرویس قابلیت‌های تکمیلی آموزشی: بانک سوالات، نظرسنجی، کارنامه، برنامه هفتگی، تعطیلی جلسه و توجیه غیبت
 */
class AcademicExtrasService
{
    // ==================== بانک سوالات ====================
    public static function listQuestionBank(?int $courseId = null): array
    {
        $pdo = Database::getConnection();
        $sql = 'SELECT qb.*, c.title AS course_title, u.full_name AS author_name
                FROM question_bank qb
                INNER JOIN courses c ON c.id = qb.course_id
                LEFT JOIN users u ON u.id = qb.created_by';
        $params = [];
        if ($courseId) {
            $sql .= ' WHERE qb.course_id = ?';
            $params[] = $courseId;
        }
        $sql .= ' ORDER BY qb.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['options'] = !empty($r['options_json']) ? (json_decode($r['options_json'], true) ?: []) : [];
            $r['correct_answer'] = !empty($r['correct_answer_json']) ? (json_decode($r['correct_answer_json'], true) ?: []) : [];
        }
        return $rows;
    }

    public static function deleteBankQuestion(int $id): void
    {
        $pdo = Database::getConnection();
        $pdo->prepare('DELETE FROM question_bank WHERE id = ?')->execute([$id]);
    }

    // ==================== نظرسنجی‌ها ====================
    public static function listSurveysForStaff(): array
    {
        $pdo = Database::getConnection();
        $surveys = $pdo->query(
            'SELECT s.*,
                (SELECT COUNT(DISTINCT sr.user_id) FROM survey_responses sr WHERE sr.survey_id = s.id) AS respondents_count
             FROM surveys s ORDER BY s.id DESC'
        )->fetchAll();
        foreach ($surveys as &$s) {
            $qStmt = $pdo->prepare('SELECT * FROM survey_questions WHERE survey_id = ? ORDER BY sort_order ASC');
            $qStmt->execute([(int)$s['id']]);
            $qs = $qStmt->fetchAll();
            foreach ($qs as &$q) {
                $q['options'] = !empty($q['options_json']) ? (json_decode($q['options_json'], true) ?: []) : [];
            }
            $s['questions'] = $qs;
        }
        return $surveys;
    }

    public static function listActiveSurveysForUser(int $userId, string $role): array
    {
        $audience = $role === 'instructor' ? 'instructors' : 'students';
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            "SELECT s.*,
                (SELECT COUNT(*) FROM survey_responses sr WHERE sr.survey_id = s.id AND sr.user_id = ?) AS user_answered
             FROM surveys s
             WHERE s.is_active = 1 AND s.audience IN (?, 'both')
             ORDER BY s.id DESC"
        );
        $stmt->execute([$userId, $audience]);
        $surveys = $stmt->fetchAll();
        foreach ($surveys as &$s) {
            $qStmt = $pdo->prepare('SELECT * FROM survey_questions WHERE survey_id = ? ORDER BY sort_order ASC');
            $qStmt->execute([(int)$s['id']]);
            $qs = $qStmt->fetchAll();
            foreach ($qs as &$q) {
                $q['options'] = !empty($q['options_json']) ? (json_decode($q['options_json'], true) ?: []) : [];
            }
            $s['questions'] = $qs;
        }
        return $surveys;
    }

    public static function saveSurvey(array $data, int $actorId): int
    {
        $pdo = Database::getConnection();
        $title = Validator::cleanString($data['title'] ?? '', 200);
        $desc = Validator::cleanString($data['description'] ?? '', 600);
        $audience = in_array(($data['audience'] ?? ''), ['students', 'instructors', 'both'], true) ? $data['audience'] : 'students';
        $questions = is_array($data['questions'] ?? null) ? $data['questions'] : [];
        if ($title === '' || empty($questions)) {
            throw new RuntimeException('عنوان نظرسنجی و حداقل یک سوال الزامی است.');
        }

        $pdo->beginTransaction();
        try {
            $ins = $pdo->prepare('INSERT INTO surveys (title, description, audience, is_active, created_by) VALUES (?, ?, ?, 1, ?)');
            $ins->execute([$title, $desc, $audience, $actorId]);
            $surveyId = (int)$pdo->lastInsertId();

            $qIns = $pdo->prepare('INSERT INTO survey_questions (survey_id, question_text, question_type, options_json, sort_order) VALUES (?, ?, ?, ?, ?)');
            $ord = 1;
            foreach ($questions as $q) {
                $qText = Validator::cleanString($q['question_text'] ?? '', 500);
                if ($qText === '') {
                    continue;
                }
                $qType = in_array(($q['question_type'] ?? ''), ['text', 'single_choice', 'multi_choice'], true) ? $q['question_type'] : 'text';
                $opts = is_array($q['options'] ?? null) ? $q['options'] : [];
                $qIns->execute([$surveyId, $qText, $qType, !empty($opts) ? json_encode($opts, JSON_UNESCAPED_UNICODE) : null, $ord++]);
            }
            $pdo->commit();
            return $surveyId;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function submitSurveyResponse(int $surveyId, int $userId, array $answers): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO survey_responses (survey_id, question_id, user_id, answer_text)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE answer_text = VALUES(answer_text)'
        );
        foreach ($answers as $qid => $ans) {
            $val = is_array($ans) ? implode('، ', array_map('strval', $ans)) : (string)$ans;
            $stmt->execute([$surveyId, (int)$qid, $userId, Validator::cleanString($val, 1500)]);
        }
    }

    public static function getSurveyResults(int $surveyId): array
    {
        $pdo = Database::getConnection();
        $qStmt = $pdo->prepare('SELECT * FROM survey_questions WHERE survey_id = ? ORDER BY sort_order ASC');
        $qStmt->execute([$surveyId]);
        $questions = $qStmt->fetchAll();

        $rStmt = $pdo->prepare(
            'SELECT sr.answer_text, u.full_name
             FROM survey_responses sr INNER JOIN users u ON u.id = sr.user_id
             WHERE sr.question_id = ?'
        );
        foreach ($questions as &$q) {
            $rStmt->execute([(int)$q['id']]);
            $q['responses'] = $rStmt->fetchAll();
        }
        return $questions;
    }

    // ==================== تعطیلی جلسه و توجیه غیبت ====================
    public static function toggleSessionHeld(int $sessionId, bool $isHeld, string $reason, string $actorRole): void
    {
        $pdo = Database::getConnection();
        $session = SessionService::getById($sessionId);
        if (!$session) {
            throw new RuntimeException('جلسه یافت نشد.');
        }

        $pdo->prepare('UPDATE sessions SET is_held = ?, cancelled_by = ?, cancel_reason = ? WHERE id = ?')
            ->execute([$isHeld ? 1 : 0, $isHeld ? null : $actorRole, $isHeld ? null : Validator::cleanString($reason, 400), $sessionId]);

        if (!$isHeld) {
            $stStmt = $pdo->prepare('SELECT student_id FROM enrollments WHERE class_id = ? AND status = "active"');
            $stStmt->execute([(int)$session['class_id']]);
            foreach ($stStmt->fetchAll(\PDO::FETCH_COLUMN) as $sid) {
                NotificationService::notify(
                    (int)$sid,
                    'تعطیلی جلسه آموزشی',
                    "جلسه «{$session['title']}» از کلاس «{$session['class_title']}» لغو/تعطیل اعلام شد. دلیل: {$reason}",
                    'info'
                );
            }
        }
    }

    public static function submitJustification(int $sessionId, int $studentId, string $text): void
    {
        $pdo = Database::getConnection();
        $clean = Validator::cleanString($text, 500);
        if ($clean === '') {
            throw new RuntimeException('متن توجیه غیبت را وارد کنید.');
        }
        $pdo->prepare(
            'INSERT INTO attendances (session_id, student_id, status, justification_text, justification_status)
             VALUES (?, ?, "absent", ?, "pending")
             ON DUPLICATE KEY UPDATE justification_text = VALUES(justification_text), justification_status = "pending"'
        )->execute([$sessionId, $studentId, $clean]);
    }

    public static function reviewJustification(int $attendanceId, string $decision, string $note = ''): void
    {
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw new RuntimeException('تصمیم نامعتبر است.');
        }
        $pdo = Database::getConnection();
        $st = $pdo->prepare('SELECT student_id FROM attendances WHERE id = ? LIMIT 1');
        $st->execute([$attendanceId]);
        $studentId = (int)$st->fetchColumn();
        if ($studentId <= 0) {
            throw new RuntimeException('رکورد حضور یافت نشد.');
        }
        $newStatus = $decision === 'approved' ? 'excused' : null;
        if ($newStatus) {
            $pdo->prepare('UPDATE attendances SET status = ?, justification_status = ?, justification_note = ? WHERE id = ?')
                ->execute([$newStatus, $decision, Validator::cleanString($note, 300), $attendanceId]);
        } else {
            $pdo->prepare('UPDATE attendances SET justification_status = ?, justification_note = ? WHERE id = ?')
                ->execute([$decision, Validator::cleanString($note, 300), $attendanceId]);
        }

        NotificationService::notify(
            $studentId,
            $decision === 'approved' ? 'تایید توجیه غیبت' : 'رد توجیه غیبت',
            $decision === 'approved' ? 'درخواست توجیه غیبت شما تایید و به غیبت موجه تغییر یافت.' : ('توجیه غیبت شما رد شد. ' . $note),
            'info'
        );
    }

    // ==================== کارنامه و برنامه هفتگی ====================
    public static function getStudentReportCard(int $studentId, ?array $allowedCourseIds = null): array
    {
        $pdo = Database::getConnection();
        $courseFilter = '';
        if ($allowedCourseIds !== null) {
            if (empty($allowedCourseIds)) {
                return [];
            }
            $in = implode(',', array_map('intval', $allowedCourseIds));
            $courseFilter = " AND cl.course_id IN ({$in}) ";
        }

        $stmt = $pdo->prepare(
            "SELECT cl.id AS class_id, cl.title AS class_title, c.title AS course_title,
                    t.id AS term_id, t.title AS term_title, u.full_name AS instructor_name,
                    sg.title AS group_title, sg.current_term_number AS group_term_number,
                    (SELECT MAX(ea.percentage) FROM exam_attempts ea
                     INNER JOIN exams ex ON ex.id = ea.exam_id
                     INNER JOIN sessions s ON s.id = ex.session_id
                     WHERE s.class_id = cl.id AND ea.student_id = e.student_id AND ea.status = 'graded') AS best_exam_percentage,
                    (SELECT AVG(ea.percentage) FROM exam_attempts ea
                     INNER JOIN exams ex ON ex.id = ea.exam_id
                     INNER JOIN sessions s ON s.id = ex.session_id
                     WHERE s.class_id = cl.id AND ea.student_id = e.student_id AND ea.status = 'graded') AS avg_exam_percentage,
                    (SELECT COUNT(*) FROM exam_attempts ea
                     INNER JOIN exams ex ON ex.id = ea.exam_id
                     INNER JOIN sessions s ON s.id = ex.session_id
                     WHERE s.class_id = cl.id AND ea.student_id = e.student_id AND ea.passed = 1) AS passed_exams_count,
                    (SELECT COUNT(*) FROM sessions s4 WHERE s4.class_id = cl.id AND s4.is_published = 1) AS total_sessions_count,
                    (SELECT COUNT(*) FROM session_progress sp
                     INNER JOIN sessions s5 ON s5.id = sp.session_id
                     WHERE s5.class_id = cl.id AND sp.student_id = e.student_id AND sp.is_completed = 1) AS completed_sessions_count,
                    (SELECT SUM(CASE WHEN att.status IN ('present','excused') THEN 1 ELSE 0 END)
                     FROM attendances att INNER JOIN sessions s2 ON s2.id = att.session_id
                     WHERE s2.class_id = cl.id AND att.student_id = e.student_id) AS present_count,
                    (SELECT SUM(CASE WHEN att.status = 'absent' THEN 1 ELSE 0 END)
                     FROM attendances att INNER JOIN sessions s3 ON s3.id = att.session_id
                     WHERE s3.class_id = cl.id AND att.student_id = e.student_id) AS absent_count
             FROM enrollments e
             INNER JOIN classes cl ON cl.id = e.class_id
             INNER JOIN courses c ON c.id = cl.course_id
             INNER JOIN terms t ON t.id = cl.term_id
             LEFT JOIN study_groups sg ON sg.id = cl.study_group_id
             LEFT JOIN users u ON u.id = cl.instructor_id
             WHERE e.student_id = ? {$courseFilter}
             ORDER BY t.id DESC, cl.id DESC"
        );
        $stmt->execute([$studentId]);
        return $stmt->fetchAll();
    }

    public static function getWeeklySchedule(int $userId, string $role): array
    {
        $pdo = Database::getConnection();
        if ($role === 'instructor') {
            $stmt = $pdo->prepare(
                'SELECT cl.*, c.title AS course_title, t.title AS term_title
                 FROM classes cl
                 INNER JOIN courses c ON c.id = cl.course_id
                 INNER JOIN terms t ON t.id = cl.term_id
                 WHERE cl.instructor_id = ? AND cl.status IN ("active", "upcoming")
                 ORDER BY cl.start_time ASC, cl.id ASC'
            );
            $stmt->execute([$userId]);
            return $stmt->fetchAll();
        }
        $stmt = $pdo->prepare(
            'SELECT cl.*, c.title AS course_title, t.title AS term_title, u.full_name AS instructor_name
             FROM enrollments e
             INNER JOIN classes cl ON cl.id = e.class_id
             INNER JOIN courses c ON c.id = cl.course_id
             INNER JOIN terms t ON t.id = cl.term_id
             LEFT JOIN users u ON u.id = cl.instructor_id
             WHERE e.student_id = ? AND e.status = "active" AND cl.status IN ("active", "upcoming")
             ORDER BY cl.start_time ASC, cl.id ASC'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }
}
