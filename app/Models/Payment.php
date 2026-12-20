<?php
declare(strict_types=1);

namespace App\Models;

final class Payment extends Model
{
    protected static string $table = 'payments';

    public static function createForApplication(int $applicationId, int $userId, float $amount, string $method): int
    {
        return self::insertRow([
            'application_id' => $applicationId,
            'user_id'        => $userId,
            'amount'         => $amount,
            'method'         => in_array($method, ['cash', 'sbp', 'card'], true) ? $method : 'cash',
            'status'         => 'pending',
        ]);
    }

    public static function forApplication(int $applicationId): ?array
    {
        return self::db()->fetch(
            'SELECT * FROM payments WHERE application_id = ? ORDER BY id DESC LIMIT 1',
            [$applicationId]
        );
    }

    public static function markPaid(int $applicationId): void
    {
        self::db()->query(
            'UPDATE payments SET status = \'paid\', paid_at = NOW() WHERE application_id = ?',
            [$applicationId]
        );
    }

    public static function markRefunded(int $applicationId): void
    {
        self::db()->query(
            'UPDATE payments SET status = \'refunded\' WHERE application_id = ?',
            [$applicationId]
        );
    }

    public static function revenueByDay(string $from, string $to): array
    {
        return self::db()->fetchAll(
            'SELECT DATE(paid_at) AS day, SUM(amount) AS revenue, COUNT(*) AS payments
             FROM payments
             WHERE status = \'paid\' AND paid_at BETWEEN ? AND ?
             GROUP BY DATE(paid_at)
             ORDER BY day',
            [$from . ' 00:00:00', $to . ' 23:59:59']
        );
    }
}
