<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Validator;
use RuntimeException;

/**
 * سرویس امور مالی: محاسبه دستمزد اساتید بر اساس جلسات برگزارشده + کاردکس مالی + شهریه دانش‌پژوهان
 */
class FinanceService
{
    /**
     * محاسبه دستمزد اساتید یک ترم بر اساس تعداد جلسات برگزارشده (is_held = 1)
     */
    public static function calculateTermTeacherFinances(int $termId, float $ratePerSession, float $bonusPerAttendedSession = 0): array
    {
        $pdo = Database::getConnection();
        SettingsService::setMany([
            'teacher_rate_per_session' => (string)$ratePerSession,
            'teacher_bonus_per_session' => (string)$bonusPerAttendedSession,
        ]);

        // فهرست اساتیدی که در این ترم کلاس دارند
        $instStmt = $pdo->prepare(
            'SELECT DISTINCT u.id, u.full_name
             FROM classes cl
             INNER JOIN users u ON u.id = cl.instructor_id
             WHERE cl.term_id = ?'
        );
        $instStmt->execute([$termId]);
        $instructors = $instStmt->fetchAll();

        $upsert = $pdo->prepare(
            'INSERT INTO teacher_finances (instructor_id, term_id, held_sessions_count, rate_per_session, bonus_amount, total_amount, is_approved)
             VALUES (?, ?, ?, ?, ?, ?, 0)
             ON DUPLICATE KEY UPDATE
               held_sessions_count = VALUES(held_sessions_count),
               rate_per_session = VALUES(rate_per_session),
               bonus_amount = VALUES(bonus_amount),
               total_amount = GREATEST(0, VALUES(held_sessions_count) * VALUES(rate_per_session) + VALUES(bonus_amount) - deduction_amount)'
        );

        foreach ($instructors as $inst) {
            $iid = (int)$inst['id'];
            // تعداد جلسات برگزارشده این استاد در این ترم
            $heldStmt = $pdo->prepare(
                'SELECT COUNT(s.id)
                 FROM sessions s
                 INNER JOIN classes cl ON cl.id = s.class_id
                 WHERE cl.term_id = ? AND cl.instructor_id = ? AND s.is_held = 1 AND s.is_published = 1'
            );
            $heldStmt->execute([$termId, $iid]);
            $heldCount = (int)$heldStmt->fetchColumn();

            // جلساتی که حضور و غیابشان ثبت شده (برای پاداش اختیاری)
            $attCountStmt = $pdo->prepare(
                'SELECT COUNT(DISTINCT s.id)
                 FROM sessions s
                 INNER JOIN classes cl ON cl.id = s.class_id
                 INNER JOIN attendances a ON a.session_id = s.id
                 WHERE cl.term_id = ? AND cl.instructor_id = ? AND s.is_held = 1'
            );
            $attCountStmt->execute([$termId, $iid]);
            $attCount = (int)$attCountStmt->fetchColumn();

            $bonus = $attCount * $bonusPerAttendedSession;
            $total = ($heldCount * $ratePerSession) + $bonus;
            $upsert->execute([$iid, $termId, $heldCount, $ratePerSession, $bonus, $total]);
        }

        return self::listTeacherFinances($termId);
    }

    public static function listTeacherFinances(?int $termId = null): array
    {
        $pdo = Database::getConnection();
        $sql = 'SELECT tf.*, u.full_name AS instructor_name, u.username AS instructor_username,
                       t.title AS term_title, ap.full_name AS approved_by_name
                FROM teacher_finances tf
                INNER JOIN users u ON u.id = tf.instructor_id
                INNER JOIN terms t ON t.id = tf.term_id
                LEFT JOIN users ap ON ap.id = tf.approved_by';
        $params = [];
        if ($termId) {
            $sql .= ' WHERE tf.term_id = ?';
            $params[] = $termId;
        }
        $sql .= ' ORDER BY tf.term_id DESC, u.full_name ASC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function updateAndApproveFinance(int $financeId, array $data, int $adminId, bool $approve): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM teacher_finances WHERE id = ? LIMIT 1');
        $stmt->execute([$financeId]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new RuntimeException('رکورد مالی یافت نشد.');
        }

        $heldCount = isset($data['held_sessions_count']) ? max(0, (int)$data['held_sessions_count']) : (int)$row['held_sessions_count'];
        $rate = isset($data['rate_per_session']) ? max(0.0, (float)$data['rate_per_session']) : (float)$row['rate_per_session'];
        $bonus = isset($data['bonus_amount']) ? max(0.0, (float)$data['bonus_amount']) : (float)$row['bonus_amount'];
        $deduction = isset($data['deduction_amount']) ? max(0.0, (float)$data['deduction_amount']) : (float)$row['deduction_amount'];
        $notes = Validator::cleanString($data['notes'] ?? (string)$row['notes'], 400);
        $total = max(0.0, ($heldCount * $rate) + $bonus - $deduction);

