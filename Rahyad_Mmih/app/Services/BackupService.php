<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\JalaliDate;
use App\Core\Url;
use App\Core\Validator;
use PDO;
use RuntimeException;
use ZipArchive;

/**
 * سرویس پشتیبان‌گیری و بازآوری افزایشی پایگاه داده در قالب فایل .rahyad
 *
 * قواعد نسخه ۰.۸.۰.۰:
 * - تنها داده‌های پایگاه داده (دوره‌ها، کاربران، مطالب و ...) ذخیره می‌شوند؛ تنظیمات و مشخصات سایت ذخیره/بازنویسی نمی‌شوند.
 * - بازآوری کاملاً افزایشی و غیرمخرب است: هیچ رکوردی حذف یا بازنویسی نمی‌شود و فقط موارد غیرتکراری اضافه می‌گردند.
 * - مشخصات مدیر اصلی تغییر نمی‌کند و فایل پشتیبان تحت هیچ شرایطی نمی‌تواند مدیر اصلی ایجاد کند (فقط مدیر فرعی).
 * - پشتیبانی از رمزگذاری اختیاری AES-256-GCM (PassOn / PassOff).
 */
class BackupService
{
    public const BACKUP_FORMAT = 'rahyad-lms-backup';
    public const LEGACY_FORMAT = 'mmih-lms-backup';
    public const BACKUP_VERSION = '0.8.0.0';

    public const EXCLUDED_TABLES = ['settings', 'audit_logs'];

    public const ARCHIVE_SCOPES = [
        'academic' => [
            'label' => 'دوره‌ها، گروه‌ها، درخواست‌ها، ترم‌ها، درس‌ها و جلسات',
            'tables' => ['courses', 'study_groups', 'course_requests', 'study_group_students', 'terms', 'classes', 'enrollments', 'sessions', 'session_progress'],
        ],
        'certificates' => [
            'label' => 'قالب‌ها و مدارک صادرشده دانش‌پژوهان',
            'tables' => ['certificate_templates', 'issued_certificates'],
        ],
        'exams' => [
            'label' => 'آزمون‌ها، بانک سوالات، نمرات و حضورغیاب',
            'tables' => ['exams', 'exam_questions', 'question_bank', 'exam_attempts', 'exam_answers', 'attendances'],
        ],
        'finance' => [
            'label' => 'امور مالی و کاردکس اساتید و شهریه دانش‌پژوهان',
            'tables' => ['teacher_finances', 'term_fees', 'discount_codes', 'student_payments'],
        ],
        'content' => [
            'label' => 'مطالب، دیدگاه‌ها، اسلایدر و برچسب‌ها',
            'tables' => ['posts', 'post_comments', 'sliders', 'tags', 'course_tags', 'post_tags'],
        ],
        'tickets' => [
            'label' => 'تیکت‌های پشتیبانی، نظرسنجی‌ها، تعطیلات و اعلانات',
            'tables' => ['tickets', 'ticket_messages', 'surveys', 'survey_questions', 'survey_responses', 'holidays', 'notifications', 'password_reset_requests'],
        ],
        'users' => [
            'label' => 'کاربران و نقش‌ها (مدیرهای فایل به عنوان مدیر فرعی افزوده می‌شوند)',
            'tables' => ['users', 'course_vice_deans'],
        ],
    ];

    /**
     * ترتیب وابستگی جداول جهت بازآوری افزایشی بدون شکستن کلیدهای خارجی
     */
    private const RESTORE_ORDER = [
        'users',
        'tags',
        'sliders',
        'terms',
        'courses',
        'course_vice_deans',
        'course_tags',
        'study_groups',
        'course_requests',
        'study_group_students',
        'classes',
        'enrollments',
        'sessions',
        'session_progress',
        'exams',
        'exam_questions',
        'question_bank',
        'exam_attempts',
        'exam_answers',
        'attendances',
        'posts',
        'post_tags',
        'post_comments',
        'holidays',
        'teacher_finances',
        'term_fees',
        'discount_codes',
        'student_payments',
        'notifications',
        'surveys',
        'survey_questions',
        'survey_responses',
        'tickets',
        'ticket_messages',
        'certificate_templates',
        'issued_certificates',
        'password_reset_requests',
    ];

    /**
     * ساخت نام استاندارد فایل پشتیبان مطابق الگو:
     * Backup(domain) – date – time – version - PassOff/On.rahyad
     */
    public static function buildBackupFilename(?array $settings = null, bool $passwordProtected = false, string $version = self::BACKUP_VERSION): string
    {
        $domain = Url::domainForFilename($settings);
        $now = time();
        [$jy, $jm, $jd] = JalaliDate::gregorianToJalali((int)date('Y', $now), (int)date('n', $now), (int)date('j', $now));
        $jalaliDate = sprintf('%04d%02d%02d', $jy, $jm, $jd);
        $timePart = date('H_i_s', $now);
        $verPart = 'v' . ltrim(trim($version), 'vV');
        $passPart = $passwordProtected ? 'PassOn' : 'PassOff';

        return "Backup({$domain}) – {$jalaliDate} – {$timePart} – {$verPart} - {$passPart}.rahyad";
    }

    public static function resolveAllowedTables(?array $selectedScopes): ?array
    {
        if (empty($selectedScopes)) {
            return null;
        }
        $allowed = [];
        foreach ($selectedScopes as $scopeKey) {
            if (isset(self::ARCHIVE_SCOPES[$scopeKey])) {
                foreach (self::ARCHIVE_SCOPES[$scopeKey]['tables'] as $tbl) {
                    if (!in_array($tbl, self::EXCLUDED_TABLES, true)) {
                        $allowed[$tbl] = true;
                    }
                }
            }
        }
        return empty($allowed) ? null : $allowed;
    }

    public static function exportDatabaseBackup(?array $selectedScopes = null, string $backupPassword = '', string $version = self::BACKUP_VERSION): string
    {
        $pdo = Database::getConnection();
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $allowedMap = self::resolveAllowedTables($selectedScopes);

        $dump = [
            'format' => self::BACKUP_FORMAT,
            'version' => $version,
            'created_at' => date('c'),
            'scopes' => $selectedScopes ?: array_keys(self::ARCHIVE_SCOPES),
            'tables' => [],
        ];

        foreach ($tables as $tbl) {
            if (in_array($tbl, self::EXCLUDED_TABLES, true)) {
                continue; // هرگز نام سایت، تنظیمات یا لاگ امنیتی در فایل پشتیبان ذخیره نمی‌شود
            }
            if ($allowedMap !== null && !isset($allowedMap[$tbl])) {
                continue;
            }
            $rows = $pdo->query("SELECT * FROM `{$tbl}`")->fetchAll();
            $dump['tables'][$tbl] = $rows;
        }

        $json = (string)json_encode($dump, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $entries = [];

        if ($backupPassword !== '') {
            $encPayload = self::encryptPayload($json, $backupPassword);
            $meta = [
                'format' => self::BACKUP_FORMAT,
                'version' => $version,
                'encrypted' => true,
                'created_at' => date('c'),
            ];
            $entries['meta.json'] = (string)json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            $entries['payload.enc'] = $encPayload;
        } else {
            $meta = [
                'format' => self::BACKUP_FORMAT,
                'version' => $version,
                'encrypted' => false,
                'created_at' => date('c'),
            ];
            $entries['meta.json'] = (string)json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            $entries['database.json'] = $json;
        }

        if (class_exists('ZipArchive')) {
            $tmp = tempnam(sys_get_temp_dir(), 'rahyad_');
            $zip = new ZipArchive();
            if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('امکان ایجاد فایل پشتیبان (.rahyad) وجود ندارد.');
            }
            foreach ($entries as $name => $content) {
                $zip->addFromString($name, $content);
            }
            $zip->close();
            $binary = (string)file_get_contents($tmp);
            @unlink($tmp);
            return $binary;
        }

        return self::buildStoredZipMulti($entries);
    }

