<?php
declare(strict_types=1);

/**
 * دانلود فایل نمونه اکسل و خروجی اکسل کاربران (اساتید و دانش‌پژوهان)
 */

use App\Core\Auth;
use App\Core\Database;
use App\Services\ExcelService;

require __DIR__ . '/app/Bootstrap.php';

if (!APP_INSTALLED || !Auth::check()) {
    http_response_code(403);
    exit('دسترسی غیرمجاز.');
}

if (!in_array(Auth::role(), [Auth::ROLE_ADMIN, Auth::ROLE_VICE_DEAN], true)) {
    http_response_code(403);
    exit('فقط مدیریت و معاون آموزشی به خروجی اکسل دسترسی دارند.');
}

$action = (string)($_GET['action'] ?? 'template');
$role = in_array(($_GET['role'] ?? ''), ['student', 'instructor'], true) ? $_GET['role'] : 'student';

try {
    if ($action === 'template') {
        $sheets = ExcelService::getTemplateSheets($role);
        $baseName = "sample_{$role}_import";
    } else {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT full_name, username, phone, email, bio, is_active FROM users WHERE role = ? ORDER BY full_name ASC'
        );
        $stmt->execute([$role]);
        $rows = [];
        $i = 1;
        foreach ($stmt->fetchAll() as $u) {
            $rows[] = [
                $i++,
                $u['full_name'],
                $u['username'],
                (string)($u['phone'] ?? ''),
                (string)($u['email'] ?? ''),
                (string)($u['bio'] ?? ''),
                (int)$u['is_active'] ? 'فعال' : 'غیرفعال',
            ];
        }
        $title = $role === 'instructor' ? 'فهرست اساتید' : 'فهرست دانش‌پژوهان';
        $sheets = [[
            'name' => $title,
            'header' => ['ردیف', 'نام و نام خانوادگی', 'نام کاربری', 'شماره همراه', 'ایمیل', 'تخصص / توضیحات', 'وضعیت'],
            'rows' => $rows,
        ]];
        $baseName = "export_{$role}_" . date('Y-m-d');
    }

    if (class_exists('ZipArchive')) {
        $bin = ExcelService::buildXlsxBinary($sheets);
        $filename = $baseName . '.xlsx';
        $mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    } else {
        $bin = ExcelService::buildCsvBinary($sheets);
        $filename = $baseName . '.csv';
        $mime = 'text/csv; charset=utf-8';
    }

    header_remove('Content-Security-Policy');
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($bin));
    header('Cache-Control: private, no-store');
    echo $bin;
} catch (\Throwable $e) {
    http_response_code(500);
    exit('خطا در تولید فایل اکسل: ' . $e->getMessage());
}
