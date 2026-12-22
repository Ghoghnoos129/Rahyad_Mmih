<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Validator;
use PDO;

/**
 * سرویس مدیریت دوره‌های آموزشی، سرفصل‌ها، تامبنیل، برچسب‌ها و سئو
 */
class CourseService
{
    public static function listPublicCourses(?string $search = null, ?string $category = null, ?string $tagSlug = null): array
    {
        $pdo = Database::getConnection();
        $sql = 'SELECT DISTINCT c.*,
                    (SELECT COUNT(*) FROM classes cl WHERE cl.course_id = c.id AND cl.status IN ("active","upcoming")) AS active_classes_count,
                    (SELECT COUNT(*) FROM users u_st WHERE u_st.role = "student" AND (
                        EXISTS (SELECT 1 FROM enrollments e INNER JOIN classes cl2 ON cl2.id = e.class_id WHERE cl2.course_id = c.id AND e.student_id = u_st.id AND e.status IN ("active","completed"))
                        OR EXISTS (SELECT 1 FROM study_group_students sgs INNER JOIN study_groups sg ON sg.id = sgs.study_group_id WHERE sg.course_id = c.id AND sgs.student_id = u_st.id AND sg.is_active = 1)
                    )) AS students_count
                FROM courses c';
        $params = [];

        if ($tagSlug !== null && trim($tagSlug) !== '') {
            $sql .= ' INNER JOIN course_tags ct ON ct.course_id = c.id
                      INNER JOIN tags t ON t.id = ct.tag_id AND t.slug = ?';
            $params[] = trim($tagSlug);
        }

        $sql .= ' WHERE c.is_published = 1';

        if ($search !== null && trim($search) !== '') {
            $sql .= ' AND (c.title LIKE ? OR c.short_description LIKE ? OR c.code LIKE ?)';
            $like = '%' . trim($search) . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        if ($category !== null && trim($category) !== '' && $category !== 'all') {
            $sql .= ' AND c.category = ?';
            $params[] = trim($category);
        }

        $sql .= ' ORDER BY c.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $courses = $stmt->fetchAll();

        foreach ($courses as &$course) {
            $course['syllabus'] = self::decodeSyllabus($course['syllabus_json'] ?? null);
            $course['tags'] = TagService::getTagsForEntity('course', (int)$course['id']);
        }
        return $courses;
    }

    public static function getPublicCategories(): array
    {
        $pdo = Database::getConnection();
        return $pdo->query('SELECT DISTINCT category FROM courses WHERE is_published = 1 ORDER BY category ASC')
            ->fetchAll(PDO::FETCH_COLUMN);
    }

    public static function getCourseDetail(int|string $idOrSlug, bool $onlyPublished = true): ?array
    {
        $pdo = Database::getConnection();
        $isNumeric = is_int($idOrSlug) || ctype_digit((string)$idOrSlug);
        $sql = 'SELECT * FROM courses WHERE ' . ($isNumeric ? 'id = ?' : 'slug = ?');
        if ($onlyPublished) {
            $sql .= ' AND is_published = 1';
        }
        $stmt = $pdo->prepare($sql . ' LIMIT 1');
        $stmt->execute([$isNumeric ? (int)$idOrSlug : (string)$idOrSlug]);
        $course = $stmt->fetch();
        if (!$course) {
            return null;
        }

        $courseId = (int)$course['id'];
        $course['syllabus'] = self::decodeSyllabus($course['syllabus_json'] ?? null);
        $course['tags'] = TagService::getTagsForEntity('course', $courseId);

        $stCntStmt = $pdo->prepare(
            'SELECT COUNT(*) FROM users u_st WHERE u_st.role = "student" AND (
                EXISTS (SELECT 1 FROM enrollments e INNER JOIN classes cl2 ON cl2.id = e.class_id WHERE cl2.course_id = ? AND e.student_id = u_st.id AND e.status IN ("active","completed"))
                OR EXISTS (SELECT 1 FROM study_group_students sgs INNER JOIN study_groups sg ON sg.id = sgs.study_group_id WHERE sg.course_id = ? AND sgs.student_id = u_st.id AND sg.is_active = 1)
            )'
        );
        $stCntStmt->execute([$courseId, $courseId]);
        $course['students_count'] = (int)$stCntStmt->fetchColumn();

        // در نمای عمومی (onlyPublished) هرگز نام گروه‌ها نمایش داده نمی‌شود
        $clsStmt = $pdo->prepare(
            'SELECT cl.*, t.title AS term_title, t.start_date AS term_start, t.end_date AS term_end,
                    u.id AS instructor_uid, u.full_name AS instructor_name, u.avatar_path AS instructor_avatar, u.bio AS instructor_bio,
                    (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = cl.id AND e.status = "active") AS enrolled_count,
                    (SELECT COUNT(*) FROM sessions s WHERE s.class_id = cl.id AND s.is_published = 1) AS sessions_count
             FROM classes cl
             INNER JOIN terms t ON t.id = cl.term_id
             LEFT JOIN users u ON u.id = cl.instructor_id
             WHERE cl.course_id = ?
             ORDER BY t.id DESC, cl.id DESC'
        );
        $clsStmt->execute([$courseId]);
        $course['classes'] = $clsStmt->fetchAll();

        $instMap = [];
        $totalSessionsCount = 0;
        foreach ($course['classes'] as $clRow) {
            $totalSessionsCount += (int)($clRow['sessions_count'] ?? 0);
            $iUid = (int)($clRow['instructor_uid'] ?? 0);
            if ($iUid > 0 && !isset($instMap[$iUid])) {
                $instMap[$iUid] = [
                    'id' => $iUid,
                    'full_name' => $clRow['instructor_name'],
                    'avatar_path' => $clRow['instructor_avatar'],
                    'bio' => $clRow['instructor_bio'],
                ];
            }
        }
        $course['instructors'] = array_values($instMap);
        $course['total_sessions_count'] = $totalSessionsCount;

        $vdStmt = $pdo->prepare(
            'SELECT u.id, u.full_name, u.username, u.email
             FROM course_vice_deans cvd
             INNER JOIN users u ON u.id = cvd.user_id
             WHERE cvd.course_id = ?'
        );
        $vdStmt->execute([$courseId]);
        $course['vice_deans'] = $vdStmt->fetchAll();

        try {
            $reqCntStmt = $pdo->prepare(
                'SELECT SUM(CASE WHEN gender = "male" THEN 1 ELSE 0 END) AS male_cnt,
                        SUM(CASE WHEN gender = "female" THEN 1 ELSE 0 END) AS female_cnt
                 FROM course_requests WHERE course_id = ? AND status = "pending"'
            );
            $reqCntStmt->execute([$courseId]);
            $rc = $reqCntStmt->fetch() ?: [];
            $course['pending_male_requests'] = (int)($rc['male_cnt'] ?? 0);
            $course['pending_female_requests'] = (int)($rc['female_cnt'] ?? 0);

            $curUser = Auth::user();
            if ($curUser && $curUser['role'] === Auth::ROLE_STUDENT) {
                $course['my_request'] = CourseRequestService::getMyRequestForCourse((int)$curUser['id'], $courseId);
            }
        } catch (\Throwable $e) {
            $course['pending_male_requests'] = 0;
            $course['pending_female_requests'] = 0;
        }

        return $course;
    }

