<?php
declare(strict_types=1);

namespace App\Core;

/**
 * مدیریت احراز هویت و کنترل دسترسی مبتنی بر نقش
 * (مدیر کل اصلی، مدیر فرعی، معاون آموزشی دوره، نویسنده، استاد، دانش‌پژوه)
 */
class Auth
{
    public const ROLE_ADMIN = 'admin';
    public const ROLE_SUB_ADMIN = 'sub_admin';
    public const ROLE_VICE_DEAN = 'vice_dean';
    public const ROLE_AUTHOR = 'author';
    public const ROLE_INSTRUCTOR = 'instructor';
    public const ROLE_STUDENT = 'student';

    private static ?array $cachedUser = null;

    public static function user(): ?array
    {
        if (self::$cachedUser !== null) {
            return self::$cachedUser;
        }

        $userId = $_SESSION['user_id'] ?? null;
        if (!$userId) {
            return null;
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([(int)$userId]);
        $user = $stmt->fetch();

        if (!$user || !(int)$user['is_active']) {
            self::logout();
            return null;
        }

        unset($user['password_hash'], $user['failed_login_attempts'], $user['locked_until']);
        $user['color_theme'] = ($user['color_theme'] ?? '') ?: 'navy_gold';
        $user['ui_mode'] = ($user['ui_mode'] ?? '') ?: 'simple';
        $user['also_teacher'] = (int)($user['also_teacher'] ?? 0);
        $user['is_primary_admin'] = (int)($user['is_primary_admin'] ?? 0);
        $user['gender'] = ($user['gender'] ?? null) ?: null;
        $user['dashboard_prefs'] = $user['dashboard_prefs'] ?? null;

        self::$cachedUser = $user;
        return $user;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int)$u['id'] : null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function role(): ?string
    {
        $u = self::user();
        return $u ? $u['role'] : null;
    }

    /**
     * آیا نقش داده شده (یا کاربر جاری) مدیر کل یا مدیر فرعی است؟
     */
    public static function isAdmin(?string $role = null): bool
    {
        $r = $role ?? self::role();
        return in_array($r, [self::ROLE_ADMIN, self::ROLE_SUB_ADMIN], true);
    }

    /**
     * آیا کاربر جاری مدیر کل اصلی سامانه است؟
     */
    public static function isPrimaryAdmin(?array $user = null): bool
    {
        $u = $user ?? self::user();
        return $u !== null && $u['role'] === self::ROLE_ADMIN && (int)($u['is_primary_admin'] ?? 0) === 1;
    }

    public static function roleLabel(string $role): string
    {
        return match ($role) {
            self::ROLE_ADMIN => 'مدیر کل اصلی',
            self::ROLE_SUB_ADMIN => 'مدیر فرعی',
            self::ROLE_VICE_DEAN => 'معاون آموزشی',
            self::ROLE_AUTHOR => 'نویسنده / مسئول مطالب',
            self::ROLE_INSTRUCTOR => 'استاد / مدرس',
            self::ROLE_STUDENT => 'دانش‌پژوه',
            default => 'کاربر',
        };
    }

    public static function genderLabel(?string $gender): string
    {
        return match ($gender) {
            'male' => 'مرد',
            'female' => 'زن',
            default => 'تعیین نشده',
        };
    }

    /**
     * ورود فقط از طریق نام کاربری (فقط انگلیسی/عدد با تبدیل خودکار ارقام فارسی به انگلیسی)
     */
    public static function attempt(string $username, string $password, int $maxAttempts = 5, int $lockoutMinutes = 15): array
    {
        if (Validator::containsNonLatinUsernameChars($username)) {
            return ['ok' => false, 'message' => 'نام کاربری فقط باید شامل حروف انگلیسی و اعداد باشد.'];
        }
        $cleanUsername = Validator::normalizeUsername($username);
        if ($cleanUsername === '') {
            return ['ok' => false, 'message' => 'لطفاً نام کاربری را وارد کنید.'];
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
        $stmt->execute([$cleanUsername]);
        $user = $stmt->fetch();

        if (!$user) {
            Security::auditLog(null, 'login_failed_unknown', 'user', null, ['username' => $cleanUsername]);
            return ['ok' => false, 'message' => 'نام کاربری یا رمز عبور اشتباه است.'];
        }

        if (!(int)$user['is_active']) {
            return ['ok' => false, 'message' => 'حساب کاربری شما غیرفعال است. با مدیریت تماس بگیرید.'];
        }

        // بررسی قفل موقت سامانه برای نقش‌های غیر از مدیریت کل / فرعی
        if (!self::isAdmin($user['role'])) {
            try {
                $lockKey = match ($user['role']) {
                    self::ROLE_STUDENT => 'lock_students',
                    self::ROLE_INSTRUCTOR => 'lock_instructors',
                    default => null,
                };
                if ($lockKey !== null) {
                    $lkStmt = $pdo->prepare('SELECT setting_key, setting_value FROM settings WHERE setting_key IN (?, "lock_msg")');
                    $lkStmt->execute([$lockKey]);
                    $lkRows = $lkStmt->fetchAll(\PDO::FETCH_KEY_PAIR);
                    if (($lkRows[$lockKey] ?? '0') === '1') {
                        Security::auditLog((int)$user['id'], 'login_blocked_role_lock', 'user', (int)$user['id']);
                        $lockMsg = trim((string)($lkRows['lock_msg'] ?? ''));
                        return [
                            'ok' => false,
                            'message' => $lockMsg !== '' ? $lockMsg : 'ورود برای نقش کاربری شما موقتاً توسط مدیریت بسته شده است.',
                        ];
                    }
                }
            } catch (\Throwable $e) {
                // در صورت نبود جدول یا کلید تنظیمات در دیتابیس قدیمی، ورود مسدود نشود
            }
        }

        if (!empty($user['locked_until']) && strtotime($user['locked_until']) > time()) {
            $remain = (int)ceil((strtotime($user['locked_until']) - time()) / 60);
            return ['ok' => false, 'message' => "حساب به دلیل تلاش‌های ناموفق موقتاً قفل شده است. {$remain} دقیقه دیگر تلاش کنید."];
        }

        if (!password_verify($password, $user['password_hash'])) {
            $attempts = (int)$user['failed_login_attempts'] + 1;
            $lockedUntil = null;
            if ($attempts >= $maxAttempts) {
                $lockedUntil = date('Y-m-d H:i:s', time() + ($lockoutMinutes * 60));
            }
            $upd = $pdo->prepare('UPDATE users SET failed_login_attempts = ?, locked_until = ? WHERE id = ?');
            $upd->execute([$attempts, $lockedUntil, (int)$user['id']]);
            Security::auditLog((int)$user['id'], 'login_failed_password', 'user', (int)$user['id']);
            return ['ok' => false, 'message' => 'نام کاربری یا رمز عبور اشتباه است.'];
        }

        if (password_needs_rehash($user['password_hash'], PASSWORD_BCRYPT)) {
            $newHash = password_hash($password, PASSWORD_BCRYPT);
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$newHash, (int)$user['id']]);
        }

        $pdo->prepare('UPDATE users SET failed_login_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?')
            ->execute([(int)$user['id']]);

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['_created_at'] = time();
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        self::$cachedUser = null;

        Security::auditLog((int)$user['id'], 'login_success', 'user', (int)$user['id']);
        return ['ok' => true, 'user' => self::user()];
    }

