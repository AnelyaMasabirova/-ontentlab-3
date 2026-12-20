<?php
declare(strict_types=1);

namespace App\Models;

final class Schedule extends Model
{
    protected static string $table = 'schedules';

    /** Занятые интервалы зала за период. */
    public static function busy(int $hallId, string $from, string $to): array
    {
        return self::db()->fetchAll(
            'SELECT id, application_id, work_date, start_time, end_time
             FROM schedules
             WHERE hall_id = ? AND status = \'booked\' AND work_date BETWEEN ? AND ?
             ORDER BY work_date, start_time',
            [$hallId, $from, $to]
        );
    }

    /** Поиск пересечения с уже занятым интервалом. */
    public static function conflict(int $hallId, string $date, string $start, string $end, ?int $excludeApplicationId = null): ?array
    {
        $sql = 'SELECT * FROM schedules
                WHERE hall_id = ? AND work_date = ? AND status = \'booked\'
                  AND start_time < ? AND end_time > ?';
        $params = [$hallId, $date, $end, $start];
        if ($excludeApplicationId !== null) {
            $sql .= ' AND (application_id IS NULL OR application_id <> ?)';
            $params[] = $excludeApplicationId;
        }
        $sql .= ' LIMIT 1';
        return self::db()->fetch($sql, $params);
    }

    public static function createSlot(int $hallId, int $applicationId, string $date, string $start, string $end): int
    {
        return self::insertRow([
            'hall_id'        => $hallId,
            'application_id' => $applicationId,
            'work_date'      => $date,
            'start_time'     => $start,
            'end_time'       => $end,
            'status'         => 'booked',
        ]);
    }

    /** Снять/освободить слот заявки. */
    public static function releaseForApplication(int $applicationId): void
    {
        self::db()->query(
            'UPDATE schedules SET status = \'cancelled\' WHERE application_id = ? AND status = \'booked\'',
            [$applicationId]
        );
    }

    public static function updateForApplication(int $applicationId, int $hallId, string $date, string $start, string $end): void
    {
        self::db()->query(
            'UPDATE schedules SET hall_id = ?, work_date = ?, start_time = ?, end_time = ?, status = \'booked\'
             WHERE application_id = ? AND status = \'booked\'',
            [$hallId, $date, $start, $end, $applicationId]
        );
    }

    public static function activeCountForApplication(int $applicationId): int
    {
        $row = self::db()->fetch(
            'SELECT COUNT(*) AS c FROM schedules WHERE application_id = ? AND status = \'booked\'',
            [$applicationId]
        );
        return (int)($row['c'] ?? 0);
    }
}
