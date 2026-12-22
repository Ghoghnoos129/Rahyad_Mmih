<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Validator;
use RuntimeException;

/**
 * سرویس مدیریت کاربران بر اساس سطح دسترسی
 * (با اعتبارسنجی یکتایی نام کاربری انگلیسی، نقش مدیر فرعی، محافظت از مدیر اصلی و قفل‌بودن جنسیت پس از ثبت)
 */
class UserService
{
    public static function listUsers(?string $roleFilter = null): array
    {
        $actor = Auth::user();
        if (!$actor) {
            return [];
        }
        $pdo = Database::getConnection();

        $allRoles = ['admin', 'sub_admin', 'vice_dean', 'author', 'instructor', 'student'];
        $selectCols = 'id, username, email, phone, full_name, gender, role, is_primary_admin, bio, avatar_path, also_teacher, is_active, last_login_at, created_at';

        if (Auth::isAdmin($actor['role'])) {
            if ($roleFilter && in_array($roleFilter, $allRoles, true)) {
                $stmt = $pdo->prepare(
                    "SELECT {$selectCols} FROM users WHERE role = ? ORDER BY id DESC"
                );
                $stmt->execute([$roleFilter]);
                $users = $stmt->fetchAll();
            } else {
                $users = $pdo->query(
                    "SELECT {$selectCols} FROM users ORDER BY id DESC"
                )->fetchAll();
            }

            foreach ($users as &$u) {
                if ($u['role'] === Auth::ROLE_VICE_DEAN) {
                    $u['assigned_course_ids'] = Auth::getViceDeanCourseIds((int)$u['id']);
                }
            }
            return $users;
        }

        if ($actor['role'] === Auth::ROLE_VICE_DEAN) {
            $allowedRoles = ['instructor', 'student'];
            if ($roleFilter && in_array($roleFilter, $allowedRoles, true)) {
                $stmt = $pdo->prepare(
                    "SELECT {$selectCols} FROM users WHERE role = ? ORDER BY id DESC"
                );
                $stmt->execute([$roleFilter]);
                return $stmt->fetchAll();
            }
            return $pdo->query(
                "SELECT {$selectCols} FROM users WHERE role IN ('instructor', 'student') ORDER BY id DESC"
            )->fetchAll();
        }

        return [];
    }

    public static function saveUser(array $data): int
    {
        $actor = Auth::user();
        if (!$actor) {
            throw new RuntimeException('عدم احراز هویت.');
        }

        $pdo = Database::getConnection();
        $id = (int)($data['id'] ?? 0);
        $rawUsername = (string)($data['username'] ?? '');
        if (Validator::containsNonLatinUsernameChars($rawUsername)) {
            throw new RuntimeException('نام کاربری فقط باید شامل حروف انگلیسی و اعداد باشد (حروف فارسی مجاز نیست).');
        }
        $username = Validator::normalizeUsername($rawUsername);
        if (!Validator::isValidUsername($username)) {
            throw new RuntimeException('نام کاربری باید ۴ تا ۳۲ کاراکتر و فقط شامل حروف انگلیسی و اعداد (یا _ . -) باشد.');
        }

        $fullName = Validator::cleanString($data['full_name'] ?? '', 140);
        $email = Validator::cleanString($data['email'] ?? '', 160) ?: null;
        $phone = Validator::cleanString($data['phone'] ?? '', 24) ?: null;
        $bio = trim((string)($data['bio'] ?? '')) ?: null;
        $requestedRole = (string)($data['role'] ?? 'student');
        $requestedGender = trim((string)($data['gender'] ?? ''));
        $isActive = isset($data['is_active']) ? (!empty($data['is_active']) ? 1 : 0) : 1;
        $alsoTeacher = (Auth::isAdmin($actor['role']) && !empty($data['also_teacher'])) ? 1 : 0;
        $password = (string)($data['password'] ?? '');

        if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('فرمت ایمیل معتبر نیست.');
        }

