<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Обёртка над суперглобальными массивами: метод, JSON-тело, параметры, заголовки.
 */
final class Request
{
    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    /** Тело запроса в формате JSON (или обычный POST). */
    public static function body(): array
    {
        static $body = null;
        if ($body !== null) {
            return $body;
        }
        $raw = file_get_contents('php://input') ?: '';
        $json = json_decode($raw, true);
        if (is_array($json)) {
            return $body = $json;
        }
        return $body = $_POST;
    }

    /** Значение из JSON-тела / POST / query. */
    public static function input(string $key, mixed $default = null): mixed
    {
        $body = self::body();
        if (array_key_exists($key, $body)) {
            return $body[$key];
        }
        if (array_key_exists($key, $_GET)) {
            return $_GET[$key];
        }
        return $default;
    }

    public static function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return $_SERVER[$key] ?? null;
    }

    public static function ip(): string
    {
        return (string)($_SERVER['REMOTE_ADDR'] ?? '');
    }
}
