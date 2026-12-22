<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Validator;

/**
 * سرویس مدیریت برچسب‌ها (Tags) برای دوره‌ها و پست‌ها جهت سئو و دسته‌بندی
 */
class TagService
{
    public static function parseTags(string|array $input): array
    {
        if (is_string($input)) {
            $parts = preg_split('/[,،\n]+/u', $input) ?: [];
        } else {
            $parts = $input;
        }

        $result = [];
        foreach ($parts as $raw) {
            $name = Validator::cleanString((string)$raw, 60);
            $name = ltrim($name, '# ');
            if ($name !== '') {
                $result[mb_strtolower($name, 'UTF-8')] = $name;
            }
        }
        return array_values($result);
    }

    public static function syncTags(string $entityType, int $entityId, string|array $tagsInput): array
    {
        $pdo = Database::getConnection();
        $table = $entityType === 'post' ? 'post_tags' : 'course_tags';
        $col = $entityType === 'post' ? 'post_id' : 'course_id';

        $pdo->prepare("DELETE FROM {$table} WHERE {$col} = ?")->execute([$entityId]);

        $names = self::parseTags($tagsInput);
        if (empty($names)) {
            return [];
        }

        $findStmt = $pdo->prepare('SELECT id FROM tags WHERE name = ? LIMIT 1');
        $insTag = $pdo->prepare('INSERT INTO tags (name, slug) VALUES (?, ?)');
        $linkStmt = $pdo->prepare("INSERT IGNORE INTO {$table} ({$col}, tag_id) VALUES (?, ?)");

        $linked = [];
        foreach ($names as $name) {
            $findStmt->execute([$name]);
            $tagId = (int)$findStmt->fetchColumn();
            if ($tagId === 0) {
                $slug = Validator::slugify($name);
                // اطمینان از یکتا بودن اسلاگ
                $chkSlug = $pdo->prepare('SELECT 1 FROM tags WHERE slug = ? LIMIT 1');
                $chkSlug->execute([$slug]);
                if ($chkSlug->fetchColumn()) {
                    $slug .= '-' . substr(bin2hex(random_bytes(2)), 0, 4);
                }
                $insTag->execute([$name, $slug]);
                $tagId = (int)$pdo->lastInsertId();
            }
            $linkStmt->execute([$entityId, $tagId]);
            $linked[] = ['id' => $tagId, 'name' => $name];
        }

        return $linked;
    }

    public static function getTagsForEntity(string $entityType, int $entityId): array
    {
        $pdo = Database::getConnection();
        $table = $entityType === 'post' ? 'post_tags' : 'course_tags';
        $col = $entityType === 'post' ? 'post_id' : 'course_id';

        $stmt = $pdo->prepare(
            "SELECT t.id, t.name, t.slug
             FROM tags t
             INNER JOIN {$table} rel ON rel.tag_id = t.id
             WHERE rel.{$col} = ?
             ORDER BY t.name ASC"
        );
        $stmt->execute([$entityId]);
        return $stmt->fetchAll();
    }

    public static function listAllTags(): array
    {
        $pdo = Database::getConnection();
        return $pdo->query('SELECT id, name, slug FROM tags ORDER BY name ASC')->fetchAll();
    }
}