        if (!in_array($requestedRole, ['admin', 'sub_admin', 'vice_dean', 'author', 'instructor', 'student'], true)) {
            throw new RuntimeException('نقش کاربری نامعتبر است.');
        }

        if ($actor['role'] === Auth::ROLE_VICE_DEAN) {
            if (!in_array($requestedRole, [Auth::ROLE_INSTRUCTOR, Auth::ROLE_STUDENT], true)) {
                throw new RuntimeException('معاون آموزشی تنها مجاز به ثبت یا ویرایش استاد و دانش‌پژوه است.');
            }
        } elseif ($actor['role'] === Auth::ROLE_SUB_ADMIN) {
            if ($requestedRole === Auth::ROLE_ADMIN) {
                throw new RuntimeException('مدیر فرعی مجاز به ایجاد یا ارتقا به نقش «مدیر کل اصلی» نیست.');
            }
        } elseif ($actor['role'] !== Auth::ROLE_ADMIN) {
            throw new RuntimeException('شما مجوز مدیریت کاربران را ندارید.');
        }

        // بررسی یکتایی نام کاربری (غیرحساس به حروف بزرگ/کوچک)
        $dupStmt = $pdo->prepare('SELECT id FROM users WHERE LOWER(username) = LOWER(?) AND id != ? LIMIT 1');
        $dupStmt->execute([$username, $id]);
        if ($dupStmt->fetchColumn()) {
            throw new RuntimeException('این نام کاربری قبلاً در سامانه ثبت شده است و قابل استفاده نیست.');
        }

        if ($email !== null) {
            $dupEmailStmt = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = LOWER(?) AND id != ? LIMIT 1');
            $dupEmailStmt->execute([$email, $id]);
            if ($dupEmailStmt->fetchColumn()) {
                throw new RuntimeException('این ایمیل قبلاً برای کاربر دیگری ثبت شده است.');
            }
        }

