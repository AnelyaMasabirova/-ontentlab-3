<?php
/**
 * Единая точка входа REST API ContentLab.
 * Все ответы — JSON, обмен без перезагрузки страницы (fetch).
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/bootstrap.php';

use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\BookingController;
use App\Controllers\HallController;
use App\Controllers\NotificationController;
use App\Controllers\ProfileController;
use App\Controllers\ReviewController;
use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;

/* ---------- Определяем путь запроса ---------- */
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/api/index.php')); // .../api
$base = rtrim(str_replace('\\', '/', dirname($scriptDir)), '/');                            // корень проекта
$uriPath = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$path = substr($uriPath, strlen($base));                                                    // /api/...
$path = preg_replace('#^/api(/index\.php)?#', '', $path) ?: '/';
if ($path === '' || $path === false) {
    $path = '/';
}

$method = Request::method();

/* ---------- Защита от CSRF для изменяющих запросов ---------- */
if (!in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
    $token = Request::header('X-CSRF-Token') ?? (Request::body()['csrf_token'] ?? null);
    if (!Auth::verifyCsrf(is_string($token) ? $token : null)) {
        Response::error('Недействительный CSRF-токен. Обновите страницу.', 419);
    }
}

$router = new Router();
$auth = new AuthController();
$halls = new HallController();
$bookings = new BookingController();
$reviews = new ReviewController();
$profile = new ProfileController();
$notifications = new NotificationController();
$admin = new AdminController();

/* ------------------------------ Публичные ------------------------------ */
$router->get('/halls', [$halls, 'index']);
$router->get('/halls/{id}', [$halls, 'show']);
$router->get('/halls/{id}/schedule', [$halls, 'schedule']);
$router->get('/reviews', [$reviews, 'index']);
$router->get('/auth/me', [$auth, 'me']);
$router->post('/auth/login', [$auth, 'login']);
$router->post('/auth/register', [$auth, 'register']);
$router->post('/auth/logout', [$auth, 'logout']);
$router->post('/bookings/preview', [$bookings, 'preview']);

/* ------------------------------ Пользователь ------------------------------ */
$router->get('/bookings', [$bookings, 'index']);
$router->post('/bookings', [$bookings, 'store']);
$router->patch('/bookings/{id}/cancel', [$bookings, 'cancel']);
$router->patch('/bookings/{id}/reschedule', [$bookings, 'reschedule']);
$router->get('/reviews/mine', [$reviews, 'mine']);
$router->post('/reviews', [$reviews, 'store']);
$router->put('/reviews/{id}', [$reviews, 'update']);
$router->delete('/reviews/{id}', [$reviews, 'destroy']);
$router->patch('/profile', [$profile, 'update']);
$router->patch('/profile/password', [$profile, 'password']);
$router->get('/notifications', [$notifications, 'index']);
$router->patch('/notifications/{id}/read', [$notifications, 'read']);
$router->post('/notifications/read-all', [$notifications, 'readAll']);

/* ------------------------------ Администратор ------------------------------ */
$router->get('/admin/stats', [$admin, 'stats']);
$router->get('/admin/bookings', [$admin, 'bookings']);
$router->patch('/admin/bookings/{id}/status', [$admin, 'bookingStatus']);
$router->get('/admin/halls', [$admin, 'halls']);
$router->post('/admin/halls', [$admin, 'storeHall']);
$router->put('/admin/halls/{id}', [$admin, 'updateHall']);
$router->delete('/admin/halls/{id}', [$admin, 'deleteHall']);
$router->post('/admin/halls/{id}/image', [$admin, 'uploadHallImage']);
$router->delete('/admin/halls/images/{id}', [$admin, 'deleteHallImage']);
$router->get('/admin/options', [$admin, 'options']);
$router->post('/admin/options', [$admin, 'storeOption']);
$router->put('/admin/options/{id}', [$admin, 'updateOption']);
$router->delete('/admin/options/{id}', [$admin, 'deleteOption']);
$router->get('/admin/promos', [$admin, 'promos']);
$router->post('/admin/promos', [$admin, 'storePromo']);
$router->put('/admin/promos/{id}', [$admin, 'updatePromo']);
$router->delete('/admin/promos/{id}', [$admin, 'deletePromo']);
$router->get('/admin/reviews', [$admin, 'reviews']);
$router->patch('/admin/reviews/{id}', [$admin, 'moderateReview']);

/* ------------------------------ Запуск ------------------------------ */
try {
    $router->dispatch($method, $path);
} catch (Throwable $e) {
    error_log('[ContentLab API] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    Response::error('Внутренняя ошибка сервера', 500);
}
