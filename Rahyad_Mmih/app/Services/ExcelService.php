<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Validator;
use RuntimeException;
use ZipArchive;

/**
 * سرویس تولید و خواندن فایل‌های Excel (.xlsx) و ورود/خروج گروهی اساتید و دانش‌پژوهان
 */
class ExcelService
{
    private static function esc(string $v): string
    {
        $v = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $v) ?? '';
        return htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function colLetter(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + (($i - 1) % 26)) . $s;
        }
        return $s;
    }

    public static function buildCsvBinary(array $sheets): string
    {
        $sh = $sheets[0] ?? ['header' => [], 'rows' => []];
        $fp = fopen('php://temp', 'r+');
        fwrite($fp, "\xEF\xBB\xBF");
        if (!empty($sh['header'])) {
            fputcsv($fp, $sh['header']);
        }
        foreach ($sh['rows'] as $row) {
            fputcsv($fp, $row);
        }
        rewind($fp);
        $csv = (string)stream_get_contents($fp);
        fclose($fp);
        return $csv;
    }

    public static function buildXlsxBinary(array $sheets): string
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('افزونه ZipArchive در PHP فعال نیست.');
        }

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx_');
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('امکان ساخت فایل اکسل وجود ندارد.');
        }

        $n = count($sheets);
        $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        for ($i = 1; $i <= $n; $i++) {
            $ct .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        $ct .= '</Types>';
        $zip->addFromString('[Content_Types].xml', $ct);
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');

        $wb = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';

        foreach ($sheets as $idx => $sh) {
            $id = $idx + 1;
            $name = mb_substr(preg_replace('/[\[\]\:\*\?\/\\\\]/u', ' ', $sh['name']) ?: 'Sheet', 0, 28);
            $wb .= '<sheet name="' . self::esc($name) . '" sheetId="' . $id . '" r:id="rId' . $id . '"/>';
            $rels .= '<Relationship Id="rId' . $id . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $id . '.xml"/>';

            $cols = count($sh['header']);
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                . '<sheetViews><sheetView rightToLeft="1" workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
                . '<cols>';
            for ($c = 0; $c < $cols; $c++) {
                $xml .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="24" customWidth="1"/>';
            }
            $xml .= '</cols><sheetData><row r="1">';
            foreach ($sh['header'] as $c => $h) {
                $xml .= '<c r="' . self::colLetter($c) . '1" s="1" t="inlineStr"><is><t xml:space="preserve">' . self::esc((string)$h) . '</t></is></c>';
            }
            $xml .= '</row>';
            $rn = 2;
            foreach ($sh['rows'] as $row) {
                $xml .= '<row r="' . $rn . '">';
                for ($c = 0; $c < $cols; $c++) {
                    $val = (string)($row[$c] ?? '');
                    $xml .= '<c r="' . self::colLetter($c) . $rn . '" t="inlineStr"><is><t xml:space="preserve">' . self::esc($val) . '</t></is></c>';
                }
                $xml .= '</row>';
                $rn++;
            }
            $xml .= '</sheetData></worksheet>';
            $zip->addFromString('xl/worksheets/sheet' . $id . '.xml', $xml);
        }

        $wb .= '</sheets></workbook>';
        $rels .= '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
        $zip->addFromString('xl/workbook.xml', $wb);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $rels);
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Tahoma"/></font><font><b/><sz val="11"/><name val="Tahoma"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFD1FAE5"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
        $zip->close();

        $binary = (string)file_get_contents($tmp);
        @unlink($tmp);
        return $binary;
    }

    /**
     * خواندن ردیف‌های شیت اول از فایل .xlsx یا .csv
     */
    public static function readSpreadsheetRows(string $filePath, string $originalName): array
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($ext === 'csv') {
            $rows = [];
            if (($fp = fopen($filePath, 'rb')) !== false) {
                $bom = fread($fp, 3);
                if ($bom !== "\xEF\xBB\xBF") {
                    rewind($fp);
                }
                while (($line = fgetcsv($fp)) !== false) {
                    $rows[] = array_map(fn($x) => trim((string)$x), $line);
                }
                fclose($fp);
            }
            return $rows;
        }

        if ($ext !== 'xlsx') {
            throw new RuntimeException('فرمت فایل باید .xlsx یا .csv باشد.');
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('فایل اکسل قابل خواندن نیست.');
        }

        $sharedStrings = [];
        $ssXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($ssXml !== false) {
            $sx = @simplexml_load_string($ssXml);
            if ($sx) {
                foreach ($sx->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string)$si->t;
                    } else {
                        $text = '';
                        foreach ($si->r as $r) {
                            $text .= (string)$r->t;
                        }
                        $sharedStrings[] = $text;
                    }
                }
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        if ($sheetXml === false) {
            throw new RuntimeException('شیت اول در فایل اکسل یافت نشد.');
        }

        $sxSheet = @simplexml_load_string($sheetXml);
        if (!$sxSheet) {
            throw new RuntimeException('ساختار XML فایل اکسل معتبر نیست.');
        }

        $rows = [];
        foreach ($sxSheet->sheetData->row as $row) {
            $rowCells = [];
            foreach ($row->c as $c) {
                $ref = (string)$c['r'];
                $colIdx = self::colRefToIndex($ref);
                $type = (string)$c['t'];
                $val = '';
                if ($type === 's') {
                    $val = $sharedStrings[(int)$c->v] ?? '';
                } elseif ($type === 'inlineStr') {
                    $val = (string)($c->is->t ?? '');
                } else {
                    $val = (string)($c->v ?? '');
                }
                $rowCells[$colIdx] = trim($val);
            }
            if (!empty($rowCells)) {
                $maxCol = max(array_keys($rowCells));
                $normalized = [];
                for ($i = 0; $i <= $maxCol; $i++) {
                    $normalized[] = $rowCells[$i] ?? '';
                }
                $rows[] = $normalized;
            }
        }
        return $rows;
    }

    private static function colRefToIndex(string $ref): int
    {
        if (!preg_match('/^([A-Z]+)/i', $ref, $m)) {
            return 0;
        }
        $letters = strtoupper($m[1]);
        $idx = 0;
        for ($i = 0; $i < strlen($letters); $i++) {
            $idx = $idx * 26 + (ord($letters[$i]) - 64);
        }
        return max(0, $idx - 1);
    }

    public static function getTemplateSheets(string $role): array
    {
        if ($role === 'instructor') {
            return [[
                'name' => 'نمونه ورود اساتید',
                'header' => ['نام و نام خانوادگی', 'نام کاربری (انگلیسی)', 'رمز عبور (حداقل ۶ کاراکتر)', 'شماره همراه', 'ایمیل', 'تخصص / بیوگرافی', 'جنسیت (مرد/زن)'],
                'rows' => [
                    ['نمونه: دکتر علی محمدی (این ردیف راهنما حذف شود)', 'sample_ostad', 'Pass@1234', '09120000000', 'ostad@example.com', 'مدرس معماری نرم‌افزار', 'مرد'],
                ],
            ]];
        }
        return [[
            'name' => 'نمونه ورود دانش‌پژوهان',
            'header' => ['نام و نام خانوادگی', 'نام کاربری (انگلیسی)', 'رمز عبور (حداقل ۶ کاراکتر)', 'شماره همراه', 'ایمیل', 'توضیحات (اختیاری)', 'جنسیت (مرد/زن)'],
            'rows' => [
                ['نمونه: زهرا کریمی (این ردیف راهنما حذف شود)', 'sample_student', 'Pass@1234', '09120000000', 'student@example.com', 'ورودی ۱۴۰۵', 'زن'],
            ],
        ]];
    }

    public static function importUsers(string $tmpPath, string $originalName, string $targetRole, ?int $enrollClassId = null, ?int $actorId = null): array
    {
        if (!in_array($targetRole, ['student', 'instructor'], true)) {
            throw new RuntimeException('نقش انتخاب‌شده برای ورود گروهی مجاز نیست.');
        }

        $rows = self::readSpreadsheetRows($tmpPath, $originalName);
        if (count($rows) < 2) {
            throw new RuntimeException('فایل اکسل خالی است یا تنها شامل سرستون است.');
        }

        $pdo = Database::getConnection();
        $chkStmt = $pdo->prepare('SELECT id FROM users WHERE LOWER(username) = LOWER(?) OR (? IS NOT NULL AND LOWER(email) = LOWER(?)) LIMIT 1');
        $insStmt = $pdo->prepare(
            'INSERT INTO users (username, email, phone, password_hash, full_name, gender, role, is_primary_admin, bio, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, 1)'
        );

        $imported = 0;
        $skipped = 0;
        $errors = [];

        foreach ($rows as $idx => $r) {
            if ($idx === 0) {
                continue;
            }
            $fullName = Validator::cleanString($r[0] ?? '', 140);
            $rawUsername = (string)($r[1] ?? '');
            $username = Validator::normalizeUsername($rawUsername);
            $password = trim((string)($r[2] ?? ''));
            $phone = Validator::cleanString($r[3] ?? '', 24) ?: null;
            $email = Validator::cleanString($r[4] ?? '', 160) ?: null;
            $bio = Validator::cleanString($r[5] ?? '', 500) ?: null;
            $rawGender = mb_strtolower(trim((string)($r[6] ?? '')), 'UTF-8');
            $gender = match ($rawGender) {
                'مرد', 'آقا', 'male', 'm' => 'male',
                'زن', 'خانم', 'female', 'f' => 'female',
                default => null,
            };

            if ($fullName === '' && $username === '') {
                continue;
            }
            if (in_array($username, ['sample_ostad', 'sample_student'], true) || str_starts_with($fullName, 'نمونه:')) {
                continue;
            }

            $rowNum = $idx + 1;
            if ($fullName === '' || Validator::containsNonLatinUsernameChars($rawUsername) || !Validator::isValidUsername($username) || mb_strlen($password) < 6) {
                $errors[] = "ردیف {$rowNum}: نام، نام کاربری انگلیسی/عددی (۴ تا ۳۲ کاراکتر) یا رمز عبور (حداقل ۶ کاراکتر) نامعتبر است.";
                $skipped++;
                continue;
            }
            if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $email = null;
            }

            $chkStmt->execute([$username, $email, $email]);
            $existId = (int)$chkStmt->fetchColumn();
            if ($existId > 0) {
                if ($targetRole === 'student' && $enrollClassId) {
                    ClassService::enrollStudent($enrollClassId, $existId, 'active', $actorId);
                }
                $errors[] = "ردیف {$rowNum}: نام کاربری «{$username}» یا ایمیل تکراری است و ثبت نشد.";
                $skipped++;
                continue;
            }

            $hash = password_hash($password, PASSWORD_BCRYPT);
            $insStmt->execute([$username, $email, $phone, $hash, $fullName, $gender, $targetRole, $bio]);
            $newId = (int)$pdo->lastInsertId();
            if ($targetRole === 'student' && $enrollClassId) {
                ClassService::enrollStudent($enrollClassId, $newId, 'active', $actorId);
            }
            $imported++;
        }

        return [
            'imported' => $imported,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }
}