        if ($id > 0) {
            $existingStmt = $pdo->prepare('SELECT role, is_primary_admin, gender FROM users WHERE id = ? LIMIT 1');
            $existingStmt->execute([$id]);
            $existingRow = $existingStmt->fetch();
            if (!$existingRow) {
                throw new RuntimeException('کاربر یافت نشد.');
            }
            $existingRole = (string)$existingRow['role'];
            $isPrimaryTarget = (int)($existingRow['is_primary_admin'] ?? 0) === 1;
            $existingGender = ($existingRow['gender'] ?? null) ?: null;

            if ($isPrimaryTarget && $actor['role'] !== Auth::ROLE_ADMIN) {
                throw new RuntimeException('تنها مدیر کل اصلی مجاز به ویرایش حساب خود است.');
            }
            if ($isPrimaryTarget) {
                $requestedRole = Auth::ROLE_ADMIN;
                $isActive = 1;
            }
            if ($actor['role'] === Auth::ROLE_VICE_DEAN && !in_array($existingRole, [Auth::ROLE_INSTRUCTOR, Auth::ROLE_STUDENT], true)) {
                throw new RuntimeException('مجاز به ویرایش این کاربر نیستید.');
            }
            if ($actor['role'] === Auth::ROLE_SUB_ADMIN && $existingRole === Auth::ROLE_ADMIN) {
                throw new RuntimeException('مدیر فرعی مجاز به ویرایش مدیر کل اصلی نیست.');
            }

            // جنسیت پس از تعیین قابل تغییر نیست
            if ($existingGender !== null) {
                $finalGender = $existingGender;
            } else {
                $finalGender = in_array($requestedGender, ['male', 'female'], true) ? $requestedGender : null;
            }

            if ($password !== '') {
                if (mb_strlen($password) < 6) {
                    throw new RuntimeException('رمز عبور باید حداقل ۶ کاراکتر باشد.');
                }
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $stmt = $pdo->prepare(
                    'UPDATE users SET username = ?, email = ?, phone = ?, full_name = ?, gender = ?, role = ?, bio = ?, also_teacher = ?, is_active = ?, password_hash = ? WHERE id = ?'
                );
                $stmt->execute([$username, $email, $phone, $fullName, $finalGender, $requestedRole, $bio, $alsoTeacher, $isActive, $hash, $id]);
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE users SET username = ?, email = ?, phone = ?, full_name = ?, gender = ?, role = ?, bio = ?, also_teacher = ?, is_active = ? WHERE id = ?'
                );
                $stmt->execute([$username, $email, $phone, $fullName, $finalGender, $requestedRole, $bio, $alsoTeacher, $isActive, $id]);
            }
            $userId = $id;
        } else {
            if (mb_strlen($password) < 6) {
                throw new RuntimeException('رمز عبور کاربر جدید باید حداقل ۶ کاراکتر باشد.');
            }
            if ($requestedGender !== '' && !in_array($requestedGender, ['male', 'female'], true)) {
                throw new RuntimeException('مقدار جنسیت معتبر نیست.');
            }
            $finalGender = in_array($requestedGender, ['male', 'female'], true) ? $requestedGender : null;
            // مدیر کل اصلی فقط از طریق فرآیند نصب اولیه ایجاد می‌شود؛ حساب‌های مدیریتی جدید از پنل به صورت مدیر فرعی ثبت می‌شوند.
            if ($requestedRole === Auth::ROLE_ADMIN) {
                $requestedRole = Auth::ROLE_SUB_ADMIN;
            }
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare(
                'INSERT INTO users (username, email, phone, password_hash, full_name, gender, role, is_primary_admin, bio, also_teacher, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?)'
            );
            $stmt->execute([$username, $email, $phone, $hash, $fullName, $finalGender, $requestedRole, $bio, $alsoTeacher, $isActive]);
            $userId = (int)$pdo->lastInsertId();
        }

        if (Auth::isAdmin($actor['role']) && $requestedRole === Auth::ROLE_VICE_DEAN && isset($data['assigned_course_ids']) && is_array($data['assigned_course_ids'])) {
            $pdo->prepare('DELETE FROM course_vice_deans WHERE user_id = ?')->execute([$userId]);
            $ins = $pdo->prepare('INSERT IGNORE INTO course_vice_deans (course_id, user_id) VALUES (?, ?)');
            foreach ($data['assigned_course_ids'] as $cid) {
                $cid = (int)$cid;
                if ($cid > 0) {
                    $ins->execute([$cid, $userId]);
                }
            }
        }

        return $userId;
    }

    public static function listPublicInstructors(): array
    {
        $pdo = Database::getConnection();
        $rows = $pdo->query(
            "SELECT u.id, u.full_name, u.username, u.bio, u.avatar_path, u.role, u.also_teacher,
                    (SELECT COUNT(*) FROM classes cl WHERE cl.instructor_id = u.id AND cl.status IN ('active','upcoming')) AS active_classes_count,
                    (SELECT COUNT(DISTINCT e.student_id)
                     FROM classes cl2
                     INNER JOIN enrollments e ON e.class_id = cl2.id AND e.status = 'active'
                     WHERE cl2.instructor_id = u.id) AS students_count
             FROM users u
             WHERE u.is_active = 1 AND (u.role = 'instructor' OR u.also_teacher = 1)
             ORDER BY active_classes_count DESC, u.id ASC"
        )->fetchAll();

        $cStmt = $pdo->prepare(
            "SELECT cl.id, cl.title AS class_title, c.title AS course_title, c.slug AS course_slug, t.title AS term_title
             FROM classes cl
             INNER JOIN courses c ON c.id = cl.course_id
             INNER JOIN terms t ON t.id = cl.term_id
             WHERE cl.instructor_id = ? AND cl.status IN ('active','upcoming')
             ORDER BY cl.id DESC LIMIT 6"
        );
        foreach ($rows as &$r) {
            $cStmt->execute([(int)$r['id']]);
            $r['classes'] = $cStmt->fetchAll();
        }
        return $rows;
    }
}
