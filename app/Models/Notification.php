<?php
declare(strict_types=1);

namespace App\Models;

final class Notification extends Model
{
    protected static string $table = 'notifications';

    public static function forUser(int $userId, int $limit = 30): array
    {
        return self::db()->fetchAll(
            'SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT ' . (int)$limit,
            [$userId]
        );
    }

    public static function unreadCount(int $userId): int
    {
        $row = self::db()->fetch(
            'SELECT COUNT(*) AS c FROM notifications WHERE user_id = ? AND is_read = 0',
            [$userId]
        );
        return (int)($row['c'] ?? 0);
    }

    public static function push(int $userId, string $title, string $message, string $type = 'system', ?int $applicationId = null): int
    {
        return self::insertRow([
            'user_id'        => $userId,
            'application_id' => $applicationId,
            'type'           => $type,
            'title'          => $title,
            'message'        => $message,
            'is_read'        => 0,
        ]);
    }

    public static function markRead(int $id, int $userId): void
    {
        self::db()->query('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?', [$id, $userId]);
    }

    public static function markAllRead(int $userId): void
    {
        self::db()->query('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$userId]);
    }
}
