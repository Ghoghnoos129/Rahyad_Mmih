<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Response;
use App\Core\Security;
use App\Core\Validator;
use App\Services\CommentService;
use App\Services\CourseService;
use App\Services\PostService;
use App\Services\SliderService;
use App\Services\SystemToolsService;
use App\Services\TagService;
use App\Services\UserService;

/**
 * کنترلر صفحات عمومی وب‌سایت و احراز هویت
 */
class PublicController
{
    public static function homeData(): never
    {
        $search = isset($_GET['search']) ? (string)$_GET['search'] : null;
        $category = isset($_GET['category']) ? (string)$_GET['category'] : null;
        $tag = isset($_GET['tag']) ? (string)$_GET['tag'] : null;

        Response::success('اطلاعات صفحه اصلی دریافت شد.', [
            'sliders' => SliderService::listPublicSliders(),
            'courses' => CourseService::listPublicCourses($search, $category, $tag),
            'categories' => CourseService::getPublicCategories(),
            'instructors' => UserService::listPublicInstructors(),
            'posts' => PostService::listPublicPosts($search, $tag, 9),
            'tags' => TagService::listAllTags(),
        ]);
    }

    public static function listInstructors(): never
    {
        Response::success('فهرست اساتید دریافت شد.', [
            'instructors' => UserService::listPublicInstructors(),
        ]);
    }

    public static function listCourses(): never
    {
        $search = isset($_GET['search']) ? (string)$_GET['search'] : null;
        $category = isset($_GET['category']) ? (string)$_GET['category'] : null;
        $tag = isset($_GET['tag']) ? (string)$_GET['tag'] : null;

        $courses = CourseService::listPublicCourses($search, $category, $tag);
        $categories = CourseService::getPublicCategories();

        Response::success('فهرست دوره‌ها دریافت شد.', [
            'courses' => $courses,
            'categories' => $categories,
        ]);
    }

    public static function courseDetail(): never
    {
        $idOrSlug = trim((string)($_GET['slug'] ?? ($_GET['id'] ?? '')));
        if ($idOrSlug === '' || $idOrSlug === '0') {
            Response::error('شناسه دوره نامعتبر است.', 422);
        }
        $course = CourseService::getCourseDetail($idOrSlug, true);
        if (!$course) {
            Response::error('دوره مورد نظر یافت نشد.', 404);
        }
        Response::success('جزئیات دوره دریافت شد.', ['course' => $course]);
    }

    public static function listPosts(): never
    {
        $archive = PostService::listArchiveData([
            'search' => $_GET['search'] ?? '',
            'category' => $_GET['category'] ?? '',
            'tag' => $_GET['tag'] ?? '',
            'sort' => $_GET['sort'] ?? 'newest',
            'page' => (int)($_GET['page'] ?? 1),
            'per_page' => (int)($_GET['per_page'] ?? 6),
        ]);
        Response::success('پست‌ها دریافت شد.', array_merge(['posts' => $archive['items']], $archive));
    }

    public static function postDetail(): never
    {
        $idOrSlug = trim((string)($_GET['slug'] ?? ($_GET['id'] ?? '')));
        if ($idOrSlug === '' || $idOrSlug === '0') {
            Response::error('شناسه پست نامعتبر است.', 422);
        }
        $post = PostService::getPost($idOrSlug, true);
        if (!$post) {
            Response::error('پست مورد نظر یافت نشد.', 404);
        }
        $post['comments'] = CommentService::listApprovedForPost((int)$post['id']);
        Response::success('جزئیات پست دریافت شد.', ['post' => $post]);
    }

    public static function listPostComments(): never
    {
        $postId = (int)($_GET['post_id'] ?? 0);
        if ($postId <= 0) {
            Response::error('شناسه مطلب نامعتبر است.', 422);
        }
        Response::success('دیدگاه‌ها دریافت شد.', [
            'comments' => CommentService::listApprovedForPost($postId),
        ]);
    }

