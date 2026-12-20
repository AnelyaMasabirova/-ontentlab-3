<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Response;

/**
 * Общие проверки для контроллеров REST API.
 */
abstract class BaseController
{
    protected Database $db;

    public function __construct()
    {
        $this->db = Database::instance();
    }

    protected function user(): ?array
    {
        return Auth::user();
    }

    /** @return array<string, mixed> */
    protected function requireAuth(): array
    {
        $user = Auth::user();
        if ($user === null) {
            Response::error('Требуется авторизация', 401);
        }
        return $user;
    }

    /** @return array<string, mixed> */
    protected function requireAdmin(): array
    {
        $user = $this->requireAuth();
        if ($user['role'] !== 'admin') {
            Response::error('Недостаточно прав. Доступ только для администратора.', 403);
        }
        return $user;
    }
}
