<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Application;
use App\Models\Hall;
use App\Models\Notification;
use App\Models\Option;
use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\Schedule;
use DomainException;

/**
 * Бизнес-логика бронирования: проверка пересечений, расчёт цены, создание,
 * отмена и перенос заявки. Все операции с несколькими таблицами — в транзакции.
 */
final class BookingService
{
    private Database $db;
    private PriceCalculator $calculator;

    public function __construct()
    {
        $this->db = Database::instance();
        $this->calculator = new PriceCalculator();
    }

    /** Занятые слоты зала за период (для календаря). */
    public function getBusy(int $hallId, string $from, string $to): array
    {
        return Schedule::busy($hallId, $from, $to);
    }

    /** Расчёт цены без сохранения (живой калькулятор). */
    public function preview(array $input): array
    {
        $data = $this->validateInput($input, false);
        return $this->calculator->calculate(
            $data['hall'],
            $data['options'],
            $data['date'],
            $data['start'],
            $data['hours'],
            $data['promo']
        );
    }

    /** Создание заявки. */
    public function create(int $userId, array $input): array
    {
        $data = $this->validateInput($input, true);

        $price = $this->calculator->calculate(
            $data['hall'],
            $data['options'],
            $data['date'],
            $data['start'],
            $data['hours'],
            $data['promo']
        );

        $this->db->begin();
        try {
            $applicationId = Application::insertRow([
                'user_id'          => $userId,
                'hall_id'          => $data['hall']['id'],
                'shooting_date'    => $data['date'],
                'start_time'       => $data['start'],
                'duration_hours'   => $data['hours'],
                'end_time'         => $price['end_time'],
                'status'           => 'new',
                'base_price'       => $price['base_price'],
                'options_price'    => $price['options_price'],
                'discount_amount'  => $price['discount_amount'],
                'total_price'      => $price['total_price'],
                'promo_code_id'    => $data['promo']['id'] ?? null,
                'payment_method'   => $data['payment_method'],
                'payment_status'   => 'unpaid',
                'comment'          => $data['comment'],
            ]);

            foreach ($data['options'] as $option) {
                $this->db->query(
                    'INSERT INTO application_options (application_id, option_id, price) VALUES (?, ?, ?)',
                    [$applicationId, $option['id'], $option['price']]
                );
            }

            Schedule::createSlot(
                (int)$data['hall']['id'],
                $applicationId,
                $data['date'],
                $data['start'],
                $price['end_time']
            );

            Payment::createForApplication($applicationId, $userId, (float)$price['total_price'], $data['payment_method']);

            if ($data['promo'] !== null) {
                PromoCode::incrementUsage((int)$data['promo']['id']);
            }

            Notification::push(
                $userId,
                'Заявка создана',
                sprintf('Ваша заявка №%d на зал «%s» ожидает подтверждения администратором.', $applicationId, $data['hall']['name']),
                'booking_created',
                $applicationId
            );

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw new DomainException('Не удалось сохранить заявку. Попробуйте ещё раз.');
        }

        return Application::findDetailed($applicationId);
    }

    /** Отмена заявки пользователем (только статус «Новая»). */
    public function cancel(int $applicationId, int $userId): void
    {
        $application = Application::find($applicationId);
        if ($application === null || (int)$application['user_id'] !== $userId) {
            throw new DomainException('Заявка не найдена.');
        }
        if ($application['status'] !== 'new') {
            throw new DomainException('Отменить можно только заявку со статусом «Новая».');
        }

        $this->db->begin();
        try {
            Application::updateRow($applicationId, ['status' => 'cancelled', 'payment_status' => 'refunded']);
            Schedule::releaseForApplication($applicationId);
            Payment::markRefunded($applicationId);
            Notification::push(
                $userId,
                'Заявка отменена',
                sprintf('Заявка №%d на зал отменена по вашему запросу.', $applicationId),
                'booking_cancelled',
                $applicationId
            );
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw new DomainException('Не удалось отменить заявку.');
        }
    }

