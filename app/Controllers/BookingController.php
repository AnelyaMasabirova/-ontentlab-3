<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Models\Application;
use App\Models\Schedule;
use App\Services\PriceCalculator;
use App\Services\BookingService;
use DomainException;

final class BookingController extends BaseController
{
    private BookingService $service;

    public function __construct()
    {
        parent::__construct();
        $this->service = new BookingService();
    }

    /** Заявки текущего пользователя. */
    public function index(): void
    {
        $user = $this->requireAuth();
        Response::ok(Application::forUser((int)$user['id']));
    }

    /** Живой расчёт стоимости (без сохранения). */
    public function preview(): void
    {
        $data = Request::body();
        try {
            $price = $this->service->preview($data);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 422);
        }

        $conflict = null;
        if (!empty($data['hall_id']) && !empty($data['shooting_date'])) {
            // При переносе заявки её собственный старый слот не должен считаться конфликтом.
            $excludeId = (int)Request::input('exclude_application_id', 0);
            $exclude = null;
            if ($excludeId > 0) {
                $owned = Application::find($excludeId);
                if ($owned !== null && Auth::id() !== null && (int)$owned['user_id'] === Auth::id()) {
                    $exclude = $excludeId;
                }
            }
            $conflict = Schedule::conflict(
                (int)$data['hall_id'],
                (string)$data['shooting_date'],
                (string)($data['start_time'] ?? ''),
                PriceCalculator::endTime((string)($data['start_time'] ?? '00:00'), max(1, (int)($data['duration_hours'] ?? 1))),
                $exclude
            );
        }
        $price['available'] = $conflict === null;
        Response::ok($price);
    }

    public function store(): void
    {
        $user = $this->requireAuth();
        try {
            $application = $this->service->create((int)$user['id'], Request::body());
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 422);
        }
        Response::ok($application, 'Заявка создана', 201);
    }

    public function cancel(array $params): void
    {
        $user = $this->requireAuth();
        try {
            $this->service->cancel((int)$params[0], (int)$user['id']);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 422);
        }
        Response::ok(null, 'Заявка отменена');
    }

    public function reschedule(array $params): void
    {
        $user = $this->requireAuth();
        $body = Request::body();
        try {
            $application = $this->service->reschedule(
                (int)$params[0],
                (int)$user['id'],
                (string)($body['shooting_date'] ?? ''),
                (string)($body['start_time'] ?? ''),
                (int)($body['duration_hours'] ?? 1)
            );
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 422);
        }
        Response::ok($application, 'Съёмка перенесена');
    }
}
