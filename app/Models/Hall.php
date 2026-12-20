<?php
declare(strict_types=1);

namespace App\Models;

final class Hall extends Model
{
    protected static string $table = 'halls';

    public static function active(): array
    {
        return self::db()->fetchAll('SELECT * FROM halls WHERE is_active = 1 ORDER BY id');
    }

    public static function allWithDetails(): array
    {
        $halls = self::db()->fetchAll('SELECT * FROM halls ORDER BY id');
        foreach ($halls as &$hall) {
            $hall['images'] = self::images((int)$hall['id']);
            $hall['rating'] = self::rating((int)$hall['id']);
        }
        return $halls;
    }

    public static function findWithDetails(int $id): ?array
    {
        $hall = self::find($id);
        if ($hall === null) {
            return null;
        }
        $hall['images'] = self::images($id);
        $hall['rating'] = self::rating($id);
        return $hall;
    }

    public static function images(int $hallId): array
    {
        return self::db()->fetchAll(
            'SELECT id, image_path FROM hall_images WHERE hall_id = ? ORDER BY sort_order, id',
            [$hallId]
        );
    }

    /** Средний рейтинг по одобренным отзывам. */
    public static function rating(int $hallId): array
    {
        $row = self::db()->fetch(
            'SELECT AVG(rating) AS avg_rating, COUNT(*) AS reviews_count
             FROM reviews WHERE hall_id = ? AND status = \'approved\'',
            [$hallId]
        );
        return [
            'avg'   => round((float)($row['avg_rating'] ?? 0), 1),
            'count' => (int)($row['reviews_count'] ?? 0),
        ];
    }

    public static function createHall(array $data): int
    {
        return self::insertRow([
            'name'           => $data['name'],
            'description'    => $data['description'] ?? '',
            'area'           => (float)($data['area'] ?? 0),
            'ceiling_height' => (float)($data['ceiling_height'] ?? 0),
            'rules'          => $data['rules'] ?? '',
            'base_equipment' => $data['base_equipment'] ?? '',
            'price_per_hour' => (float)($data['price_per_hour'] ?? 0),
            'image_path'     => $data['image_path'] ?? null,
            'is_active'      => isset($data['is_active']) ? (int)(bool)$data['is_active'] : 1,
        ]);
    }

    public static function updateHall(int $id, array $data): void
    {
        $fields = ['name', 'description', 'area', 'ceiling_height', 'rules', 'base_equipment', 'price_per_hour', 'image_path', 'is_active'];
        $clean = array_intersect_key($data, array_flip($fields));
        if (isset($clean['area'])) { $clean['area'] = (float)$clean['area']; }
        if (isset($clean['ceiling_height'])) { $clean['ceiling_height'] = (float)$clean['ceiling_height']; }
        if (isset($clean['price_per_hour'])) { $clean['price_per_hour'] = (float)$clean['price_per_hour']; }
        if (isset($clean['is_active'])) { $clean['is_active'] = (int)(bool)$clean['is_active']; }
        self::updateRow($id, $clean);
    }

    public static function addImage(int $hallId, string $path, int $sort = 0): int
    {
        self::db()->query(
            'INSERT INTO hall_images (hall_id, image_path, sort_order) VALUES (?, ?, ?)',
            [$hallId, $path, $sort]
        );
        return self::db()->lastId();
    }

    public static function deleteImage(int $imageId): void
    {
        self::db()->query('DELETE FROM hall_images WHERE id = ?', [$imageId]);
    }

    public static function deleteHall(int $id): void
    {
        self::db()->query('DELETE FROM halls WHERE id = ?', [$id]);
    }
}
