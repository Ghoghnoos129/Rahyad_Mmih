<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Response;
use App\Core\Security;
use App\Core\Validator;
use App\Services\AlocomClient;
use App\Services\AttendanceService;
use App\Services\ExamService;
use App\Services\SessionService;

/**
 * کنترلر جلسات، پخش صوت، یکپارچه‌سازی الوکام، امتحانات و حضور و غیاب
 */
class LearningController
{
    public static function listSessions(): never
    {
        $classId = (int)($_GET['class_id'] ?? 0);
        if ($classId <= 0) {
            Response::error('شناسه کلاس نامعتبر است.', 422);
        }

        $user = Auth::user();
        if ($user['role'] === Auth::ROLE_STUDENT) {
            if (!Auth::isStudentEnrolledInClass((int)$user['id'], $classId)) {
                Response::error('شما در این کلاس ثبت‌نام نشده‌اید.', 403);
            }
            $pdo = Database::getConnection();
            $clStmt = $pdo->prepare('SELECT id, course_id, term_id, title, plan_status FROM classes WHERE id = ? LIMIT 1');
            $clStmt->execute([$classId]);
            $cl = $clStmt->fetch();
            if (!$cl || ($cl['plan_status'] ?? 'published') === 'draft') {
                Response::error('برنامه این درس هنوز تایید نهایی نشده است.', 403);
            }

            $pay = \App\Services\FinanceService::hasStudentPaidTerm((int)$user['id'], (int)$cl['term_id']);
            if (!$pay['paid']) {
                $msg = $pay['status'] === 'pending'
                    ? 'رسید پرداخت شهریه این ترم در انتظار تایید مدیریت است. پس از تایید، دسترسی به درس‌ها فعال می‌شود.'
                    : 'برای دسترسی به درس‌های «' . $pay['term_title'] . '» ابتدا شهریه (' . number_format($pay['fee']) . ' تومان) را از طریق درگاه پرداخت یا ارسال رسید پرداخت نمایید.';
                Response::success($msg, [
                    'sessions' => [],
                    'mode' => 'student',
                    'locked_gate' => 'payment',
                    'lock_reason' => $msg,
                    'term_id' => (int)$cl['term_id'],
                    'term_fee' => $pay['fee'],
                    'payment_status' => $pay['status'],
                    'rules_text' => $pay['rules_text'],
                ]);
            }

            $prog = ExamService::checkStudentPreviousTermProgression((int)$user['id'], (int)$cl['course_id'], (int)$cl['term_id']);
            if (!$prog['eligible']) {
                Response::success($prog['message'], [
                    'sessions' => [],
                    'mode' => 'student',
                    'locked_gate' => 'progression',
                    'lock_reason' => $prog['message'],
                    'missing_exams' => $prog['missing_exams'],
                ]);
            }

            $termDone = ExamService::hasStudentPassedAllTermExams((int)$user['id'], (int)$cl['course_id'], (int)$cl['term_id']);
            $sessions = SessionService::getClassSessionsForStudent($classId, (int)$user['id']);
            Response::success('جلسات کلاس دریافت شد.', [
                'sessions' => $sessions,
                'mode' => 'student',
                'term_completed' => $termDone['completed'],
                'term_completed_message' => $termDone['completed']
                    ? 'تبریک! شما در تمامی امتحانات این ترم قبول شده‌اید و گواهی شما به صورت خودکار صادر شده است. لطفاً منتظر اعلان شروع ترم جدید باشید.'
                    : '',
            ]);
        }

        if (!Auth::canManageClass($classId, true)) {
            Response::error('دسترسی به این کلاس مجاز نیست.', 403);
        }
        $sessions = SessionService::getClassSessionsForStaff($classId);
        Response::success('جلسات کلاس دریافت شد.', ['sessions' => $sessions, 'mode' => 'staff']);
    }

    public static function saveSession(array $input): never
    {
        $id = (int)($input['id'] ?? 0);
        $classId = (int)($input['class_id'] ?? 0);

        if ($id > 0) {
            $existing = SessionService::getById($id);
            if (!$existing) {
                Response::error('جلسه یافت نشد.', 404);
            }
            $classId = (int)$existing['class_id'];
        }

        if ($classId <= 0 || !Auth::canManageClass($classId, true)) {
            Response::error('شما مجوز مدیریت جلسات این کلاس را ندارید.', 403);
        }

        $missing = Validator::required($input, ['title' => 'عنوان جلسه']);
        if (!empty($missing)) {
            Response::error(reset($missing), 422, $missing);
        }

        $input['class_id'] = $classId;
        $sessionId = SessionService::saveSession($input);
        Security::auditLog(Auth::id(), $id > 0 ? 'session_update' : 'session_create', 'session', $sessionId);
        Response::success('جلسه آموزشی ذخیره شد.', ['id' => $sessionId]);
    }

