<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Models\Notification;

final class NotificationController extends BaseController
{
    public function index(): void
    {
        $user = $this->requireAuth();
        Response::ok([
            'items'  => Notification::forUser((int)$user['id']),
            'unread' => Notification::unreadCount((int)$user['id']),
        ]);
    }

    public function read(array $params): void
    {
        $user = $this->requireAuth();
        Notification::markRead((int)$params[0], (int)$user['id']);
        Response::ok(['unread' => Notification::unreadCount((int)$user['id'])]);
    }

    public function readAll(): void
    {
        $user = $this->requireAuth();
        Notification::markAllRead((int)$user['id']);
        Response::ok(['unread' => 0]);
    }
}