    /** Перенос съёмки: не позднее чем за 24 часа до начала. */
    public function reschedule(int $applicationId, int $userId, string $date, string $start, int $hours): array
    {
        $application = Application::find($applicationId);
        if ($application === null || (int)$application['user_id'] !== $userId) {
            throw new DomainException('Заявка не найдена.');
        }
        if (!in_array($application['status'], ['new', 'scheduled'], true)) {
            throw new DomainException('Перенести можно только новую или назначенную заявку.');
        }

        $deadline = strtotime($application['shooting_date'] . ' ' . $application['start_time']) - BOOKING_RESCHEDULE_HOURS * 3600;
        if (time() > $deadline) {
            throw new DomainException('Перенос возможен не позднее чем за 24 часа до начала съёмки.');
        }

        $date = $this->assertDate($date);
        $start = $this->assertTime($start);
        $hours = $this->assertHours($hours);

        if (strtotime($date . ' ' . $start) < time()) {
            throw new DomainException('Нельзя перенести съёмку на прошедшее время.');
        }

        $end = PriceCalculator::endTime($start, $hours);
        $this->assertWorkday($start, $end);

        $hall = Hall::find((int)$application['hall_id']);
        $conflict = Schedule::conflict((int)$application['hall_id'], $date, $start, $end, $applicationId);
        if ($conflict !== null) {
            throw new DomainException('Выбранное время уже занято. Пожалуйста, выберите другой интервал.');
        }

        $options = Application::options($applicationId);
        $promo = !empty($application['promo_code_id']) ? PromoCode::find((int)$application['promo_code_id']) : null;

        $price = $this->calculator->calculate($hall, $options, $date, $start, $hours, $promo);

        $this->db->begin();
        try {
            Application::updateRow($applicationId, [
                'shooting_date'   => $date,
                'start_time'      => $start,
                'duration_hours'  => $hours,
                'end_time'        => $end,
                'base_price'      => $price['base_price'],
                'options_price'   => $price['options_price'],
                'discount_amount' => $price['discount_amount'],
                'total_price'     => $price['total_price'],
            ]);
            Schedule::updateForApplication($applicationId, (int)$application['hall_id'], $date, $start, $end);
            $this->db->query(
                'UPDATE payments SET amount = ? WHERE application_id = ? AND status <> \'refunded\'',
                [$price['total_price'], $applicationId]
            );
            Notification::push(
                $userId,
                'Съёмка перенесена',
                sprintf('Заявка №%d перенесена на %s в %s (%d ч).', $applicationId, $date, $start, $hours),
                'booking_rescheduled',
                $applicationId
            );
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw new DomainException('Не удалось перенести заявку.');
        }

        return Application::findDetailed($applicationId);
    }

    /** Смена статуса администратором. */
    public function setStatus(int $applicationId, string $status): void
    {
        $application = Application::find($applicationId);
        if ($application === null) {
            throw new DomainException('Заявка не найдена.');
        }
        if (!in_array($status, ['new', 'scheduled', 'completed', 'cancelled'], true)) {
            throw new DomainException('Недопустимый статус.');
        }

        $this->db->begin();
        try {
            $update = ['status' => $status];
            if ($status === 'completed') {
                $update['payment_status'] = 'paid';
                Payment::markPaid($applicationId);
            }
            if ($status === 'cancelled') {
                Schedule::releaseForApplication($applicationId);
                if ($application['payment_status'] === 'paid') {
                    Payment::markRefunded($applicationId);
                }
                $update['payment_status'] = $application['payment_status'] === 'paid' ? 'refunded' : 'unpaid';
            }
            Application::updateRow($applicationId, $update);

            $titles = [
                'scheduled' => ['Съёмка назначена', 'Ваша заявка №%d на зал «%s» подтверждена. Ждём вас!'],
                'completed' => ['Съёмка завершена', 'Заявка №%d на зал «%s» завершена. Приглашаем оставить отзыв.'],
                'cancelled' => ['Отменено', 'Заявка №%d на зал «%s» отменена администратором.'],
                'new'       => ['Заявка возвращена в работу', 'Заявка №%d на зал «%s» снова ожидает подтверждения.'],
            ];
            if (isset($titles[$status])) {
                [$title, $text] = $titles[$status];
                $hall = Hall::find((int)$application['hall_id']);
                Notification::push(
                    (int)$application['user_id'],
                    $title,
                    sprintf($text, $applicationId, $hall['name'] ?? 'зал'),
                    'booking_status',
                    $applicationId
                );
            }

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw new DomainException('Не удалось изменить статус заявки.');
        }
    }

