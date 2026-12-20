<?php
/**
 * Bootstrap приложения: автозагрузка классов, сессия, базовые хелперы.
 */
declare(strict_types=1);

require_once __DIR__ . '/config.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = APP_ROOT . '/app/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

// Базовый URL проекта (работает и в корне домена, и в подпапке)
$docRoot = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
$appRoot = realpath(APP_ROOT);
if ($docRoot !== false && $appRoot !== false && str_starts_with($appRoot, $docRoot)) {
    $baseUrl = str_replace('\\', '/', substr($appRoot, strlen($docRoot)));
} else {
    $baseUrl = '';
}
define('BASE_URL', rtrim($baseUrl, '/'));

// Единая защищённая сессия
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_name('contentlab_sid');
    session_start();
}

/** Экранирование вывода (защита от XSS). */
function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Адрес от корня проекта: asset('assets/css/style.css'). */
function asset(string $path): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

/** Формат цены: 12 500 ₽ */
function money(float|int|string $value): string
{
    return number_format((float)$value, 0, ',', ' ') . ' ₽';
}

/** Человекочитаемый статус заявки. */
function status_label(string $status): string
{
    return match ($status) {
        'new'       => 'Новая',
        'scheduled' => 'Съёмка назначена',
        'completed' => 'Завершена',
        'cancelled' => 'Отменена',
        default     => $status,
    };
}

/** Класс бейджа Bootstrap для статуса. */
function status_class(string $status): string
{
    return match ($status) {
        'new'       => 'text-bg-warning',
        'scheduled' => 'text-bg-info',
        'completed' => 'text-bg-success',
        'cancelled' => 'text-bg-danger',
        default     => 'text-bg-secondary',
    };
}
