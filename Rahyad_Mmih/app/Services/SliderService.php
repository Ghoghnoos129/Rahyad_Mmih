<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Validator;

/**
 * سرویس مدیریت اسلایدر صفحه اصلی سایت
 */
class SliderService
{
    public static function listPublicSliders(): array
    {
        $pdo = Database::getConnection();
        return $pdo->query(
            'SELECT * FROM sliders WHERE is_active = 1 ORDER BY sort_order ASC, id DESC'
        )->fetchAll();
    }

    public static function listAllSliders(): array
    {
        $pdo = Database::getConnection();
        return $pdo->query('SELECT * FROM sliders ORDER BY sort_order ASC, id DESC')->fetchAll();
    }

    public static function saveSlider(array $data): int
    {
        $pdo = Database::getConnection();
        $id = (int)($data['id'] ?? 0);
        $title = Validator::cleanString($data['title'] ?? '', 200);
        $subtitle = Validator::cleanString($data['subtitle'] ?? '', 400);
        $imagePath = Validator::cleanString($data['image_path'] ?? '', 255) ?: null;
        $linkUrl = Validator::cleanString($data['link_url'] ?? '', 300) ?: null;
        $buttonText = Validator::cleanString($data['button_text'] ?? '', 80) ?: null;
        $sortOrder = max(1, (int)($data['sort_order'] ?? 1));
        $isActive = isset($data['is_active']) ? (!empty($data['is_active']) ? 1 : 0) : 1;

        if ($id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE sliders SET title = ?, subtitle = ?, image_path = COALESCE(?, image_path),
                 link_url = ?, button_text = ?, sort_order = ?, is_active = ? WHERE id = ?'
            );
            $stmt->execute([$title, $subtitle, $imagePath, $linkUrl, $buttonText, $sortOrder, $isActive, $id]);
            return $id;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO sliders (title, subtitle, image_path, link_url, button_text, sort_order, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$title, $subtitle, $imagePath, $linkUrl, $buttonText, $sortOrder, $isActive]);
        return (int)$pdo->lastInsertId();
    }

    public static function deleteSlider(int $id): void
    {
        $pdo = Database::getConnection();
        $pdo->prepare('DELETE FROM sliders WHERE id = ?')->execute([$id]);
    }
}
