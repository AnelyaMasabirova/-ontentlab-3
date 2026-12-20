<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Аналитика для дашборда администратора: KPI, загруженность залов,
 * выручка по неделям/месяцам, популярные услуги.
 */
final class AnalyticsService
{
    private const WORK_HOURS_PER_DAY = 15; // 08:00–23:00

    private Database $db;

    public function __construct()
    {
        $this->db = Database::instance();
    }

    public function stats(string $from, string $to): array
    {
        $days = max(1, (int)round((strtotime($to) - strtotime($from)) / 86400) + 1);

        $totals = $this->db->fetch(
            'SELECT COUNT(*) AS bookings,
                    COALESCE(SUM(total_price), 0) AS revenue,
                    COALESCE(SUM(duration_hours), 0) AS hours,
                    COALESCE(AVG(total_price), 0) AS avg_check
             FROM applications
             WHERE status <> \'cancelled\' AND shooting_date BETWEEN ? AND ?',
            [$from, $to]
        );

        $hallsCount = (int)($this->db->fetch('SELECT COUNT(*) AS c FROM halls WHERE is_active = 1')['c'] ?? 0);
        $capacityHours = max(1, $hallsCount * $days * self::WORK_HOURS_PER_DAY);
        $occupancy = round(($totals['hours'] / $capacityHours) * 100, 1);

        $topOption = $this->db->fetch(
            'SELECT o.name, COUNT(*) AS times, SUM(ao.price) AS revenue
             FROM application_options ao
             JOIN options o ON o.id = ao.option_id
             JOIN applications a ON a.id = ao.application_id
             WHERE a.status <> \'cancelled\' AND a.shooting_date BETWEEN ? AND ?
             GROUP BY o.id, o.name
             ORDER BY times DESC, revenue DESC
             LIMIT 1',
            [$from, $to]
        );

        $statuses = $this->db->fetchAll(
            'SELECT status, COUNT(*) AS count
             FROM applications
             WHERE shooting_date BETWEEN ? AND ?
             GROUP BY status',
            [$from, $to]
        );

        $hallLoad = $this->db->fetchAll(
            'SELECT h.name,
                    COALESCE(SUM(a.duration_hours), 0) AS hours,
                    COALESCE(SUM(a.total_price), 0) AS revenue
             FROM halls h
             LEFT JOIN applications a
                    ON a.hall_id = h.id AND a.status <> \'cancelled\' AND a.shooting_date BETWEEN ? AND ?
             GROUP BY h.id, h.name
             ORDER BY hours DESC',
            [$from, $to]
        );
        foreach ($hallLoad as &$item) {
            $item['load_percent'] = round(($item['hours'] / max(1, $days * self::WORK_HOURS_PER_DAY)) * 100, 1);
        }

        // Выручка по неделям (короткий период) или месяцам (длинный)
        $byWeek = $days <= 62;
        if ($byWeek) {
            $series = $this->db->fetchAll(
                'SELECT YEARWEEK(shooting_date, 3) AS period,
                        MIN(shooting_date) AS start_date,
                        SUM(total_price) AS revenue,
                        COUNT(*) AS bookings
                 FROM applications
                 WHERE status <> \'cancelled\' AND shooting_date BETWEEN ? AND ?
                 GROUP BY YEARWEEK(shooting_date, 3)
                 ORDER BY start_date',
                [$from, $to]
            );
            foreach ($series as &$row) {
                $start = strtotime($row['start_date']);
                $row['label'] = date('d.m', $start) . '–' . date('d.m', strtotime('+6 days', $start));
            }
        } else {
            $series = $this->db->fetchAll(
                'SELECT DATE_FORMAT(shooting_date, \'%Y-%m\') AS period,
                        MIN(shooting_date) AS start_date,
                        SUM(total_price) AS revenue,
                        COUNT(*) AS bookings
                 FROM applications
                 WHERE status <> \'cancelled\' AND shooting_date BETWEEN ? AND ?
                 GROUP BY DATE_FORMAT(shooting_date, \'%Y-%m\')
                 ORDER BY period',
                [$from, $to]
            );
            $months = ['01' => 'Январь', '02' => 'Февраль', '03' => 'Март', '04' => 'Апрель', '05' => 'Май', '06' => 'Июнь',
                       '07' => 'Июль', '08' => 'Август', '09' => 'Сентябрь', '10' => 'Октябрь', '11' => 'Ноябрь', '12' => 'Декабрь'];
            foreach ($series as &$row) {
                $parts = explode('-', $row['period']);
                $row['label'] = $months[$parts[1]] . ' ' . $parts[0];
            }
        }
        unset($row);

        return [
            'period'            => ['from' => $from, 'to' => $to, 'days' => $days],
            'bookings'          => (int)$totals['bookings'],
            'revenue'           => round((float)$totals['revenue'], 2),
            'avg_check'         => round((float)$totals['avg_check'], 2),
            'hours'             => (int)$totals['hours'],
            'occupancy'         => $occupancy,
            'top_option'        => $topOption,
            'statuses'          => $statuses,
            'hall_load'         => $hallLoad,
            'revenue_series'    => $series,
            'grouping'          => $byWeek ? 'week' : 'month',
        ];
    }
}