    public static function isEncryptedBackup(string $filePath): bool
    {
        $metaRaw = self::readZipEntry($filePath, 'meta.json');
        if ($metaRaw !== null) {
            $meta = json_decode($metaRaw, true);
            if (is_array($meta) && !empty($meta['encrypted'])) {
                return true;
            }
        }
        return self::readZipEntry($filePath, 'payload.enc') !== null && self::readZipEntry($filePath, 'database.json') === null;
    }

    public static function inspectBackupFile(string $filePath, string $backupPassword = ''): array
    {
        if (self::isEncryptedBackup($filePath) && $backupPassword === '') {
            $metaRaw = self::readZipEntry($filePath, 'meta.json');
            $meta = $metaRaw ? (json_decode($metaRaw, true) ?: []) : [];
            return [
                'encrypted' => true,
                'version' => (string)($meta['version'] ?? 'نامشخص'),
                'created_at' => (string)($meta['created_at'] ?? ''),
                'tables_count' => 0,
                'total_rows' => 0,
                'sections' => [],
                'roles_breakdown' => [],
                'sample_courses' => [],
                'sample_terms' => [],
            ];
        }

        $jsonStr = self::extractDatabaseJson($filePath, $backupPassword);
        $dump = self::validateDump($jsonStr);

        // حذف settings و audit_logs از خلاصه نمایشی نیز جهت شفافیت
        foreach (self::EXCLUDED_TABLES as $ex) {
            unset($dump['tables'][$ex]);
        }

        $summary = self::summarizeTablesDump(
            $dump['tables'],
            (string)($dump['version'] ?? 'نامشخص'),
            (string)($dump['created_at'] ?? '')
        );
        $summary['encrypted'] = self::isEncryptedBackup($filePath);
        return $summary;
    }

    public static function inspectCurrentDatabase(): array
    {
        $pdo = Database::getConnection();
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $dumpTables = [];
        foreach ($tables as $tbl) {
            if (in_array($tbl, self::EXCLUDED_TABLES, true)) {
                continue;
            }
            $dumpTables[$tbl] = $pdo->query("SELECT * FROM `{$tbl}`")->fetchAll();
        }
        return self::summarizeTablesDump($dumpTables, 'live', date('c'));
    }

    private static function summarizeTablesDump(array $dumpTables, string $version, string $createdAt): array
    {
        $sections = [];
        $totalRows = 0;
        $presentTables = 0;

        foreach (self::ARCHIVE_SCOPES as $scopeKey => $meta) {
            $secRows = 0;
            $tableStats = [];
            foreach ($meta['tables'] as $tbl) {
                if (isset($dumpTables[$tbl]) && is_array($dumpTables[$tbl])) {
                    $cnt = count($dumpTables[$tbl]);
                    $presentTables++;
                    $secRows += $cnt;
                    $totalRows += $cnt;
                    $tableStats[] = ['table' => $tbl, 'count' => $cnt];
                }
            }
            $sections[] = [
                'scope' => $scopeKey,
                'label' => $meta['label'],
                'rows_count' => $secRows,
                'tables' => $tableStats,
                'available' => !empty($tableStats),
            ];
        }

        $rolesBreakdown = [];
        if (!empty($dumpTables['users']) && is_array($dumpTables['users'])) {
            foreach ($dumpTables['users'] as $u) {
                $r = (string)($u['role'] ?? 'unknown');
                $rolesBreakdown[$r] = ($rolesBreakdown[$r] ?? 0) + 1;
            }
        }

        $sampleCourses = array_slice(array_map(fn($c) => (string)($c['title'] ?? ''), $dumpTables['courses'] ?? []), 0, 5);
        $sampleTerms = array_slice(array_map(fn($t) => (string)($t['title'] ?? ''), $dumpTables['terms'] ?? []), 0, 5);

        return [
            'version' => $version,
            'created_at' => $createdAt,
            'tables_count' => $presentTables,
            'total_rows' => $totalRows,
            'sections' => $sections,
            'roles_breakdown' => $rolesBreakdown,
            'sample_courses' => array_values(array_filter($sampleCourses)),
            'sample_terms' => array_values(array_filter($sampleTerms)),
        ];
    }