    public static function logout(): void
    {
        $uid = $_SESSION['user_id'] ?? null;
        if ($uid) {
            Security::auditLog((int)$uid, 'logout', 'user', (int)$uid);
        }
        self::$cachedUser = null;
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public static function viceDeanManagesCourse(int $userId, int $courseId): bool
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT 1 FROM course_vice_deans WHERE user_id = ? AND course_id = ? LIMIT 1');
        $stmt->execute([$userId, $courseId]);
        return (bool)$stmt->fetchColumn();
    }

    public static function getViceDeanCourseIds(int $userId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT course_id FROM course_vice_deans WHERE user_id = ?');
        $stmt->execute([$userId]);
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function canManageCourse(int $courseId): bool
    {
        $user = self::user();
        if (!$user) {
            return false;
        }
        if (self::isAdmin($user['role'])) {
            return true;
        }
        if ($user['role'] === self::ROLE_VICE_DEAN) {
            return self::viceDeanManagesCourse((int)$user['id'], $courseId);
        }
        return false;
    }

    public static function canManageClass(int $classId, bool $allowInstructor = true): bool
    {
        $user = self::user();
        if (!$user) {
            return false;
        }
        if (self::isAdmin($user['role'])) {
            return true;
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT course_id, instructor_id FROM classes WHERE id = ? LIMIT 1');
        $stmt->execute([$classId]);
        $cls = $stmt->fetch();
        if (!$cls) {
            return false;
        }

        if ($user['role'] === self::ROLE_VICE_DEAN) {
            return self::viceDeanManagesCourse((int)$user['id'], (int)$cls['course_id']);
        }
        if ($allowInstructor && $user['role'] === self::ROLE_INSTRUCTOR) {
            return (int)$cls['instructor_id'] === (int)$user['id'];
        }
        return false;
    }

    public static function isStudentEnrolledInClass(int $studentId, int $classId): bool
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            "SELECT 1 FROM enrollments WHERE student_id = ? AND class_id = ? AND status IN ('active','completed') LIMIT 1"
        );
        $stmt->execute([$studentId, $classId]);
        return (bool)$stmt->fetchColumn();
    }
}
