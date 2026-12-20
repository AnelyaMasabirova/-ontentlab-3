<?php
declare(strict_types=1);

namespace App\Models;

final class Option extends Model
{
    protected static string $table = 'options';

    public static function active(): array
    {
        return self::db()->fetchAll('SELECT * FROM options WHERE is_active = 1 ORDER BY category, name');
    }

    public static function createOption(array $data): int
    {
        return self::insertRow([
            'name'        => $data['name'],
            'description' => $data['description'] ?? '',
            'category'    => in_array($data['category'] ?? '', ['equipment', 'service'], true) ? $data['category'] : 'equipment',
            'price'       => (float)($data['price'] ?? 0),
            'is_active'   => isset($data['is_active']) ? (int)(bool)$data['is_active'] : 1,
        ]);
    }

    public static function updateOption(int $id, array $data): void
    {
        $clean = array_intersect_key($data, array_flip(['name', 'description', 'category', 'price', 'is_active']));
        if (isset($clean['price'])) { $clean['price'] = (float)$clean['price']; }
        if (isset($clean['is_active'])) { $clean['is_active'] = (int)(bool)$clean['is_active']; }
        if (isset($clean['category']) && !in_array($clean['category'], ['equipment', 'service'], true)) {
            unset($clean['category']);
        }
        self::updateRow($id, $clean);
    }

    public static function deleteOption(int $id): void
    {
        self::deleteRow($id);
    }
}