    /** Валидация входных данных бронирования. */
    private function validateInput(array $input, bool $withConflict): array
    {
        $hall = Hall::find((int)($input['hall_id'] ?? 0));
        if ($hall === null || !(int)$hall['is_active']) {
            throw new DomainException('Выбранный зал недоступен.');
        }

        $date = $this->assertDate((string)($input['shooting_date'] ?? $input['date'] ?? ''));
        if ($date < date('Y-m-d')) {
            throw new DomainException('Нельзя выбрать прошедшую дату.');
        }

        $start = $this->assertTime((string)($input['start_time'] ?? $input['start'] ?? ''));
        $hours = $this->assertHours((int)($input['duration_hours'] ?? $input['hours'] ?? 1));
        $end = PriceCalculator::endTime($start, $hours);
        $this->assertWorkday($start, $end);

        if (strtotime($date . ' ' . $start) < time()) {
            throw new DomainException('Нельзя выбрать прошедшее время.');
        }

        $optionIds = $input['option_ids'] ?? $input['options'] ?? [];
        if (!is_array($optionIds)) {
            $optionIds = $optionIds ? [(int)$optionIds] : [];
        }
        $optionIds = array_values(array_unique(array_filter(array_map('intval', $optionIds))));

        $options = [];
        foreach ($optionIds as $optionId) {
            $option = Option::find($optionId);
            if ($option === null || !(int)$option['is_active']) {
                throw new DomainException('Одна из выбранных опций недоступна.');
            }
            $options[] = $option;
        }

        $promoResult = ['promo' => null];
        $promoCode = trim((string)($input['promo_code'] ?? ''));
        if ($promoCode !== '') {
            $promoResult = PromoCode::validate($promoCode);
            if (!$promoResult['valid']) {
                throw new DomainException($promoResult['message']);
            }
        }

        if ($withConflict && Schedule::conflict((int)$hall['id'], $date, $start, $end) !== null) {
            throw new DomainException('Выбранное время уже занято. Пожалуйста, выберите другой интервал.');
        }

        return [
            'hall'           => $hall,
            'date'           => $date,
            'start'          => $start,
            'hours'          => $hours,
            'options'        => $options,
            'promo'          => $promoResult['promo'],
            'payment_method' => in_array($input['payment_method'] ?? 'cash', ['cash', 'sbp', 'card'], true)
                ? $input['payment_method'] : 'cash',
            'comment'        => trim((string)($input['comment'] ?? '')),
        ];
    }

    private function assertDate(string $date): string
    {
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
        if (!$dt || $dt->format('Y-m-d') !== $date) {
            throw new DomainException('Некорректная дата съёмки.');
        }
        return $date;
    }

    private function assertTime(string $time): string
    {
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            throw new DomainException('Некорректное время начала съёмки.');
        }
        return $time;
    }

    private function assertHours(int $hours): int
    {
        if ($hours < BOOKING_MIN_HOURS || $hours > BOOKING_MAX_HOURS) {
            throw new DomainException('Длительность съёмки — от 1 до 12 часов.');
        }
        return $hours;
    }

    private function assertWorkday(string $start, string $end): void
    {
        if ($start < BOOKING_WORKDAY_START || $end > '23:00' || $end <= $start) {
            throw new DomainException('Студия работает с 08:00 до 23:00. Проверьте время и длительность.');
        }
    }
}
