<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Validator;
use RuntimeException;

/**
 * سرویس مدیریت قالب‌های مدرک و صدور/تولید تصویر گواهینامه برای دانش‌پژوهان
 */
class CertificateService
{
    public static function defaultLayout(): array
    {
        return [
            'student_name' => ['enabled' => true, 'x' => 50, 'y' => 45, 'size' => 40, 'color' => '#133b78', 'bold' => true],
            'course_title' => ['enabled' => true, 'x' => 50, 'y' => 56, 'size' => 26, 'color' => '#0f2947', 'bold' => true],
            'term_title' => ['enabled' => true, 'x' => 50, 'y' => 63, 'size' => 20, 'color' => '#475569', 'bold' => false],
            'score_text' => ['enabled' => true, 'x' => 50, 'y' => 70, 'size' => 22, 'color' => '#0d7f63', 'bold' => true],
            'issue_date' => ['enabled' => true, 'x' => 24, 'y' => 83, 'size' => 18, 'color' => '#1e293b', 'bold' => false],
            'certificate_code' => ['enabled' => true, 'x' => 76, 'y' => 83, 'size' => 16, 'color' => '#9c7120', 'bold' => true],
            'custom_note' => ['enabled' => false, 'x' => 50, 'y' => 76, 'size' => 17, 'color' => '#334155', 'bold' => false],
        ];
    }

    public static function sanitizeLayout(mixed $raw): array
    {
        $defaults = self::defaultLayout();
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($raw)) {
            $raw = [];
        }

