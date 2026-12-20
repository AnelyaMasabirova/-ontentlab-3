<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Models\Hall;
use App\Models\Option;
use App\Models\Schedule;

final class HallController extends BaseController
{
    /** Список активных залов с фотогалереей и рейтингом. */
    public function index(): void
    {
        $halls = Hall::active();
        foreach ($halls as &$hall) {
            $hall['images'] = Hall::images((int)$hall['id']);
            $hall['rating'] = Hall::rating((int)$hall['id']);
            $hall['options'] = Option::active();
        }
        Response::ok($halls);
    }

    public function show(array $params): void
    {
        $hall = Hall::findWithDetails((int)$params[0]);
        if ($hall === null) {
            Response::error('Зал не найден', 404);
        }
        Response::ok($hall);
    }

    /** Занятые интервалы зала за период: /halls/{id}/schedule?from=...&to=... */
    public function schedule(array $params): void
    {
        $hallId = (int)$params[0];
        $from = (string)Request::input('from', date('Y-m-d'));
        $to = (string)Request::input('to', date('Y-m-d', strtotime('+13 days')));

        foreach ([$from, $to] as $date) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                Response::error('Некорректный формат даты', 422);
            }
        }
        if ($to < $from) {
            Response::error('Дата окончания раньше даты начала', 422);
        }
        if ((strtotime($to) - strtotime($from)) / 86400 > 62) {
            Response::error('Слишком большой период (максимум 63 дня)', 422);
        }

        $busy = Schedule::busy($hallId, $from, $to);
        Response::ok([
            'hall_id'   => $hallId,
            'from'      => $from,
            'to'        => $to,
            'workday'   => ['start' => BOOKING_WORKDAY_START, 'end' => BOOKING_WORKDAY_END],
            'busy'      => $busy,
        ]);
    }
}