    public static function deleteSession(array $input): never
    {
        $sessionId = (int)($input['id'] ?? 0);
        $session = SessionService::getById($sessionId);
        if (!$session || !Auth::canManageClass((int)$session['class_id'], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        SessionService::deleteSession($sessionId);
        Security::auditLog(Auth::id(), 'session_delete', 'session', $sessionId);
        Response::success('جلسه حذف شد.');
    }

    public static function uploadAudio(array $config): never
    {
        $sessionId = (int)($_POST['session_id'] ?? 0);
        $session = SessionService::getById($sessionId);
        if (!$session || !Auth::canManageClass((int)$session['class_id'], true)) {
            Response::error('شما مجوز بارگذاری صوت برای این جلسه را ندارید.', 403);
        }
        if ($session['session_type'] !== 'offline_audio') {
            Response::error('بارگذاری صوت فقط برای جلسات آفلاین است.', 422);
        }
        if (empty($_FILES['audio_file'])) {
            Response::error('فایل صوتی انتخاب نشده است.', 422);
        }

        try {
            $res = SessionService::uploadAudio($sessionId, $_FILES['audio_file'], $config['upload'] ?? []);
            Security::auditLog(Auth::id(), 'audio_upload', 'session', $sessionId, $res);
            Response::success('فایل صوتی با موفقیت بارگذاری شد.', $res);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function updateProgress(array $input): never
    {
        $user = Auth::user();
        $sessionId = (int)($input['session_id'] ?? 0);
        $access = SessionService::canUserAccessSession($sessionId);
        if (!$access['allowed']) {
            Response::error($access['reason'], 403);
        }

        $percent = (int)($input['percent'] ?? 0);
        $markComplete = !empty($input['mark_complete']);
        SessionService::updateStudentProgress($sessionId, (int)$user['id'], $percent, $markComplete);
        Response::success('پیشرفت جلسه ثبت شد.');
    }

    /**
     * ساخت یا اتصال رویداد آنلاین در پلتفرم الوکام (اتاق واحد از پیش تعریف‌شده برای هر گروه)
     */
    public static function createAlocomEvent(array $input, array $config): never
    {
        $sessionId = (int)($input['session_id'] ?? 0);
        $session = SessionService::getById($sessionId);
        if (!$session || !Auth::canManageClass((int)$session['class_id'], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        if ($session['session_type'] !== 'online_alocom') {
            Response::error('این جلسه از نوع کلاس آنلاین نیست.', 422);
        }

        // اگر گروه این درس از قبل اتاق الوکام تعریف‌شده دارد، همان اتاق واحد برای جلسه متصل می‌شود
        $grpRoomUrl = (string)($session['group_alocom_room_url'] ?? '');
        $grpEventId = (string)($session['group_alocom_event_id'] ?? '');
        $grpSlug = (string)($session['group_alocom_slug'] ?? '');
        if ($grpRoomUrl !== '' || $grpEventId !== '') {
            $pdo = Database::getConnection();
            $pdo->prepare('UPDATE sessions SET alocom_event_id = ?, alocom_slug = ?, alocom_join_url = ? WHERE id = ?')
                ->execute([$grpEventId ?: null, $grpSlug ?: null, $grpRoomUrl ?: null, $sessionId]);
            Response::success('اتاق واحد گروه در الوکام به این جلسه متصل شد.', [
                'alocom_event_id' => $grpEventId,
                'alocom_join_url' => $grpRoomUrl,
                'reused_group_room' => true,
            ]);
        }

        $client = new AlocomClient($config['alocom'] ?? []);
        $roomTitle = !empty($session['group_title'])
            ? ($session['course_title'] . ' - ' . $session['group_title'])
            : ($session['course_title'] . ' - ' . $session['title']);
        $res = $client->createEvent(
            $roomTitle,
            (int)($session['duration_minutes'] ?: 60)
        );

        if (!$res['ok']) {
            Response::error($res['message'] ?? 'خطا در ایجاد اتاق کلاس آنلاین.', 400);
        }

        $data = $res['data'];
        $eventId = (string)($data['id'] ?? ($data['uuid'] ?? ''));
        $slug = (string)($data['slug'] ?? '');
        $joinUrl = (string)($data['alocom_link'] ?? ($data['link'] ?? ''));

        $pdo = Database::getConnection();
        $upd = $pdo->prepare('UPDATE sessions SET alocom_event_id = ?, alocom_slug = ?, alocom_join_url = ? WHERE id = ?');
        $upd->execute([$eventId, $slug, $joinUrl, $sessionId]);

        // ذخیره اتاق به عنوان اتاق واحد گروه تا همه درس‌های بعدی همین گروه از آن استفاده کنند
        if (!empty($session['study_group_id'])) {
            \App\Services\StudyGroupService::setAlocomRoom((int)$session['study_group_id'], $eventId, $slug, $joinUrl);
        }

        Security::auditLog(Auth::id(), 'online_room_create', 'session', $sessionId, ['event_id' => $eventId, 'group_id' => $session['study_group_id'] ?? null]);
        Response::success('اتاق واحد گروه در الوکام ایجاد و به این جلسه متصل شد.', [
            'alocom_event_id' => $eventId,
            'alocom_join_url' => $joinUrl,
        ]);
    }

    /**
     * دریافت لینک ورود خودکار (Auto-login) به اتاق واحد گروه در الوکام و ثبت حضور
     */
    public static function joinAlocomSession(array $input, array $config): never
    {
        $sessionId = (int)($input['session_id'] ?? 0);
        $access = SessionService::canUserAccessSession($sessionId);
        if (!$access['allowed']) {
            Response::error($access['reason'], 403);
        }

        $session = $access['session'];
        if ($session['session_type'] !== 'online_alocom') {
            Response::error('این جلسه آنلاین نیست.', 422);
        }

        $user = Auth::user();
        $alocomRole = in_array($user['role'], [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN, Auth::ROLE_INSTRUCTOR], true)
            ? 'admin'
            : 'participant';

        if ($user['role'] === Auth::ROLE_STUDENT) {
            AttendanceService::recordJoinPresence($sessionId, (int)$user['id']);
        }

        // اولویت با اتاق واحد از پیش تعریف‌شده برای گروه
        $effectiveEventId = (string)($session['group_alocom_event_id'] ?: ($session['alocom_event_id'] ?? ''));
        $effectiveUrl = (string)($session['group_alocom_room_url'] ?: ($session['alocom_join_url'] ?? ''));

        if ($effectiveEventId === '') {
            if ($effectiveUrl !== '') {
                Response::success('لینک ورود به اتاق گروه آماده است.', ['join_url' => $effectiveUrl]);
            }
            Response::error('اتاق واحد الوکام برای این گروه هنوز تعریف نشده است. مدیر یا معاون باید در بخش «گروه‌های دانش‌پژوهان» اتاق الوکام گروه را ثبت کند.', 422);
        }

        $client = new AlocomClient($config['alocom'] ?? []);
        if (!$client->isConfigured()) {
            if ($effectiveUrl !== '') {
                Response::success('ورود با لینک اتاق واحد گروه انجام می‌شود.', ['join_url' => $effectiveUrl]);
            }
            Response::error('تنظیمات وب‌سرویس کلاس آنلاین پیکربندی نشده است.', 400);
        }

        $enrollRes = $client->enrollUserInEvent($effectiveEventId, $user, $alocomRole);
        if (!$enrollRes['ok']) {
            if ($effectiveUrl !== '') {
                Response::success('ورود از طریق لینک اتاق واحد گروه انجام می‌شود.', ['join_url' => $effectiveUrl]);
            }
            Response::error($enrollRes['message'] ?? 'خطا در دریافت لینک ورود به کلاس آنلاین.', 400);
        }

        $link = $enrollRes['data']['alocom_link'] ?? ($enrollRes['data']['link'] ?? $effectiveUrl);
        if ($link === '') {
            Response::error('لینک ورود از پاسخ سرور دریافت نشد.', 400);
        }

        Response::success('لینک ورود اختصاصی به اتاق واحد گروه صادر شد.', ['join_url' => $link]);
    }

    public static function getExam(): never
    {
        $sessionId = (int)($_GET['session_id'] ?? 0);
        $access = SessionService::canUserAccessSession($sessionId);
        if (!$access['allowed']) {
            Response::error($access['reason'], 403);
        }

        $isStudent = Auth::role() === Auth::ROLE_STUDENT;
        $exam = ExamService::getExamBySession($sessionId, $isStudent);

        if (!$exam && $isStudent) {
            Response::error('هنوز امتحانی برای این جلسه تعریف نشده است.', 404);
        }

        $attempts = [];
        if ($exam && $isStudent) {
            $pdo = Database::getConnection();
            $st = $pdo->prepare('SELECT * FROM exam_attempts WHERE exam_id = ? AND student_id = ? ORDER BY id DESC');
            $st->execute([(int)$exam['id'], (int)Auth::id()]);
            $attempts = $st->fetchAll();
        }

        Response::success('اطلاعات امتحان دریافت شد.', [
            'exam' => $exam,
            'my_attempts' => $attempts,
            'question_types' => ExamService::QUESTION_TYPES,
        ]);
    }

    public static function saveExam(array $input): never
    {
        $sessionId = (int)($input['session_id'] ?? 0);
        $session = SessionService::getById($sessionId);
        if (!$session || !Auth::canManageClass((int)$session['class_id'], true)) {
            Response::error('شما مجوز طراحی امتحان برای این جلسه را ندارید.', 403);
        }

        try {
            $examId = ExamService::saveExamWithQuestions($sessionId, $input, (int)Auth::id());
            Security::auditLog(Auth::id(), 'exam_save', 'exam', $examId);
            Response::success('امتحان ارزیابی و سوالات آن با موفقیت ذخیره شد.', ['exam_id' => $examId]);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function submitExam(array $input): never
    {
        $examId = (int)($input['exam_id'] ?? 0);
        $exam = ExamService::getExamById($examId);
        if (!$exam) {
            Response::error('آزمون یافت نشد.', 404);
        }

        $access = SessionService::canUserAccessSession((int)$exam['session_id']);
        if (!$access['allowed']) {
            Response::error($access['reason'], 403);
        }

        $answers = is_array($input['answers'] ?? null) ? $input['answers'] : [];
        try {
            $result = ExamService::submitAttempt($examId, (int)Auth::id(), $answers);
            Response::success('پاسخ‌های شما ثبت و ارزیابی شد.', ['result' => $result]);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function listExamAttempts(): never
    {
        $sessionId = (int)($_GET['session_id'] ?? 0);
        $session = SessionService::getById($sessionId);
        if (!$session || !Auth::canManageClass((int)$session['class_id'], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        Response::success('فهرست آزمون‌های ثبت‌شده دریافت شد.', [
            'attempts' => ExamService::listAttemptsForSession($sessionId),
        ]);
    }

    public static function getAttemptDetail(): never
    {
        $attemptId = (int)($_GET['attempt_id'] ?? 0);
        $detail = ExamService::getAttemptDetail($attemptId);
        if (!$detail) {
            Response::error('نتیجه آزمون یافت نشد.', 404);
        }
        if (!Auth::canManageClass((int)$detail['class_id'], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        Response::success('جزئیات آزمون دریافت شد.', ['attempt' => $detail]);
    }

    public static function gradeAttempt(array $input): never
    {
        $attemptId = (int)($input['attempt_id'] ?? 0);
        $detail = ExamService::getAttemptDetail($attemptId);
        if (!$detail || !Auth::canManageClass((int)$detail['class_id'], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        $grades = is_array($input['grades'] ?? null) ? $input['grades'] : [];
        $note = (string)($input['reviewer_note'] ?? '');
        $classScore = (float)($input['class_score'] ?? 0);

        try {
            $res = ExamService::gradeAttempt($attemptId, $grades, (int)Auth::id(), $note, $classScore);
            Response::success('تصحیح آزمون با موفقیت ثبت شد.', $res);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function getAttendance(): never
    {
        $sessionId = (int)($_GET['session_id'] ?? 0);
        $session = SessionService::getById($sessionId);
        if (!$session || !Auth::canManageClass((int)$session['class_id'], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        Response::success('لیست حضور و غیاب دریافت شد.', [
            'records' => AttendanceService::getSessionAttendanceList($sessionId),
            'session' => $session,
        ]);
    }

    public static function saveAttendance(array $input): never
    {
        $sessionId = (int)($input['session_id'] ?? 0);
        $session = SessionService::getById($sessionId);
        if (!$session || !Auth::canManageClass((int)$session['class_id'], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        $records = is_array($input['records'] ?? null) ? $input['records'] : [];
        AttendanceService::saveBulkAttendance($sessionId, $records, (int)Auth::id());
        Response::success('لیست حضور و غیاب با موفقیت ذخیره شد.');
    }

    public static function syncAlocomAttendance(array $input, array $config): never
    {
        $sessionId = (int)($input['session_id'] ?? 0);
        $session = SessionService::getById($sessionId);
        if (!$session || !Auth::canManageClass((int)$session['class_id'], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        try {
            $res = AttendanceService::syncFromAlocom($sessionId, (int)Auth::id(), $config['alocom'] ?? []);
            Response::success('حضور و غیاب از کلاس آنلاین همگام‌سازی شد.', $res);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 400);
        }
    }
}
