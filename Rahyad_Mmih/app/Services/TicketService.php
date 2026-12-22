<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Validator;
use RuntimeException;

/**
 * سرویس مدیریت تیکت‌های پشتیبانی به سبک پیام‌رسان با قواعد ارسال، پاسخ‌دهی، بستن و بازگشایی
 */
class TicketService
{
    public const DEPARTMENTS = [
        'support' => 'پشتیبانی فنی و سامانه',
        'vice_dean' => 'معاونت آموزشی / دوره',
        'finance' => 'امور مالی و شهریه',
        'admin' => 'مدیریت کل',
    ];

    public const PRIORITIES = [
        'low' => 'کم',
        'normal' => 'معمولی',
        'high' => 'بالا',
        'urgent' => 'فوری',
    ];

    public const STATUSES = [
        'open' => 'باز / جدید',
        'waiting_staff' => 'در انتظار پاسخ کارشناس',
        'answered' => 'پاسخ داده شده',
        'closed' => 'بسته شده',
    ];

    private const MAX_OPEN_TICKETS_PER_USER = 5;
    private const REOPEN_WINDOW_DAYS = 7;

    public static function canAccessTicket(array $ticket, array $user): bool
    {
        $role = $user['role'] ?? '';
        $uid = (int)($user['id'] ?? 0);

        if (Auth::isAdmin($role)) {
            return true;
        }
        if ((int)$ticket['creator_id'] === $uid) {
            return true;
        }
        if ($role === Auth::ROLE_VICE_DEAN) {
            $dept = (string)$ticket['target_department'];
            $cid = !empty($ticket['course_id']) ? (int)$ticket['course_id'] : 0;
            if (in_array($dept, ['vice_dean', 'support'], true)) {
                return $cid === 0 || Auth::viceDeanManagesCourse($uid, $cid);
            }
        }
        return false;
    }

    public static function isStaffResponder(array $ticket, array $user): bool
    {
        $role = $user['role'] ?? '';
        $uid = (int)($user['id'] ?? 0);
        if (Auth::isAdmin($role)) {
            return (int)$ticket['creator_id'] !== $uid || $ticket['target_department'] === 'admin';
        }
        if ($role === Auth::ROLE_VICE_DEAN && (int)$ticket['creator_id'] !== $uid) {
            return self::canAccessTicket($ticket, $user);
        }
        return false;
    }

