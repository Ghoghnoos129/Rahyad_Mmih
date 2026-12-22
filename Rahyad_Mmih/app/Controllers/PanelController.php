<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Response;
use App\Core\Security;
use App\Core\Validator;
use App\Services\AlocomClient;
use App\Services\ClassService;
use App\Services\CourseService;
use App\Services\MediaService;
use App\Services\PostService;
use App\Services\SettingsService;
use App\Services\SliderService;
use App\Services\UserService;

/**
 * کنترلر داشبورد، دوره‌ها، اسلایدر، پست‌ها، ترم‌ها، کلاس‌ها، کاربران و تنظیمات
 */
class PanelController
{
    public static function overview(array $config): never
    {
        $user = Auth::user();
        $pdo = Database::getConnection();
        $role = $user['role'];
        $uid = (int)$user['id'];

        $stats = [];
        if (Auth::isAdmin($role)) {
            $stats = [
                'courses_count' => (int)$pdo->query('SELECT COUNT(*) FROM courses')->fetchColumn(),
                'classes_count' => (int)$pdo->query('SELECT COUNT(*) FROM classes')->fetchColumn(),
                'students_count' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn(),
                'posts_count' => (int)$pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn(),
            ];
        } elseif ($role === Auth::ROLE_VICE_DEAN) {
            $cIds = Auth::getViceDeanCourseIds($uid);
            $classes = ClassService::listClassesForCurrentUser();
            $stats = [
                'courses_count' => count($cIds),
                'classes_count' => count($classes),
                'students_count' => array_sum(array_map(fn($c) => (int)($c['enrolled_count'] ?? 0), $classes)),
                'sessions_count' => array_sum(array_map(fn($c) => (int)($c['sessions_count'] ?? 0), $classes)),
            ];
        } elseif ($role === Auth::ROLE_AUTHOR) {
            $myPosts = $pdo->prepare('SELECT COUNT(*) FROM posts WHERE author_id = ?');
            $myPosts->execute([$uid]);
            $stats = [
                'posts_count' => (int)$pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn(),
                'published_posts' => (int)$pdo->query('SELECT COUNT(*) FROM posts WHERE is_published = 1')->fetchColumn(),
                'my_posts' => (int)$myPosts->fetchColumn(),
                'pending_comments' => (int)$pdo->query("SELECT COUNT(*) FROM post_comments WHERE status = 'pending'")->fetchColumn(),
            ];
        } elseif ($role === Auth::ROLE_INSTRUCTOR) {
            $classes = ClassService::listClassesForCurrentUser();
            $stats = [
                'classes_count' => count($classes),
                'students_count' => array_sum(array_map(fn($c) => (int)($c['enrolled_count'] ?? 0), $classes)),
                'sessions_count' => array_sum(array_map(fn($c) => (int)($c['sessions_count'] ?? 0), $classes)),
            ];
        } else {
            $classes = ClassService::listClassesForCurrentUser();
            $passedStmt = $pdo->prepare('SELECT COUNT(*) FROM exam_attempts WHERE student_id = ? AND passed = 1');
            $passedStmt->execute([$uid]);
            $attStmt = $pdo->prepare("SELECT COUNT(*) FROM attendances WHERE student_id = ? AND status = 'present'");
            $attStmt->execute([$uid]);
            $stats = [
                'classes_count' => count($classes),
                'passed_exams' => (int)$passedStmt->fetchColumn(),
                'online_presents' => (int)$attStmt->fetchColumn(),
            ];
        }

        $alocomClient = new AlocomClient($config['alocom'] ?? []);
        $userClasses = ClassService::listClassesForCurrentUser();

        // محاسبه پیشرفت کل و ساعات/آزمون‌های پیش‌رو برای داشبورد جدید
        if ($role === Auth::ROLE_STUDENT) {
            $totSess = array_sum(array_map(fn($c) => (int)($c['sessions_count'] ?? 0), $userClasses));
            $compSess = array_sum(array_map(fn($c) => (int)($c['completed_sessions'] ?? 0), $userClasses));
            $stats['progress_percent'] = $totSess > 0 ? (int)round(($compSess / $totSess) * 100) : 0;
            $stats['study_hours'] = max(0, (int)round($compSess * 1.5));
        }

        // جلسات پیش‌رو یا اخیر کلاس‌های کاربر
        $upcomingSessions = [];
        $classIds = array_map(fn($c) => (int)$c['id'], $userClasses);
        if (!empty($classIds)) {
            $in = implode(',', $classIds);
            $sStmt = $pdo->query(
                "SELECT s.id, s.title, s.session_type, s.scheduled_at, cl.title AS class_title, c.title AS course_title
                 FROM sessions s
                 INNER JOIN classes cl ON cl.id = s.class_id
                 INNER JOIN courses c ON c.id = cl.course_id
                 WHERE s.class_id IN ({$in}) AND s.is_published = 1
                 ORDER BY COALESCE(s.scheduled_at, s.created_at) DESC, s.id DESC
                 LIMIT 4"
            );
            $upcomingSessions = $sStmt ? $sStmt->fetchAll() : [];
        }

        // آخرین اعلانات کاربر
        $nStmt = $pdo->prepare('SELECT id, title, message, category, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 4');
        $nStmt->execute([$uid]);
        $recentNotifications = $nStmt->fetchAll();

        // آمار فعالیت هفتگی (۷ روز هفته شمسی از شنبه تا جمعه)
        $weekCounts = [0, 0, 0, 0, 0, 0, 0];
        try {
            $wStmt = $pdo->prepare(
                'SELECT DAYOFWEEK(updated_at) AS dw, COUNT(*) AS cnt
                 FROM session_progress
                 WHERE student_id = ? AND updated_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                 GROUP BY dw'
            );
            $wStmt->execute([$uid]);
            // DAYOFWEEK: 1=Sun..7=Sat -> map Sat(7)->0, Sun(1)->1 .. Fri(6)->6
            foreach ($wStmt->fetchAll() as $wr) {
                $idx = ((int)$wr['dw']) % 7; // Sat(7)%7=0, Sun(1)%7=1 ... Fri(6)%7=6
                $weekCounts[$idx] += (int)$wr['cnt'];
            }
        } catch (\Throwable $e) {
        }

        Response::success('اطلاعات داشبورد دریافت شد.', [
            'user' => $user,
            'role_label' => Auth::roleLabel($role),
            'stats' => $stats,
            'classes' => $userClasses,
            'upcoming_sessions' => $upcomingSessions,
            'recent_notifications' => $recentNotifications,
            'weekly_activity' => $weekCounts,
            'online_platform_configured' => $alocomClient->isConfigured(),
        ]);
    }