    public static function listManageableCourses(): array
    {
        $user = Auth::user();
        if (!$user) {
            return [];
        }
        $pdo = Database::getConnection();

        if (Auth::isAdmin($user['role'])) {
            $stmt = $pdo->query(
                'SELECT c.*,
                    (SELECT COUNT(*) FROM classes cl WHERE cl.course_id = c.id) AS classes_count,
                    (SELECT GROUP_CONCAT(u.full_name SEPARATOR "، ")
                     FROM course_vice_deans cvd INNER JOIN users u ON u.id = cvd.user_id
                     WHERE cvd.course_id = c.id) AS vice_deans_names
                 FROM courses c ORDER BY c.id DESC'
            );
            $rows = $stmt->fetchAll();
        } elseif ($user['role'] === Auth::ROLE_VICE_DEAN) {
            $stmt = $pdo->prepare(
                'SELECT c.*,
                    (SELECT COUNT(*) FROM classes cl WHERE cl.course_id = c.id) AS classes_count
                 FROM courses c
                 INNER JOIN course_vice_deans cvd ON cvd.course_id = c.id
                 WHERE cvd.user_id = ?
                 ORDER BY c.id DESC'
            );
            $stmt->execute([(int)$user['id']]);
            $rows = $stmt->fetchAll();
        } else {
            return [];
        }

        foreach ($rows as &$r) {
            $r['syllabus'] = self::decodeSyllabus($r['syllabus_json'] ?? null);
            $r['tags'] = TagService::getTagsForEntity('course', (int)$r['id']);
        }
        return $rows;
    }