    public static function listTickets(?string $statusFilter = null): array
    {
        $user = Auth::user();
        if (!$user) {
            return [];
        }
        $pdo = Database::getConnection();
        $uid = (int)$user['id'];
        $role = $user['role'];

        $sql = 'SELECT t.*,
                       u.full_name AS creator_name, u.username AS creator_username, u.role AS creator_role,
                       a.full_name AS assignee_name,
                       c.title AS course_title,
                       (SELECT tm.message FROM ticket_messages tm WHERE tm.ticket_id = t.id ORDER BY tm.id DESC LIMIT 1) AS last_message,
                       (SELECT COUNT(*) FROM ticket_messages tm2 WHERE tm2.ticket_id = t.id) AS messages_count,
                       (SELECT COUNT(*) FROM ticket_messages tm3 WHERE tm3.ticket_id = t.id AND tm3.sender_id != ? AND tm3.is_read = 0) AS unread_count
                FROM tickets t
                INNER JOIN users u ON u.id = t.creator_id
                LEFT JOIN users a ON a.id = t.assigned_to
                LEFT JOIN courses c ON c.id = t.course_id';
        $params = [$uid];
        $where = [];

        if ($role === Auth::ROLE_VICE_DEAN) {
            $vdCourses = Auth::getViceDeanCourseIds($uid);
            $courseCond = !empty($vdCourses)
                ? '(t.course_id IS NULL OR t.course_id IN (' . implode(',', array_map('intval', $vdCourses)) . '))'
                : 't.course_id IS NULL';
            $where[] = "(t.creator_id = ? OR (t.target_department IN ('vice_dean','support') AND {$courseCond}))";
            $params[] = $uid;
        } elseif (!Auth::isAdmin($role)) {
            $where[] = 't.creator_id = ?';
            $params[] = $uid;
        }

        if ($statusFilter && in_array($statusFilter, array_keys(self::STATUSES), true)) {
            $where[] = 't.status = ?';
            $params[] = $statusFilter;
        }

        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY CASE WHEN t.status = "closed" THEN 1 ELSE 0 END, t.last_message_at DESC, t.id DESC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function getTicketThread(int $ticketId): array
    {
        $user = Auth::user();
        if (!$user) {
            throw new RuntimeException('عدم احراز هویت.');
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT t.*, u.full_name AS creator_name, u.username AS creator_username, u.role AS creator_role, u.avatar_path AS creator_avatar,
                    a.full_name AS assignee_name, c.title AS course_title
             FROM tickets t
             INNER JOIN users u ON u.id = t.creator_id
             LEFT JOIN users a ON a.id = t.assigned_to
             LEFT JOIN courses c ON c.id = t.course_id
             WHERE t.id = ? LIMIT 1'
        );
        $stmt->execute([$ticketId]);
        $ticket = $stmt->fetch();
        if (!$ticket || !self::canAccessTicket($ticket, $user)) {
            throw new RuntimeException('تیکت یافت نشد یا مجوز دسترسی به آن را ندارید.');
        }

        // علامت‌گذاری پیام‌های خوانده‌نشده طرف مقابل به عنوان خوانده‌شده
        $pdo->prepare('UPDATE ticket_messages SET is_read = 1 WHERE ticket_id = ? AND sender_id != ? AND is_read = 0')
            ->execute([$ticketId, (int)$user['id']]);

        $mStmt = $pdo->prepare(
            'SELECT tm.*, u.full_name AS sender_name, u.role AS sender_role, u.avatar_path AS sender_avatar
             FROM ticket_messages tm
             INNER JOIN users u ON u.id = tm.sender_id
             WHERE tm.ticket_id = ?
             ORDER BY tm.id ASC'
        );
        $mStmt->execute([$ticketId]);
        $messages = $mStmt->fetchAll();

        return [
            'ticket' => $ticket,
            'messages' => $messages,
            'is_staff_responder' => self::isStaffResponder($ticket, $user),
        ];
    }

    public static function createTicket(array $data, ?array $file = null, array $uploadConfig = []): array
    {
        $user = Auth::user();
        if (!$user) {
            throw new RuntimeException('عدم احراز هویت.');
        }
        $uid = (int)$user['id'];
        $pdo = Database::getConnection();

        $subject = Validator::cleanString($data['subject'] ?? '', 200);
        $message = trim((string)($data['message'] ?? ''));
        $dept = array_key_exists((string)($data['target_department'] ?? ''), self::DEPARTMENTS)
            ? (string)$data['target_department'] : 'support';
        $priority = array_key_exists((string)($data['priority'] ?? ''), self::PRIORITIES)
            ? (string)$data['priority'] : 'normal';
        $courseId = !empty($data['course_id']) ? (int)$data['course_id'] : null;

        if (mb_strlen($subject) < 3) {
            throw new RuntimeException('عنوان تیکت باید حداقل ۳ کاراکتر باشد.');
        }
        if (mb_strlen($message) < 2) {
            throw new RuntimeException('متن پیام اول باید حداقل ۲ کاراکتر باشد.');
        }

        // قاعده ۱: جلوگیری از اسپم — محدودیت حداکثر ۵ تیکت باز هم‌زمان برای کاربران غیرمدیر
        if (!Auth::isAdmin($user['role'])) {
            $openStmt = $pdo->prepare('SELECT COUNT(*) FROM tickets WHERE creator_id = ? AND status != "closed"');
            $openStmt->execute([$uid]);
            if ((int)$openStmt->fetchColumn() >= self::MAX_OPEN_TICKETS_PER_USER) {
                throw new RuntimeException('حداکثر ' . self::MAX_OPEN_TICKETS_PER_USER . ' تیکت باز هم‌زمان مجاز است. لطفاً تیکت‌های حل‌شده قبلی را ببندید.');
            }
        }

        $attachmentPath = null;
        if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $attachmentPath = MediaService::uploadImage($file, $uploadConfig, 'tkt');
        }

        $code = 'TKT-' . date('ym') . '-' . strtoupper(bin2hex(random_bytes(2)));
        $ins = $pdo->prepare(
            'INSERT INTO tickets (ticket_code, creator_id, target_department, course_id, subject, priority, status, last_message_at)
             VALUES (?, ?, ?, ?, ?, ?, "open", NOW())'
        );
        $ins->execute([$code, $uid, $dept, $courseId, $subject, $priority]);
        $ticketId = (int)$pdo->lastInsertId();

        $mIns = $pdo->prepare(
            'INSERT INTO ticket_messages (ticket_id, sender_id, message, attachment_path, is_staff_reply, is_read)
             VALUES (?, ?, ?, ?, 0, 0)'
        );
        $mIns->execute([$ticketId, $uid, $message, $attachmentPath]);

        // اطلاع‌رسانی به مدیران (و معاونان دوره در صورت انتخاب بخش آموزشی)
        $adminIds = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND is_active = 1 AND id != {$uid}")->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($adminIds as $aid) {
            NotificationService::notify((int)$aid, 'تیکت جدید: ' . $subject, "توسط {$user['full_name']} ({$code})", 'task');
        }
        if ($dept === 'vice_dean' && $courseId) {
            $vdStmt = $pdo->prepare('SELECT user_id FROM course_vice_deans WHERE course_id = ?');
            $vdStmt->execute([$courseId]);
            foreach ($vdStmt->fetchAll(\PDO::FETCH_COLUMN) as $vdId) {
                if ((int)$vdId !== $uid) {
                    NotificationService::notify((int)$vdId, 'تیکت جدید دوره: ' . $subject, "کد تیکت: {$code}", 'task');
                }
            }
        }