    public static function forgotPassword(array $input): never
    {
        try {
            $id = SystemToolsService::submitPasswordResetRequest(
                (string)($input['identifier'] ?? ''),
                isset($input['phone']) ? (string)$input['phone'] : null
            );
            Security::auditLog(null, 'password_reset_request', 'user', null, ['identifier' => $input['identifier'] ?? '']);
            Response::success('درخواست بازیابی رمز عبور شما ثبت شد و توسط مدیریت بررسی می‌گردد.', ['id' => $id]);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public static function login(array $input, array $config): never
    {
        $rawIdentifier = (string)($input['username'] ?? '');
        $password = (string)($input['password'] ?? '');

        if (trim($rawIdentifier) === '' || $password === '') {
            Response::error('لطفاً نام کاربری و رمز عبور را وارد کنید.', 422);
        }
        if (Validator::containsNonLatinUsernameChars($rawIdentifier)) {
            Response::error('نام کاربری فقط باید شامل حروف انگلیسی و اعداد باشد. ورود تنها از طریق نام کاربری امکان‌پذیر است.', 422);
        }
        $username = Validator::normalizeUsername($rawIdentifier);

        $maxAttempts = (int)($config['security']['max_login_attempts'] ?? 5);
        $lockoutMin = (int)($config['security']['lockout_minutes'] ?? 15);

        $res = Auth::attempt($username, $password, $maxAttempts, $lockoutMin);
        if (!$res['ok']) {
            Response::error($res['message'], 401);
        }

        Response::success('ورود با موفقیت انجام شد.', [
            'user' => $res['user'],
            'csrf_token' => Security::getCsrfToken(),
            'redirect' => 'panel.php',
        ]);
    }

    public static function register(array $input): never
    {
        $missing = Validator::required($input, [
            'full_name' => 'نام و نام خانوادگی',
            'username' => 'نام کاربری',
            'gender' => 'جنسیت',
            'phone' => 'شماره تلفن همراه',
            'password' => 'رمز عبور',
        ]);
        if (!empty($missing)) {
            Response::error(reset($missing), 422, $missing);
        }

        $rawUsername = (string)$input['username'];
        if (Validator::containsNonLatinUsernameChars($rawUsername)) {
            Response::error('نام کاربری فقط باید شامل حروف انگلیسی و اعداد باشد (حروف فارسی مجاز نیست).', 422);
        }
        $username = Validator::normalizeUsername($rawUsername);
        if (!Validator::isValidUsername($username)) {
            Response::error('نام کاربری باید ۴ تا ۳۲ کاراکتر و فقط شامل حروف انگلیسی و اعداد باشد.', 422);
        }

        $gender = trim((string)($input['gender'] ?? ''));
        if (!in_array($gender, ['male', 'female'], true)) {
            Response::error('لطفاً جنسیت خود را انتخاب کنید (پس از ثبت‌نام قابل تغییر نیست).', 422);
        }

        $phone = Validator::normalizePhone((string)($input['phone'] ?? ''));
        if (!Validator::isValidIranMobile($phone)) {
            Response::error('شماره تلفن همراه الزامی است و باید معتبر باشد (مثال: 09123456789).', 422);
        }

        $password = (string)$input['password'];
        if (mb_strlen($password) < 6) {
            Response::error('رمز عبور باید حداقل ۶ کاراکتر باشد.', 422);
        }

        $fullName = Validator::cleanString($input['full_name'], 140);
        $email = Validator::cleanString($input['email'] ?? '', 160) ?: null;

        if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::error('فرمت ایمیل معتبر نیست.', 422);
        }

        $pdo = Database::getConnection();
        $chk = $pdo->prepare('SELECT id FROM users WHERE LOWER(username) = LOWER(?) OR (? IS NOT NULL AND LOWER(email) = LOWER(?)) LIMIT 1');
        $chk->execute([$username, $email, $email]);
        if ($chk->fetchColumn()) {
            Response::error('نام کاربری یا ایمیل قبلاً ثبت شده است.', 409);
        }

        $hash = password_hash($password, PASSWORD_BCRYPT);
        $ins = $pdo->prepare(
            'INSERT INTO users (username, email, phone, password_hash, full_name, gender, role, is_primary_admin, is_active)
             VALUES (?, ?, ?, ?, ?, ?, "student", 0, 1)'
        );
        $ins->execute([$username, $email, $phone, $hash, $fullName, $gender]);
        $newId = (int)$pdo->lastInsertId();

        Security::auditLog($newId, 'student_register', 'user', $newId, ['gender' => $gender]);
        Auth::attempt($username, $password);

        Response::success('ثبت‌نام شما با موفقیت انجام شد.', [
            'redirect' => 'panel.php',
            'csrf_token' => Security::getCsrfToken(),
        ], 201);
    }
}