    public static function uploadImage(array $config): never
    {
        if (!in_array(Auth::role(), [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN, Auth::ROLE_AUTHOR], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        if (empty($_FILES['image_file'])) {
            Response::error('فایل تصویر انتخاب نشده است.', 422);
        }
        $prefix = Validator::cleanString($_POST['prefix'] ?? 'thumb', 24);
        try {
            $url = MediaService::uploadImage($_FILES['image_file'], $config['upload'] ?? [], $prefix);
            Response::success('تصویر با موفقیت بارگذاری شد.', ['url' => $url]);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function uploadPostAttachment(array $config): never
    {
        if (!in_array(Auth::role(), [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN, Auth::ROLE_AUTHOR], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        if (empty($_FILES['attachment_file'])) {
            Response::error('فایل ضمیمه انتخاب نشده است.', 422);
        }
        try {
            $info = MediaService::uploadDocument($_FILES['attachment_file'], $config['upload'] ?? [], 'post_doc');
            Response::success('فایل ضمیمه با موفقیت بارگذاری شد.', $info);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function listSliders(): never
    {
        if (!Auth::isAdmin()) {
            Response::error('فقط مدیریت کل یا مدیر فرعی مجاز به مدیریت اسلایدر است.', 403);
        }
        Response::success('فهرست اسلایدرها دریافت شد.', ['sliders' => SliderService::listAllSliders()]);
    }

    public static function saveSlider(array $input): never
    {
        if (!Auth::isAdmin()) {
            Response::error('فقط مدیریت کل یا مدیر فرعی مجاز به مدیریت اسلایدر است.', 403);
        }
        $missing = Validator::required($input, ['title' => 'عنوان اسلاید']);
        if (!empty($missing)) {
            Response::error(reset($missing), 422, $missing);
        }
        $id = SliderService::saveSlider($input);
        Security::auditLog(Auth::id(), 'slider_save', 'slider', $id);
        Response::success('اسلاید با موفقیت ذخیره شد.', ['id' => $id]);
    }

    public static function deleteSlider(array $input): never
    {
        if (!Auth::isAdmin()) {
            Response::error('فقط مدیریت کل یا مدیر فرعی مجاز به حذف اسلاید است.', 403);
        }
        $id = (int)($input['id'] ?? 0);
        if ($id <= 0) {
            Response::error('شناسه اسلاید نامعتبر است.', 422);
        }
        SliderService::deleteSlider($id);
        Response::success('اسلاید حذف شد.');
    }

    public static function listPosts(): never
    {
        if (!in_array(Auth::role(), [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN, Auth::ROLE_AUTHOR], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        Response::success('پست‌ها دریافت شد.', ['posts' => PostService::listAllPosts()]);
    }

    public static function savePost(array $input): never
    {
        if (!in_array(Auth::role(), [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN, Auth::ROLE_AUTHOR], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        $missing = Validator::required($input, ['title' => 'عنوان پست', 'content' => 'متن پست']);
        if (!empty($missing)) {
            Response::error(reset($missing), 422, $missing);
        }
        $id = PostService::savePost($input, (int)Auth::id());
        Security::auditLog(Auth::id(), 'post_save', 'post', $id);
        Response::success('پست با موفقیت ذخیره شد.', ['id' => $id]);
    }

    public static function deletePost(array $input): never
    {
        if (!in_array(Auth::role(), [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN, Auth::ROLE_AUTHOR], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        $id = (int)($input['id'] ?? 0);
        if ($id <= 0) {
            Response::error('شناسه پست نامعتبر است.', 422);
        }
        PostService::deletePost($id);
        Response::success('پست حذف شد.');
    }

    public static function listCourses(): never
    {
        $role = Auth::role();
        if (!in_array($role, [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        Response::success('دوره‌ها دریافت شد.', [
            'courses' => CourseService::listManageableCourses(),
        ]);
    }

    public static function saveCourse(array $input): never
    {
        $user = Auth::user();
        $id = (int)($input['id'] ?? 0);

        if ($id > 0) {
            if (!Auth::canManageCourse($id)) {
                Response::error('شما مجاز به ویرایش این دوره نیستید.', 403);
            }
        } elseif (!Auth::isAdmin($user['role'])) {
            Response::error('تعریف دوره جدید فقط توسط مدیریت کل امکان‌پذیر است.', 403);
        }

        $missing = Validator::required($input, ['title' => 'عنوان دوره', 'code' => 'کد دوره']);
        if (!empty($missing)) {
            Response::error(reset($missing), 422, $missing);
        }

        $res = CourseService::saveCourse($input, (int)$user['id']);
        Security::auditLog((int)$user['id'], $id > 0 ? 'course_update' : 'course_create', 'course', $res['id']);
        Response::success('دوره با موفقیت ذخیره شد.', $res);
    }

    public static function deleteCourse(array $input): never
    {
        if (!Auth::isAdmin()) {
            Response::error('فقط مدیریت کل یا مدیر فرعی مجاز به حذف دوره است.', 403);
        }
        $id = (int)($input['id'] ?? 0);
        if ($id <= 0) {
            Response::error('شناسه دوره نامعتبر است.', 422);
        }
        CourseService::deleteCourse($id);
        Security::auditLog(Auth::id(), 'course_delete', 'course', $id);
        Response::success('دوره حذف شد.');
    }

    public static function listTerms(): never
    {
        Response::success('ترم‌ها دریافت شد.', ['terms' => ClassService::listTerms()]);
    }

    public static function saveTerm(array $input): never
    {
        if (!Auth::isAdmin()) {
            Response::error('فقط مدیریت کل یا مدیر فرعی مجاز به تعریف یا ویرایش ترم است.', 403);
        }
        $missing = Validator::required($input, [
            'title' => 'عنوان ترم',
            'code' => 'کد ترم',
            'start_date' => 'تاریخ شروع',
            'end_date' => 'تاریخ پایان',
        ]);
        if (!empty($missing)) {
            Response::error(reset($missing), 422, $missing);
        }
        try {
            $termId = ClassService::saveTerm($input);
            Response::success('ترم آموزشی ذخیره شد.', ['id' => $termId]);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function listClasses(): never
    {
        Response::success('کلاس‌ها دریافت شد.', ['classes' => ClassService::listClassesForCurrentUser()]);
    }

    public static function saveClass(array $input): never
    {
        $id = (int)($input['id'] ?? 0);
        $courseId = (int)($input['course_id'] ?? 0);
        if ($courseId <= 0 || !Auth::canManageCourse($courseId)) {
            Response::error('شما مجوز مدیریت کلاس‌های این دوره را ندارید.', 403);
        }
        if ($id > 0 && !Auth::canManageClass($id, false)) {
            Response::error('دسترسی به ویرایش این کلاس ندارید.', 403);
        }

        $missing = Validator::required($input, [
            'title' => 'عنوان کلاس',
            'term_id' => 'ترم آموزشی',
            'schedule_text' => 'زمان‌بندی برگزاری',
        ]);
        if (!empty($missing)) {
            Response::error(reset($missing), 422, $missing);
        }

        try {
            $classId = ClassService::saveClass($input);
            Security::auditLog(Auth::id(), $id > 0 ? 'class_update' : 'class_create', 'class', $classId);
            Response::success('کلاس آموزشی با موفقیت ذخیره شد.', ['id' => $classId]);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function classEnrollments(): never
    {
        $classId = (int)($_GET['class_id'] ?? 0);
        if ($classId <= 0 || !Auth::canManageClass($classId, true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        Response::success('فهرست دانش‌پژوهان کلاس دریافت شد.', [
            'enrollments' => ClassService::getClassEnrollments($classId),
        ]);
    }

    public static function enrollStudent(array $input): never
    {
        $user = Auth::user();
        $classId = (int)($input['class_id'] ?? 0);
        if ($classId <= 0) {
            Response::error('کلاس مشخص نشده است.', 422);
        }

        if ($user['role'] === Auth::ROLE_STUDENT) {
            ClassService::enrollStudent($classId, (int)$user['id'], 'active', null);
            Response::success('ثبت‌نام شما در کلاس با موفقیت انجام شد.');
        }

        if (!Auth::canManageClass($classId, false)) {
            Response::error('شما مجوز ثبت‌نام دانش‌پژوه در این کلاس را ندارید.', 403);
        }

        $studentId = (int)($input['student_id'] ?? 0);
        if ($studentId <= 0) {
            Response::error('دانش‌پژوه انتخاب نشده است.', 422);
        }
        $status = in_array(($input['status'] ?? ''), ['pending', 'active', 'suspended', 'completed'], true)
            ? $input['status'] : 'active';

        ClassService::enrollStudent($classId, $studentId, $status, (int)$user['id']);
        Security::auditLog((int)$user['id'], 'enroll_student', 'class', $classId, ['student_id' => $studentId]);
        Response::success('وضعیت ثبت‌نام دانش‌پژوه در کلاس ثبت شد.');
    }

    public static function updateEnrollmentStatus(array $input): never
    {
        $enrollmentId = (int)($input['enrollment_id'] ?? 0);
        $status = (string)($input['status'] ?? '');
        if ($enrollmentId <= 0 || !in_array($status, ['pending', 'active', 'suspended', 'completed'], true)) {
            Response::error('اطلاعات نامعتبر است.', 422);
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT class_id FROM enrollments WHERE id = ? LIMIT 1');
        $stmt->execute([$enrollmentId]);
        $classId = (int)$stmt->fetchColumn();
        if ($classId <= 0 || !Auth::canManageClass($classId, false)) {
            Response::error('مجوز تغییر وضعیت ثبت‌نام این کلاس را ندارید.', 403);
        }

        ClassService::updateEnrollmentStatus($enrollmentId, $status, (int)Auth::id());
        Response::success('وضعیت ثبت‌نام به‌روزرسانی شد.');
    }

    public static function listUsers(): never
    {
        $role = Auth::role();
        if (!in_array($role, [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN], true)) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        $filter = isset($_GET['role']) ? (string)$_GET['role'] : null;
        Response::success('فهرست کاربران دریافت شد.', ['users' => UserService::listUsers($filter)]);
    }

    public static function saveUser(array $input): never
    {
        $missing = Validator::required($input, ['username' => 'نام کاربری', 'full_name' => 'نام و نام خانوادگی']);
        if (!empty($missing)) {
            Response::error(reset($missing), 422, $missing);
        }

        try {
            $id = UserService::saveUser($input);
            Security::auditLog(Auth::id(), 'user_save', 'user', $id);
            Response::success('اطلاعات کاربر با موفقیت ذخیره شد.', ['id' => $id]);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function getSettings(): never
    {
        if (Auth::role() !== Auth::ROLE_ADMIN) {
            Response::error('فقط مدیریت کل به تنظیمات سامانه دسترسی دارد.', 403);
        }
        $settings = SettingsService::getAll();
        Response::success('تنظیمات دریافت شد.', ['settings' => $settings]);
    }

    public static function uploadSystemAsset(array $config): never
    {
        if (Auth::role() !== Auth::ROLE_ADMIN) {
            Response::error('فقط مدیریت کل مجاز به بارگذاری فایل‌های سیستم است.', 403);
        }
        if (empty($_FILES['image_file'])) {
            Response::error('فایل تصویر انتخاب نشده است.', 422);
        }
        $key = Validator::cleanString($_POST['asset_key'] ?? '', 40);
        if (!in_array($key, ['site_logo', 'login_bg', 'site_bg'], true)) {
            Response::error('نوع فایل سیستمی نامعتبر است.', 422);
        }
        try {
            $url = MediaService::uploadImage($_FILES['image_file'], $config['upload'] ?? [], $key);
            SettingsService::setMany([$key => $url]);
            Security::auditLog(Auth::id(), 'system_asset_upload', 'settings', null, ['key' => $key, 'url' => $url]);
            Response::success('فایل سیستمی بارگذاری و در تنظیمات ثبت شد.', ['key' => $key, 'url' => $url]);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function saveSettings(array $input, array $config = []): never
    {
        if (Auth::role() !== Auth::ROLE_ADMIN) {
            Response::error('فقط مدیر کل اصلی مجاز به تغییر تنظیمات است.', 403);
        }

        $titleMax = (int)($config['limits']['site_title_max'] ?? 45);
        $subtitleMax = (int)($config['limits']['site_subtitle_max'] ?? 70);
        $descMax = (int)($config['limits']['site_description_max'] ?? 160);

        if (array_key_exists('site_title', $input)) {
            $t = trim((string)$input['site_title']);
            if ($t === '') {
                Response::error('نام سایت نمی‌تواند خالی باشد.', 422);
            }
            if (mb_strlen($t, 'UTF-8') > $titleMax) {
                Response::error("نام سایت حداکثر می‌تواند {$titleMax} کاراکتر باشد تا در یک خط نمایش داده شود.", 422);
            }
        }
        if (array_key_exists('site_subtitle', $input)) {
            $sub = trim((string)$input['site_subtitle']);
            if (mb_strlen($sub, 'UTF-8') > $subtitleMax) {
                Response::error("شعار سامانه حداکثر می‌تواند {$subtitleMax} کاراکتر باشد.", 422);
            }
        }
        if (array_key_exists('site_description', $input)) {
            $desc = trim((string)$input['site_description']);
            if (mb_strlen($desc, 'UTF-8') > $descMax) {
                Response::error("توضیحات سایت حداکثر می‌تواند {$descMax} کاراکتر باشد.", 422);
            }
        }

        $allowedKeys = [
            'site_title', 'site_subtitle', 'site_description', 'site_keywords', 'site_domain',
            'site_logo', 'login_bg', 'site_bg', 'default_theme',
            'alocom_base_url', 'alocom_api_key', 'alocom_access_token', 'default_pass_score',
            'question_bank_visible_instructors', 'question_bank_visible_students',
            'teacher_rate_per_session', 'teacher_bonus_per_session',
            'max_file_kb', 'max_audio_mb', 'quota_mb',
            'lock_students', 'lock_instructors', 'lock_msg',
            'sms_gateway_url', 'sms_username', 'sms_password', 'sms_sender',
            'footer_about_text', 'footer_phone', 'footer_email', 'footer_address',
            'footer_col1_title', 'footer_col2_title', 'footer_col3_title',
            'footer_links_json', 'footer_social_links_json', 'footer_enamad_html',
            'footer_copyright_text', 'footer_show_newsletter',
        ];
        $toSave = [];
        foreach ($allowedKeys as $key) {
            if (!array_key_exists($key, $input)) {
                continue;
            }
            $val = (string)$input[$key];
            if ($key === 'site_domain') {
                $val = \App\Core\Url::normalizeDomain($val);
            } elseif ($key === 'footer_enamad_html') {
                $val = Validator::sanitizeTrustBadgeHtml($val);
            } elseif ($key === 'footer_links_json' || $key === 'footer_social_links_json') {
                $decoded = json_decode($val, true);
                $val = is_array($decoded) ? (string)json_encode($decoded, JSON_UNESCAPED_UNICODE) : '[]';
            } elseif ($key === 'footer_show_newsletter') {
                $val = ($val === '1' || $val === 'true' || $val === 'on') ? '1' : '0';
            } else {
                $val = trim($val);
            }
            $toSave[$key] = $val;
        }
        SettingsService::setMany($toSave);

        // همگام‌سازی دامنه و نام سایت در فایل محیطی (در صورت وجود دسترسی نوشتن)
        $envUpdates = [];
        if (isset($toSave['site_domain'])) {
            $envUpdates['APP_DOMAIN'] = $toSave['site_domain'];
        }
        if (isset($toSave['site_title'])) {
            $envUpdates['APP_SITE_NAME'] = $toSave['site_title'];
        }
        if (!empty($envUpdates)) {
            \App\Core\Env::writeEnvFile(APP_ROOT, $envUpdates);
        }

        Security::auditLog(Auth::id(), 'settings_update', 'settings', null);
        Response::success('تنظیمات با موفقیت ذخیره شد.');
    }

    public static function testAlocom(array $config): never
    {
        if (!Auth::isAdmin() && Auth::role() !== Auth::ROLE_VICE_DEAN) {
            Response::error('دسترسی مجاز نیست.', 403);
        }
        $client = new AlocomClient($config['alocom'] ?? []);
        $res = $client->testConnection();
        if (!$res['ok']) {
            Response::error($res['message'] ?? 'اتصال به سرور کلاس آنلاین برقرار نشد.', 400);
        }
        Response::success('اتصال به سرویس کلاس آنلاین با موفقیت برقرار شد.');
    }
}
