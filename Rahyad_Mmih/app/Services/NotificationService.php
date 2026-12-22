<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Validator;

/**
 * سرویس اعلانات سیستمی و اطلاعیه گروهی
 */
class NotificationService
{
    public static function notify(int $userId, string $title, string $message = '', string $category = 'info', string $link = ''): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO notifications (user_id, title, message, category, link) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId,
            Validator::cleanString($title, 200),
            Validator::cleanString($message, 600),
            $category === 'task' ? 'task' : 'info',
            Validator::cleanString($link, 255),
        ]);
    }

    public static function broadcast(string $audience, string $title, string $message, ?int $courseId = null): int
    {
        $pdo = Database::getConnection();
        $userIds = [];

        if (in_array($audience, ['students', 'both'], true)) {
            if ($courseId) {
                $st = $pdo->prepare(
                    'SELECT DISTINCT e.student_id FROM enrollments e
                     INNER JOIN classes cl ON cl.id = e.class_id
                     WHERE cl.course_id = ? AND e.status = "active"'
                );
                $st->execute([$courseId]);
                $userIds = array_merge($userIds, $st->fetchAll(\PDO::FETCH_COLUMN));
            } else {
                $userIds = array_merge($userIds, $pdo->query("SELECT id FROM users WHERE role = 'student' AND is_active = 1")->fetchAll(\PDO::FETCH_COLUMN));
            }
        }

        if (in_array($audience, ['instructors', 'both'], true)) {
            if ($courseId) {
                $st = $pdo->prepare(
                    'SELECT DISTINCT cl.instructor_id FROM classes cl WHERE cl.course_id = ? AND cl.instructor_id IS NOT NULL'
                );
                $st->execute([$courseId]);
                $userIds = array_merge($userIds, $st->fetchAll(\PDO::FETCH_COLUMN));
            } else {
                $userIds = array_merge($userIds, $pdo->query("SELECT id FROM users WHERE role = 'instructor' AND is_active = 1")->fetchAll(\PDO::FETCH_COLUMN));
            }
        }

        $unique = array_unique(array_map('intval', $userIds));
        foreach ($unique as $uid) {
            if ($uid > 0) {
                self::notify($uid, $title, $message, 'info');
            }
        }
        return count($unique);
    }

    public static function listForUser(int $userId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 40');
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll();

        $unread = 0;
        foreach ($rows as $r) {
            if (!(int)$r['is_read']) {
                $unread++;
            }
        }
        return ['items' => $rows, 'unread_count' => $unread];
    }

    public static function markAllRead(int $userId): void
    {
        $pdo = Database::getConnection();
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?')->execute([$userId]);
    }
}
