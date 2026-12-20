<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Аутентификация и разграничение доступа. Данные пользователя — в сессии.
 */
final class Auth
{
    private static ?array $user = null;

    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }
        if (empty($_SESSION['user_id'])) {
            return null;
        }
        $row = Database::instance()->fetch(
            'SELECT id, login, fio, phone, email, role, created_at FROM users WHERE id = ?',
            [(int)$_SESSION['user_id']]
        );
        return self::$user = $row;
    }

    public static function id(): ?int
    {
        return self::user() ? (int)self::user()['id'] : null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function isAdmin(): bool
    {
        return (self::user()['role'] ?? '') === 'admin';
    }

    /** Авторизация: запоминаем только идентификатор, остальное читаем из БД. */
    public static function login(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        self::$user = null;
    }

    /**
     * Выход из аккаунта. Сессия не уничтожается полностью: очищаются данные
     * пользователя, а идентификатор сессии меняется. Это позволяет сразу же
     * получить новый CSRF-токен и войти снова без перезагрузки страницы.
     */
    public static function logout(): void
    {
        self::$user = null;
        $_SESSION = [];
        session_regenerate_id(true);
    }

    /** CSRF-токен сессии (для AJAX-запросов, изменяющих данные). */
    public static function csrfToken(bool $refresh = false): string
    {
        if ($refresh || empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function verifyCsrf(?string $token): bool
    {
        return is_string($token) && !empty($_SESSION['csrf_token'])
            && hash_equals($_SESSION['csrf_token'], $token);
    }
}
