<?php
declare(strict_types=1);

/**
 * مسیریاب مرکزی درخواست‌های AJAX (JSON API) - نسخه 0.8.0.0
 */

use App\Controllers\ExtrasController;
use App\Controllers\LearningController;
use App\Controllers\PanelController;
use App\Controllers\PublicController;
use App\Core\Auth;
use App\Core\Response;
use App\Core\Security;

$config = require __DIR__ . '/app/Bootstrap.php';

if (!APP_INSTALLED) {
    Response::error('سامانه هنوز نصب نشده است. لطفاً ابتدا install.php را اجرا کنید.', 503);
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$action = (string)($_GET['action'] ?? ($_POST['action'] ?? ''));

$rawBody = file_get_contents('php://input');
$jsonInput = [];
if ($rawBody !== false && trim($rawBody) !== '') {
    $decoded = json_decode($rawBody, true);
    if (is_array($decoded)) {
        $jsonInput = $decoded;
        if ($action === '' && isset($decoded['action'])) {
            $action = (string)$decoded['action'];
        }
    }
}
$input = array_merge($_POST, $jsonInput);

if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
    if (!Security::verifyCsrf()) {
        Response::error('توکن امنیتی (CSRF) نامعتبر یا منقضی شده است. لطفاً صفحه را بازنشانی کنید.', 403);
    }
}

$publicActions = [
    'public_home', 'public_courses', 'public_course_detail',
    'public_instructors', 'public_posts', 'public_post_detail', 'public_comments',
    'auth_login', 'auth_register', 'auth_forgot_password',
];

if (!in_array($action, $publicActions, true) && !Auth::check()) {
    Response::error('نشست کاربری شما منقضی شده است. لطفاً دوباره وارد شوید.', 401);
}

