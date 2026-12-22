<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Validator;
use RuntimeException;

/**
 * موتور طراحی و برگزاری امتحانات ارزیابی (چندنوعی + سوال تشویقی + نمره کلاسی + بانک سوالات)
 */
class ExamService
{
    public const QUESTION_TYPES = [
        'mcq_single' => 'تستی تک‌گزینه‌ای',
        'mcq_multi' => 'تستی چندگزینه‌ای',
        'true_false' => 'صحیح / غلط',
        'short_text' => 'پاسخ کوتاه (کلیدواژه‌ای)',
        'descriptive' => 'تشریحی (تصحیح توسط استاد)',
    ];

    public static function getExamBySession(int $sessionId, bool $hideCorrectAnswers = false): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM exams WHERE session_id = ? LIMIT 1');
        $stmt->execute([$sessionId]);
        $exam = $stmt->fetch();
        if (!$exam) {
            return null;
        }

        $qStmt = $pdo->prepare('SELECT * FROM exam_questions WHERE exam_id = ? ORDER BY sort_order ASC, id ASC');
        $qStmt->execute([(int)$exam['id']]);
        $questions = $qStmt->fetchAll();

        foreach ($questions as &$q) {
            $q['options'] = !empty($q['options_json']) ? (json_decode($q['options_json'], true) ?: []) : [];
            if ($hideCorrectAnswers) {
                unset($q['correct_answer_json'], $q['explanation']);
            } else {
                $q['correct_answer'] = !empty($q['correct_answer_json']) ? (json_decode($q['correct_answer_json'], true) ?: []) : [];
            }
        }

        if ($hideCorrectAnswers && (int)$exam['shuffle_questions'] === 1) {
            shuffle($questions);
        }

