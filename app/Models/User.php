<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class User extends Model
{
    protected static string $table = 'users';

    public static function findByLogin(string $login): ?array
    {
        return self::db()->fetch('SELECT * FROM users WHERE login = ?', [$login]);
    }

    public static function findByEmail(string $email): ?array
    {
        return self::db()->fetch('SELECT * FROM users WHERE email = ?', [$email]);
    }

    public static function register(string $login, string $password, string $fio, string $phone, string $email): int
    {
        return self::insertRow([
            'login'         => $login,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'fio'           => $fio,
            'phone'         => $phone,
            'email'         => $email,
            'role'          => 'user',
        ]);
    }

    public static function updateProfile(int $id, string $fio, string $phone, string $email): void
    {
        self::updateRow($id, ['fio' => $fio, 'phone' => $phone, 'email' => $email]);
    }

    public static function updatePassword(int $id, string $password): void
    {
        self::updateRow($id, ['password_hash' => password_hash($password, PASSWORD_DEFAULT)]);
    }

    public static function findById(int $id): ?array
    {
        return self::find($id);
    }
}
