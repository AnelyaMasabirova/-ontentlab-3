<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Базовый класс модели: типовые выборки и запись через подготовленные выражения.
 */
abstract class Model
{
    /** Имя таблицы задаётся в дочернем классе. */
    protected static string $table = '';

    public static function table(): string
    {
        return static::$table;
    }

    protected static function db(): Database
    {
        return Database::instance();
    }

    public static function find(int $id): ?array
    {
        return self::db()->fetch('SELECT * FROM `' . static::$table . '` WHERE id = ?', [$id]);
    }

    public static function all(string $orderBy = 'id ASC'): array
    {
        return self::db()->fetchAll('SELECT * FROM `' . static::$table . '` ORDER BY ' . $orderBy);
    }

    public static function insertRow(array $data): int
    {
        $columns = array_keys($data);
        $sql = sprintf(
            'INSERT INTO `%s` (%s) VALUES (%s)',
            static::$table,
            implode(', ', array_map(fn($c) => '`' . $c . '`', $columns)),
            implode(', ', array_fill(0, count($columns), '?'))
        );
        self::db()->query($sql, array_values($data));
        return self::db()->lastId();
    }

    public static function updateRow(int $id, array $data): void
    {
        if ($data === []) {
            return;
        }
        $sets = implode(', ', array_map(fn($c) => '`' . $c . '` = ?', array_keys($data)));
        self::db()->query(
            'UPDATE `' . static::$table . '` SET ' . $sets . ' WHERE id = ?',
            array_merge(array_values($data), [$id])
        );
    }

    public static function deleteRow(int $id): void
    {
        self::db()->query('DELETE FROM `' . static::$table . '` WHERE id = ?', [$id]);
    }
}
