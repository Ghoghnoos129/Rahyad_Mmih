<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Response;
use App\Core\Security;
use App\Core\Theme;
use App\Core\Validator;
use App\Services\AcademicExtrasService;
use App\Services\BackupService;
use App\Services\CertificateService;
use App\Services\ClassService;
use App\Services\CommentService;
use App\Services\EvaluationService;
use App\Services\ExcelService;
use App\Services\FinanceService;
use App\Services\MediaService;
use App\Services\NotificationService;
use App\Services\SessionService;
use App\Services\SettingsService;
use App\Services\StudyGroupService;
use App\Services\SystemToolsService;
use App\Services\TicketService;

/**
 * کنترلر امکانات پیشرفته نسخه ۰.۳.۰.۰:
 * پالت رنگی و پروفایل، اکسل گروهی، امور مالی و کاردکس استاد، اعلانات، بانک سوالات، نظرسنجی، کارنامه، برنامه هفتگی
 */
class ExtrasController
{
    // ==================== پروفایل شخصی و پالت رنگی هر کاربر ====================
    public static function getProfile(): never
    {
        $user = Auth::user();
        Response::success('اطلاعات پروفایل دریافت شد.', [
            'user' => $user,
        ]);
    }

    public static function saveProfile(array $input): never
    {
        $user = Auth::user();
        $uid = (int)$user['id'];
        $pdo = Database::getConnection();

        $fullName = Validator::cleanString($input['full_name'] ?? $user['full_name'], 140);
        $phone = Validator::cleanString($input['phone'] ?? ($user['phone'] ?? ''), 24) ?: null;
        $email = Validator::cleanString($input['email'] ?? ($user['email'] ?? ''), 160) ?: null;
        $bio = trim((string)($input['bio'] ?? ($user['bio'] ?? ''))) ?: null;
        $theme = 'navy_gold';
        $uiMode = in_array(($input['ui_mode'] ?? ''), ['simple', 'modern'], true)
            ? (string)$input['ui_mode'] : ($user['ui_mode'] ?? 'simple');
        $dashPrefs = $user['dashboard_prefs'] ?? null;
        if (array_key_exists('dashboard_prefs', $input)) {
            $dashPrefs = is_array($input['dashboard_prefs'])
                ? (string)json_encode($input['dashboard_prefs'], JSON_UNESCAPED_UNICODE)
                : trim((string)$input['dashboard_prefs']);
        }
        $alsoTeacher = ($user['role'] === Auth::ROLE_ADMIN && array_key_exists('also_teacher', $input))
            ? (!empty($input['also_teacher']) ? 1 : 0)
            : (int)($user['also_teacher'] ?? 0);
        $avatarPath = Validator::cleanString($input['avatar_path'] ?? '', 255) ?: null;
        $newPassword = (string)($input['new_password'] ?? '');

        // نام کاربری: یکتا، فقط انگلیسی/عدد، با تبدیل ارقام فارسی به انگلیسی
        $username = (string)$user['username'];
        if (array_key_exists('username', $input) && trim((string)$input['username']) !== '') {
            $rawUsername = (string)$input['username'];
            if (Validator::containsNonLatinUsernameChars($rawUsername)) {
                Response::error('نام کاربری فقط باید شامل حروف انگلیسی و اعداد باشد (حروف فارسی مجاز نیست).', 422);
            }
            $normUsername = Validator::normalizeUsername($rawUsername);
            if (!Validator::isValidUsername($normUsername)) {
                Response::error('نام کاربری باید ۴ تا ۳۲ کاراکتر و فقط شامل حروف انگلیسی و اعداد باشد.', 422);
            }
            if (strtolower($normUsername) !== strtolower($username)) {
                $dupStmt = $pdo->prepare('SELECT id FROM users WHERE LOWER(username) = LOWER(?) AND id != ? LIMIT 1');
                $dupStmt->execute([$normUsername, $uid]);
                if ($dupStmt->fetchColumn()) {
                    Response::error('این نام کاربری قبلاً در سامانه ثبت شده است و قابل تغییر نیست.', 409);
                }
            }
            $username = $normUsername;
        }

        if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::error('فرمت ایمیل معتبر نیست.', 422);
        }

        // جنسیت: اگر قبلاً تعیین شده، به هیچ وجه قابل تغییر نیست
        $existingGender = ($user['gender'] ?? null) ?: null;
        $finalGender = $existingGender;
        if (array_key_exists('gender', $input) && trim((string)$input['gender']) !== '') {
            $reqGender = trim((string)$input['gender']);
            if ($existingGender !== null && $reqGender !== $existingGender) {
                Response::error('جنسیت پس از ثبت‌نام قابل تغییر نیست.', 422);
            }
            if ($existingGender === null && in_array($reqGender, ['male', 'female'], true)) {
                $finalGender = $reqGender;
            }
        }

        if ($newPassword !== '') {
            if (mb_strlen($newPassword) < 6) {
                Response::error('رمز عبور جدید باید حداقل ۶ کاراکتر باشد.', 422);
            }
            $hash = password_hash($newPassword, PASSWORD_BCRYPT);
            $pdo->prepare(
                'UPDATE users SET username = ?, full_name = ?, gender = ?, phone = ?, email = ?, bio = ?, color_theme = ?, ui_mode = ?, dashboard_prefs = ?, also_teacher = ?, avatar_path = COALESCE(?, avatar_path), password_hash = ? WHERE id = ?'
            )->execute([$username, $fullName, $finalGender, $phone, $email, $bio, $theme, $uiMode, $dashPrefs, $alsoTeacher, $avatarPath, $hash, $uid]);
        } else {
            $pdo->prepare(
                'UPDATE users SET username = ?, full_name = ?, gender = ?, phone = ?, email = ?, bio = ?, color_theme = ?, ui_mode = ?, dashboard_prefs = ?, also_teacher = ?, avatar_path = COALESCE(?, avatar_path) WHERE id = ?'
            )->execute([$username, $fullName, $finalGender, $phone, $email, $bio, $theme, $uiMode, $dashPrefs, $alsoTeacher, $avatarPath, $uid]);
        }