try {
    match ($action) {
        // مسیرهای عمومی
        'public_home' => PublicController::homeData(),
        'public_courses' => PublicController::listCourses(),
        'public_course_detail' => PublicController::courseDetail(),
        'public_instructors' => PublicController::listInstructors(),
        'public_posts' => PublicController::listPosts(),
        'public_post_detail' => PublicController::postDetail(),
        'public_comments' => PublicController::listPostComments(),
        'auth_login' => PublicController::login($input, $config),
        'auth_register' => PublicController::register($input),
        'auth_forgot_password' => PublicController::forgotPassword($input),

        // داشبورد و مدیریت
        'dashboard_overview' => PanelController::overview($config),
        'upload_image' => PanelController::uploadImage($config),
        'upload_post_attachment' => PanelController::uploadPostAttachment($config),
        'upload_system_asset' => PanelController::uploadSystemAsset($config),
        'sliders_list' => PanelController::listSliders(),
        'slider_save' => PanelController::saveSlider($input),
        'slider_delete' => PanelController::deleteSlider($input),
        'posts_list' => PanelController::listPosts(),
        'post_save' => PanelController::savePost($input),
        'post_delete' => PanelController::deletePost($input),
        'courses_list' => PanelController::listCourses(),
        'course_save' => PanelController::saveCourse($input),
        'course_delete' => PanelController::deleteCourse($input),
        'terms_list' => PanelController::listTerms(),
        'term_save' => PanelController::saveTerm($input),
        'term_archive' => ExtrasController::archiveTerm($input),
        'term_restore' => ExtrasController::restoreTerm($input),
        'term_archive_detail' => ExtrasController::termArchiveDetail(),
        'classes_list' => PanelController::listClasses(),
        'class_save' => PanelController::saveClass($input),
        'class_enrollments' => PanelController::classEnrollments(),
        'enroll_student' => PanelController::enrollStudent($input),
        'enrollment_status' => PanelController::updateEnrollmentStatus($input),
        'users_list' => PanelController::listUsers(),
        'user_save' => PanelController::saveUser($input),
        'users_import_excel' => ExtrasController::importUsersExcel(),
        'settings_get' => PanelController::getSettings(),
        'settings_save' => PanelController::saveSettings($input, $config),
        'alocom_test' => PanelController::testAlocom($config),

        // آموزش، صوت، کلاس آنلاین، امتحان و حضور و غیاب
        'sessions_list' => LearningController::listSessions(),
        'session_save' => LearningController::saveSession($input),
        'session_delete' => LearningController::deleteSession($input),
        'session_toggle_held' => ExtrasController::toggleSessionHeld($input),
        'session_upload_audio' => LearningController::uploadAudio($config),
        'session_progress' => LearningController::updateProgress($input),
        'alocom_create_event' => LearningController::createAlocomEvent($input, $config),
        'alocom_join' => LearningController::joinAlocomSession($input, $config),
        'exam_get' => LearningController::getExam(),
        'exam_save' => LearningController::saveExam($input),
        'exam_submit' => LearningController::submitExam($input),
        'exam_attempts' => LearningController::listExamAttempts(),
        'exam_attempt_detail' => LearningController::getAttemptDetail(),
        'exam_grade' => LearningController::gradeAttempt($input),
        'attendance_list' => LearningController::getAttendance(),
        'attendance_save' => LearningController::saveAttendance($input),
        'attendance_sync_alocom' => LearningController::syncAlocomAttendance($input, $config),
        'justification_submit' => ExtrasController::submitJustification($input),
        'justification_review' => ExtrasController::reviewJustification($input),

        // امکانات تکمیلی: پالت رنگی، امور مالی و کاردکس، اعلانات، بانک سوالات، نظرسنجی، کارنامه، برنامه هفتگی
        'profile_get' => ExtrasController::getProfile(),
        'profile_save' => ExtrasController::saveProfile($input),
        'profile_upload_avatar' => ExtrasController::uploadAvatar($config),
        'teacher_finances_list' => ExtrasController::listTeacherFinances(),
        'teacher_finances_calculate' => ExtrasController::calculateTeacherFinances($input),
        'teacher_finance_approve' => ExtrasController::approveTeacherFinance($input),
        'student_finance_overview' => ExtrasController::getStudentFinanceOverview(),
        'term_fee_save' => ExtrasController::saveTermFee($input),
        'discount_code_save' => ExtrasController::saveDiscountCode($input),
        'student_payment_submit' => ExtrasController::submitPayment($input, $config),
        'student_payment_review' => ExtrasController::reviewPayment($input),
        'notifications_list' => ExtrasController::listNotifications(),
        'notifications_mark_read' => ExtrasController::markNotificationsRead(),
        'broadcast_send' => ExtrasController::sendBroadcast($input),
        'question_bank_list' => ExtrasController::listQuestionBank(),
        'question_bank_delete' => ExtrasController::deleteBankQuestion($input),
        'surveys_list' => ExtrasController::listSurveys(),
        'survey_save' => ExtrasController::saveSurvey($input),
        'survey_submit' => ExtrasController::submitSurvey($input),
        'survey_results' => ExtrasController::surveyResults(),
        'report_card' => ExtrasController::getReportCard(),
        'weekly_schedule' => ExtrasController::getWeeklySchedule(),
        'term_evaluations' => ExtrasController::getTermEvaluations(),
        'backup_inspect' => ExtrasController::inspectBackup(),
        'backup_live_stats' => ExtrasController::liveBackupStats(),
        'backup_restore' => ExtrasController::restoreBackup(),
        'tickets_list' => ExtrasController::listTickets(),
        'ticket_detail' => ExtrasController::getTicketDetail(),
        'ticket_create' => ExtrasController::createTicket($input, $config),
        'ticket_reply' => ExtrasController::replyTicket($input, $config),
        'ticket_status' => ExtrasController::changeTicketStatus($input),
        'cert_templates_list' => ExtrasController::listCertTemplates(),
        'cert_template_save' => ExtrasController::saveCertTemplate($input),
        'cert_template_delete' => ExtrasController::deleteCertTemplate($input),
        'certificates_list' => ExtrasController::listCertificates(),
        'certificate_issue' => ExtrasController::issueCertificate($input),
        'certificate_save_rendered' => ExtrasController::saveCertificateRendered($input),
        'certificate_delete' => ExtrasController::deleteCertificate($input),
        'comment_submit' => ExtrasController::submitComment($input),
        'comments_list' => ExtrasController::listComments(),
        'comment_moderate' => ExtrasController::moderateComment($input),
        'study_groups_list' => ExtrasController::listStudyGroups(),
        'study_group_save' => ExtrasController::saveStudyGroup($input),
        'study_group_delete' => ExtrasController::deleteStudyGroup($input),
        'study_group_sync_class' => ExtrasController::syncGroupToClass($input),
        'study_group_promote' => ExtrasController::promoteStudyGroup($input),
        'study_group_transfer' => ExtrasController::transferStudyGroupStudent($input),
        'study_group_readiness' => ExtrasController::studyGroupReadiness(),
        'study_group_create_alocom_room' => ExtrasController::createGroupAlocomRoom($input, $config),
        'course_request_submit' => ExtrasController::submitCourseRequest($input),
        'course_requests_list' => ExtrasController::listCourseRequests(),
        'course_request_reject' => ExtrasController::rejectCourseRequest($input),
        'class_publish' => ExtrasController::publishClass($input),
        'group_term_publish' => ExtrasController::publishGroupTermClasses($input),
        'student_payment_gateway' => ExtrasController::payTermViaGateway($input),
        'holidays_list' => ExtrasController::listHolidays(),
        'holiday_save' => ExtrasController::saveHoliday($input),
        'holiday_delete' => ExtrasController::deleteHoliday($input),
        'pw_reset_requests_list' => ExtrasController::listPasswordResetRequests(),
        'pw_reset_resolve' => ExtrasController::resolvePasswordReset($input),
        'audit_logs_list' => ExtrasController::listAuditLogs(),
        'storage_stats' => ExtrasController::getStorageStats($config),
        'system_reset' => ExtrasController::systemReset($input),

        default => Response::error('عملیات درخواستی یافت نشد.', 404),
    };
} catch (\Throwable $e) {
    $errMsg = $e->getMessage();
    $isDbError = str_contains($errMsg, 'پایگاه داده');
    $msg = (!empty($config['app']['debug']) || $isDbError) ? $errMsg : 'خطای داخلی سرور رخ داد.';
    Response::error($msg, 500);
}