        $out = [];
        foreach ($defaults as $field => $def) {
            $cfg = is_array($raw[$field] ?? null) ? $raw[$field] : [];
            $color = trim((string)($cfg['color'] ?? $def['color']));
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
                $color = $def['color'];
            }
            $out[$field] = [
                'enabled' => array_key_exists('enabled', $cfg) ? (bool)$cfg['enabled'] : $def['enabled'],
                'x' => max(2, min(98, (float)($cfg['x'] ?? $def['x']))),
                'y' => max(2, min(98, (float)($cfg['y'] ?? $def['y']))),
                'size' => max(10, min(96, (int)($cfg['size'] ?? $def['size']))),
                'color' => $color,
                'bold' => array_key_exists('bold', $cfg) ? (bool)$cfg['bold'] : $def['bold'],
            ];
        }
        return $out;
    }

    public static function listTemplates(array $actor): array
    {
        $pdo = Database::getConnection();
        $sql = 'SELECT ct.*, c.title AS course_title, u.full_name AS creator_name
                FROM certificate_templates ct
                LEFT JOIN courses c ON c.id = ct.course_id
                LEFT JOIN users u ON u.id = ct.created_by';
        $params = [];

        if ($actor['role'] === Auth::ROLE_VICE_DEAN) {
            $cIds = Auth::getViceDeanCourseIds((int)$actor['id']);
            if (empty($cIds)) {
                $sql .= ' WHERE ct.course_id IS NULL';
            } else {
                $in = implode(',', array_map('intval', $cIds));
                $sql .= " WHERE (ct.course_id IS NULL OR ct.course_id IN ({$in}))";
            }
        }
        $sql .= ' ORDER BY ct.id DESC';
        $rows = $pdo->query($sql)->fetchAll();
        foreach ($rows as &$r) {
            $r['layout'] = self::sanitizeLayout($r['layout_json'] ?? '');
        }
        return $rows;
    }

    public static function saveTemplate(array $data, array $actor): int
    {
        if (!in_array($actor['role'], [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN], true)) {
            throw new RuntimeException('شما مجاز به ثبت قالب مدرک نیستید.');
        }

        $id = (int)($data['id'] ?? 0);
        $title = Validator::cleanString($data['title'] ?? '', 180);
        $bgImage = Validator::cleanString($data['background_image'] ?? '', 255);
        $courseId = !empty($data['course_id']) ? (int)$data['course_id'] : null;

        if ($title === '' || $bgImage === '') {
            throw new RuntimeException('عنوان قالب و بارگذاری تصویر نمونه مدرک الزامی است.');
        }

        if ($actor['role'] === Auth::ROLE_VICE_DEAN) {
            if ($courseId === null || !Auth::canManageCourse($courseId)) {
                throw new RuntimeException('معاون آموزشی فقط مجاز به تعریف قالب برای دوره‌های تحت مدیریت خود است.');
            }
        }

        $layoutJson = (string)json_encode(self::sanitizeLayout($data['layout'] ?? ($data['layout_json'] ?? [])), JSON_UNESCAPED_UNICODE);
        $pdo = Database::getConnection();

        if ($id > 0) {
            $chk = $pdo->prepare('SELECT course_id FROM certificate_templates WHERE id = ? LIMIT 1');
            $chk->execute([$id]);
            $oldCid = $chk->fetchColumn();
            if ($oldCid === false) {
                throw new RuntimeException('قالب مورد نظر یافت نشد.');
            }
            if ($actor['role'] === Auth::ROLE_VICE_DEAN && (!(int)$oldCid || !Auth::canManageCourse((int)$oldCid))) {
                throw new RuntimeException('مجاز به ویرایش این قالب نیستید.');
            }

            $pdo->prepare(
                'UPDATE certificate_templates SET course_id = ?, title = ?, background_image = ?, layout_json = ? WHERE id = ?'
            )->execute([$courseId, $title, $bgImage, $layoutJson, $id]);
            return $id;
        }

        $pdo->prepare(
            'INSERT INTO certificate_templates (course_id, title, background_image, layout_json, created_by) VALUES (?, ?, ?, ?, ?)'
        )->execute([$courseId, $title, $bgImage, $layoutJson, (int)$actor['id']]);

        return (int)$pdo->lastInsertId();
    }

    public static function deleteTemplate(int $id, array $actor): void
    {
        if (!in_array($actor['role'], [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN], true)) {
            throw new RuntimeException('دسترسی مجاز نیست.');
        }
        $pdo = Database::getConnection();
        $chk = $pdo->prepare('SELECT course_id FROM certificate_templates WHERE id = ? LIMIT 1');
        $chk->execute([$id]);
        $cid = $chk->fetchColumn();
        if ($cid === false) {
            throw new RuntimeException('قالب یافت نشد.');
        }
        if ($actor['role'] === Auth::ROLE_VICE_DEAN && (!(int)$cid || !Auth::canManageCourse((int)$cid))) {
            throw new RuntimeException('مجاز به حذف این قالب نیستید.');
        }
        $pdo->prepare('DELETE FROM certificate_templates WHERE id = ?')->execute([$id]);
    }

    public static function listCertificates(array $actor, ?int $courseId = null): array
    {
        $pdo = Database::getConnection();
        $sql = 'SELECT ic.*,
                       ct.title AS template_title, ct.background_image, ct.layout_json,
                       u.full_name AS student_name, u.username AS student_username, u.avatar_path AS student_avatar,
                       c.title AS course_title, t.title AS term_title,
                       ib.full_name AS issued_by_name
                FROM issued_certificates ic
                INNER JOIN certificate_templates ct ON ct.id = ic.template_id
                INNER JOIN users u ON u.id = ic.student_id
                INNER JOIN courses c ON c.id = ic.course_id
                LEFT JOIN terms t ON t.id = ic.term_id
                LEFT JOIN users ib ON ib.id = ic.issued_by';

        $where = [];
        $params = [];

        if ($actor['role'] === Auth::ROLE_STUDENT) {
            $where[] = 'ic.student_id = ?';
            $params[] = (int)$actor['id'];
        } elseif ($actor['role'] === Auth::ROLE_VICE_DEAN) {
            $cIds = Auth::getViceDeanCourseIds((int)$actor['id']);
            if (empty($cIds)) {
                return [];
            }
            $in = implode(',', array_map('intval', $cIds));
            $where[] = "ic.course_id IN ({$in})";
        } elseif (!Auth::isAdmin($actor['role'])) {
            return [];
        }

        if ($courseId !== null && $courseId > 0) {
            $where[] = 'ic.course_id = ?';
            $params[] = $courseId;
        }

        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY ic.id DESC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['layout'] = self::sanitizeLayout($r['layout_json'] ?? '');
        }
        return $rows;
    }

    public static function issueCertificate(array $data, array $actor): array
    {
        if (!in_array($actor['role'], [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN], true)) {
            throw new RuntimeException('فقط مدیریت کل و معاون آموزشی مجاز به صدور مدرک هستند.');
        }

        $templateId = (int)($data['template_id'] ?? 0);
        $courseId = (int)($data['course_id'] ?? 0);
        $termId = !empty($data['term_id']) ? (int)$data['term_id'] : null;
        $scoreText = Validator::cleanString($data['score_text'] ?? '', 80) ?: null;
        $issueDate = Validator::cleanString($data['issue_date'] ?? '', 32);
        $customNote = Validator::cleanString($data['custom_note'] ?? '', 300) ?: null;

        if ($templateId <= 0 || $courseId <= 0 || $issueDate === '') {
            throw new RuntimeException('انتخاب قالب مدرک، دوره و تاریخ صدور الزامی است.');
        }

        if (!Auth::canManageCourse($courseId)) {
            throw new RuntimeException('شما مجوز صدور مدرک برای این دوره را ندارید.');
        }

        $pdo = Database::getConnection();
        $tplStmt = $pdo->prepare('SELECT * FROM certificate_templates WHERE id = ? LIMIT 1');
        $tplStmt->execute([$templateId]);
        $tpl = $tplStmt->fetch();
        if (!$tpl) {
            throw new RuntimeException('قالب انتخاب‌شده یافت نشد.');
        }

        $cStmt = $pdo->prepare('SELECT id, title FROM courses WHERE id = ? LIMIT 1');
        $cStmt->execute([$courseId]);
        $course = $cStmt->fetch();
        if (!$course) {
            throw new RuntimeException('دوره انتخاب‌شده یافت نشد.');
        }

        $studentIds = [];
        if (!empty($data['student_ids']) && is_array($data['student_ids'])) {
            foreach ($data['student_ids'] as $sid) {
                if ((int)$sid > 0) {
                    $studentIds[] = (int)$sid;
                }
            }
        } elseif (!empty($data['student_id'])) {
            $studentIds[] = (int)$data['student_id'];
        }
        $studentIds = array_values(array_unique($studentIds));

        if (empty($studentIds)) {
            throw new RuntimeException('حداقل یک دانش‌پژوه را برای اعطای مدرک انتخاب کنید.');
        }

        $findExist = $pdo->prepare('SELECT id, certificate_code FROM issued_certificates WHERE student_id = ? AND course_id = ? LIMIT 1');
        $insStmt = $pdo->prepare(
            'INSERT INTO issued_certificates (certificate_code, template_id, student_id, course_id, term_id, score_text, issue_date, custom_note, rendered_image_path, issued_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULL, ?)'
        );
        $updStmt = $pdo->prepare(
            'UPDATE issued_certificates SET template_id = ?, term_id = ?, score_text = ?, issue_date = ?, custom_note = ?, rendered_image_path = NULL, issued_by = ?
             WHERE id = ?'
        );

        $issuedIds = [];
        foreach ($studentIds as $stuId) {
            $stuChk = $pdo->prepare("SELECT id, full_name FROM users WHERE id = ? AND role = 'student' LIMIT 1");
            $stuChk->execute([$stuId]);
            $stu = $stuChk->fetch();
            if (!$stu) {
                continue;
            }

            $findExist->execute([$stuId, $courseId]);
            $exist = $findExist->fetch();
            if ($exist) {
                $certId = (int)$exist['id'];
                $updStmt->execute([$templateId, $termId, $scoreText, $issueDate, $customNote, (int)$actor['id'], $certId]);
            } else {
                $code = 'CERT-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));
                $insStmt->execute([$code, $templateId, $stuId, $courseId, $termId, $scoreText, $issueDate, $customNote, (int)$actor['id']]);
                $certId = (int)$pdo->lastInsertId();
            }

            $issuedIds[] = $certId;
            NotificationService::notify(
                $stuId,
                'صدور مدرک جدید',
                "گواهینامه دوره «{$course['title']}» با موفقیت صادر شد و در بخش مدارک قابل دریافت است.",
                'info',
                'panel.php#certificates'
            );
        }

        if (empty($issuedIds)) {
            throw new RuntimeException('دانش‌پژوه معتبری برای صدور مدرک یافت نشد.');
        }

        // واکشی اطلاعات کامل برای تولید فوری تصویر در کلاینت
        $in = implode(',', array_map('intval', $issuedIds));
        $rows = $pdo->query(
            "SELECT ic.*, ct.title AS template_title, ct.background_image, ct.layout_json,
                    u.full_name AS student_name, u.username AS student_username,
                    c.title AS course_title, t.title AS term_title
             FROM issued_certificates ic
             INNER JOIN certificate_templates ct ON ct.id = ic.template_id
             INNER JOIN users u ON u.id = ic.student_id
             INNER JOIN courses c ON c.id = ic.course_id
             LEFT JOIN terms t ON t.id = ic.term_id
             WHERE ic.id IN ({$in})
             ORDER BY ic.id DESC"
        )->fetchAll();
        foreach ($rows as &$r) {
            $r['layout'] = self::sanitizeLayout($r['layout_json'] ?? '');
        }

        return $rows;
    }

    public static function saveRenderedImage(int $certId, string $dataUrl, array $actor): string
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM issued_certificates WHERE id = ? LIMIT 1');
        $stmt->execute([$certId]);
        $cert = $stmt->fetch();
        if (!$cert) {
            throw new RuntimeException('مدرک مورد نظر یافت نشد.');
        }

        $role = $actor['role'];
        $allowed = Auth::isAdmin($role)
            || ($role === Auth::ROLE_VICE_DEAN && Auth::canManageCourse((int)$cert['course_id']))
            || ($role === Auth::ROLE_STUDENT && (int)$cert['student_id'] === (int)$actor['id']);
        if (!$allowed) {
            throw new RuntimeException('دسترسی مجاز نیست.');
        }

        if (!preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,([a-zA-Z0-9+\/=]+)$/', trim($dataUrl), $m)) {
            throw new RuntimeException('فرمت تصویر ارسالی نامعتبر است.');
        }

        $ext = $m[1] === 'jpeg' ? 'jpg' : $m[1];
        $binary = base64_decode($m[2], true);
        if ($binary === false || strlen($binary) < 256 || strlen($binary) > 8 * 1024 * 1024) {
            throw new RuntimeException('حجم تصویر مدرک خارج از محدوده مجاز است.');
        }

        $dir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'certificates';
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('امکان ایجاد پوشه مدارک وجود ندارد.');
        }

        $safeCode = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$cert['certificate_code']) ?: ('cert_' . $certId);
        $filename = $safeCode . '_' . substr(md5($binary), 0, 8) . '.' . $ext;
        $destPath = $dir . DIRECTORY_SEPARATOR . $filename;
        if (file_put_contents($destPath, $binary) === false) {
            throw new RuntimeException('خطا در ذخیره تصویر مدرک روی سرور.');
        }

        $url = 'uploads/certificates/' . $filename;
        $pdo->prepare('UPDATE issued_certificates SET rendered_image_path = ? WHERE id = ?')->execute([$url, $certId]);
        return $url;
    }

    public static function deleteCertificate(int $id, array $actor): void
    {
        if (!in_array($actor['role'], [Auth::ROLE_ADMIN, Auth::ROLE_SUB_ADMIN, Auth::ROLE_VICE_DEAN], true)) {
            throw new RuntimeException('دسترسی مجاز نیست.');
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT course_id FROM issued_certificates WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $cid = $stmt->fetchColumn();
        if ($cid === false) {
            throw new RuntimeException('مدرک یافت نشد.');
        }
        if ($actor['role'] === Auth::ROLE_VICE_DEAN && !Auth::canManageCourse((int)$cid)) {
            throw new RuntimeException('دسترسی مجاز نیست.');
        }
        $pdo->prepare('DELETE FROM issued_certificates WHERE id = ?')->execute([$id]);
    }

    /**
     * یافتن قالب مدرک مناسب دوره یا ایجاد خودکار قالب پیش‌فرض
     */
    public static function ensureDefaultTemplate(int $courseId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT * FROM certificate_templates WHERE course_id = ? OR course_id IS NULL ORDER BY (course_id IS NULL) ASC, id DESC LIMIT 1'
        );
        $stmt->execute([$courseId]);
        $tpl = $stmt->fetch();
        if ($tpl) {
            return $tpl;
        }

        $dir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'certificates';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $fileName = 'default_rahyad_tpl.png';
        $fullPath = $dir . DIRECTORY_SEPARATOR . $fileName;
        if (!is_file($fullPath) && function_exists('imagecreatetruecolor')) {
            $im = imagecreatetruecolor(1200, 850);
            $bg = imagecolorallocate($im, 250, 248, 242);
            $navy = imagecolorallocate($im, 22, 59, 101);
            $gold = imagecolorallocate($im, 184, 146, 72);
            imagefilledrectangle($im, 0, 0, 1200, 850, $bg);
            imagerectangle($im, 24, 24, 1176, 826, $navy);
            imagerectangle($im, 32, 32, 1168, 818, $gold);
            imagerectangle($im, 42, 42, 1158, 808, $navy);
            imagefilledrectangle($im, 42, 42, 1158, 120, $navy);
            imagefilledrectangle($im, 42, 120, 1158, 126, $gold);
            imagepng($im, $fullPath);
            imagedestroy($im);
        }

        $bgRel = 'uploads/certificates/' . $fileName;
        $layoutJson = (string)json_encode(self::defaultLayout(), JSON_UNESCAPED_UNICODE);
        $pdo->prepare('INSERT INTO certificate_templates (course_id, title, background_image, layout_json) VALUES (NULL, ?, ?, ?)')
            ->execute(['قالب پیش‌فرض گواهینامه پایان ترم', $bgRel, $layoutJson]);
        $tplId = (int)$pdo->lastInsertId();

        return [
            'id' => $tplId,
            'course_id' => null,
            'title' => 'قالب پیش‌فرض گواهینامه پایان ترم',
            'background_image' => $bgRel,
            'layout_json' => $layoutJson,
        ];
    }

    /**
     * صدور خودکار مدرک و گواهینامه در پایان ترم پس از قبولی دانش‌پژوه در تمامی امتحانات ترم
     */
    public static function autoIssueIfTermCompleted(int $studentId, int $sessionId): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT cl.course_id, cl.term_id, c.title AS course_title, t.title AS term_title
             FROM sessions s
             INNER JOIN classes cl ON cl.id = s.class_id
             INNER JOIN courses c ON c.id = cl.course_id
             INNER JOIN terms t ON t.id = cl.term_id
             WHERE s.id = ? LIMIT 1'
        );
        $stmt->execute([$sessionId]);
        $info = $stmt->fetch();
        if (!$info) {
            return null;
        }

        $courseId = (int)$info['course_id'];
        $termId = (int)$info['term_id'];
        $check = ExamService::hasStudentPassedAllTermExams($studentId, $courseId, $termId);
        if (!$check['has_exams'] || !$check['completed']) {
            return null;
        }

        $tpl = self::ensureDefaultTemplate($courseId);
        $issueDate = \App\Core\JalaliDate::format(date('Y-m-d'), false);
        $scoreText = 'معدل: ' . number_format((float)$check['avg_percentage'], 1) . '٪';

        $existStmt = $pdo->prepare('SELECT id, certificate_code FROM issued_certificates WHERE student_id = ? AND course_id = ? LIMIT 1');
        $existStmt->execute([$studentId, $courseId]);
        $existing = $existStmt->fetch();

        if ($existing) {
            $certId = (int)$existing['id'];
            $code = (string)$existing['certificate_code'];
            $pdo->prepare('UPDATE issued_certificates SET term_id = ?, score_text = ?, issue_date = ?, custom_note = ? WHERE id = ?')
                ->execute([$termId, $scoreText, $issueDate, "پایان موفقیت‌آمیز {$info['term_title']}", $certId]);
        } else {
            $code = 'CERT-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $pdo->prepare(
                'INSERT INTO issued_certificates (certificate_code, template_id, student_id, course_id, term_id, score_text, issue_date, custom_note, rendered_image_path, issued_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULL, NULL)'
            )->execute([$code, (int)$tpl['id'], $studentId, $courseId, $termId, $scoreText, $issueDate, "پایان موفقیت‌آمیز {$info['term_title']}"]);
            $certId = (int)$pdo->lastInsertId();
        }

        NotificationService::notify(
            $studentId,
            'صدور خودکار گواهی پایان ترم',
            "تبریک! شما در تمامی امتحانات {$info['term_title']} دوره «{$info['course_title']}» قبول شدید. گواهی شما با کد {$code} به صورت خودکار صادر شد. لطفاً منتظر اعلان شروع ترم جدید باشید.",
            'info',
            'panel.php#certificates'
        );

        return ['id' => $certId, 'certificate_code' => $code, 'score_text' => $scoreText, 'term_title' => $info['term_title']];
    }
}
