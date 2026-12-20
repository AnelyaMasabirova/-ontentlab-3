<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Models\User;

final class ProfileController extends BaseController
{
    /** Смена контактных данных с повторной валидацией. */
    public function update(): void
    {
        $user = $this->requireAuth();
        $fio = trim((string)Request::input('fio', $user['fio']));
        $phone = trim((string)Request::input('phone', $user['phone']));
        $email = trim((string)Request::input('email', $user['email']));

        $errors = [];
        if (!preg_match('/^[А-Яа-яЁё\s\-]+$/u', $fio)) {
            $errors[] = 'ФИО: только кириллица.';
        }
        if (!preg_match('/^\+7\(\d{3}\)\d{3}-\d{2}-\d{2}$/', $phone)) {
            $errors[] = 'Телефон: формат +7(999)123-45-67.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Некорректный email.';
        }
        $owner = User::findByEmail($email);
        if ($owner !== null && (int)$owner['id'] !== (int)$user['id']) {
            $errors[] = 'Этот email уже занят другим пользователем.';
        }
        if ($errors !== []) {
            Response::error(implode(' ', $errors), 422, ['errors' => $errors]);
        }

        User::updateProfile((int)$user['id'], $fio, $phone, $email);
        $updated = User::find((int)$user['id']);
        unset($updated['password_hash']);
        Response::ok($updated, 'Данные профиля сохранены');
    }

    /** Смена пароля. */
    public function password(): void
    {
        $user = $this->requireAuth();
        $current = (string)Request::input('current_password', '');
        $new = (string)Request::input('new_password', '');
        $confirm = (string)Request::input('confirm_password', '');

        $row = User::find((int)$user['id']);
        if (!password_verify($current, $row['password_hash'])) {
            Response::error('Текущий пароль указан неверно', 422);
        }
        if (strlen($new) < 8) {
            Response::error('Новый пароль: минимум 8 символов', 422);
        }
        if ($new !== $confirm) {
            Response::error('Пароли не совпадают', 422);
        }

        User::updatePassword((int)$user['id'], $new);
        Response::ok(null, 'Пароль изменён');
    }
}