        return ['id' => $ticketId, 'ticket_code' => $code];
    }

    public static function reply(int $ticketId, string $message, ?array $file = null, array $uploadConfig = []): array
    {
        $user = Auth::user();
        if (!$user) {
            throw new RuntimeException('عدم احراز هویت.');
        }
        $uid = (int)$user['id'];
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare('SELECT * FROM tickets WHERE id = ? LIMIT 1');
        $stmt->execute([$ticketId]);
        $ticket = $stmt->fetch();
        if (!$ticket || !self::canAccessTicket($ticket, $user)) {
            throw new RuntimeException('تیکت یافت نشد یا مجوز پاسخ به آن را ندارید.');
        }

        // قاعده ۲: تیکت بسته‌شده امکان ارسال پیام ندارد
        if ($ticket['status'] === 'closed') {
            throw new RuntimeException('این تیکت بسته شده است و امکان ارسال پیام در آن وجود ندارد. در صورت نیاز ابتدا آن را بازگشایی کنید.');
        }

        $cleanMsg = trim($message);
        $hasFile = $file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;
        if (mb_strlen($cleanMsg) < 1 && !$hasFile) {
            throw new RuntimeException('لطفاً متن پیام را بنویسید یا تصویری پیوست کنید.');
        }

        $attachmentPath = $hasFile ? MediaService::uploadImage($file, $uploadConfig, 'tkt') : null;
        $isStaff = self::isStaffResponder($ticket, $user);

        $pdo->prepare(
            'INSERT INTO ticket_messages (ticket_id, sender_id, message, attachment_path, is_staff_reply, is_read)
             VALUES (?, ?, ?, ?, ?, 0)'
        )->execute([$ticketId, $uid, $cleanMsg !== '' ? $cleanMsg : 'فایل پیوست', $attachmentPath, $isStaff ? 1 : 0]);
        $msgId = (int)$pdo->lastInsertId();

        $newStatus = $isStaff ? 'answered' : 'waiting_staff';
        $pdo->prepare(
            'UPDATE tickets SET status = ?, assigned_to = COALESCE(assigned_to, ?), last_message_at = NOW() WHERE id = ?'
        )->execute([$newStatus, $isStaff ? $uid : null, $ticketId]);

        if ($isStaff && (int)$ticket['creator_id'] !== $uid) {
            NotificationService::notify(
                (int)$ticket['creator_id'],
                'پاسخ جدید به تیکت ' . $ticket['ticket_code'],
                "پاسخ کارشناس برای موضوع «{$ticket['subject']}» ثبت شد.",
                'info'
            );
        }

        return ['message_id' => $msgId, 'status' => $newStatus];
    }

    public static function changeStatus(int $ticketId, string $action): string
    {
        $user = Auth::user();
        if (!$user) {
            throw new RuntimeException('عدم احراز هویت.');
        }
        $uid = (int)$user['id'];
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare('SELECT * FROM tickets WHERE id = ? LIMIT 1');
        $stmt->execute([$ticketId]);
        $ticket = $stmt->fetch();
        if (!$ticket || !self::canAccessTicket($ticket, $user)) {
            throw new RuntimeException('تیکت یافت نشد یا مجوز تغییر وضعیت آن را ندارید.');
        }

        $isStaff = self::isStaffResponder($ticket, $user) || Auth::isAdmin($user['role']);

        if ($action === 'close') {
            if ($ticket['status'] === 'closed') {
                return 'closed';
            }
            $pdo->prepare('UPDATE tickets SET status = "closed", closed_by = ?, closed_at = NOW() WHERE id = ?')
                ->execute([$uid, $ticketId]);

            if ($isStaff && (int)$ticket['creator_id'] !== $uid) {
                NotificationService::notify(
                    (int)$ticket['creator_id'],
                    'بسته‌شدن تیکت ' . $ticket['ticket_code'],
                    "تیکت «{$ticket['subject']}» توسط کارشناس بسته شد.",
                    'info'
                );
            }
            return 'closed';
        }

        if ($action === 'reopen') {
            if ($ticket['status'] !== 'closed') {
                return (string)$ticket['status'];
            }
            // قاعده ۳: بازگشایی فقط توسط مدیر/پشتیبان یا سازنده تیکت حداکثر تا ۷ روز پس از بسته‌شدن مجاز است
            if (!$isStaff) {
                $closedTs = !empty($ticket['closed_at']) ? strtotime((string)$ticket['closed_at']) : 0;
                if ($closedTs > 0 && (time() - $closedTs) > (self::REOPEN_WINDOW_DAYS * 86400)) {
                    throw new RuntimeException('بیش از ۷ روز از بسته‌شدن این تیکت گذشته است؛ لطفاً تیکت جدید ثبت کنید.');
                }
            }
            $pdo->prepare('UPDATE tickets SET status = "open", closed_by = NULL, closed_at = NULL, last_message_at = NOW() WHERE id = ?')
                ->execute([$ticketId]);
            return 'open';
        }

        throw new RuntimeException('عملیات نامعتبر است.');
    }
}