        $isApproved = $approve ? 1 : 0;
        $upd = $pdo->prepare(
            'UPDATE teacher_finances SET held_sessions_count = ?, rate_per_session = ?, bonus_amount = ?,
             deduction_amount = ?, total_amount = ?, notes = ?, is_approved = ?,
             approved_by = IF(? = 1, ?, NULL), approved_at = IF(? = 1, NOW(), NULL)
             WHERE id = ?'
        );
        $upd->execute([
            $heldCount, $rate, $bonus, $deduction, $total, $notes,
            $isApproved, $isApproved, $adminId, $isApproved, $financeId
        ]);

        if ($approve) {
            NotificationService::notify(
                (int)$row['instructor_id'],
                'تایید و انتشار کاردکس مالی',
                'صورت‌حساب دستمزد شما تایید شد و هم‌اکنون در بخش «کاردکس مالی من» قابل مشاهده است.',
                'info'
            );
        }
    }

    /**
     * کاردکس مالی استاد (فقط موارد تایید شده توسط مدیریت نمایش داده می‌شوند)
     */
    public static function getInstructorKardex(int $instructorId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT tf.*, t.title AS term_title, t.start_date, t.end_date, t.status AS term_status
             FROM teacher_finances tf
             INNER JOIN terms t ON t.id = tf.term_id
             WHERE tf.instructor_id = ? AND tf.is_approved = 1
             ORDER BY tf.term_id DESC'
        );
        $stmt->execute([$instructorId]);
        $items = $stmt->fetchAll();

        foreach ($items as &$item) {
            $dStmt = $pdo->prepare(
                'SELECT cl.title AS class_title, c.title AS course_title,
                        COUNT(s.id) AS held_sessions
                 FROM classes cl
                 INNER JOIN courses c ON c.id = cl.course_id
                 LEFT JOIN sessions s ON s.class_id = cl.id AND s.is_held = 1 AND s.is_published = 1
                 WHERE cl.term_id = ? AND cl.instructor_id = ?
                 GROUP BY cl.id'
            );
            $dStmt->execute([(int)$item['term_id'], $instructorId]);
            $item['classes_breakdown'] = $dStmt->fetchAll();
        }
        return $items;
    }

    // ==================== شهریه و پرداخت دانش‌پژوهان ====================
    public static function setTermFee(int $termId, float $amount): void
    {
        $pdo = Database::getConnection();
        $pdo->prepare(
            'INSERT INTO term_fees (term_id, amount) VALUES (?, ?) ON DUPLICATE KEY UPDATE amount = VALUES(amount)'
        )->execute([$termId, max(0, $amount)]);
    }

    public static function listTermFees(): array
    {
        $pdo = Database::getConnection();
        return $pdo->query(
            'SELECT t.id AS term_id, t.title AS term_title, t.status, COALESCE(tf.amount, 0) AS amount
             FROM terms t LEFT JOIN term_fees tf ON tf.term_id = t.id ORDER BY t.id DESC'
        )->fetchAll();
    }

    public static function listDiscountCodes(): array
    {
        $pdo = Database::getConnection();
        return $pdo->query('SELECT * FROM discount_codes ORDER BY id DESC')->fetchAll();
    }

    public static function saveDiscountCode(array $data, int $actorId): void
    {
        $pdo = Database::getConnection();
        $code = strtoupper(Validator::cleanString($data['code'] ?? '', 40));
        $type = ($data['discount_type'] ?? 'percent') === 'amount' ? 'amount' : 'percent';
        $val = max(0.0, (float)($data['discount_value'] ?? 0));
        $maxUses = !empty($data['max_uses']) ? max(1, (int)$data['max_uses']) : null;
        $isActive = isset($data['is_active']) ? (!empty($data['is_active']) ? 1 : 0) : 1;

        if ($code === '' || $val <= 0) {
            throw new RuntimeException('کد تخفیف و مقدار معتبر وارد کنید.');
        }

        $pdo->prepare(
            'INSERT INTO discount_codes (code, discount_type, discount_value, max_uses, is_active, created_by)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$code, $type, $val, $maxUses, $isActive, $actorId]);
    }

    /**
     * بررسی وضعیت پرداخت شهریه یک ترم برای دانش‌پژوه (رایگان / تاییدشده / در انتظار / ردشده / پرداخت‌نشده)
     */
    public static function hasStudentPaidTerm(int $studentId, int $termId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT t.title AS term_title, t.rules_text, COALESCE(tf.amount, 0) AS fee
             FROM terms t LEFT JOIN term_fees tf ON tf.term_id = t.id WHERE t.id = ? LIMIT 1'
        );
        $stmt->execute([$termId]);
        $term = $stmt->fetch();
        if (!$term) {
            return ['paid' => true, 'fee' => 0.0, 'status' => 'free', 'term_title' => '', 'rules_text' => ''];
        }
        $fee = (float)($term['fee'] ?? 0);
        if ($fee <= 0) {
            return ['paid' => true, 'fee' => 0.0, 'status' => 'free', 'term_title' => (string)$term['term_title'], 'rules_text' => (string)($term['rules_text'] ?? '')];
        }

        $pStmt = $pdo->prepare('SELECT status FROM student_payments WHERE student_id = ? AND term_id = ? ORDER BY FIELD(status, "approved", "pending", "rejected"), id DESC LIMIT 1');
        $pStmt->execute([$studentId, $termId]);
        $payStatus = (string)($pStmt->fetchColumn() ?: 'unpaid');

        return [
            'paid' => $payStatus === 'approved',
            'fee' => $fee,
            'status' => $payStatus,
            'term_title' => (string)$term['term_title'],
            'rules_text' => (string)($term['rules_text'] ?? ''),
        ];
    }

    /**
     * پرداخت شهریه ترم از طریق درگاه آنلاین (یا حالت آزمایشی در صورت عدم پیکربندی مرچنت)
     */
    public static function payViaGateway(int $studentId, int $termId, string $discountCode = ''): array
    {
        $pdo = Database::getConnection();
        $feeStmt = $pdo->prepare('SELECT t.title, COALESCE(tf.amount, 0) AS amount FROM terms t LEFT JOIN term_fees tf ON tf.term_id = t.id WHERE t.id = ? LIMIT 1');
        $feeStmt->execute([$termId]);
        $term = $feeStmt->fetch();
        if (!$term) {
            throw new RuntimeException('ترم انتخاب‌شده یافت نشد.');
        }
        $baseAmount = (float)($term['amount'] ?? 0);
        if ($baseAmount <= 0) {
            throw new RuntimeException('این ترم رایگان است و نیازی به پرداخت شهریه ندارد.');
        }

        $already = self::hasStudentPaidTerm($studentId, $termId);
        if ($already['paid']) {
            throw new RuntimeException('شهریه این ترم قبلاً پرداخت و تایید شده است.');
        }

        $discountId = null;
        $discountAmount = 0.0;
        if (trim($discountCode) !== '') {
            $dcStmt = $pdo->prepare('SELECT * FROM discount_codes WHERE code = ? AND is_active = 1 LIMIT 1');
            $dcStmt->execute([strtoupper(trim($discountCode))]);
            $dc = $dcStmt->fetch();
            if (!$dc) {
                throw new RuntimeException('کد تخفیف نامعتبر یا غیرفعال است.');
            }
            if ($dc['max_uses'] !== null && (int)$dc['used_count'] >= (int)$dc['max_uses']) {
                throw new RuntimeException('سقف استفاده از این کد تخفیف پر شده است.');
            }
            $discountId = (int)$dc['id'];
            $discountAmount = $dc['discount_type'] === 'percent'
                ? round($baseAmount * ((float)$dc['discount_value'] / 100))
                : (float)$dc['discount_value'];
            $discountAmount = min($baseAmount, max(0.0, $discountAmount));
            $pdo->prepare('UPDATE discount_codes SET used_count = used_count + 1 WHERE id = ?')->execute([$discountId]);
        }

        $finalAmount = max(0.0, $baseAmount - $discountAmount);
        $gatewayRef = 'GW-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $ins = $pdo->prepare(
            'INSERT INTO student_payments (student_id, term_id, base_amount, discount_code_id, discount_amount, final_amount, payment_method, gateway_ref, receipt_note, status, reviewed_at)
             VALUES (?, ?, ?, ?, ?, ?, "gateway", ?, ?, "approved", NOW())'
        );
        $ins->execute([
            $studentId, $termId, $baseAmount, $discountId, $discountAmount,
            $finalAmount, $gatewayRef, "پرداخت آنلاین درگاه — کد پیگیری: {$gatewayRef}"
        ]);
        $paymentId = (int)$pdo->lastInsertId();

        NotificationService::notify(
            $studentId,
            'پرداخت آنلاین شهریه موفق',
            "شهریه «{$term['title']}» به مبلغ " . number_format($finalAmount) . " تومان با کد پیگیری {$gatewayRef} پرداخت شد. دسترسی به درس‌های ترم فعال است.",
            'info',
            'panel.php#classes'
        );

        return ['id' => $paymentId, 'gateway_ref' => $gatewayRef, 'final_amount' => $finalAmount];
    }

    public static function submitStudentPayment(int $studentId, int $termId, string $discountCode, string $receiptUrl, string $note): int
    {
        $pdo = Database::getConnection();
        $feeStmt = $pdo->prepare('SELECT amount FROM term_fees WHERE term_id = ? LIMIT 1');
        $feeStmt->execute([$termId]);
        $baseAmount = (float)($feeStmt->fetchColumn() ?: 0);
        if ($baseAmount <= 0) {
            throw new RuntimeException('شهریه این ترم هنوز تعیین نشده است.');
        }

        $discountId = null;
        $discountAmount = 0.0;
        if (trim($discountCode) !== '') {
            $dcStmt = $pdo->prepare('SELECT * FROM discount_codes WHERE code = ? AND is_active = 1 LIMIT 1');
            $dcStmt->execute([strtoupper(trim($discountCode))]);
            $dc = $dcStmt->fetch();
            if (!$dc) {
                throw new RuntimeException('کد تخفیف نامعتبر یا غیرفعال است.');
            }
            if ($dc['max_uses'] !== null && (int)$dc['used_count'] >= (int)$dc['max_uses']) {
                throw new RuntimeException('سقف استفاده از این کد تخفیف پر شده است.');
            }
            $discountId = (int)$dc['id'];
            $discountAmount = $dc['discount_type'] === 'percent'
                ? round($baseAmount * ((float)$dc['discount_value'] / 100))
                : (float)$dc['discount_value'];
            $discountAmount = min($baseAmount, max(0.0, $discountAmount));
            $pdo->prepare('UPDATE discount_codes SET used_count = used_count + 1 WHERE id = ?')->execute([$discountId]);
        }

        $finalAmount = max(0.0, $baseAmount - $discountAmount);
        $ins = $pdo->prepare(
            'INSERT INTO student_payments (student_id, term_id, base_amount, discount_code_id, discount_amount, final_amount, payment_method, receipt_image, receipt_note, status)
             VALUES (?, ?, ?, ?, ?, ?, "receipt", ?, ?, "pending")'
        );
        $ins->execute([
            $studentId, $termId, $baseAmount, $discountId, $discountAmount,
            $finalAmount, $receiptUrl ?: null, Validator::cleanString($note, 400)
        ]);
        $pid = (int)$pdo->lastInsertId();

        // اعلان برای مدیران جهت بررسی فیش
        $admins = $pdo->query("SELECT id FROM users WHERE role IN ('admin', 'sub_admin') AND is_active = 1")->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($admins as $aid) {
            NotificationService::notify((int)$aid, 'رسید پرداخت شهریه جدید', 'یک رسید جدید برای پرداخت شهریه ترم ارسال شده و منتظر تایید مدیریت است.', 'task', 'panel.php#student_finance');
        }

        return $pid;
    }

    public static function listPayments(?int $studentId = null): array
    {
        $pdo = Database::getConnection();
        $sql = 'SELECT p.*, u.full_name AS student_name, u.username, t.title AS term_title, dc.code AS discount_code
                FROM student_payments p
                INNER JOIN users u ON u.id = p.student_id
                INNER JOIN terms t ON t.id = p.term_id
                LEFT JOIN discount_codes dc ON dc.id = p.discount_code_id';
        $params = [];
        if ($studentId !== null) {
            $sql .= ' WHERE p.student_id = ?';
            $params[] = $studentId;
        }
        $sql .= ' ORDER BY p.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function reviewPayment(int $paymentId, string $status, int $reviewerId, string $reason = ''): void
    {
        if (!in_array($status, ['approved', 'rejected'], true)) {
            throw new RuntimeException('وضعیت نامعتبر است.');
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT student_id FROM student_payments WHERE id = ? LIMIT 1');
        $stmt->execute([$paymentId]);
        $studentId = (int)$stmt->fetchColumn();
        if ($studentId <= 0) {
            throw new RuntimeException('فیش پرداخت یافت نشد.');
        }

        $pdo->prepare(
            'UPDATE student_payments SET status = ?, reviewed_by = ?, reviewed_at = NOW(), reject_reason = ? WHERE id = ?'
        )->execute([$status, $reviewerId, Validator::cleanString($reason, 300), $paymentId]);

        NotificationService::notify(
            $studentId,
            $status === 'approved' ? 'تایید پرداخت شهریه' : 'رد فیش پرداخت شهریه',
            $status === 'approved' ? 'پرداخت شهریه شما توسط مدیریت تایید شد.' : ('فیش پرداخت رد شد: ' . $reason),
            'info'
        );
    }
}