        $exam['questions'] = $questions;
        return $exam;
    }

    public static function getExamById(int $examId): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT e.*, s.class_id, s.title AS session_title, cl.course_id, cl.instructor_id
             FROM exams e
             INNER JOIN sessions s ON s.id = e.session_id
             INNER JOIN classes cl ON cl.id = s.class_id
             WHERE e.id = ? LIMIT 1'
        );
        $stmt->execute([$examId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function saveExamWithQuestions(int $sessionId, array $data, int $actorId): int
    {
        $pdo = Database::getConnection();
        $session = SessionService::getById($sessionId);
        if (!$session) {
            throw new RuntimeException('جلسه یافت نشد.');
        }

        $title = Validator::cleanString($data['title'] ?? 'امتحان ارزیابی جلسه', 200);
        $description = trim((string)($data['description'] ?? ''));
        $passScore = max(1, min(100, (int)($data['pass_score'] ?? 60)));
        $classScoreMax = max(0.0, (float)($data['class_score_max'] ?? 0));
        $timeLimit = max(0, (int)($data['time_limit_minutes'] ?? 0));
        $maxAttempts = max(0, (int)($data['max_attempts'] ?? 0));
        $shuffle = !empty($data['shuffle_questions']) ? 1 : 0;
        $addToBank = isset($data['add_to_bank']) ? (!empty($data['add_to_bank']) ? 1 : 0) : 1;
        $isActive = isset($data['is_active']) ? (!empty($data['is_active']) ? 1 : 0) : 1;
        $questions = is_array($data['questions'] ?? null) ? $data['questions'] : [];

        $hasDescriptive = false;
        $hasObjective = false;
        foreach ($questions as $q) {
            if (($q['question_type'] ?? '') === 'descriptive') {
                $hasDescriptive = true;
            } else {
                $hasObjective = true;
            }
        }
        $gradingMode = $hasDescriptive ? ($hasObjective ? 'hybrid' : 'manual') : 'auto';

        $pdo->beginTransaction();
        try {
            $existStmt = $pdo->prepare('SELECT id FROM exams WHERE session_id = ? LIMIT 1');
            $existStmt->execute([$sessionId]);
            $examId = (int)$existStmt->fetchColumn();

            if ($examId > 0) {
                $upd = $pdo->prepare(
                    'UPDATE exams SET title = ?, description = ?, pass_score = ?, class_score_max = ?, time_limit_minutes = ?,
                     max_attempts = ?, shuffle_questions = ?, add_to_bank = ?, grading_mode = ?, is_active = ? WHERE id = ?'
                );
                $upd->execute([$title, $description, $passScore, $classScoreMax, $timeLimit, $maxAttempts, $shuffle, $addToBank, $gradingMode, $isActive, $examId]);
                $pdo->prepare('DELETE FROM exam_questions WHERE exam_id = ?')->execute([$examId]);
                if ($addToBank) {
                    $pdo->prepare('DELETE FROM question_bank WHERE exam_id = ?')->execute([$examId]);
                }
            } else {
                $ins = $pdo->prepare(
                    'INSERT INTO exams (session_id, title, description, pass_score, class_score_max, time_limit_minutes, max_attempts, shuffle_questions, add_to_bank, grading_mode, is_active, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $ins->execute([$sessionId, $title, $description, $passScore, $classScoreMax, $timeLimit, $maxAttempts, $shuffle, $addToBank, $gradingMode, $isActive, $actorId]);
                $examId = (int)$pdo->lastInsertId();
            }

            $qIns = $pdo->prepare(
                'INSERT INTO exam_questions (exam_id, sort_order, question_type, question_text, options_json, correct_answer_json, points, is_bonus, explanation)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $qbIns = $pdo->prepare(
                'INSERT INTO question_bank (course_id, exam_id, question_type, question_text, options_json, correct_answer_json, points, is_bonus, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );

            $order = 1;
            foreach ($questions as $q) {
                $qType = array_key_exists((string)($q['question_type'] ?? ''), self::QUESTION_TYPES)
                    ? $q['question_type'] : 'mcq_single';
                $qText = trim((string)($q['question_text'] ?? ''));
                if ($qText === '') {
                    continue;
                }
                $points = max(0.5, (float)($q['points'] ?? 1));
                $isBonus = !empty($q['is_bonus']) ? 1 : 0;
                $explanation = trim((string)($q['explanation'] ?? ''));
                $options = $q['options'] ?? null;
                $correct = $q['correct_answer'] ?? null;

                if ($qType === 'true_false') {
                    $options = [
                        ['id' => 'true', 'text' => 'صحیح'],
                        ['id' => 'false', 'text' => 'غلط'],
                    ];
                }

                $optionsJson = is_array($options) ? json_encode($options, JSON_UNESCAPED_UNICODE) : null;
                $correctJson = is_array($correct) ? json_encode($correct, JSON_UNESCAPED_UNICODE) : null;

                $qIns->execute([$examId, $order++, $qType, $qText, $optionsJson, $correctJson, $points, $isBonus, $explanation]);
                if ($addToBank) {
                    $qbIns->execute([(int)$session['course_id'], $examId, $qType, $qText, $optionsJson, $correctJson, $points, $isBonus, $actorId]);
                }
            }

            $pdo->commit();
            return $examId;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function submitAttempt(int $examId, int $studentId, array $submittedAnswers): array
    {
        $pdo = Database::getConnection();
        $exam = self::getExamById($examId);
        if (!$exam || !(int)$exam['is_active']) {
            throw new RuntimeException('این آزمون در حال حاضر فعال نیست.');
        }

        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM exam_attempts WHERE exam_id = ? AND student_id = ?');
        $cntStmt->execute([$examId, $studentId]);
        $prevAttempts = (int)$cntStmt->fetchColumn();
        if ((int)$exam['max_attempts'] > 0 && $prevAttempts >= (int)$exam['max_attempts']) {
            throw new RuntimeException('حداکثر تعداد دفعات مجاز شرکت در این آزمون به پایان رسیده است.');
        }

        $qStmt = $pdo->prepare('SELECT * FROM exam_questions WHERE exam_id = ? ORDER BY sort_order ASC, id ASC');
        $qStmt->execute([$examId]);
        $questions = $qStmt->fetchAll();
        if (empty($questions)) {
            throw new RuntimeException('هنوز سوالی برای این آزمون ثبت نشده است.');
        }

        $pdo->beginTransaction();
        try {
            $attIns = $pdo->prepare(
                'INSERT INTO exam_attempts (exam_id, student_id, attempt_number, started_at, submitted_at, status)
                 VALUES (?, ?, ?, NOW(), NOW(), "in_progress")'
            );
            $attIns->execute([$examId, $studentId, $prevAttempts + 1]);
            $attemptId = (int)$pdo->lastInsertId();

            $ansIns = $pdo->prepare(
                'INSERT INTO exam_answers (attempt_id, question_id, answer_json, is_correct, points_awarded)
                 VALUES (?, ?, ?, ?, ?)'
            );

            $regularTotal = 0.0;
            $regularObtained = 0.0;
            $bonusObtained = 0.0;
            $needsManualReview = false;

            foreach ($questions as $q) {
                $qid = (int)$q['id'];
                $qPoints = (float)$q['points'];
                $isBonus = (int)($q['is_bonus'] ?? 0) === 1;
                if (!$isBonus) {
                    $regularTotal += $qPoints;
                }

                $userAns = $submittedAnswers[(string)$qid] ?? ($submittedAnswers[$qid] ?? null);
                $correctData = !empty($q['correct_answer_json']) ? (json_decode($q['correct_answer_json'], true) ?: []) : [];

                $isCorrect = null;
                $awarded = 0.0;

                switch ($q['question_type']) {
                    case 'mcq_single':
                    case 'true_false':
                        $expected = (string)($correctData['correct'] ?? '');
                        $given = is_string($userAns) ? trim($userAns) : '';
                        $isCorrect = ($expected !== '' && $given === $expected) ? 1 : 0;
                        $awarded = $isCorrect ? $qPoints : 0.0;
                        break;

                    case 'mcq_multi':
                        $expectedArr = array_values(array_map('strval', (array)($correctData['correct'] ?? [])));
                        $givenArr = array_values(array_map('strval', is_array($userAns) ? $userAns : []));
                        sort($expectedArr);
                        sort($givenArr);
                        $isCorrect = (!empty($expectedArr) && $expectedArr === $givenArr) ? 1 : 0;
                        $awarded = $isCorrect ? $qPoints : 0.0;
                        break;

                    case 'short_text':
                        $keywords = array_map(
                            fn($k) => mb_strtolower(trim((string)$k), 'UTF-8'),
                            (array)($correctData['keywords'] ?? [])
                        );
                        $givenText = mb_strtolower(trim((string)$userAns), 'UTF-8');
                        $matched = false;
                        foreach ($keywords as $kw) {
                            if ($kw !== '' && mb_strpos($givenText, $kw) !== false) {
                                $matched = true;
                                break;
                            }
                        }
                        $isCorrect = $matched ? 1 : 0;
                        $awarded = $matched ? $qPoints : 0.0;
                        break;

                    case 'descriptive':
                        $needsManualReview = true;
                        $isCorrect = null;
                        $awarded = 0.0;
                        break;
                }

                if ($isBonus) {
                    $bonusObtained += $awarded;
                } else {
                    $regularObtained += $awarded;
                }

                $ansIns->execute([
                    $attemptId,
                    $qid,
                    json_encode($userAns, JSON_UNESCAPED_UNICODE),
                    $isCorrect,
                    $awarded,
                ]);
            }

            // قاعده سوال تشویقی: حداکثر تا پر کردن سقف سوالات اصلی
            $appliedBonus = min($bonusObtained, max(0.0, $regularTotal - $regularObtained));
            $obtainedPoints = $regularObtained + $appliedBonus;
            $totalPoints = $regularTotal > 0 ? $regularTotal : 1.0;

            $percentage = round(($obtainedPoints / $totalPoints) * 100, 2);
            $status = $needsManualReview ? 'pending_review' : 'graded';
            $passed = (!$needsManualReview && $percentage >= (float)$exam['pass_score']) ? 1 : 0;

            $upd = $pdo->prepare(
                'UPDATE exam_attempts SET score_obtained = ?, bonus_score = ?, score_total = ?, percentage = ?, passed = ?, status = ? WHERE id = ?'
            );
            $upd->execute([$obtainedPoints, $appliedBonus, $totalPoints, $percentage, $passed, $status, $attemptId]);

            if ($passed === 1) {
                SessionService::updateStudentProgress((int)$exam['session_id'], $studentId, 100, true);
            }

            $pdo->commit();

            $autoCert = null;
            if ($passed === 1) {
                try {
                    $autoCert = CertificateService::autoIssueIfTermCompleted($studentId, (int)$exam['session_id']);
                } catch (\Throwable $e) {
                }
            }

            return [
                'attempt_id' => $attemptId,
                'status' => $status,
                'score_obtained' => $obtainedPoints,
                'bonus_score' => $appliedBonus,
                'score_total' => $totalPoints,
                'percentage' => $percentage,
                'pass_score' => (int)$exam['pass_score'],
                'passed' => $passed === 1,
                'needs_manual_review' => $needsManualReview,
                'auto_certificate' => $autoCert,
            ];
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function listAttemptsForSession(int $sessionId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT ea.*, u.full_name AS student_name, u.username AS student_username, ex.pass_score, ex.class_score_max
             FROM exam_attempts ea
             INNER JOIN exams ex ON ex.id = ea.exam_id
             INNER JOIN users u ON u.id = ea.student_id
             WHERE ex.session_id = ?
             ORDER BY ea.submitted_at DESC, ea.id DESC'
        );
        $stmt->execute([$sessionId]);
        return $stmt->fetchAll();
    }

    public static function getAttemptDetail(int $attemptId): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT ea.*, ex.session_id, ex.title AS exam_title, ex.pass_score, ex.class_score_max,
                    s.class_id, cl.course_id, cl.instructor_id, u.full_name AS student_name
             FROM exam_attempts ea
             INNER JOIN exams ex ON ex.id = ea.exam_id
             INNER JOIN sessions s ON s.id = ex.session_id
             INNER JOIN classes cl ON cl.id = s.class_id
             INNER JOIN users u ON u.id = ea.student_id
             WHERE ea.id = ? LIMIT 1'
        );
        $stmt->execute([$attemptId]);
        $attempt = $stmt->fetch();
        if (!$attempt) {
            return null;
        }

        $aStmt = $pdo->prepare(
            'SELECT ans.*, q.question_type, q.question_text, q.options_json, q.correct_answer_json, q.points AS max_points, q.is_bonus
             FROM exam_answers ans
             INNER JOIN exam_questions q ON q.id = ans.question_id
             WHERE ans.attempt_id = ?
             ORDER BY q.sort_order ASC, q.id ASC'
        );
        $aStmt->execute([$attemptId]);
        $answers = $aStmt->fetchAll();
        foreach ($answers as &$a) {
            $a['student_answer'] = json_decode((string)$a['answer_json'], true);
            $a['options'] = !empty($a['options_json']) ? json_decode($a['options_json'], true) : [];
        }
        $attempt['answers'] = $answers;
        return $attempt;
    }

    public static function gradeAttempt(int $attemptId, array $grades, int $reviewerId, string $note = '', float $classScore = 0.0): array
    {
        $pdo = Database::getConnection();
        $attempt = self::getAttemptDetail($attemptId);
        if (!$attempt) {
            throw new RuntimeException('آزمون یافت نشد.');
        }

        $classScoreMax = (float)($attempt['class_score_max'] ?? 0);
        $classScore = $classScoreMax > 0 ? min($classScoreMax, max(0.0, $classScore)) : 0.0;

        $pdo->beginTransaction();
        try {
            $updAns = $pdo->prepare(
                'UPDATE exam_answers SET points_awarded = ?, is_correct = ?, grader_comment = ? WHERE id = ? AND attempt_id = ?'
            );
            foreach ($grades as $answerId => $gradeInfo) {
                $pts = max(0.0, (float)($gradeInfo['points'] ?? 0));
                $comment = Validator::cleanString($gradeInfo['comment'] ?? '', 500);
                $isOk = $pts > 0 ? 1 : 0;
                $updAns->execute([$pts, $isOk, $comment, (int)$answerId, $attemptId]);
            }

            $sumStmt = $pdo->prepare(
                'SELECT COALESCE(SUM(CASE WHEN q.is_bonus = 0 THEN ans.points_awarded ELSE 0 END), 0) AS reg_obtained,
                        COALESCE(SUM(CASE WHEN q.is_bonus = 1 THEN ans.points_awarded ELSE 0 END), 0) AS bonus_obtained,
                        COALESCE(SUM(CASE WHEN q.is_bonus = 0 THEN q.points ELSE 0 END), 0) AS reg_total
                 FROM exam_answers ans
                 INNER JOIN exam_questions q ON q.id = ans.question_id
                 WHERE ans.attempt_id = ?'
            );
            $sumStmt->execute([$attemptId]);
            $sums = $sumStmt->fetch();

            $regObt = (float)($sums['reg_obtained'] ?? 0);
            $regTot = (float)($sums['reg_total'] ?? 0);
            $appliedBonus = min((float)($sums['bonus_obtained'] ?? 0), max(0.0, $regTot - $regObt));

            $obtained = $regObt + $appliedBonus + $classScore;
            $total = $regTot + $classScoreMax;
            $percentage = $total > 0 ? round(($obtained / $total) * 100, 2) : 0.0;
            $passed = ($percentage >= (float)$attempt['pass_score']) ? 1 : 0;

            $updAtt = $pdo->prepare(
                'UPDATE exam_attempts SET score_obtained = ?, bonus_score = ?, class_score = ?, score_total = ?, percentage = ?, passed = ?, status = "graded", reviewer_id = ?, reviewer_note = ? WHERE id = ?'
            );
            $updAtt->execute([$obtained, $appliedBonus, $classScore, $total, $percentage, $passed, $reviewerId, Validator::cleanString($note, 1000), $attemptId]);

            if ($passed === 1) {
                SessionService::updateStudentProgress((int)$attempt['session_id'], (int)$attempt['student_id'], 100, true);
            }

            NotificationService::notify(
                (int)$attempt['student_id'],
                'تصحیح آزمون انجام شد',
                "آزمون «{$attempt['exam_title']}» با نمره {$percentage}٪ تصحیح شد.",
                'info'
            );

            $pdo->commit();

            $autoCert = null;
            if ($passed === 1) {
                try {
                    $autoCert = CertificateService::autoIssueIfTermCompleted((int)$attempt['student_id'], (int)$attempt['session_id']);
                } catch (\Throwable $e) {
                }
            }

            return ['percentage' => $percentage, 'passed' => $passed === 1, 'auto_certificate' => $autoCert];
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * بررسی قبولی دانش‌پژوه در تمامی امتحانات فعال یک دوره در یک ترم مشخص
     */
    public static function hasStudentPassedAllTermExams(int $studentId, int $courseId, int $termId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT ex.id, ex.title,
                    (SELECT MAX(ea.passed) FROM exam_attempts ea WHERE ea.exam_id = ex.id AND ea.student_id = ?) AS passed,
                    (SELECT MAX(ea.percentage) FROM exam_attempts ea WHERE ea.exam_id = ex.id AND ea.student_id = ? AND ea.status = "graded") AS best_pct
             FROM exams ex
             INNER JOIN sessions s ON s.id = ex.session_id
             INNER JOIN classes cl ON cl.id = s.class_id
             INNER JOIN enrollments e ON e.class_id = cl.id AND e.student_id = ?
             WHERE cl.course_id = ? AND cl.term_id = ? AND cl.plan_status = "published" AND ex.is_active = 1'
        );
        $stmt->execute([$studentId, $studentId, $studentId, $courseId, $termId]);
        $exams = $stmt->fetchAll();
        if (empty($exams)) {
            return ['has_exams' => false, 'completed' => false, 'total' => 0, 'passed_count' => 0, 'missing' => [], 'avg_percentage' => 0.0];
        }

        $missing = [];
        $passedCount = 0;
        $pctSum = 0.0;
        foreach ($exams as $ex) {
            if ((int)($ex['passed'] ?? 0) === 1) {
                $passedCount++;
                $pctSum += (float)($ex['best_pct'] ?? 0);
            } else {
                $missing[] = (string)$ex['title'];
            }
        }
        $avg = $passedCount > 0 ? round($pctSum / $passedCount, 2) : 0.0;

        return [
            'has_exams' => true,
            'completed' => empty($missing),
            'total' => count($exams),
            'passed_count' => $passedCount,
            'missing' => $missing,
            'avg_percentage' => $avg,
        ];
    }

    /**
     * بررسی شرط قبولی در تمامی امتحانات ترم قبلی برای اجازه حضور در کلاس‌های ترم جدید همان دوره
     */
    public static function checkStudentPreviousTermProgression(int $studentId, int $courseId, int $targetTermId): array
    {
        $pdo = Database::getConnection();
        $prevStmt = $pdo->prepare(
            'SELECT DISTINCT cl.term_id, t.title AS term_title
             FROM enrollments e
             INNER JOIN classes cl ON cl.id = e.class_id
             INNER JOIN terms t ON t.id = cl.term_id
             WHERE e.student_id = ? AND cl.course_id = ? AND cl.term_id < ? AND cl.plan_status = "published"
             ORDER BY cl.term_id ASC'
        );
        $prevStmt->execute([$studentId, $courseId, $targetTermId]);
        $prevTerms = $prevStmt->fetchAll();

        $allMissing = [];
        foreach ($prevTerms as $pt) {
            $res = self::hasStudentPassedAllTermExams($studentId, $courseId, (int)$pt['term_id']);
            if ($res['has_exams'] && !$res['completed']) {
                foreach ($res['missing'] as $exTitle) {
                    $allMissing[] = $pt['term_title'] . ': ' . $exTitle;
                }
            }
        }

        if (!empty($allMissing)) {
            $listStr = implode('، ', array_slice($allMissing, 0, 5));
            return [
                'eligible' => false,
                'missing_exams' => $allMissing,
                'message' => "برای شرکت در کلاس‌های این ترم ابتدا باید در تمامی امتحانات ترم قبل قبول شوید. امتحانات باقی‌مانده: {$listStr}",
            ];
        }

        return ['eligible' => true, 'missing_exams' => [], 'message' => ''];
    }
}