    /**
     * بازآوری افزایشی و کاملاً غیرمخرب از فایل .rahyad:
     * - هیچ رکورد یا مطلبی از سایت حذف/بازنویسی نمی‌شود.
     * - نام سایت، توضیحات و تنظیمات هرگز تغییر نمی‌کنند.
     * - اطلاعات مدیر اصلی دست‌نخورده می‌ماند و مدیران فایل صرفاً به عنوان «مدیر فرعی» افزوده می‌شوند.
     */
    public static function restoreDatabaseBackup(
        string $filePath,
        string $adminPassword = '',
        bool $verifyPassword = true,
        ?int $actorId = null,
        ?array $selectedScopes = null,
        string $backupPassword = ''
    ): array {
        $pdo = Database::getConnection();

        if ($verifyPassword && $actorId !== null) {
            $st = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
            $st->execute([$actorId]);
            $hash = (string)$st->fetchColumn();
            if (!$hash || !password_verify($adminPassword, $hash)) {
                throw new RuntimeException('رمز عبور مدیر کل اشتباه است. بازآوری انجام نشد.');
            }
        }

        $jsonStr = self::extractDatabaseJson($filePath, $backupPassword);
        $dump = self::validateDump($jsonStr);

        $schemaFile = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema.sql';
        SchemaMigrator::migrate($pdo, $schemaFile);

        $existingTables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $existingMap = array_flip($existingTables);
        $allowedMap = self::resolveAllowedTables($selectedScopes);

        $idMap = [];
        $addedRows = 0;
        $skippedDuplicates = 0;
        $subAdminsAdded = 0;
        $touchedTables = 0;

        foreach (self::RESTORE_ORDER as $table) {
            if (in_array($table, self::EXCLUDED_TABLES, true)) {
                continue;
            }
            if (!isset($existingMap[$table]) || !isset($dump['tables'][$table]) || !is_array($dump['tables'][$table])) {
                continue;
            }
            if ($allowedMap !== null && !isset($allowedMap[$table])) {
                continue;
            }

            $rows = $dump['tables'][$table];
            if (empty($rows)) {
                continue;
            }

            $colStmt = $pdo->query("SHOW COLUMNS FROM `{$table}`");
            $validCols = array_flip($colStmt->fetchAll(PDO::FETCH_COLUMN));
            $idMap[$table] = $idMap[$table] ?? [];
            $tableHadAction = false;

            if ($table === 'post_comments') {
                // درج دو مرحله‌ای دیدگاه‌ها برای حفظ ارتباط parent_id
                $pendingParents = [];
                foreach ($rows as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $oldId = isset($row['id']) ? (int)$row['id'] : null;
                    $oldParentId = isset($row['parent_id']) && $row['parent_id'] !== null ? (int)$row['parent_id'] : null;
                    $postId = self::mapFk($idMap, 'posts', $row['post_id'] ?? null);
                    $userId = self::mapFk($idMap, 'users', $row['user_id'] ?? null);
                    if (!$postId || !$userId) {
                        $skippedDuplicates++;
                        continue;
                    }
                    $row['post_id'] = $postId;
                    $row['user_id'] = $userId;
                    $row['reviewed_by'] = self::mapFk($idMap, 'users', $row['reviewed_by'] ?? null);
                    $row['parent_id'] = null;
                    $content = (string)($row['content'] ?? '');

                    $dupId = self::findExistingId($pdo, 'SELECT id FROM post_comments WHERE post_id = ? AND user_id = ? AND content = ? LIMIT 1', [$postId, $userId, $content]);
                    if ($dupId !== null) {
                        if ($oldId !== null) {
                            $idMap['post_comments'][$oldId] = $dupId;
                        }
                        $skippedDuplicates++;
                        continue;
                    }
                    $newId = self::insertRowWithoutId($pdo, $table, $row, $validCols);
                    if ($newId > 0) {
                        if ($oldId !== null) {
                            $idMap['post_comments'][$oldId] = $newId;
                        }
                        if ($oldParentId !== null) {
                            $pendingParents[] = [$newId, $oldParentId];
                        }
                        $addedRows++;
                        $tableHadAction = true;
                    } else {
                        $skippedDuplicates++;
                    }
                }
                foreach ($pendingParents as [$newId, $oldParentId]) {
                    $mappedParent = $idMap['post_comments'][$oldParentId] ?? null;
                    if ($mappedParent !== null) {
                        $pdo->prepare('UPDATE post_comments SET parent_id = ? WHERE id = ?')->execute([$mappedParent, $newId]);
                    }
                }
                if ($tableHadAction) {
                    $touchedTables++;
                }
                continue;
            }

            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $oldId = isset($row['id']) ? (int)$row['id'] : null;

                $res = self::restoreSingleRow($pdo, $table, $row, $validCols, $idMap);
                if ($res['status'] === 'added') {
                    if ($oldId !== null && $res['new_id'] > 0) {
                        $idMap[$table][$oldId] = $res['new_id'];
                    }
                    $addedRows++;
                    $tableHadAction = true;
                    if (!empty($res['sub_admin'])) {
                        $subAdminsAdded++;
                    }
                } else {
                    if ($oldId !== null && !empty($res['existing_id'])) {
                        $idMap[$table][$oldId] = (int)$res['existing_id'];
                    }
                    $skippedDuplicates++;
                }
            }

            if ($tableHadAction) {
                $touchedTables++;
            }
        }

