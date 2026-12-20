<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Models\Notification;
use App\Models\User;

final class AuthController extends BaseController
{
    public function login(): void
    {
        $login = trim((string)Request::input('login', ''));
        $password = (string)Request::input('password', '');

        if ($login === '' || $password === '') {
            Response::error('Заполните все поля', 422);
        }

        $user = User::findByLogin($login);
        if ($user === null || !password_verify($password, $user['password_hash'])) {
            Response::error('Неверный логин или пароль', 401);
        }

        Auth::login($user);
        unset($user['password_hash']);
        $user['unread'] = Notification::unreadCount((int)$user['id']);
        Response::ok($user, 'Добро пожаловать!');
    }

    public function register(): void
    {
        $login = trim((string)Request::input('login', ''));
        $password = (string)Request::input('password', '');
        $fio = trim((string)Request::input('fio', ''));
        $phone = trim((string)Request::input('phone', ''));
        $email = trim((string)Request::input('email', ''));
        $agree = !empty(Request::input('agree', false));

        $errors = [];
        if (!preg_match('/^[a-zA-Z0-9]{6,}$/', $login)) {
            $errors[] = 'Логин: минимум 6 латинских букв и цифр.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Пароль: минимум 8 символов.';
        }
        if (!preg_match('/^[А-Яа-яЁё\s\-]+$/u', $fio)) {
            $errors[] = 'ФИО: только кириллица.';
        }
        if (!preg_match('/^\+7\(\d{3}\)\d{3}-\d{2}-\d{2}$/', $phone)) {
            $errors[] = 'Телефон: формат +7(999)123-45-67.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Некорректный email.';
        }
        if (!$agree) {
            $errors[] = 'Нужно согласие на обработку персональных данных.';
        }
        if ($errors === [] && User::findByLogin($login) !== null) {
            $errors[] = 'Логин уже занят.';
        }
        if ($errors === [] && User::findByEmail($email) !== null) {
            $errors[] = 'Этот email уже зарегистрирован.';
        }

        if ($errors !== []) {
            Response::error(implode(' ', $errors), 422, ['errors' => $errors]);
        }

        $id = User::register($login, $password, $fio, $phone, $email);
        $user = User::find($id);
        unset($user['password_hash']);
        Response::ok($user, 'Вы зарегистрированы!', 201);
    }

    public function me(): void
    {
        $user = Auth::user();
        if ($user === null) {
            Response::ok(['authenticated' => false], null, 200);
        }
        $user['authenticated'] = true;
        $user['unread'] = Notification::unreadCount((int)$user['id']);
        Response::ok($user);
    }

    public function logout(): void
    {
        Auth::logout();
        Response::ok(['csrf_token' => Auth::csrfToken(true)], 'Вы вышли из системы');
    }
}