        Response::success('تنظیمات پروفایل و ظاهر کاربری شما ذخیره شد.', [
            'username' => $username,
            'gender' => $finalGender,
            'color_theme' => $theme,
            'ui_mode' => $uiMode,
            'palette' => Theme::getPalette($theme),
        ]);
    }

    public static function uploadAvatar(array $config): never
    {
        if (empty($_FILES['image_file'])) {
            Response::error('تصویر پروفایل انتخاب نشده است.', 422);
        }
        try {
            $url = MediaService::uploadImage($_FILES['image_file'], $config['upload'] ?? [], 'avatar');
            $pdo = Database::getConnection();
            $pdo->prepare('UPDATE users SET avatar_path = ? WHERE id = ?')->execute([$url, Auth::id()]);
            Response::success('تصویر پروفایل به‌روزرسانی شد.', ['url' => $url]);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    // ==================== ورود گروهی از اکسل ====================
    public static function importUsersExcel(): never
    {
        $actor = Auth::user();
        if (!in_array($actor['role'], [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN], true)) {
            Response::error('شما مجوز ورود گروهی کاربران را ندارید.', 403);
        }
        if (empty($_FILES['excel_file']) || ($_FILES['excel_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Response::error('لطفاً فایل اکسل (.xlsx یا .csv) را انتخاب کنید.', 422);
        }

        $targetRole = (string)($_POST['target_role'] ?? 'student');
        $enrollClassId = !empty($_POST['enroll_class_id']) ? (int)$_POST['enroll_class_id'] : null;

        if ($enrollClassId !== null && !Auth::canManageClass($enrollClassId, false)) {
            Response::error('مجوز ثبت‌نام در کلاس انتخاب‌شده را ندارید.', 403);
        }

        try {
            $res = ExcelService::importUsers(
                $_FILES['excel_file']['tmp_name'],
                (string)$_FILES['excel_file']['name'],
                $targetRole,
                $enrollClassId,
                (int)$actor['id']
            );
            Security::auditLog((int)$actor['id'], 'excel_import_users', 'user', null, $res);
            Response::success("ورود گروهی انجام شد: {$res['imported']} کاربر ثبت و {$res['skipped']} ردیف رد شد.", $res);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    // ==================== بایگانی ترم پایان‌یافته ====================
    public static function archiveTerm(array $input): never
    {
        if (!Auth::isAdmin()) {
            Response::error('فقط مدیریت مجاز به بایگانی ترم است.', 403);
        }
        $termId = (int)($input['term_id'] ?? 0);
        if ($termId <= 0) {
            Response::error('شناسه ترم نامعتبر است.', 422);
        }
        ClassService::archiveTerm($termId);
        Security::auditLog(Auth::id(), 'term_archive', 'term', $termId);
        Response::success('ترم و کلاس‌های مرتبط با آن بایگانی شدند.');
    }

    // ==================== امور مالی و کاردکس استاد ====================
    public static function listTeacherFinances(): never
    {
        $role = Auth::role();
        if ($role === Auth::ROLE_INSTRUCTOR) {
            Response::success('کاردکس مالی دریافت شد.', [
                'kardex' => FinanceService::getInstructorKardex((int)Auth::id()),
                'mode' => 'instructor',
            ]);
        }
        if (!Auth::isAdmin($role)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        $termId = !empty($_GET['term_id']) ? (int)$_GET['term_id'] : null;
        Response::success('گزارش امور مالی اساتید دریافت شد.', [
            'finances' => FinanceService::listTeacherFinances($termId),
            'rate_per_session' => SettingsService::get('teacher_rate_per_session', '0'),
            'bonus_per_session' => SettingsService::get('teacher_bonus_per_session', '0'),
            'mode' => 'admin',
        ]);
    }

    public static function calculateTeacherFinances(array $input): never
    {
        if (!Auth::isAdmin()) {
            Response::error('فقط مدیریت مجاز به محاسبه دستمزد اساتید است.', 403);
        }
        $termId = (int)($input['term_id'] ?? 0);
        if ($termId <= 0) {
            Response::error('ترم انتخاب نشده است.', 422);
        }
        $rate = max(0.0, (float)($input['rate_per_session'] ?? 0));
        $bonus = max(0.0, (float)($input['bonus_per_session'] ?? 0));
        $rows = FinanceService::calculateTermTeacherFinances($termId, $rate, $bonus);
        Security::auditLog(Auth::id(), 'teacher_finance_calc', 'term', $termId);
        Response::success('دستمزد اساتید بر اساس تعداد جلسات برگزارشده محاسبه شد.', ['finances' => $rows]);
    }

    public static function approveTeacherFinance(array $input): never
    {
        if (!Auth::isAdmin()) {
            Response::error('فقط مدیریت مجاز به تایید کاردکس استاد است.', 403);
        }
        $id = (int)($input['id'] ?? 0);
        $approve = !empty($input['approve']);
        try {
            FinanceService::updateAndApproveFinance($id, $input, (int)Auth::id(), $approve);
            Security::auditLog(Auth::id(), $approve ? 'teacher_finance_approve' : 'teacher_finance_unapprove', 'teacher_finance', $id);
            Response::success($approve ? 'صورت‌حساب تایید و در کاردکس استاد منتشر شد.' : 'نمایش در کاردکس استاد لغو و تغییرات ذخیره شد.');
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    // ==================== امور مالی دانش‌پژوهان (شهریه، تخفیف، پرداخت) ====================
    public static function getStudentFinanceOverview(): never
    {
        $user = Auth::user();
        if ($user['role'] === Auth::ROLE_STUDENT) {
            Response::success('اطلاعات مالی دریافت شد.', [
                'term_fees' => FinanceService::listTermFees(),
                'payments' => FinanceService::listPayments((int)$user['id']),
                'mode' => 'student',
            ]);
        }
        if (!in_array($user['role'], [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        Response::success('مدیریت شهریه و تخفیف‌ها دریافت شد.', [
            'term_fees' => FinanceService::listTermFees(),
            'discounts' => FinanceService::listDiscountCodes(),
            'payments' => FinanceService::listPayments(null),
            'mode' => 'staff',
        ]);
    }

    public static function saveTermFee(array $input): never
    {
        if (!Auth::isAdmin()) {
            Response::error('فقط مدیریت مجاز به تعیین شهریه است.', 403);
        }
        FinanceService::setTermFee((int)($input['term_id'] ?? 0), (float)($input['amount'] ?? 0));
        Response::success('شهریه ترم ذخیره شد.');
    }

    public static function saveDiscountCode(array $input): never
    {
        if (!Auth::isAdmin()) {
            Response::error('فقط مدیریت مجاز به تعریف کد تخفیف است.', 403);
        }
        try {
            FinanceService::saveDiscountCode($input, (int)Auth::id());
            Response::success('کد تخفیف ایجاد شد.');
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function submitPayment(array $input, array $config): never
    {
        if (Auth::role() !== Auth::ROLE_STUDENT) {
            Response::error('فقط دانش‌پژوهان می‌توانند فیش ثبت کنند.', 403);
        }
        $termId = (int)($_POST['term_id'] ?? ($input['term_id'] ?? 0));
        $discountCode = (string)($_POST['discount_code'] ?? ($input['discount_code'] ?? ''));
        $note = (string)($_POST['receipt_note'] ?? ($input['receipt_note'] ?? ''));

        $receiptUrl = '';
        if (!empty($_FILES['receipt_image']) && ($_FILES['receipt_image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $receiptUrl = MediaService::uploadImage($_FILES['receipt_image'], $config['upload'] ?? [], 'receipt');
        }

        try {
            FinanceService::submitStudentPayment((int)Auth::id(), $termId, $discountCode, $receiptUrl, $note);
            Response::success('فیش پرداخت با موفقیت ثبت و برای تایید ارسال شد.');
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function reviewPayment(array $input): never
    {
        if (!in_array(Auth::role(), [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        try {
            FinanceService::reviewPayment(
                (int)($input['payment_id'] ?? 0),
                (string)($input['status'] ?? ''),
                (int)Auth::id(),
                (string)($input['reject_reason'] ?? '')
            );
            Response::success('وضعیت فیش پرداخت بروزرسانی شد.');
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    // ==================== اعلانات و اطلاعیه گروهی ====================
    public static function listNotifications(): never
    {
        $res = NotificationService::listForUser((int)Auth::id());
        Response::success('اعلانات دریافت شد.', $res);
    }

    public static function markNotificationsRead(): never
    {
        NotificationService::markAllRead((int)Auth::id());
        Response::success('همه اعلانات خوانده شد.');
    }

    public static function sendBroadcast(array $input): never
    {
        if (!in_array(Auth::role(), [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        $missing = Validator::required($input, ['title' => 'عنوان اطلاعیه', 'message' => 'متن پیام']);
        if (!empty($missing)) {
            Response::error(reset($missing), 422, $missing);
        }
        $courseId = !empty($input['course_id']) ? (int)$input['course_id'] : null;
        if (Auth::role() === Auth::ROLE_VICE_DEAN) {
            if (!$courseId || !Auth::canManageCourse($courseId)) {
                Response::error('معاون آموزشی باید دوره تحت مدیریت خود را انتخاب کند.', 403);
            }
        }
        $count = NotificationService::broadcast((string)($input['audience'] ?? 'students'), $input['title'], $input['message'], $courseId);
        Response::success("اطلاعیه برای {$count} کاربر ارسال شد.");
    }

    // ==================== بانک سوالات، نظرسنجی، کارنامه، برنامه هفتگی، تعطیلی و توجیه ====================
    public static function listQuestionBank(): never
    {
        $role = Auth::role();
        if ($role === Auth::ROLE_INSTRUCTOR && SettingsService::get('question_bank_visible_instructors', '1') !== '1') {
            Response::error('دسترسی به بانک سوالات برای اساتید غیرفعال شده است.', 403);
        }
        if ($role === Auth::ROLE_STUDENT && SettingsService::get('question_bank_visible_students', '1') !== '1') {
            Response::error('دسترسی به بانک سوالات برای دانش‌پژوهان غیرفعال شده است.', 403);
        }
        $courseId = !empty($_GET['course_id']) ? (int)$_GET['course_id'] : null;
        Response::success('بانک سوالات دریافت شد.', ['items' => AcademicExtrasService::listQuestionBank($courseId)]);
    }

    public static function deleteBankQuestion(array $input): never
    {
        if (!Auth::isAdmin()) {
            Response::error('فقط مدیریت مجاز به حذف سوال از بانک است.', 403);
        }
        AcademicExtrasService::deleteBankQuestion((int)($input['id'] ?? 0));
        Response::success('سوال از بانک حذف شد.');
    }

    public static function listSurveys(): never
    {
        $user = Auth::user();
        if (in_array($user['role'], [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN], true)) {
            Response::success('نظرسنجی‌ها دریافت شد.', ['surveys' => AcademicExtrasService::listSurveysForStaff(), 'mode' => 'staff']);
        }
        Response::success('نظرسنجی‌های فعال دریافت شد.', [
            'surveys' => AcademicExtrasService::listActiveSurveysForUser((int)$user['id'], $user['role']),
            'mode' => 'user',
        ]);
    }

    public static function saveSurvey(array $input): never
    {
        if (!in_array(Auth::role(), [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        try {
            $id = AcademicExtrasService::saveSurvey($input, (int)Auth::id());
            Response::success('نظرسنجی ایجاد شد.', ['id' => $id]);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function submitSurvey(array $input): never
    {
        $surveyId = (int)($input['survey_id'] ?? 0);
        $answers = is_array($input['answers'] ?? null) ? $input['answers'] : [];
        AcademicExtrasService::submitSurveyResponse($surveyId, (int)Auth::id(), $answers);
        Response::success('پاسخ‌های نظرسنجی شما ثبت شد.');
    }

    public static function surveyResults(): never
    {
        if (!in_array(Auth::role(), [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        $surveyId = (int)($_GET['survey_id'] ?? 0);
        Response::success('نتایج نظرسنجی دریافت شد.', ['questions' => AcademicExtrasService::getSurveyResults($surveyId)]);
    }

    public static function toggleSessionHeld(array $input): never
    {
        $sessionId = (int)($input['session_id'] ?? 0);
        $session = SessionService::getById($sessionId);
        if (!$session || !Auth::canManageClass((int)$session['class_id'], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        $isHeld = !empty($input['is_held']);
        $reason = (string)($input['reason'] ?? '');
        AcademicExtrasService::toggleSessionHeld($sessionId, $isHeld, $reason, (string)Auth::role());
        Response::success($isHeld ? 'وضعیت جلسه به «برگزار شده» تغییر یافت.' : 'جلسه تعطیل/لغو اعلام شد و به دانش‌پژوهان اطلاع داده شد.');
    }

    public static function submitJustification(array $input): never
    {
        if (Auth::role() !== Auth::ROLE_STUDENT) {
            Response::error('فقط دانش‌پژوه می‌تواند توجیه غیبت ثبت کند.', 403);
        }
        $sessionId = (int)($input['session_id'] ?? 0);
        $access = SessionService::canUserAccessSession($sessionId);
        if (!$access['allowed']) {
            Response::error($access['reason'], 403);
        }
        try {
            AcademicExtrasService::submitJustification($sessionId, (int)Auth::id(), (string)($input['text'] ?? ''));
            Response::success('درخواست توجیه غیبت برای بررسی استاد/مدیریت ارسال شد.');
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function reviewJustification(array $input): never
    {
        $attId = (int)($input['attendance_id'] ?? 0);
        $pdo = Database::getConnection();
        $st = $pdo->prepare('SELECT s.class_id FROM attendances a INNER JOIN sessions s ON s.id = a.session_id WHERE a.id = ?');
        $st->execute([$attId]);
        $classId = (int)$st->fetchColumn();
        if ($classId <= 0 || !Auth::canManageClass($classId, true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        try {
            AcademicExtrasService::reviewJustification($attId, (string)($input['decision'] ?? ''), (string)($input['note'] ?? ''));
            Response::success('تصمیم درباره توجیه غیبت ثبت شد.');
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function getReportCard(): never
    {
        $user = Auth::user();
        $role = $user['role'];
        $allowedCourses = null;

        if ($role === Auth::ROLE_STUDENT) {
            $studentId = (int)$user['id'];
        } elseif (in_array($role, [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN], true)) {
            $studentId = (int)($_GET['student_id'] ?? 0);
            if ($role === Auth::ROLE_VICE_DEAN) {
                $allowedCourses = Auth::getViceDeanCourseIds((int)$user['id']);
            }
        } else {
            Response::error('دسترسی به کارنامه مجاز نیست.', 403);
        }

        if ($studentId <= 0) {
            Response::error('شناسه دانش‌پژوه مشخص نشده است.', 422);
        }

        $pdo = Database::getConnection();
        $st = $pdo->prepare('SELECT id, full_name, username, phone, email FROM users WHERE id = ? LIMIT 1');
        $st->execute([$studentId]);
        $studentInfo = $st->fetch() ?: null;

        $sgStmt = $pdo->prepare(
            'SELECT sg.title, sg.current_term_number, c.title AS course_title
             FROM study_group_students sgs
             INNER JOIN study_groups sg ON sg.id = sgs.study_group_id
             INNER JOIN courses c ON c.id = sg.course_id
             WHERE sgs.student_id = ?'
        );
        $sgStmt->execute([$studentId]);
        $groups = $sgStmt->fetchAll();

        $rows = AcademicExtrasService::getStudentReportCard($studentId, $allowedCourses);
        $scores = array_values(array_filter(array_map(
            fn($r) => $r['avg_exam_percentage'] !== null ? (float)$r['avg_exam_percentage'] : null,
            $rows
        ), fn($v) => $v !== null));
        $overallAvg = !empty($scores) ? round(array_sum($scores) / count($scores), 1) : null;

        Response::success('کارنامه دریافت شد.', [
            'student' => $studentInfo,
            'groups' => $groups,
            'overall_avg' => $overallAvg,
            'rows' => $rows,
        ]);
    }

    public static function getWeeklySchedule(): never
    {
        $user = Auth::user();
        Response::success('برنامه هفتگی دریافت شد.', [
            'classes' => AcademicExtrasService::getWeeklySchedule((int)$user['id'], $user['role']),
        ]);
    }

    // ==================== ارزیابی جامع اساتید و دانش‌پژوهان در هر ترم ====================
    public static function getTermEvaluations(): never
    {
        if (!in_array(Auth::role(), [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        $termId = (int)($_GET['term_id'] ?? 0);
        if ($termId <= 0) {
            $terms = ClassService::listTerms();
            $termId = !empty($terms) ? (int)$terms[0]['id'] : 0;
        }
        if ($termId <= 0) {
            Response::success('ترمی یافت نشد.', ['instructors' => [], 'students' => [], 'summary' => [], 'term_id' => 0]);
        }
        $res = EvaluationService::getTermEvaluations($termId);
        $res['term_id'] = $termId;
        Response::success('گزارش ارزیابی جامع ترم دریافت شد.', $res);
    }

    // ==================== بازآوری افزایشی، بازرسی جزئی .rahyad و بازگردانی ترم بایگانی ====================
    public static function inspectBackup(): never
    {
        if (Auth::role() !== Auth::ROLE_ADMIN) {
            Response::error('فقط مدیر کل اصلی مجاز به بازرسی فایل پشتیبان است.', 403);
        }
        if (empty($_FILES['backup_file']) || ($_FILES['backup_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Response::error('لطفاً فایل پشتیبان (.rahyad) را انتخاب کنید.', 422);
        }
        $ext = strtolower(pathinfo((string)$_FILES['backup_file']['name'], PATHINFO_EXTENSION));
        if ($ext !== 'rahyad') {
            Response::error('تنها فایل‌های با پسوند .rahyad پشتیبانی می‌شوند.', 422);
        }
        $backupPwd = (string)($_POST['backup_password'] ?? '');
        try {
            $info = BackupService::inspectBackupFile($_FILES['backup_file']['tmp_name'], $backupPwd);
            if (!empty($info['encrypted']) && $backupPwd === '') {
                Response::success('این فایل پشتیبان رمزگذاری شده است (PassOn). برای مشاهده جزئیات رمز فایل را وارد کنید.', ['inspect' => $info]);
            }
            Response::success('جزئیات فایل پشتیبان (.rahyad) استخراج شد.', ['inspect' => $info]);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function liveBackupStats(): never
    {
        if (Auth::role() !== Auth::ROLE_ADMIN) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        Response::success('آمار جزئی جداول فعلی دریافت شد.', [
            'live' => BackupService::inspectCurrentDatabase(),
            'scopes' => BackupService::ARCHIVE_SCOPES,
        ]);
    }

    public static function restoreBackup(): never
    {
        if (Auth::role() !== Auth::ROLE_ADMIN) {
            Response::error('فقط مدیر کل اصلی مجاز به بازآوری فایل پشتیبان است.', 403);
        }
        if (empty($_FILES['backup_file']) || ($_FILES['backup_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Response::error('لطفاً فایل پشتیبان (.rahyad) را انتخاب کنید.', 422);
        }
        $ext = strtolower(pathinfo((string)$_FILES['backup_file']['name'], PATHINFO_EXTENSION));
        if ($ext !== 'rahyad') {
            Response::error('تنها فایل‌های با پسوند .rahyad پشتیبانی می‌شوند.', 422);
        }
        $pwd = (string)($_POST['admin_password'] ?? '');
        $backupPwd = (string)($_POST['backup_password'] ?? '');
        $scopes = null;
        if (!empty($_POST['selected_scopes'])) {
            $decoded = json_decode((string)$_POST['selected_scopes'], true);
            if (is_array($decoded) && !empty($decoded)) {
                $scopes = array_map('strval', $decoded);
            }
        }
        try {
            $res = BackupService::restoreDatabaseBackup($_FILES['backup_file']['tmp_name'], $pwd, true, (int)Auth::id(), $scopes, $backupPwd);
            Security::auditLog(Auth::id(), 'backup_restore', 'system', null, $res);
            $subNote = !empty($res['sub_admins_added']) ? " ({$res['sub_admins_added']} حساب مدیریتی به عنوان مدیر فرعی اضافه شد)" : '';
            Response::success(
                "بارگذاری افزایشی انجام شد: {$res['added_rows']} رکورد جدید افزوده و {$res['skipped_duplicates']} مورد تکراری رد شد. هیچ مطلبی حذف نشد و نام سایت و اطلاعات مدیر اصلی تغییری نکرد.{$subNote}",
                $res
            );
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function restoreTerm(array $input): never
    {
        if (!Auth::isAdmin()) {
            Response::error('فقط مدیریت مجاز به بازگردانی ترم از بایگانی است.', 403);
        }
        $termId = (int)($input['term_id'] ?? 0);
        if ($termId <= 0) {
            Response::error('شناسه ترم نامعتبر است.', 422);
        }
        ClassService::restoreTerm($termId);
        Security::auditLog(Auth::id(), 'term_restore', 'term', $termId);
        Response::success('ترم و کلاس‌های آن از بایگانی به حالت فعال بازگردانی شدند.');
    }

    public static function termArchiveDetail(): never
    {
        if (!in_array(Auth::role(), [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        try {
            $termId = (int)($_GET['term_id'] ?? 0);
            Response::success('جزئیات ترم دریافت شد.', ClassService::getTermArchiveDetail($termId));
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    // ==================== دیدگاه‌ها (کامنت و ریپلای زیر پست‌ها) ====================
    public static function submitComment(array $input): never
    {
        $postId = (int)($input['post_id'] ?? 0);
        $parentId = !empty($input['parent_id']) ? (int)$input['parent_id'] : null;
        $content = (string)($input['content'] ?? '');
        try {
            $id = CommentService::submitComment($postId, (int)Auth::id(), $content, $parentId);
            Security::auditLog(Auth::id(), 'comment_submit', 'post', $postId, ['comment_id' => $id]);
            Response::success('دیدگاه شما ثبت شد و پس از تایید مدیریت در سایت نمایش داده خواهد شد.', ['id' => $id]);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function listComments(): never
    {
        if (!in_array(Auth::role(), [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN, Auth::ROLE_AUTHOR], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        $status = isset($_GET['status']) ? (string)$_GET['status'] : null;
        Response::success('فهرست دیدگاه‌ها دریافت شد.', ['comments' => CommentService::listForModeration($status)]);
    }

    public static function moderateComment(array $input): never
    {
        if (!in_array(Auth::role(), [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN, Auth::ROLE_AUTHOR], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        $id = (int)($input['id'] ?? 0);
        $decision = (string)($input['decision'] ?? '');
        try {
            if ($decision === 'delete') {
                CommentService::delete($id);
                Response::success('دیدگاه حذف شد.');
            }
            CommentService::moderate($id, $decision, (int)Auth::id());
            Security::auditLog(Auth::id(), 'comment_moderate', 'post_comment', $id, ['decision' => $decision]);
            Response::success('وضعیت دیدگاه به‌روزرسانی شد.');
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    // ==================== گروه‌های دانش‌پژوهان (دوره -> گروه -> ترم -> درس) ====================
    public static function listStudyGroups(): never
    {
        $courseId = !empty($_GET['course_id']) ? (int)$_GET['course_id'] : null;
        Response::success('فهرست گروه‌های دانش‌پژوهان دریافت شد.', [
            'groups' => StudyGroupService::listGroups($courseId),
        ]);
    }

    public static function saveStudyGroup(array $input): never
    {
        if (!in_array(Auth::role(), [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN], true)) {
            Response::error('فقط مدیر و معاون آموزشی مجاز به مدیریت گروه‌ها هستند.', 403);
        }
        try {
            $id = StudyGroupService::saveGroup($input);
            Security::auditLog(Auth::id(), 'study_group_save', 'study_group', $id);
            Response::success('گروه دانش‌پژوهان ذخیره شد.', ['id' => $id]);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function deleteStudyGroup(array $input): never
    {
        if (!in_array(Auth::role(), [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        try {
            StudyGroupService::deleteGroup((int)($input['id'] ?? 0));
            Response::success('گروه حذف شد.');
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function syncGroupToClass(array $input): never
    {
        $groupId = (int)($input['group_id'] ?? 0);
        $classId = (int)($input['class_id'] ?? 0);
        if ($groupId <= 0 || $classId <= 0 || !Auth::canManageClass($classId, false)) {
            Response::error('گروه/درس نامعتبر است یا مجوز ندارید.', 403);
        }
        $count = StudyGroupService::syncGroupToClass($groupId, $classId, (int)Auth::id());
        Response::success("{$count} دانش‌پژوه این گروه به درس اضافه شدند.");
    }

    public static function promoteStudyGroup(array $input): never
    {
        if (!in_array(Auth::role(), [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN], true)) {
            Response::error('فقط مدیر یا معاون آموزشی مجاز به ارتقای گروه است.', 403);
        }
        try {
            $res = StudyGroupService::promoteGroup(
                (int)($input['group_id'] ?? 0),
                !empty($input['next_term_id']) ? (int)$input['next_term_id'] : null,
                (int)Auth::id()
            );
            Security::auditLog(Auth::id(), 'study_group_promote', 'study_group', (int)($input['group_id'] ?? 0), $res);
            Response::success("گروه به ترم {$res['new_term_number']} از {$res['total_terms']} ارتقا یافت.", $res);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function transferStudyGroupStudent(array $input): never
    {
        if (!in_array(Auth::role(), [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN], true)) {
            Response::error('فقط مدیر یا معاون آموزشی مجاز به انتقال دانش‌پژوه بین گروه‌ها است.', 403);
        }
        try {
            StudyGroupService::transferStudent(
                (int)($input['student_id'] ?? 0),
                (int)($input['from_group_id'] ?? 0),
                (int)($input['to_group_id'] ?? 0),
                (string)($input['reason'] ?? ''),
                (int)Auth::id()
            );
            Security::auditLog(Auth::id(), 'study_group_transfer', 'user', (int)($input['student_id'] ?? 0), [
                'from' => (int)($input['from_group_id'] ?? 0),
                'to' => (int)($input['to_group_id'] ?? 0),
            ]);
            Response::success('انتقال دانش‌پژوه به گروه جدید با تایید آموزش انجام شد.');
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function studyGroupReadiness(): never
    {
        if (!in_array(Auth::role(), [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        try {
            $groupId = (int)($_GET['group_id'] ?? 0);
            Response::success('وضعیت قبولی اعضای گروه دریافت شد.', [
                'students' => StudyGroupService::getGroupReadiness($groupId),
            ]);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    // ==================== تعطیلات، درخواست رمز، لاگ امنیتی، سهمیه و بازنشانی ====================
    public static function listHolidays(): never
    {
        Response::success('تقویم تعطیلات دریافت شد.', ['holidays' => SystemToolsService::listHolidays()]);
    }

    public static function saveHoliday(array $input): never
    {
        if (!Auth::isAdmin()) {
            Response::error('فقط مدیریت مجاز به ثبت تعطیلات رسمی است.', 403);
        }
        try {
            $id = SystemToolsService::saveHoliday($input, (int)Auth::id());
            Security::auditLog(Auth::id(), 'holiday_save', 'holiday', $id);
            Response::success('تاریخ تعطیلی ثبت شد.', ['id' => $id]);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function deleteHoliday(array $input): never
    {
        if (!Auth::isAdmin()) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        SystemToolsService::deleteHoliday((int)($input['id'] ?? 0));
        Response::success('رکورد تعطیلی حذف شد.');
    }

    public static function listPasswordResetRequests(): never
    {
        if (Auth::role() !== Auth::ROLE_ADMIN) {
            Response::error('فقط مدیریت کل مجاز است.', 403);
        }
        Response::success('درخواست‌های بازیابی رمز دریافت شد.', [
            'requests' => SystemToolsService::listPasswordResetRequests(),
        ]);
    }

    public static function resolvePasswordReset(array $input): never
    {
        if (Auth::role() !== Auth::ROLE_ADMIN) {
            Response::error('فقط مدیریت کل مجاز است.', 403);
        }
        try {
            SystemToolsService::resolvePasswordReset(
                (int)($input['id'] ?? 0),
                isset($input['new_password']) ? (string)$input['new_password'] : null,
                (string)($input['admin_note'] ?? ''),
                (int)Auth::id()
            );
            Security::auditLog(Auth::id(), 'pw_reset_resolve', 'password_reset_requests', (int)($input['id'] ?? 0));
            Response::success('درخواست بازیابی رمز عبور رسیدگی شد.');
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function listAuditLogs(): never
    {
        if (Auth::role() !== Auth::ROLE_ADMIN) {
            Response::error('فقط مدیریت کل مجاز به مشاهده لاگ امنیتی است.', 403);
        }
        Response::success('گزارش رویدادهای امنیتی دریافت شد.', [
            'logs' => SystemToolsService::listAuditLogs(150),
        ]);
    }

    public static function getStorageStats(array $config): never
    {
        if (Auth::role() !== Auth::ROLE_ADMIN) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        Response::success('آمار فضای مصرفی دریافت شد.', [
            'storage' => SystemToolsService::getStorageStats($config),
        ]);
    }

    public static function systemReset(array $input): never
    {
        if (Auth::role() !== Auth::ROLE_ADMIN) {
            Response::error('فقط مدیریت کل مجاز به بازنشانی سامانه است.', 403);
        }
        try {
            $res = SystemToolsService::systemReset(
                (string)($input['admin_password'] ?? ''),
                (string)($input['confirm_phrase'] ?? ''),
                (int)Auth::id()
            );
            Security::auditLog(Auth::id(), 'system_reset', 'system', null, $res);
            Response::success("بازنشانی کامل سامانه انجام شد و نسخه پشتیبان ({$res['snapshot_file']}) در سرور ذخیره گردید.", $res);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    // ==================== سیستم تیکت و پیام‌رسان پشتیبانی ====================
    public static function listTickets(): never
    {
        $status = isset($_GET['status']) ? (string)$_GET['status'] : null;
        Response::success('فهرست تیکت‌ها دریافت شد.', [
            'tickets' => TicketService::listTickets($status),
            'departments' => TicketService::DEPARTMENTS,
            'priorities' => TicketService::PRIORITIES,
            'statuses' => TicketService::STATUSES,
        ]);
    }

    public static function getTicketDetail(): never
    {
        try {
            $ticketId = (int)($_GET['ticket_id'] ?? 0);
            Response::success('گفتگوی تیکت دریافت شد.', TicketService::getTicketThread($ticketId));
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 403);
        }
    }

    public static function createTicket(array $input, array $config): never
    {
        try {
            $res = TicketService::createTicket(
                $input,
                $_FILES['attachment'] ?? null,
                $config['upload'] ?? []
            );
            Security::auditLog(Auth::id(), 'ticket_create', 'ticket', (int)$res['id']);
            Response::success("تیکت شما با کد {$res['ticket_code']} ثبت و به بخش مربوطه ارسال شد.", $res, 201);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function replyTicket(array $input, array $config): never
    {
        try {
            $ticketId = (int)($input['ticket_id'] ?? ($_POST['ticket_id'] ?? 0));
            $message = (string)($input['message'] ?? ($_POST['message'] ?? ''));
            $res = TicketService::reply(
                $ticketId,
                $message,
                $_FILES['attachment'] ?? null,
                $config['upload'] ?? []
            );
            Security::auditLog(Auth::id(), 'ticket_reply', 'ticket', $ticketId);
            Response::success('پیام شما ارسال شد.', $res);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function changeTicketStatus(array $input): never
    {
        try {
            $ticketId = (int)($input['ticket_id'] ?? 0);
            $act = (string)($input['status_action'] ?? 'close');
            $newStatus = TicketService::changeStatus($ticketId, $act);
            Security::auditLog(Auth::id(), 'ticket_status_' . $act, 'ticket', $ticketId);
            Response::success($newStatus === 'closed' ? 'تیکت با موفقیت بسته شد.' : 'تیکت مجدداً بازگشایی شد.', ['status' => $newStatus]);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    // ==================== طراحی قالب و صدور مدرک دانش‌پژوهان ====================
    public static function listCertTemplates(): never
    {
        $user = Auth::user();
        if (!in_array($user['role'], [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        Response::success('فهرست قالب‌های مدرک دریافت شد.', [
            'templates' => CertificateService::listTemplates($user),
            'default_layout' => CertificateService::defaultLayout(),
        ]);
    }

    public static function saveCertTemplate(array $input): never
    {
        try {
            $id = CertificateService::saveTemplate($input, Auth::user());
            Security::auditLog(Auth::id(), 'cert_template_save', 'certificate_template', $id);
            Response::success('قالب مدرک با موفقیت ذخیره شد.', ['id' => $id]);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function deleteCertTemplate(array $input): never
    {
        try {
            $id = (int)($input['id'] ?? 0);
            CertificateService::deleteTemplate($id, Auth::user());
            Security::auditLog(Auth::id(), 'cert_template_delete', 'certificate_template', $id);
            Response::success('قالب مدرک حذف شد.');
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function listCertificates(): never
    {
        $user = Auth::user();
        $courseId = !empty($_GET['course_id']) ? (int)$_GET['course_id'] : null;
        Response::success('فهرست مدارک دریافت شد.', [
            'certificates' => CertificateService::listCertificates($user, $courseId),
        ]);
    }

    public static function issueCertificate(array $input): never
    {
        try {
            $issued = CertificateService::issueCertificate($input, Auth::user());
            Security::auditLog(Auth::id(), 'certificate_issue', 'issued_certificate', (int)($issued[0]['id'] ?? 0), ['count' => count($issued)]);
            Response::success('مدرک برای ' . count($issued) . ' دانش‌پژوه با موفقیت صادر شد.', ['issued' => $issued], 201);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function saveCertificateRendered(array $input): never
    {
        try {
            $certId = (int)($input['certificate_id'] ?? 0);
            $dataUrl = (string)($input['image_data'] ?? '');
            $url = CertificateService::saveRenderedImage($certId, $dataUrl, Auth::user());
            Response::success('تصویر مدرک با مشخصات دانش‌پژوه تولید و ذخیره شد.', ['rendered_image_path' => $url]);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function deleteCertificate(array $input): never
    {
        try {
            $id = (int)($input['id'] ?? 0);
            CertificateService::deleteCertificate($id, Auth::user());
            Security::auditLog(Auth::id(), 'certificate_delete', 'issued_certificate', $id);
            Response::success('مدرک صادرشده لغو و حذف شد.');
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    // ==================== درخواست شرکت در دوره، اتاق گروه، انتشار پیش‌نویس و درگاه پرداخت ====================

    public static function submitCourseRequest(array $input): never
    {
        $user = Auth::user();
        if (!$user || $user['role'] !== Auth::ROLE_STUDENT) {
            Response::error('ثبت درخواست شرکت در دوره تنها برای دانش‌پژوهان فعال است.', 403);
        }
        $courseId = (int)($input['course_id'] ?? 0);
        if ($courseId <= 0) {
            Response::error('شناسه دوره نامعتبر است.', 422);
        }
        try {
            $res = \App\Services\CourseRequestService::submitRequest($courseId, (int)$user['id'], (string)($input['note'] ?? ''));
            Security::auditLog((int)$user['id'], 'course_request_submit', 'course_request', (int)$res['id'], $res);
            $msg = !empty($res['threshold_reached'])
                ? 'درخواست شما ثبت شد. حد نصاب تشکیل گروه تکمیل شده و به مدیر/معاون مربوطه اعلان ارسال گردید.'
                : 'درخواست شرکت در دوره ثبت شد. پس از تکمیل ظرفیت گروه، تشکیل گروه به شما اطلاع‌رسانی می‌شود.';
            Response::success($msg, $res, 201);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function listCourseRequests(): never
    {
        $user = Auth::user();
        $courseId = isset($_GET['course_id']) && $_GET['course_id'] !== '' ? (int)$_GET['course_id'] : null;
        $status = isset($_GET['status']) && $_GET['status'] !== '' ? (string)$_GET['status'] : null;
        $gender = isset($_GET['gender']) && $_GET['gender'] !== '' ? (string)$_GET['gender'] : null;

        $requests = \App\Services\CourseRequestService::listRequests($user, $courseId, $status, $gender);
        $summary = in_array($user['role'], [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN], true)
            ? \App\Services\CourseRequestService::getPendingSummaryByCourse($user)
            : [];
        Response::success('درخواست‌های شرکت در دوره دریافت شد.', [
            'requests' => $requests,
            'summary' => $summary,
        ]);
    }

    public static function rejectCourseRequest(array $input): never
    {
        Auth::requireRole([Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN]);
        try {
            $id = (int)($input['id'] ?? 0);
            \App\Services\CourseRequestService::rejectRequest($id, (int)Auth::id(), (string)($input['reason'] ?? ''));
            Security::auditLog(Auth::id(), 'course_request_reject', 'course_request', $id);
            Response::success('درخواست رد شد و به دانش‌پژوه اطلاع‌رسانی گردید.');
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function createGroupAlocomRoom(array $input, array $config): never
    {
        Auth::requireRole([Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN]);
        $groupId = (int)($input['study_group_id'] ?? 0);
        if ($groupId <= 0) {
            Response::error('شناسه گروه نامعتبر است.', 422);
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT sg.*, c.title AS course_title FROM study_groups sg INNER JOIN courses c ON c.id = sg.course_id WHERE sg.id = ? LIMIT 1');
        $stmt->execute([$groupId]);
        $grp = $stmt->fetch();
        if (!$grp || !Auth::canManageCourse((int)$grp['course_id'])) {
            Response::error('گروه یافت نشد یا مجوز مدیریت آن را ندارید.', 403);
        }

        $client = new \App\Services\AlocomClient($config['alocom'] ?? []);
        if (!$client->isConfigured()) {
            Response::error('وب‌سرویس الوکام تنظیم نشده است. می‌توانید لینک اتاق را به‌صورت دستی در فرم ویرایش گروه وارد کنید.', 400);
        }

        $res = $client->createEvent($grp['course_title'] . ' - ' . $grp['title'], 90);
        if (!$res['ok']) {
            Response::error($res['message'] ?? 'خطا در ایجاد اتاق واحد الوکام.', 400);
        }
        $data = $res['data'];
        $eventId = (string)($data['id'] ?? ($data['uuid'] ?? ''));
        $slug = (string)($data['slug'] ?? '');
        $roomUrl = (string)($data['alocom_link'] ?? ($data['link'] ?? ''));
        StudyGroupService::setAlocomRoom($groupId, $eventId, $slug, $roomUrl);

        Security::auditLog(Auth::id(), 'group_alocom_room_create', 'study_group', $groupId, ['event_id' => $eventId]);
        Response::success('اتاق واحد گروه در الوکام ایجاد و ذخیره شد.', [
            'alocom_event_id' => $eventId,
            'alocom_room_url' => $roomUrl,
        ]);
    }

    public static function publishClass(array $input): never
    {
        Auth::requireRole([Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN]);
        try {
            $classId = (int)($input['class_id'] ?? ($input['id'] ?? 0));
            ClassService::publishClass($classId);
            Security::auditLog(Auth::id(), 'class_publish', 'class', $classId);
            Response::success('درس تایید نهایی شد و اعلان برای اعضای گروه و استاد ارسال گردید.');
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function publishGroupTermClasses(array $input): never
    {
        Auth::requireRole([Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN]);
        try {
            $groupId = (int)($input['study_group_id'] ?? 0);
            $termId = (int)($input['term_id'] ?? 0);
            $count = ClassService::publishGroupTermClasses($groupId, $termId);
            Security::auditLog(Auth::id(), 'group_term_publish', 'study_group', $groupId, ['term_id' => $termId, 'count' => $count]);
            Response::success("برنامه ترم شامل {$count} درس تایید نهایی شد و اعلان برای اعضای گروه ارسال گردید.", ['published_count' => $count]);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function payTermViaGateway(array $input): never
    {
        $user = Auth::user();
        if (!$user || $user['role'] !== Auth::ROLE_STUDENT) {
            Response::error('پرداخت شهریه مخصوص دانش‌پژوهان است.', 403);
        }
        try {
            $res = FinanceService::payViaGateway(
                (int)$user['id'],
                (int)($input['term_id'] ?? 0),
                (string)($input['discount_code'] ?? '')
            );
            Security::auditLog((int)$user['id'], 'student_payment_gateway', 'student_payment', (int)$res['id'], $res);
            Response::success("پرداخت آنلاین با موفقیت انجام شد (کد پیگیری: {$res['gateway_ref']}). دسترسی به درس‌های ترم فعال است.", $res, 201);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }
}