        return [
            'tables' => $touchedTables,
            'rows' => $addedRows,
            'added_rows' => $addedRows,
            'skipped_duplicates' => $skippedDuplicates,
            'sub_admins_added' => $subAdminsAdded,
            'backup_version' => (string)($dump['version'] ?? 'unknown'),
        ];
    }

    private static function restoreSingleRow(PDO $pdo, string $table, array $row, array $validCols, array &$idMap): array
    {
        switch ($table) {
            case 'users':
                $username = Validator::normalizeUsername((string)($row['username'] ?? ''));
                if (!Validator::isValidUsername($username)) {
                    return ['status' => 'skipped'];
                }
                $row['username'] = $username;
                $email = trim((string)($row['email'] ?? ''));
                $email = $email !== '' ? $email : null;
                $row['email'] = $email;

                // تطابق بر اساس نام کاربری یا ایمیل (بدون تغییر هیچ مشخصه‌ای از کاربر موجود یا مدیر اصلی)
                $dupId = self::findExistingId($pdo, 'SELECT id FROM users WHERE LOWER(username) = LOWER(?) LIMIT 1', [$username]);
                if ($dupId === null && $email !== null) {
                    $dupId = self::findExistingId($pdo, 'SELECT id FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1', [$email]);
                }
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }

                // هرگز اجازه افزودن مدیر اصلی از فایل پشتیبان داده نمی‌شود؛ تنها به عنوان مدیر فرعی اضافه می‌شود
                $addedAsSubAdmin = false;
                $role = (string)($row['role'] ?? 'student');
                if ($role === 'admin' || $role === 'sub_admin') {
                    $row['role'] = 'sub_admin';
                    $addedAsSubAdmin = true;
                } elseif (!in_array($role, ['vice_dean', 'author', 'instructor', 'student'], true)) {
                    $row['role'] = 'student';
                }
                $row['is_primary_admin'] = 0;

                if (isset($row['gender']) && !in_array($row['gender'], ['male', 'female'], true)) {
                    $row['gender'] = null;
                }

                $newId = self::insertRowWithoutId($pdo, 'users', $row, $validCols);
                return $newId > 0
                    ? ['status' => 'added', 'new_id' => $newId, 'sub_admin' => $addedAsSubAdmin]
                    : ['status' => 'skipped'];

            case 'tags':
                $slug = trim((string)($row['slug'] ?? ''));
                $name = trim((string)($row['name'] ?? ''));
                if ($name === '' || $slug === '') {
                    return ['status' => 'skipped'];
                }
                $dupId = self::findExistingId($pdo, 'SELECT id FROM tags WHERE LOWER(slug) = LOWER(?) OR LOWER(name) = LOWER(?) LIMIT 1', [$slug, $name]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $newId = self::insertRowWithoutId($pdo, 'tags', $row, $validCols);
                return $newId > 0 ? ['status' => 'added', 'new_id' => $newId] : ['status' => 'skipped'];

            case 'sliders':
                $title = (string)($row['title'] ?? '');
                $sub = (string)($row['subtitle'] ?? '');
                $img = (string)($row['image_path'] ?? '');
                $dupId = self::findExistingId($pdo, 'SELECT id FROM sliders WHERE title = ? AND COALESCE(subtitle,"") = ? AND COALESCE(image_path,"") = ? LIMIT 1', [$title, $sub, $img]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $newId = self::insertRowWithoutId($pdo, 'sliders', $row, $validCols);
                return $newId > 0 ? ['status' => 'added', 'new_id' => $newId] : ['status' => 'skipped'];

            case 'terms':
                $code = trim((string)($row['code'] ?? ''));
                if ($code === '') {
                    return ['status' => 'skipped'];
                }
                $dupId = self::findExistingId($pdo, 'SELECT id FROM terms WHERE LOWER(code) = LOWER(?) LIMIT 1', [$code]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $newId = self::insertRowWithoutId($pdo, 'terms', $row, $validCols);
                return $newId > 0 ? ['status' => 'added', 'new_id' => $newId] : ['status' => 'skipped'];

            case 'courses':
                $slug = trim((string)($row['slug'] ?? ''));
                $code = trim((string)($row['code'] ?? ''));
                $dupId = self::findExistingId($pdo, 'SELECT id FROM courses WHERE LOWER(slug) = LOWER(?) OR LOWER(code) = LOWER(?) LIMIT 1', [$slug, $code]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['created_by'] = self::mapFk($idMap, 'users', $row['created_by'] ?? null);
                $newId = self::insertRowWithoutId($pdo, 'courses', $row, $validCols);
                return $newId > 0 ? ['status' => 'added', 'new_id' => $newId] : ['status' => 'skipped'];

            case 'course_vice_deans':
                $cid = self::mapFk($idMap, 'courses', $row['course_id'] ?? null);
                $uid = self::mapFk($idMap, 'users', $row['user_id'] ?? null);
                if (!$cid || !$uid) {
                    return ['status' => 'skipped'];
                }
                $dupId = self::findExistingId($pdo, 'SELECT id FROM course_vice_deans WHERE course_id = ? AND user_id = ? LIMIT 1', [$cid, $uid]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['course_id'] = $cid;
                $row['user_id'] = $uid;
                return self::insertRowWithoutId($pdo, $table, $row, $validCols) > 0 ? ['status' => 'added', 'new_id' => 0] : ['status' => 'skipped'];

            case 'course_tags':
                $cid = self::mapFk($idMap, 'courses', $row['course_id'] ?? null);
                $tid = self::mapFk($idMap, 'tags', $row['tag_id'] ?? null);
                if (!$cid || !$tid) {
                    return ['status' => 'skipped'];
                }
                $exists = self::findExistingId($pdo, 'SELECT 1 FROM course_tags WHERE course_id = ? AND tag_id = ? LIMIT 1', [$cid, $tid]);
                if ($exists !== null) {
                    return ['status' => 'skipped'];
                }
                $pdo->prepare('INSERT IGNORE INTO course_tags (course_id, tag_id) VALUES (?, ?)')->execute([$cid, $tid]);
                return ['status' => 'added', 'new_id' => 0];

            case 'study_groups':
                $code = trim((string)($row['code'] ?? ''));
                $cid = self::mapFk($idMap, 'courses', $row['course_id'] ?? null);
                if ($code === '' || !$cid) {
                    return ['status' => 'skipped'];
                }
                $dupId = self::findExistingId($pdo, 'SELECT id FROM study_groups WHERE LOWER(code) = LOWER(?) LIMIT 1', [$code]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['course_id'] = $cid;
                $row['current_term_id'] = self::mapFk($idMap, 'terms', $row['current_term_id'] ?? null);
                $row['supervisor_id'] = self::mapFk($idMap, 'users', $row['supervisor_id'] ?? null);
                $newId = self::insertRowWithoutId($pdo, $table, $row, $validCols);
                return $newId > 0 ? ['status' => 'added', 'new_id' => $newId] : ['status' => 'skipped'];

            case 'course_requests':
                $cid = self::mapFk($idMap, 'courses', $row['course_id'] ?? null);
                $sid = self::mapFk($idMap, 'users', $row['student_id'] ?? null);
                if (!$cid || !$sid) {
                    return ['status' => 'skipped'];
                }
                $exists = self::findExistingId($pdo, 'SELECT id FROM course_requests WHERE course_id = ? AND student_id = ? LIMIT 1', [$cid, $sid]);
                if ($exists !== null) {
                    return ['status' => 'skipped', 'new_id' => $exists];
                }
                $row['course_id'] = $cid;
                $row['student_id'] = $sid;
                $row['study_group_id'] = self::mapFk($idMap, 'study_groups', $row['study_group_id'] ?? null);
                $row['reviewed_by'] = self::mapFk($idMap, 'users', $row['reviewed_by'] ?? null);
                $newId = self::insertRowWithoutId($pdo, $table, $row, $validCols);
                return $newId > 0 ? ['status' => 'added', 'new_id' => $newId] : ['status' => 'skipped'];

            case 'study_group_students':
                $gid = self::mapFk($idMap, 'study_groups', $row['study_group_id'] ?? null);
                $sid = self::mapFk($idMap, 'users', $row['student_id'] ?? null);
                if (!$gid || !$sid) {
                    return ['status' => 'skipped'];
                }
                $exists = self::findExistingId($pdo, 'SELECT 1 FROM study_group_students WHERE study_group_id = ? AND student_id = ? LIMIT 1', [$gid, $sid]);
                if ($exists !== null) {
                    return ['status' => 'skipped'];
                }
                $pdo->prepare('INSERT IGNORE INTO study_group_students (study_group_id, student_id, joined_at) VALUES (?, ?, ?)')->execute([$gid, $sid, $row['joined_at'] ?? date('Y-m-d H:i:s')]);
                return ['status' => 'added', 'new_id' => 0];

            case 'classes':
                $cid = self::mapFk($idMap, 'courses', $row['course_id'] ?? null);
                $tid = self::mapFk($idMap, 'terms', $row['term_id'] ?? null);
                if (!$cid || !$tid) {
                    return ['status' => 'skipped'];
                }
                $title = (string)($row['title'] ?? '');
                $sched = (string)($row['schedule_text'] ?? '');
                $dupId = self::findExistingId($pdo, 'SELECT id FROM classes WHERE course_id = ? AND term_id = ? AND title = ? AND schedule_text = ? LIMIT 1', [$cid, $tid, $title, $sched]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['course_id'] = $cid;
                $row['term_id'] = $tid;
                $row['study_group_id'] = self::mapFk($idMap, 'study_groups', $row['study_group_id'] ?? null);
                $row['instructor_id'] = self::mapFk($idMap, 'users', $row['instructor_id'] ?? null);
                $newId = self::insertRowWithoutId($pdo, $table, $row, $validCols);
                return $newId > 0 ? ['status' => 'added', 'new_id' => $newId] : ['status' => 'skipped'];

            case 'enrollments':
                $classId = self::mapFk($idMap, 'classes', $row['class_id'] ?? null);
                $stuId = self::mapFk($idMap, 'users', $row['student_id'] ?? null);
                if (!$classId || !$stuId) {
                    return ['status' => 'skipped'];
                }
                $dupId = self::findExistingId($pdo, 'SELECT id FROM enrollments WHERE class_id = ? AND student_id = ? LIMIT 1', [$classId, $stuId]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['class_id'] = $classId;
                $row['student_id'] = $stuId;
                $row['approved_by'] = self::mapFk($idMap, 'users', $row['approved_by'] ?? null);
                return self::insertRowWithoutId($pdo, $table, $row, $validCols) > 0 ? ['status' => 'added', 'new_id' => 0] : ['status' => 'skipped'];

            case 'sessions':
                $classId = self::mapFk($idMap, 'classes', $row['class_id'] ?? null);
                if (!$classId) {
                    return ['status' => 'skipped'];
                }
                $sort = (int)($row['sort_order'] ?? 1);
                $title = (string)($row['title'] ?? '');
                $dupId = self::findExistingId($pdo, 'SELECT id FROM sessions WHERE class_id = ? AND sort_order = ? AND title = ? LIMIT 1', [$classId, $sort, $title]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['class_id'] = $classId;
                $newId = self::insertRowWithoutId($pdo, $table, $row, $validCols);
                return $newId > 0 ? ['status' => 'added', 'new_id' => $newId] : ['status' => 'skipped'];

            case 'session_progress':
                $sessId = self::mapFk($idMap, 'sessions', $row['session_id'] ?? null);
                $stuId = self::mapFk($idMap, 'users', $row['student_id'] ?? null);
                if (!$sessId || !$stuId) {
                    return ['status' => 'skipped'];
                }
                $dupId = self::findExistingId($pdo, 'SELECT id FROM session_progress WHERE session_id = ? AND student_id = ? LIMIT 1', [$sessId, $stuId]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['session_id'] = $sessId;
                $row['student_id'] = $stuId;
                return self::insertRowWithoutId($pdo, $table, $row, $validCols) > 0 ? ['status' => 'added', 'new_id' => 0] : ['status' => 'skipped'];

            case 'exams':
                $sessId = self::mapFk($idMap, 'sessions', $row['session_id'] ?? null);
                if (!$sessId) {
                    return ['status' => 'skipped'];
                }
                $dupId = self::findExistingId($pdo, 'SELECT id FROM exams WHERE session_id = ? LIMIT 1', [$sessId]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['session_id'] = $sessId;
                $row['created_by'] = self::mapFk($idMap, 'users', $row['created_by'] ?? null);
                $newId = self::insertRowWithoutId($pdo, $table, $row, $validCols);
                return $newId > 0 ? ['status' => 'added', 'new_id' => $newId] : ['status' => 'skipped'];

            case 'exam_questions':
                $exId = self::mapFk($idMap, 'exams', $row['exam_id'] ?? null);
                if (!$exId) {
                    return ['status' => 'skipped'];
                }
                $sort = (int)($row['sort_order'] ?? 1);
                $qText = (string)($row['question_text'] ?? '');
                $dupId = self::findExistingId($pdo, 'SELECT id FROM exam_questions WHERE exam_id = ? AND sort_order = ? AND question_text = ? LIMIT 1', [$exId, $sort, $qText]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['exam_id'] = $exId;
                $newId = self::insertRowWithoutId($pdo, $table, $row, $validCols);
                return $newId > 0 ? ['status' => 'added', 'new_id' => $newId] : ['status' => 'skipped'];

            case 'question_bank':
                $cid = self::mapFk($idMap, 'courses', $row['course_id'] ?? null);
                if (!$cid) {
                    return ['status' => 'skipped'];
                }
                $qText = (string)($row['question_text'] ?? '');
                $dupId = self::findExistingId($pdo, 'SELECT id FROM question_bank WHERE course_id = ? AND question_text = ? LIMIT 1', [$cid, $qText]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['course_id'] = $cid;
                $row['exam_id'] = self::mapFk($idMap, 'exams', $row['exam_id'] ?? null);
                $row['created_by'] = self::mapFk($idMap, 'users', $row['created_by'] ?? null);
                $newId = self::insertRowWithoutId($pdo, $table, $row, $validCols);
                return $newId > 0 ? ['status' => 'added', 'new_id' => $newId] : ['status' => 'skipped'];

            case 'exam_attempts':
                $exId = self::mapFk($idMap, 'exams', $row['exam_id'] ?? null);
                $stuId = self::mapFk($idMap, 'users', $row['student_id'] ?? null);
                if (!$exId || !$stuId) {
                    return ['status' => 'skipped'];
                }
                $attNum = (int)($row['attempt_number'] ?? 1);
                $dupId = self::findExistingId($pdo, 'SELECT id FROM exam_attempts WHERE exam_id = ? AND student_id = ? AND attempt_number = ? LIMIT 1', [$exId, $stuId, $attNum]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['exam_id'] = $exId;
                $row['student_id'] = $stuId;
                $row['reviewer_id'] = self::mapFk($idMap, 'users', $row['reviewer_id'] ?? null);
                $newId = self::insertRowWithoutId($pdo, $table, $row, $validCols);
                return $newId > 0 ? ['status' => 'added', 'new_id' => $newId] : ['status' => 'skipped'];

            case 'exam_answers':
                $attId = self::mapFk($idMap, 'exam_attempts', $row['attempt_id'] ?? null);
                $qId = self::mapFk($idMap, 'exam_questions', $row['question_id'] ?? null);
                if (!$attId || !$qId) {
                    return ['status' => 'skipped'];
                }
                $dupId = self::findExistingId($pdo, 'SELECT id FROM exam_answers WHERE attempt_id = ? AND question_id = ? LIMIT 1', [$attId, $qId]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['attempt_id'] = $attId;
                $row['question_id'] = $qId;
                return self::insertRowWithoutId($pdo, $table, $row, $validCols) > 0 ? ['status' => 'added', 'new_id' => 0] : ['status' => 'skipped'];

            case 'attendances':
                $sessId = self::mapFk($idMap, 'sessions', $row['session_id'] ?? null);
                $stuId = self::mapFk($idMap, 'users', $row['student_id'] ?? null);
                if (!$sessId || !$stuId) {
                    return ['status' => 'skipped'];
                }
                $dupId = self::findExistingId($pdo, 'SELECT id FROM attendances WHERE session_id = ? AND student_id = ? LIMIT 1', [$sessId, $stuId]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['session_id'] = $sessId;
                $row['student_id'] = $stuId;
                $row['recorded_by'] = self::mapFk($idMap, 'users', $row['recorded_by'] ?? null);
                return self::insertRowWithoutId($pdo, $table, $row, $validCols) > 0 ? ['status' => 'added', 'new_id' => 0] : ['status' => 'skipped'];

            case 'posts':
                $slug = trim((string)($row['slug'] ?? ''));
                $title = trim((string)($row['title'] ?? ''));
                if ($slug === '' && $title === '') {
                    return ['status' => 'skipped'];
                }
                $dupId = self::findExistingId($pdo, 'SELECT id FROM posts WHERE LOWER(slug) = LOWER(?) OR LOWER(title) = LOWER(?) LIMIT 1', [$slug, $title]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['author_id'] = self::mapFk($idMap, 'users', $row['author_id'] ?? null);
                $row['related_course_id'] = self::mapFk($idMap, 'courses', $row['related_course_id'] ?? null);
                $newId = self::insertRowWithoutId($pdo, $table, $row, $validCols);
                return $newId > 0 ? ['status' => 'added', 'new_id' => $newId] : ['status' => 'skipped'];

            case 'post_tags':
                $pid = self::mapFk($idMap, 'posts', $row['post_id'] ?? null);
                $tid = self::mapFk($idMap, 'tags', $row['tag_id'] ?? null);
                if (!$pid || !$tid) {
                    return ['status' => 'skipped'];
                }
                $exists = self::findExistingId($pdo, 'SELECT 1 FROM post_tags WHERE post_id = ? AND tag_id = ? LIMIT 1', [$pid, $tid]);
                if ($exists !== null) {
                    return ['status' => 'skipped'];
                }
                $pdo->prepare('INSERT IGNORE INTO post_tags (post_id, tag_id) VALUES (?, ?)')->execute([$pid, $tid]);
                return ['status' => 'added', 'new_id' => 0];

            case 'holidays':
                $hDate = (string)($row['holiday_date'] ?? '');
                $hTitle = (string)($row['title'] ?? '');
                $dupId = self::findExistingId($pdo, 'SELECT id FROM holidays WHERE holiday_date = ? AND title = ? LIMIT 1', [$hDate, $hTitle]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['created_by'] = self::mapFk($idMap, 'users', $row['created_by'] ?? null);
                return self::insertRowWithoutId($pdo, $table, $row, $validCols) > 0 ? ['status' => 'added', 'new_id' => 0] : ['status' => 'skipped'];

            case 'teacher_finances':
                $instId = self::mapFk($idMap, 'users', $row['instructor_id'] ?? null);
                $termId = self::mapFk($idMap, 'terms', $row['term_id'] ?? null);
                if (!$instId || !$termId) {
                    return ['status' => 'skipped'];
                }
                $dupId = self::findExistingId($pdo, 'SELECT id FROM teacher_finances WHERE instructor_id = ? AND term_id = ? LIMIT 1', [$instId, $termId]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['instructor_id'] = $instId;
                $row['term_id'] = $termId;
                $row['approved_by'] = self::mapFk($idMap, 'users', $row['approved_by'] ?? null);
                return self::insertRowWithoutId($pdo, $table, $row, $validCols) > 0 ? ['status' => 'added', 'new_id' => 0] : ['status' => 'skipped'];

            case 'term_fees':
                $termId = self::mapFk($idMap, 'terms', $row['term_id'] ?? null);
                if (!$termId) {
                    return ['status' => 'skipped'];
                }
                $exists = self::findExistingId($pdo, 'SELECT 1 FROM term_fees WHERE term_id = ? LIMIT 1', [$termId]);
                if ($exists !== null) {
                    return ['status' => 'skipped'];
                }
                $row['term_id'] = $termId;
                $pdo->prepare('INSERT IGNORE INTO term_fees (term_id, amount) VALUES (?, ?)')->execute([$termId, $row['amount'] ?? 0]);
                return ['status' => 'added', 'new_id' => 0];

            case 'discount_codes':
                $code = trim((string)($row['code'] ?? ''));
                if ($code === '') {
                    return ['status' => 'skipped'];
                }
                $dupId = self::findExistingId($pdo, 'SELECT id FROM discount_codes WHERE LOWER(code) = LOWER(?) LIMIT 1', [$code]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['created_by'] = self::mapFk($idMap, 'users', $row['created_by'] ?? null);
                $newId = self::insertRowWithoutId($pdo, $table, $row, $validCols);
                return $newId > 0 ? ['status' => 'added', 'new_id' => $newId] : ['status' => 'skipped'];

            case 'student_payments':
                $stuId = self::mapFk($idMap, 'users', $row['student_id'] ?? null);
                $termId = self::mapFk($idMap, 'terms', $row['term_id'] ?? null);
                if (!$stuId || !$termId) {
                    return ['status' => 'skipped'];
                }
                $createdAt = (string)($row['created_at'] ?? '');
                $finalAmt = (string)($row['final_amount'] ?? '0');
                $dupId = self::findExistingId($pdo, 'SELECT id FROM student_payments WHERE student_id = ? AND term_id = ? AND created_at = ? AND final_amount = ? LIMIT 1', [$stuId, $termId, $createdAt, $finalAmt]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['student_id'] = $stuId;
                $row['term_id'] = $termId;
                $row['discount_code_id'] = self::mapFk($idMap, 'discount_codes', $row['discount_code_id'] ?? null);
                $row['reviewed_by'] = self::mapFk($idMap, 'users', $row['reviewed_by'] ?? null);
                return self::insertRowWithoutId($pdo, $table, $row, $validCols) > 0 ? ['status' => 'added', 'new_id' => 0] : ['status' => 'skipped'];

            case 'notifications':
                $uid = self::mapFk($idMap, 'users', $row['user_id'] ?? null);
                if (!$uid) {
                    return ['status' => 'skipped'];
                }
                $title = (string)($row['title'] ?? '');
                $createdAt = (string)($row['created_at'] ?? '');
                $dupId = self::findExistingId($pdo, 'SELECT id FROM notifications WHERE user_id = ? AND title = ? AND created_at = ? LIMIT 1', [$uid, $title, $createdAt]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['user_id'] = $uid;
                return self::insertRowWithoutId($pdo, $table, $row, $validCols) > 0 ? ['status' => 'added', 'new_id' => 0] : ['status' => 'skipped'];

            case 'surveys':
                $title = (string)($row['title'] ?? '');
                $aud = (string)($row['audience'] ?? 'students');
                $dupId = self::findExistingId($pdo, 'SELECT id FROM surveys WHERE title = ? AND audience = ? LIMIT 1', [$title, $aud]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['created_by'] = self::mapFk($idMap, 'users', $row['created_by'] ?? null);
                $newId = self::insertRowWithoutId($pdo, $table, $row, $validCols);
                return $newId > 0 ? ['status' => 'added', 'new_id' => $newId] : ['status' => 'skipped'];

            case 'survey_questions':
                $svId = self::mapFk($idMap, 'surveys', $row['survey_id'] ?? null);
                if (!$svId) {
                    return ['status' => 'skipped'];
                }
                $qText = (string)($row['question_text'] ?? '');
                $sort = (int)($row['sort_order'] ?? 1);
                $dupId = self::findExistingId($pdo, 'SELECT id FROM survey_questions WHERE survey_id = ? AND sort_order = ? AND question_text = ? LIMIT 1', [$svId, $sort, $qText]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['survey_id'] = $svId;
                $newId = self::insertRowWithoutId($pdo, $table, $row, $validCols);
                return $newId > 0 ? ['status' => 'added', 'new_id' => $newId] : ['status' => 'skipped'];

            case 'survey_responses':
                $svId = self::mapFk($idMap, 'surveys', $row['survey_id'] ?? null);
                $qId = self::mapFk($idMap, 'survey_questions', $row['question_id'] ?? null);
                $uid = self::mapFk($idMap, 'users', $row['user_id'] ?? null);
                if (!$svId || !$qId || !$uid) {
                    return ['status' => 'skipped'];
                }
                $dupId = self::findExistingId($pdo, 'SELECT id FROM survey_responses WHERE question_id = ? AND user_id = ? LIMIT 1', [$qId, $uid]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['survey_id'] = $svId;
                $row['question_id'] = $qId;
                $row['user_id'] = $uid;
                return self::insertRowWithoutId($pdo, $table, $row, $validCols) > 0 ? ['status' => 'added', 'new_id' => 0] : ['status' => 'skipped'];

            case 'tickets':
                $code = trim((string)($row['ticket_code'] ?? ''));
                $creatorId = self::mapFk($idMap, 'users', $row['creator_id'] ?? null);
                if ($code === '' || !$creatorId) {
                    return ['status' => 'skipped'];
                }
                $dupId = self::findExistingId($pdo, 'SELECT id FROM tickets WHERE LOWER(ticket_code) = LOWER(?) LIMIT 1', [$code]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['creator_id'] = $creatorId;
                $row['course_id'] = self::mapFk($idMap, 'courses', $row['course_id'] ?? null);
                $row['assigned_to'] = self::mapFk($idMap, 'users', $row['assigned_to'] ?? null);
                $row['closed_by'] = self::mapFk($idMap, 'users', $row['closed_by'] ?? null);
                $newId = self::insertRowWithoutId($pdo, $table, $row, $validCols);
                return $newId > 0 ? ['status' => 'added', 'new_id' => $newId] : ['status' => 'skipped'];

            case 'ticket_messages':
                $tId = self::mapFk($idMap, 'tickets', $row['ticket_id'] ?? null);
                $sId = self::mapFk($idMap, 'users', $row['sender_id'] ?? null);
                if (!$tId || !$sId) {
                    return ['status' => 'skipped'];
                }
                $msg = (string)($row['message'] ?? '');
                $createdAt = (string)($row['created_at'] ?? '');
                $dupId = self::findExistingId($pdo, 'SELECT id FROM ticket_messages WHERE ticket_id = ? AND sender_id = ? AND message = ? AND created_at = ? LIMIT 1', [$tId, $sId, $msg, $createdAt]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['ticket_id'] = $tId;
                $row['sender_id'] = $sId;
                return self::insertRowWithoutId($pdo, $table, $row, $validCols) > 0 ? ['status' => 'added', 'new_id' => 0] : ['status' => 'skipped'];

            case 'certificate_templates':
                $title = (string)($row['title'] ?? '');
                $cid = self::mapFk($idMap, 'courses', $row['course_id'] ?? null);
                $dupId = self::findExistingId($pdo, 'SELECT id FROM certificate_templates WHERE title = ? AND COALESCE(course_id, 0) = ? LIMIT 1', [$title, $cid ?? 0]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['course_id'] = $cid;
                $row['created_by'] = self::mapFk($idMap, 'users', $row['created_by'] ?? null);
                $newId = self::insertRowWithoutId($pdo, $table, $row, $validCols);
                return $newId > 0 ? ['status' => 'added', 'new_id' => $newId] : ['status' => 'skipped'];

            case 'issued_certificates':
                $code = trim((string)($row['certificate_code'] ?? ''));
                $tplId = self::mapFk($idMap, 'certificate_templates', $row['template_id'] ?? null);
                $stuId = self::mapFk($idMap, 'users', $row['student_id'] ?? null);
                $cid = self::mapFk($idMap, 'courses', $row['course_id'] ?? null);
                if ($code === '' || !$tplId || !$stuId || !$cid) {
                    return ['status' => 'skipped'];
                }
                $dupId = self::findExistingId($pdo, 'SELECT id FROM issued_certificates WHERE LOWER(certificate_code) = LOWER(?) OR (student_id = ? AND course_id = ?) LIMIT 1', [$code, $stuId, $cid]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['template_id'] = $tplId;
                $row['student_id'] = $stuId;
                $row['course_id'] = $cid;
                $row['term_id'] = self::mapFk($idMap, 'terms', $row['term_id'] ?? null);
                $row['issued_by'] = self::mapFk($idMap, 'users', $row['issued_by'] ?? null);
                return self::insertRowWithoutId($pdo, $table, $row, $validCols) > 0 ? ['status' => 'added', 'new_id' => 0] : ['status' => 'skipped'];

            case 'password_reset_requests':
                $ident = Validator::normalizeUsername((string)($row['identifier'] ?? ''));
                $createdAt = (string)($row['created_at'] ?? '');
                if ($ident === '') {
                    return ['status' => 'skipped'];
                }
                $dupId = self::findExistingId($pdo, 'SELECT id FROM password_reset_requests WHERE identifier = ? AND created_at = ? LIMIT 1', [$ident, $createdAt]);
                if ($dupId !== null) {
                    return ['status' => 'skipped', 'existing_id' => $dupId];
                }
                $row['identifier'] = $ident;
                $row['user_id'] = self::mapFk($idMap, 'users', $row['user_id'] ?? null);
                return self::insertRowWithoutId($pdo, $table, $row, $validCols) > 0 ? ['status' => 'added', 'new_id' => 0] : ['status' => 'skipped'];
        }

        return ['status' => 'skipped'];
    }

    private static function mapFk(array &$idMap, string $table, mixed $oldVal): ?int
    {
        if ($oldVal === null || $oldVal === '' || (int)$oldVal <= 0) {
            return null;
        }
        $oldId = (int)$oldVal;
        return $idMap[$table][$oldId] ?? null;
    }

    private static function findExistingId(PDO $pdo, string $sql, array $params): ?int
    {
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $val = $st->fetchColumn();
        return $val !== false ? (int)$val : null;
    }

    private static function insertRowWithoutId(PDO $pdo, string $table, array $row, array $validCols): int
    {
        unset($row['id']);
        $filtered = array_intersect_key($row, $validCols);
        if (empty($filtered)) {
            return 0;
        }
        $cols = array_keys($filtered);
        $colList = implode(',', array_map(fn($c) => "`{$c}`", $cols));
        $placeholders = implode(',', array_fill(0, count($cols), '?'));
        try {
            $ins = $pdo->prepare("INSERT IGNORE INTO `{$table}` ({$colList}) VALUES ({$placeholders})");
            $ins->execute(array_values($filtered));
            if ($ins->rowCount() > 0) {
                return (int)$pdo->lastInsertId();
            }
            return 0;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private static function validateDump(string $jsonStr): array
    {
        $dump = json_decode($jsonStr, true);
        $fmt = is_array($dump) ? (string)($dump['format'] ?? '') : '';
        if (!is_array($dump) || !in_array($fmt, [self::BACKUP_FORMAT, self::LEGACY_FORMAT], true) || !is_array($dump['tables'] ?? null)) {
            throw new RuntimeException('ساختار فایل پشتیبان (.rahyad) معتبر نیست.');
        }
        return $dump;
    }

    private static function encryptPayload(string $plainJson, string $password): string
    {
        if (!function_exists('openssl_encrypt')) {
            throw new RuntimeException('افزونه OpenSSL برای رمزگذاری فایل پشتیبان فعال نیست.');
        }
        $salt = random_bytes(16);
        $iv = random_bytes(12);
        $key = hash_pbkdf2('sha256', $password, $salt, 100000, 32, true);
        $tag = '';
        $ciphertext = openssl_encrypt($plainJson, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($ciphertext === false) {
            throw new RuntimeException('خطا در رمزگذاری فایل پشتیبان.');
        }
        return (string)json_encode([
            'cipher' => 'aes-256-gcm',
            'kdf' => 'pbkdf2-sha256',
            'iterations' => 100000,
            'salt' => base64_encode($salt),
            'iv' => base64_encode($iv),
            'tag' => base64_encode($tag),
            'data' => base64_encode($ciphertext),
        ], JSON_UNESCAPED_SLASHES);
    }

    private static function decryptPayload(string $encJson, string $password): string
    {
        if ($password === '') {
            throw new RuntimeException('این فایل پشتیبان رمزگذاری شده است (PassOn). لطفاً رمز فایل پشتیبان را وارد کنید.');
        }
        if (!function_exists('openssl_decrypt')) {
            throw new RuntimeException('افزونه OpenSSL برای رمزگشایی فایل پشتیبان فعال نیست.');
        }
        $obj = json_decode($encJson, true);
        if (!is_array($obj) || empty($obj['salt']) || empty($obj['iv']) || empty($obj['tag']) || empty($obj['data'])) {
            throw new RuntimeException('ساختار رمزگذاری‌شده فایل پشتیبان نامعتبر است.');
        }
        $salt = base64_decode((string)$obj['salt'], true);
        $iv = base64_decode((string)$obj['iv'], true);
        $tag = base64_decode((string)$obj['tag'], true);
        $data = base64_decode((string)$obj['data'], true);
        $iter = max(1000, (int)($obj['iterations'] ?? 100000));
        if ($salt === false || $iv === false || $tag === false || $data === false) {
            throw new RuntimeException('داده رمزگذاری‌شده فایل پشتیبان مخدوش است.');
        }
        $key = hash_pbkdf2('sha256', $password, $salt, $iter, 32, true);
        $plain = openssl_decrypt($data, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($plain === false) {
            throw new RuntimeException('رمز عبور فایل پشتیبان نادرست است.');
        }
        return $plain;
    }

    private static function extractDatabaseJson(string $filePath, string $backupPassword = ''): string
    {
        $enc = self::readZipEntry($filePath, 'payload.enc');
        if ($enc !== null) {
            return self::decryptPayload($enc, $backupPassword);
        }

        $plain = self::readZipEntry($filePath, 'database.json');
        if ($plain !== null) {
            return $plain;
        }

        $raw = (string)file_get_contents($filePath);
        if (str_starts_with(ltrim($raw), '{')) {
            return $raw;
        }

        throw new RuntimeException('فایل database.json درون بسته .rahyad یافت نشد.');
    }

    private static function readZipEntry(string $filePath, string $targetName): ?string
    {
        if (class_exists('ZipArchive')) {
            $zip = new ZipArchive();
            if ($zip->open($filePath) === true) {
                $content = $zip->getFromName($targetName);
                $zip->close();
                if ($content !== false) {
                    return $content;
                }
            }
        }

        $raw = (string)file_get_contents($filePath);
        $offset = 0;
        $len = strlen($raw);
        while ($offset + 30 <= $len) {
            if (substr($raw, $offset, 4) !== "\x50\x4b\x03\x04") {
                break;
            }
            $header = unpack('vver/vflag/vmethod/vmtime/vmdate/Vcrc/Vcsize/Vusize/vnamelen/vextralen', substr($raw, $offset + 4, 26));
            $nameStart = $offset + 30;
            $filename = substr($raw, $nameStart, $header['namelen']);
            $dataStart = $nameStart + $header['namelen'] + $header['extralen'];
            $compData = substr($raw, $dataStart, $header['csize']);
            $offset = $dataStart + $header['csize'];

            if ($filename === $targetName) {
                if ((int)$header['method'] === 0) {
                    return $compData;
                }
                if ((int)$header['method'] === 8 && function_exists('gzinflate')) {
                    $inflated = @gzinflate($compData);
                    if ($inflated !== false) {
                        return $inflated;
                    }
                }
            }
        }

        return null;
    }

    private static function buildStoredZipMulti(array $entries): string
    {
        $localParts = '';
        $centralParts = '';
        $offset = 0;
        $count = 0;

        foreach ($entries as $filename => $data) {
            $crc = crc32($data);
            $size = strlen($data);
            $nameLen = strlen($filename);

            $localHeader = "\x50\x4b\x03\x04\x14\x00\x00\x00\x00\x00\x00\x00\x00\x00"
                . pack('V', $crc) . pack('V', $size) . pack('V', $size)
                . pack('v', $nameLen) . pack('v', 0) . $filename;
            $localParts .= $localHeader . $data;

            $centralParts .= "\x50\x4b\x01\x02\x14\x00\x14\x00\x00\x00\x00\x00\x00\x00\x00\x00"
                . pack('V', $crc) . pack('V', $size) . pack('V', $size)
                . pack('v', $nameLen) . pack('v', 0) . pack('v', 0) . pack('v', 0) . pack('v', 0)
                . pack('V', 32) . pack('V', $offset) . $filename;

            $offset += strlen($localHeader) + $size;
            $count++;
        }

        $endRecord = "\x50\x4b\x05\x06\x00\x00\x00\x00"
            . pack('v', $count) . pack('v', $count)
            . pack('V', strlen($centralParts)) . pack('V', $offset) . pack('v', 0);

        return $localParts . $centralParts . $endRecord;
    }
}
