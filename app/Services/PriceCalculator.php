<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;

/**
 * Расчёт стоимости аренды: длительность, день недели, вечернее время,
 * дополнительное оборудование и промокод.
 */
final class PriceCalculator
{
    /** Время окончания съёмки: '10:00' + 3 -> '13:00'. */
    public static function endTime(string $start, int $hours): string
    {
        $dt = new DateTimeImmutable('2000-01-01 ' . $start);
        return $dt->modify('+' . $hours . ' hours')->format('H:i');
    }

    /** Скидка за длительность: от 3 часов, 5 часов, 8 часов. */
    public static function durationMultiplier(int $hours): float
    {
        return match (true) {
            $hours >= 8 => 0.85,
            $hours >= 5 => 0.90,
            $hours >= 3 => 0.95,
            default     => 1.0,
        };
    }

    /** Выходные (суббота/воскресенье) дороже на PRICE_WEEKEND_MULTIPLIER. */
    public static function dayMultiplier(string $date): float
    {
        $weekday = (int)(new DateTimeImmutable($date))->format('N'); // 1..7
        return $weekday >= 6 ? PRICE_WEEKEND_MULTIPLIER : 1.0;
    }

    /** Съёмка, начинающаяся с 18:00, — вечерняя. */
    public static function isEvening(string $start): bool
    {
        return ((int)substr($start, 0, 2)) >= 18;
    }

    /**
     * @param array $hall    строка таблицы halls
     * @param array $options массив строк options (цена за единицу)
     * @param array|null $promo строка promo_codes или null
     */
    public function calculate(
        array $hall,
        array $options,
        string $date,
        string $start,
        int $hours,
        ?array $promo = null
    ): array {
        $pricePerHour = (float)$hall['price_per_hour'];
        $durationMult = self::durationMultiplier($hours);
        $dayMult = self::dayMultiplier($date);
        $eveningMult = self::isEvening($start) ? PRICE_EVENING_MULTIPLIER : 1.0;

        $base = $pricePerHour * $hours * $durationMult * $dayMult * $eveningMult;

        $optionsTotal = 0.0;
        $optionsDetail = [];
        foreach ($options as $option) {
            $price = (float)$option['price'];
            $optionsTotal += $price;
            $optionsDetail[] = [
                'id'    => isset($option['id']) ? (int)$option['id'] : null,
                'name'  => $option['name'] ?? 'Опция',
                'price' => $price,
            ];
        }

        $subtotal = round($base) + $optionsTotal;
        $discount = 0.0;
        if ($promo !== null) {
            $discount = $promo['discount_type'] === 'percent'
                ? round($subtotal * (float)$promo['discount_value'] / 100)
                : min((float)$promo['discount_value'], $subtotal);
        }
        $total = max(0, round($subtotal - $discount));

        return [
            'hours'                => $hours,
            'start_time'           => $start,
            'end_time'             => self::endTime($start, $hours),
            'price_per_hour'       => $pricePerHour,
            'duration_multiplier'  => $durationMult,
            'day_multiplier'       => $dayMult,
            'evening_multiplier'   => $eveningMult,
            'base_price'           => round($base),
            'options_price'        => round($optionsTotal),
            'options'              => $optionsDetail,
            'subtotal'             => round($subtotal),
            'discount_amount'      => round($discount),
            'total_price'          => $total,
            'promo_code'           => $promo['code'] ?? null,
        ];
    }
}
