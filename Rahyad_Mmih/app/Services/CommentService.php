<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Validator;
use RuntimeException;

/**
 * سرویس مدیریت دیدگاه‌ها (کامنت‌ها) و پاسخ‌های تو در تو برای پست‌ها و مقالات با تایید مدیریت
 */
class CommentService
{
    public static function listApprovedForPost(int $postId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT pc.id, pc.post_id, pc.user_id, pc.parent_id, pc.content, pc.created_at,
                    u.full_name AS author_name, u.role AS author_role, u.avatar_path AS author_avatar
             FROM post_comments pc
             INNER JOIN users u ON u.id = pc.user_id
             WHERE pc.post_id = ? AND pc.status = "approved"
             ORDER BY pc.created_at ASC, pc.id ASC'
        );
        $stmt->execute([$postId]);
        $rows = $stmt->fetchAll();

        $byId = [];
        foreach ($rows as $r) {
            $r['replies'] = [];
            $byId[(int)$r['id']] = $r;
        }

        $tree = [];
        foreach ($byId as $id => &$node) {
            $pid = $node['parent_id'] !== null ? (int)$node['parent_id'] : 0;
            if ($pid > 0 && isset($byId[$pid])) {
                $byId[$pid]['replies'][] = &$node;
            } else {
                $tree[] = &$node;
            }
        }
        unset($node);
        return $tree;
    }

    public static function submitComment(int $postId, int $userId, string $content, ?int $parentId = null): int
    {
        $pdo = Database::getConnection();
        $cleanContent = Validator::cleanString($content, 2000);
        if (mb_strlen($cleanContent) < 2) {
            throw new RuntimeException('متن دیدگاه باید حداقل ۲ کاراکتر باشد.');
        }

        $pChk = $pdo->prepare('SELECT id FROM posts WHERE id = ? AND is_published = 1 LIMIT 1');
        $pChk->execute([$postId]);
        if (!$pChk->fetchColumn()) {
            throw new RuntimeException('مطلب مورد نظر یافت نشد یا منتشر نشده است.');
        }

        if ($parentId !== null && $parentId > 0) {
            $parChk = $pdo->prepare('SELECT id FROM post_comments WHERE id = ? AND post_id = ? AND status = "approved" LIMIT 1');
            $parChk->execute([$parentId, $postId]);
            if (!$parChk->fetchColumn()) {
                throw new RuntimeException('دیدگاه والد برای پاسخ معتبر نیست.');
            }
        } else {
            $parentId = null;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO post_comments (post_id, user_id, parent_id, content, status)
             VALUES (?, ?, ?, ?, "pending")'
        );
        $stmt->execute([$postId, $userId, $parentId, $cleanContent]);
        return (int)$pdo->lastInsertId();
    }

    public static function listForModeration(?string $status = null): array
    {
        $pdo = Database::getConnection();
        $sql = 'SELECT pc.*, p.title AS post_title, p.slug AS post_slug,
                       u.full_name AS author_name, u.username AS author_username, u.role AS author_role,
                       par.content AS parent_excerpt
                FROM post_comments pc
                INNER JOIN posts p ON p.id = pc.post_id
                INNER JOIN users u ON u.id = pc.user_id
                LEFT JOIN post_comments par ON par.id = pc.parent_id';
        $params = [];
        if ($status && in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $sql .= ' WHERE pc.status = ?';
            $params[] = $status;
        }
        $sql .= ' ORDER BY CASE WHEN pc.status = "pending" THEN 0 ELSE 1 END, pc.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function moderate(int $commentId, string $decision, int $reviewerId): void
    {
        if (!in_array($decision, ['approved', 'rejected', 'pending'], true)) {
            throw new RuntimeException('وضعیت تایید نامعتبر است.');
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('UPDATE post_comments SET status = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?');
        $stmt->execute([$decision, $reviewerId, $commentId]);
    }

    public static function delete(int $commentId): void
    {
        $pdo = Database::getConnection();
        $pdo->prepare('DELETE FROM post_comments WHERE id = ?')->execute([$commentId]);
    }
}
