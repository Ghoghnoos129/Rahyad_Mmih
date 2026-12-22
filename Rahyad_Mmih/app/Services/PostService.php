<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Validator;

/**
 * سرویس مدیریت پست‌ها و مقالات آموزشی (با تامبنیل، برچسب و سئو)
 */
class PostService
{
    public static function listPublicPosts(?string $search = null, ?string $tagSlug = null, int $limit = 12): array
    {
        $pdo = Database::getConnection();
        $sql = 'SELECT DISTINCT p.*, u.full_name AS author_name
                FROM posts p
                LEFT JOIN users u ON u.id = p.author_id';
        $params = [];

        if ($tagSlug !== null && trim($tagSlug) !== '') {
            $sql .= ' INNER JOIN post_tags pt ON pt.post_id = p.id
                      INNER JOIN tags t ON t.id = pt.tag_id AND t.slug = ?';
            $params[] = trim($tagSlug);
        }

        $sql .= ' WHERE p.is_published = 1';

        if ($search !== null && trim($search) !== '') {
            $sql .= ' AND (p.title LIKE ? OR p.excerpt LIKE ?)';
            $like = '%' . trim($search) . '%';
            $params[] = $like;
            $params[] = $like;
        }

        $sql .= ' ORDER BY COALESCE(p.published_at, p.created_at) DESC, p.id DESC LIMIT ' . max(1, $limit);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $posts = $stmt->fetchAll();

        foreach ($posts as &$p) {
            $p['tags'] = TagService::getTagsForEntity('post', (int)$p['id']);
        }
        return $posts;
    }

    public static function listAllPosts(): array
    {
        $pdo = Database::getConnection();
        $posts = $pdo->query(
            'SELECT p.*, u.full_name AS author_name
             FROM posts p
             LEFT JOIN users u ON u.id = p.author_id
             ORDER BY p.id DESC'
        )->fetchAll();

        foreach ($posts as &$p) {
            $p['tags'] = TagService::getTagsForEntity('post', (int)$p['id']);
        }
        return $posts;
    }

    public static function getPost(string|int $slugOrId, bool $onlyPublished = true): ?array
    {
        $pdo = Database::getConnection();
        $isNumeric = is_int($slugOrId) || ctype_digit((string)$slugOrId);
        $sql = 'SELECT p.*, u.full_name AS author_name
                FROM posts p
                LEFT JOIN users u ON u.id = p.author_id
                WHERE ' . ($isNumeric ? 'p.id = ?' : 'p.slug = ?');
        if ($onlyPublished) {
            $sql .= ' AND p.is_published = 1';
        }
        $stmt = $pdo->prepare($sql . ' LIMIT 1');
        $stmt->execute([$isNumeric ? (int)$slugOrId : (string)$slugOrId]);
        $post = $stmt->fetch();
        if (!$post) {
            return null;
        }
        $post['tags'] = TagService::getTagsForEntity('post', (int)$post['id']);
        return $post;
    }