    public static function saveCourse(array $data, int $actorId): array
    {
        $pdo = Database::getConnection();
        $id = (int)($data['id'] ?? 0);
        $title = Validator::cleanString($data['title'] ?? '', 200);
        $rawSlug = trim((string)($data['slug'] ?? ''));
        $slug = Validator::slugify($rawSlug !== '' ? $rawSlug : $title);
        $code = Validator::cleanString($data['code'] ?? '', 40);
        $category = Validator::cleanString($data['category'] ?? 'عمومی', 100);
        $level = in_array(($data['level'] ?? ''), ['introductory', 'intermediate', 'advanced'], true)
            ? $data['level'] : 'introductory';
        $shortDesc = Validator::cleanString($data['short_description'] ?? '', 400);
        $description = trim((string)($data['description'] ?? ''));
        $thumbnailPath = Validator::cleanString($data['thumbnail_path'] ?? '', 255) ?: null;
        $metaTitle = Validator::cleanString($data['meta_title'] ?? '', 200) ?: $title;
        $metaDesc = Validator::cleanString($data['meta_description'] ?? '', 320) ?: $shortDesc;
        $metaKeywords = Validator::cleanString($data['meta_keywords'] ?? '', 300);
        $durationHours = max(1, (int)($data['duration_hours'] ?? 12));
        $totalTerms = max(1, (int)($data['total_terms'] ?? 1));
        $hoursPerTerm = max(1, (int)($data['hours_per_term'] ?? 6));
        $minGroupSize = max(1, (int)($data['min_group_size'] ?? 5));
        $coverColor = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($data['cover_color'] ?? ''))
            ? $data['cover_color'] : '#163b65';
        $isPublished = !empty($data['is_published']) ? 1 : 0;

        $syllabus = $data['syllabus'] ?? [];
        if (is_string($syllabus)) {
            $decoded = json_decode($syllabus, true);
            $syllabus = is_array($decoded) ? $decoded : [];
        }
        $syllabusJson = json_encode($syllabus, JSON_UNESCAPED_UNICODE);

        $chkSlug = $pdo->prepare('SELECT id FROM courses WHERE slug = ? AND id != ? LIMIT 1');
        $chkSlug->execute([$slug, $id]);
        if ($chkSlug->fetchColumn()) {
            $slug .= '-' . substr(bin2hex(random_bytes(2)), 0, 4);
        }

        if ($id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE courses SET title = ?, slug = ?, code = ?, category = ?, level = ?, short_description = ?,
                 description = ?, syllabus_json = ?, thumbnail_path = COALESCE(?, thumbnail_path),
                 meta_title = ?, meta_description = ?, meta_keywords = ?,
                 duration_hours = ?, total_terms = ?, hours_per_term = ?, min_group_size = ?, cover_color = ?, is_published = ?
                 WHERE id = ?'
            );
            $stmt->execute([
                $title, $slug, $code, $category, $level, $shortDesc,
                $description, $syllabusJson, $thumbnailPath,
                $metaTitle, $metaDesc, $metaKeywords,
                $durationHours, $totalTerms, $hoursPerTerm, $minGroupSize, $coverColor, $isPublished, $id
            ]);
            $courseId = $id;
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO courses (title, slug, code, category, level, short_description, description, syllabus_json, thumbnail_path, meta_title, meta_description, meta_keywords, duration_hours, total_terms, hours_per_term, min_group_size, cover_color, is_published, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $title, $slug, $code, $category, $level, $shortDesc,
                $description, $syllabusJson, $thumbnailPath,
                $metaTitle, $metaDesc, $metaKeywords,
                $durationHours, $totalTerms, $hoursPerTerm, $minGroupSize, $coverColor, $isPublished, $actorId
            ]);
            $courseId = (int)$pdo->lastInsertId();
        }

        if (array_key_exists('tags', $data)) {
            TagService::syncTags('course', $courseId, $data['tags']);
        }

        if (Auth::isAdmin() && isset($data['vice_dean_ids']) && is_array($data['vice_dean_ids'])) {
            $pdo->prepare('DELETE FROM course_vice_deans WHERE course_id = ?')->execute([$courseId]);
            $ins = $pdo->prepare('INSERT IGNORE INTO course_vice_deans (course_id, user_id) VALUES (?, ?)');
            foreach ($data['vice_dean_ids'] as $vdId) {
                $vdId = (int)$vdId;
                if ($vdId > 0) {
                    $ins->execute([$courseId, $vdId]);
                }
            }
        }

        return ['id' => $courseId];
    }

    public static function deleteCourse(int $courseId): void
    {
        $pdo = Database::getConnection();
        $pdo->prepare('DELETE FROM courses WHERE id = ?')->execute([$courseId]);
    }

    public static function decodeSyllabus(?string $json): array
    {
        if (empty($json)) {
            return [];
        }
        $arr = json_decode($json, true);
        return is_array($arr) ? $arr : [];
    }
}
