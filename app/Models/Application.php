<?php
declare(strict_types=1);

namespace App\Models;

final class Application extends Model
{
    protected static string $table = 'applications';

    /** Заявки пользователя с названием зала, опциями и информацией об отзыве. */
    public static function forUser(int $userId): array
    {
        $rows = self::db()->fetchAll(
            'SELECT a.*, h.name AS hall_name, h.image_path AS hall_image,
                    r.id AS review_id, r.rating AS review_rating, r.comment AS review_comment, r.status AS review_status
             FROM applications a
             JOIN halls h ON h.id = a.hall_id
             LEFT JOIN reviews r ON r.application_id = a.id
             WHERE a.user_id = ?
             ORDER BY a.created_at DESC',
            [$userId]
        );
        foreach ($rows as &$row) {
            $row['options'] = self::options((int)$row['id']);
            $row['can_cancel'] = $row['status'] === 'new';
            $row['can_reschedule'] = in_array($row['status'], ['new', 'scheduled'], true)
                && strtotime($row['shooting_date'] . ' ' . $row['start_time']) > time() + BOOKING_RESCHEDULE_HOURS * 3600;
        }
        return $rows;
    }

    public static function findDetailed(int $id): ?array
    {
        $row = self::db()->fetch(
            'SELECT a.*, h.name AS hall_name, u.fio AS user_fio, u.phone AS user_phone, u.email AS user_email
             FROM applications a
             JOIN halls h ON h.id = a.hall_id
             JOIN users u ON u.id = a.user_id
             WHERE a.id = ?',
            [$id]
        );
        if ($row === null) {
            return null;
        }
        $row['options'] = self::options($id);
        return $row;
    }

    /** Выбранные опции заявки. */
    public static function options(int $applicationId): array
    {
        return self::db()->fetchAll(
            'SELECT ao.option_id, ao.price, o.name, o.category
             FROM application_options ao
             JOIN options o ON o.id = ao.option_id
             WHERE ao.application_id = ?',
            [$applicationId]
        );
    }

    public static function allForAdmin(?string $status = null): array
    {
        $sql = 'SELECT a.*, h.name AS hall_name, u.fio AS user_fio
                FROM applications a
                JOIN halls h ON h.id = a.hall_id
                JOIN users u ON u.id = a.user_id';
        $params = [];
        if ($status !== null && $status !== '') {
            $sql .= ' WHERE a.status = ?';
            $params[] = $status;
        }
        $sql .= ' ORDER BY a.shooting_date DESC, a.start_time DESC';
        return self::db()->fetchAll($sql, $params);
    }
}