    public static function listArchiveData(array $filters = []): array
    {
        $pdo = Database::getConnection();
        $search = trim((string)($filters['search'] ?? ''));
        $category = trim((string)($filters['category'] ?? ''));
        $tagSlug = trim((string)($filters['tag'] ?? ''));
        $sort = (string)($filters['sort'] ?? 'newest');
        $page = max(1, (int)($filters['page'] ?? 1));
        $perPage = max(4, min(24, (int)($filters['per_page'] ?? 6)));

        $where = ['p.is_published = 1'];
        $params = [];
        $joinTag = '';

        if ($tagSlug !== '') {
            $joinTag = ' INNER JOIN post_tags pt ON pt.post_id = p.id INNER JOIN tags t ON t.id = pt.tag_id AND t.slug = ?';
            $params[] = $tagSlug;
        }
        if ($category !== '' && $category !== 'all') {
            $where[] = 'p.category = ?';
            $params[] = $category;
        }
        if ($search !== '') {
            $where[] = '(p.title LIKE ? OR p.excerpt LIKE ? OR u.full_name LIKE ?)';
            $like = '%' . $search . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $whereSql = implode(' AND ', $where);
        $orderBy = match ($sort) {
            'popular' => 'p.view_count DESC, COALESCE(p.published_at, p.created_at) DESC',
            'oldest' => 'COALESCE(p.published_at, p.created_at) ASC, p.id ASC',
            default => 'COALESCE(p.published_at, p.created_at) DESC, p.id DESC',
        };

        $cntStmt = $pdo->prepare(
            "SELECT COUNT(DISTINCT p.id) FROM posts p LEFT JOIN users u ON u.id = p.author_id {$joinTag} WHERE {$whereSql}"
        );
        $cntStmt->execute($params);
        $total = (int)$cntStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT DISTINCT p.*, u.full_name AS author_name, u.bio AS author_bio, u.avatar_path AS author_avatar
                FROM posts p
                LEFT JOIN users u ON u.id = p.author_id
                {$joinTag}
                WHERE {$whereSql}
                ORDER BY {$orderBy}
                LIMIT {$perPage} OFFSET {$offset}";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $items = $stmt->fetchAll();
        foreach ($items as &$it) {
            $it['tags'] = TagService::getTagsForEntity('post', (int)$it['id']);
        }

        // مقاله برگزیده
        $featured = $pdo->query(
            'SELECT p.*, u.full_name AS author_name, u.bio AS author_bio
             FROM posts p
             LEFT JOIN users u ON u.id = p.author_id
             WHERE p.is_published = 1
             ORDER BY p.is_featured DESC, COALESCE(p.published_at, p.created_at) DESC, p.id DESC
             LIMIT 1'
        )->fetch() ?: null;
        if ($featured) {
            $featured['tags'] = TagService::getTagsForEntity('post', (int)$featured['id']);
        }

        $categories = $pdo->query(
            'SELECT category, COUNT(*) AS cnt FROM posts WHERE is_published = 1 GROUP BY category ORDER BY cnt DESC'
        )->fetchAll();

        $authors = $pdo->query(
            'SELECT u.id, u.full_name, u.avatar_path, u.bio, COUNT(p.id) AS posts_count
             FROM posts p
             INNER JOIN users u ON u.id = p.author_id
             WHERE p.is_published = 1
             GROUP BY u.id
             ORDER BY posts_count DESC
             LIMIT 4'
        )->fetchAll();

        $popularTags = $pdo->query(
            'SELECT t.name, t.slug, COUNT(pt.post_id) AS cnt
             FROM tags t
             INNER JOIN post_tags pt ON pt.tag_id = t.id
             GROUP BY t.id
             ORDER BY cnt DESC, t.name ASC
             LIMIT 12'
        )->fetchAll();

        return [
            'featured' => $featured,
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
            'categories' => $categories,
            'authors' => $authors,
            'popular_tags' => $popularTags,
        ];
    }

    public static function incrementViewCount(int $postId): void
    {
        try {
            $pdo = Database::getConnection();
            $pdo->prepare('UPDATE posts SET view_count = view_count + 1 WHERE id = ?')->execute([$postId]);
        } catch (\Throwable $e) {
        }
    }

    public static function getSinglePostExtras(array $post): array
    {
        $pdo = Database::getConnection();
        $postId = (int)$post['id'];

        $categories = $pdo->query(
            'SELECT category, COUNT(*) AS cnt FROM posts WHERE is_published = 1 GROUP BY category ORDER BY cnt DESC'
        )->fetchAll();

        $recStmt = $pdo->prepare(
            'SELECT id, title, slug, category, thumbnail_path, published_at, created_at
             FROM posts WHERE is_published = 1 AND id != ?
             ORDER BY COALESCE(published_at, created_at) DESC, id DESC LIMIT 4'
        );
        $recStmt->execute([$postId]);
        $recent = $recStmt->fetchAll();

        $relatedCourse = null;
        $relId = (int)($post['related_course_id'] ?? 0);
        if ($relId > 0) {
            $cStmt = $pdo->prepare('SELECT id, title, slug, category, thumbnail_path, short_description, total_terms, hours_per_term FROM courses WHERE id = ? AND is_published = 1 LIMIT 1');
            $cStmt->execute([$relId]);
            $relatedCourse = $cStmt->fetch() ?: null;
        }
        if (!$relatedCourse) {
            $relatedCourse = $pdo->query(
                'SELECT id, title, slug, category, thumbnail_path, short_description, total_terms, hours_per_term
                 FROM courses WHERE is_published = 1 ORDER BY id DESC LIMIT 1'
            )->fetch() ?: null;
        }

        $popularTags = $pdo->query(
            'SELECT t.name, t.slug, COUNT(pt.post_id) AS cnt
             FROM tags t
             INNER JOIN post_tags pt ON pt.tag_id = t.id
             GROUP BY t.id
             ORDER BY cnt DESC, t.name ASC
             LIMIT 10'
        )->fetchAll();

        return [
            'categories' => $categories,
            'recent_posts' => $recent,
            'related_course' => $relatedCourse,
            'popular_tags' => $popularTags,
        ];
    }

    public static function renderPostHtml(string $content): string
    {
        if (preg_match('/<\s*(?:p|h[1-6]|ul|ol|li|blockquote|div|br|strong|em|a|img|table)\b/i', $content)) {
            return Validator::sanitizeRichHtml($content);
        }
        return nl2br(htmlspecialchars($content, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }

    public static function savePost(array $data, int $authorId): int
    {
        $pdo = Database::getConnection();
        $id = (int)($data['id'] ?? 0);
        $title = Validator::cleanString($data['title'] ?? '', 220);
        $rawSlug = trim((string)($data['slug'] ?? ''));
        $slug = Validator::slugify($rawSlug !== '' ? $rawSlug : $title);
        $excerpt = Validator::cleanString($data['excerpt'] ?? '', 400);
        $rawContent = trim((string)($data['content'] ?? ''));
        $content = Validator::sanitizeRichHtml($rawContent);
        $category = Validator::cleanString($data['category'] ?? 'آموزشی', 100) ?: 'آموزشی';
        $thumbnailPath = Validator::cleanString($data['thumbnail_path'] ?? '', 255) ?: null;
        $attachmentPath = array_key_exists('attachment_path', $data) ? (Validator::cleanString((string)$data['attachment_path'], 255) ?: null) : null;
        $attachmentName = array_key_exists('attachment_name', $data) ? (Validator::cleanString((string)$data['attachment_name'], 200) ?: null) : null;
        $referencesText = trim((string)($data['references_text'] ?? '')) ?: null;
        $plainWords = count(preg_split('/\s+/u', trim(strip_tags($content))) ?: []);
        $readingMinutes = max(1, min(180, (int)($data['reading_minutes'] ?? ceil($plainWords / 180))));
        $isFeatured = !empty($data['is_featured']) ? 1 : 0;
        $relatedCourseId = !empty($data['related_course_id']) ? (int)$data['related_course_id'] : null;
        $metaTitle = Validator::cleanString($data['meta_title'] ?? '', 200) ?: $title;
        $metaDesc = Validator::cleanString($data['meta_description'] ?? '', 320) ?: $excerpt;
        $metaKeywords = Validator::cleanString($data['meta_keywords'] ?? '', 300);
        $isPublished = isset($data['is_published']) ? (!empty($data['is_published']) ? 1 : 0) : 1;

        // یکتا سازی اسلاگ
        $chk = $pdo->prepare('SELECT id FROM posts WHERE slug = ? AND id != ? LIMIT 1');
        $chk->execute([$slug, $id]);
        if ($chk->fetchColumn()) {
            $slug .= '-' . substr(bin2hex(random_bytes(2)), 0, 4);
        }

        if ($id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE posts SET title = ?, slug = ?, excerpt = ?, content = ?,
                 thumbnail_path = COALESCE(?, thumbnail_path),
                 attachment_path = ?, attachment_name = ?,
                 references_text = ?, reading_minutes = ?, is_featured = ?, related_course_id = ?,
                 category = ?, meta_title = ?, meta_description = ?, meta_keywords = ?,
                 is_published = ?, published_at = IF(? = 1 AND published_at IS NULL, NOW(), published_at)
                 WHERE id = ?'
            );
            $stmt->execute([
                $title, $slug, $excerpt, $content,
                $thumbnailPath,
                $attachmentPath, $attachmentName,
                $referencesText, $readingMinutes, $isFeatured, $relatedCourseId,
                $category, $metaTitle, $metaDesc, $metaKeywords,
                $isPublished, $isPublished, $id
            ]);
            $postId = $id;
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO posts (title, slug, excerpt, content, thumbnail_path, attachment_path, attachment_name, references_text, reading_minutes, is_featured, related_course_id, category, meta_title, meta_description, meta_keywords, is_published, author_id, published_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $title, $slug, $excerpt, $content, $thumbnailPath, $attachmentPath, $attachmentName,
                $referencesText, $readingMinutes, $isFeatured, $relatedCourseId, $category,
                $metaTitle, $metaDesc, $metaKeywords, $isPublished, $authorId,
                $isPublished ? date('Y-m-d H:i:s') : null
            ]);
            $postId = (int)$pdo->lastInsertId();
        }

        if (array_key_exists('tags', $data)) {
            TagService::syncTags('post', $postId, $data['tags']);
        }

        return $postId;
    }

    public static function deletePost(int $id): void
    {
        $pdo = Database::getConnection();
        $pdo->prepare('DELETE FROM posts WHERE id = ?')->execute([$id]);
    }
}
