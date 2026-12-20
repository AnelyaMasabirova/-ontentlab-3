<?php
declare(strict_types=1);

namespace App\Models;

final class Review extends Model
{
    protected static string $table = 'reviews';

    /** Одобренные отзывы для главной страницы. */
    public static function approved(int $limit = 6): array
    {
        return self::db()->fetchAll(
            'SELECT r.*, u.fio AS author, h.name AS hall_name
             FROM reviews r
             JOIN users u ON u.id = r.user_id
             JOIN halls h ON h.id = r.hall_id
             WHERE r.status = \'approved\'
             ORDER BY r.created_at DESC
             LIMIT ' . (int)$limit
        );
    }

    public static function byUser(int $userId): array
    {
        return self::db()->fetchAll(
            'SELECT r.*, h.name AS hall_name
             FROM reviews r
             JOIN halls h ON h.id = r.hall_id
             WHERE r.user_id = ?
             ORDER BY r.created_at DESC',
            [$userId]
        );
    }

    public static function forAdmin(): array
    {
        return self::db()->fetchAll(
            'SELECT r.*, u.fio AS author, h.name AS hall_name
             FROM reviews r
             JOIN users u ON u.id = r.user_id
             JOIN halls h ON h.id = r.hall_id
             ORDER BY FIELD(r.status, \'pending\', \'approved\', \'hidden\'), r.created_at DESC'
        );
    }

    public static function createReview(int $applicationId, int $userId, int $hallId, int $rating, string $comment): int
    {
        return self::insertRow([
            'application_id' => $applicationId,
            'user_id'        => $userId,
            'hall_id'        => $hallId,
            'rating'         => max(1, min(5, $rating)),
            'comment'        => $comment,
            'status'         => 'pending',
        ]);
    }

    public static function updateReview(int $id, int $rating, string $comment): void
    {
        self::updateRow($id, [
            'rating'  => max(1, min(5, $rating)),
            'comment' => $comment,
            'status'  => 'pending', // после правки отзыв снова уходит на модерацию
        ]);
    }

    public static function setStatus(int $id, string $status): void
    {
        if (in_array($status, ['pending', 'approved', 'hidden'], true)) {
            self::updateRow($id, ['status' => $status]);
        }
    }

    public static function deleteReview(int $id): void
    {
        self::deleteRow($id);
    }
}
