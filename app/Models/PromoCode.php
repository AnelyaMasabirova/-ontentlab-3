<?php
declare(strict_types=1);

namespace App\Models;

final class PromoCode extends Model
{
    protected static string $table = 'promo_codes';

    public static function findByCode(string $code): ?array
    {
        return self::db()->fetch('SELECT * FROM promo_codes WHERE code = ?', [strtoupper(trim($code))]);
    }

    /**
     * Проверка промокода на текущую дату.
     * @return array{valid:bool, message:string, promo:?array}
     */
    public static function validate(?string $code): array
    {
        if ($code === null || trim($code) === '') {
            return ['valid' => false, 'message' => 'Промокод не указан', 'promo' => null];
        }
        $promo = self::findByCode($code);
        if ($promo === null) {
            return ['valid' => false, 'message' => 'Промокод не найден', 'promo' => null];
        }
        if (!(int)$promo['is_active']) {
            return ['valid' => false, 'message' => 'Промокод неактивен', 'promo' => null];
        }
        $today = date('Y-m-d');
        if (!empty($promo['valid_from']) && $today < $promo['valid_from']) {
            return ['valid' => false, 'message' => 'Промокод ещё не действует', 'promo' => null];
        }
        if (!empty($promo['valid_until']) && $today > $promo['valid_until']) {
            return ['valid' => false, 'message' => 'Срок действия промокода истёк', 'promo' => null];
        }
        if ($promo['usage_limit'] !== null && (int)$promo['used_count'] >= (int)$promo['usage_limit']) {
            return ['valid' => false, 'message' => 'Лимит использований промокода исчерпан', 'promo' => null];
        }
        return ['valid' => true, 'message' => 'Промокод применён', 'promo' => $promo];
    }

    public static function incrementUsage(int $id): void
    {
        self::db()->query('UPDATE promo_codes SET used_count = used_count + 1 WHERE id = ?', [$id]);
    }

    public static function createPromo(array $data): int
    {
        return self::insertRow([
            'code'           => strtoupper(trim($data['code'])),
            'discount_type'  => $data['discount_type'] === 'fixed' ? 'fixed' : 'percent',
            'discount_value' => (float)$data['discount_value'],
            'valid_from'     => ($data['valid_from'] ?? '') !== '' ? $data['valid_from'] : null,
            'valid_until'    => ($data['valid_until'] ?? '') !== '' ? $data['valid_until'] : null,
            'usage_limit'    => ($data['usage_limit'] ?? '') !== '' ? (int)$data['usage_limit'] : null,
            'is_active'      => isset($data['is_active']) ? (int)(bool)$data['is_active'] : 1,
        ]);
    }

    public static function updatePromo(int $id, array $data): void
    {
        $clean = array_intersect_key($data, array_flip([
            'code', 'discount_type', 'discount_value', 'valid_from', 'valid_until', 'usage_limit', 'is_active',
        ]));
        if (isset($clean['code'])) { $clean['code'] = strtoupper(trim($clean['code'])); }
        if (isset($clean['discount_value'])) { $clean['discount_value'] = (float)$clean['discount_value']; }
        foreach (['valid_from', 'valid_until'] as $date) {
            if (array_key_exists($date, $clean) && $clean[$date] === '') { $clean[$date] = null; }
        }
        if (array_key_exists('usage_limit', $clean) && $clean['usage_limit'] === '') { $clean['usage_limit'] = null; }
        if (isset($clean['is_active'])) { $clean['is_active'] = (int)(bool)$clean['is_active']; }
        self::updateRow($id, $clean);
    }

    public static function deletePromo(int $id): void
    {
        self::deleteRow($id);
    }
}
