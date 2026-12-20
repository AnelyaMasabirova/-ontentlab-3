<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Models\Application;
use App\Models\Hall;
use App\Models\Option;
use App\Models\PromoCode;
use App\Models\Review;
use App\Services\AnalyticsService;
use App\Services\BookingService;
use DomainException;

final class AdminController extends BaseController
{
    /** Аналитика за период. */
    public function stats(): void
    {
        $this->requireAdmin();
        $from = (string)Request::input('from', date('Y-m-01'));
        $to = (string)Request::input('to', date('Y-m-d'));

        foreach ([$from, $to] as $date) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                Response::error('Некорректный формат даты', 422);
            }
        }
        if ($from > $to) {
            Response::error('Дата начала больше даты окончания', 422);
        }

        Response::ok((new AnalyticsService())->stats($from, $to));
    }

    /** Все заявки с фильтром по статусу. */
    public function bookings(): void
    {
        $this->requireAdmin();
        $status = (string)Request::input('status', '');
        Response::ok(Application::allForAdmin($status === '' ? null : $status));
    }

    /** Смена статуса заявки администратором. */
    public function bookingStatus(array $params): void
    {
        $this->requireAdmin();
        try {
            (new BookingService())->setStatus((int)$params[0], (string)Request::input('status', ''));
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 422);
        }
        Response::ok(Application::findDetailed((int)$params[0]), 'Статус обновлён');
    }

    /* ------------------------------ Залы ------------------------------ */

    public function halls(): void
    {
        $this->requireAdmin();
        Response::ok(Hall::allWithDetails());
    }

    public function storeHall(): void
    {
        $this->requireAdmin();
        $name = trim((string)Request::input('name', ''));
        $price = (float)Request::input('price_per_hour', 0);
        if ($name === '') {
            Response::error('Укажите название зала', 422);
        }
        if ($price <= 0) {
            Response::error('Цена часа должна быть больше нуля', 422);
        }
        $data = Request::body();
        $data['name'] = $name;
        $data['price_per_hour'] = $price;
        $id = Hall::createHall($data);
        Response::ok(Hall::findWithDetails($id), 'Зал добавлен', 201);
    }

    public function updateHall(array $params): void
    {
        $this->requireAdmin();
        $id = (int)$params[0];
        if (Hall::find($id) === null) {
            Response::error('Зал не найден', 404);
        }
        $data = Request::body();
        if (isset($data['name']) && trim((string)$data['name']) === '') {
            Response::error('Название не может быть пустым', 422);
        }
        Hall::updateHall($id, $data);
        Response::ok(Hall::findWithDetails($id), 'Зал обновлён');
    }

    public function deleteHall(array $params): void
    {
        $this->requireAdmin();
        $id = (int)$params[0];
        if (Hall::find($id) === null) {
            Response::error('Зал не найден', 404);
        }
        $used = $this->db->fetch('SELECT COUNT(*) AS c FROM applications WHERE hall_id = ?', [$id]);
        if ((int)($used['c'] ?? 0) > 0) {
            Response::error('По залу уже есть заявки — удалить его нельзя. Скройте зал, сняв галочку «Активен».', 409);
        }
        Hall::deleteHall($id);
        Response::ok(null, 'Зал удалён');
    }

    /** Загрузка фотографии в галерею зала. */
    public function uploadHallImage(array $params): void
    {
        $this->requireAdmin();
        $hallId = (int)$params[0];
        if (Hall::find($hallId) === null) {
            Response::error('Зал не найден', 404);
        }
        if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
            Response::error('Файл не загружен', 422);
        }
        $file = $_FILES['image'];
        if ((int)$file['size'] > MAX_UPLOAD_SIZE) {
            Response::error('Файл больше 5 МБ', 422);
        }
        $info = @getimagesize($file['tmp_name']);
        $allowed = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
        if ($info === false || !isset($allowed[$info[2]])) {
            Response::error('Допустимы только изображения JPG, PNG и WEBP', 422);
        }
        $filename = sprintf('hall_%d_%s.%s', $hallId, bin2hex(random_bytes(6)), $allowed[$info[2]]);
        $dir = UPLOAD_DIR . '/halls';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $filename)) {
            Response::error('Не удалось сохранить файл', 500);
        }

        $path = 'uploads/halls/' . $filename;
        Hall::addImage($hallId, $path, 0);
        Hall::updateHall($hallId, ['image_path' => $path]);
        Response::ok(['image_path' => $path], 'Фотография загружена');
    }

    public function deleteHallImage(array $params): void
    {
        $this->requireAdmin();
        $imageId = (int)$params[0];
        $image = $this->db->fetch('SELECT * FROM hall_images WHERE id = ?', [$imageId]);
        if ($image === null) {
            Response::error('Фотография не найдена', 404);
        }
        Hall::deleteImage($imageId);

        $hall = Hall::find((int)$image['hall_id']);
        if ($hall !== null && $hall['image_path'] === $image['image_path']) {
            $remaining = Hall::images((int)$hall['id']);
            Hall::updateHall((int)$hall['id'], ['image_path' => $remaining[0]['image_path'] ?? null]);
        }

        $file = APP_ROOT . '/' . $image['image_path'];
        if (is_file($file)) {
            @unlink($file);
        }
        Response::ok(null, 'Фотография удалена');
    }

    /* --------------------------- Опции и услуги --------------------------- */

    public function options(): void
    {
        $this->requireAdmin();
        Response::ok(Option::all('category, name'));
    }

    public function storeOption(): void
    {
        $this->requireAdmin();
        $name = trim((string)Request::input('name', ''));
        if ($name === '') {
            Response::error('Укажите название опции', 422);
        }
        $id = Option::createOption(Request::body());
        Response::ok(Option::find($id), 'Опция добавлена', 201);
    }

    public function updateOption(array $params): void
    {
        $this->requireAdmin();
        $id = (int)$params[0];
        if (Option::find($id) === null) {
            Response::error('Опция не найдена', 404);
        }
        Option::updateOption($id, Request::body());
        Response::ok(Option::find($id), 'Опция обновлена');
    }

    public function deleteOption(array $params): void
    {
        $this->requireAdmin();
        $id = (int)$params[0];
        $used = $this->db->fetch('SELECT COUNT(*) AS c FROM application_options WHERE option_id = ?', [$id]);
        if ((int)($used['c'] ?? 0) > 0) {
            Response::error('Опция уже используется в заявках — отключите её вместо удаления', 409);
        }
        Option::deleteOption($id);
        Response::ok(null, 'Опция удалена');
    }

    /* ----------------------------- Промокоды ----------------------------- */

    public function promos(): void
    {
        $this->requireAdmin();
        Response::ok(PromoCode::all('id DESC'));
    }

    public function storePromo(): void
    {
        $this->requireAdmin();
        $code = strtoupper(trim((string)Request::input('code', '')));
        $value = (float)Request::input('discount_value', 0);
        if ($code === '') {
            Response::error('Укажите промокод', 422);
        }
        if ($value <= 0) {
            Response::error('Размер скидки должен быть больше нуля', 422);
        }
        if (PromoCode::findByCode($code) !== null) {
            Response::error('Такой промокод уже существует', 409);
        }
        if ((string)Request::input('discount_type', 'percent') === 'percent' && $value > 100) {
            Response::error('Скидка в процентах не может превышать 100', 422);
        }
        $data = Request::body();
        $data['code'] = $code;
        $id = PromoCode::createPromo($data);
        Response::ok(PromoCode::find($id), 'Промокод создан', 201);
    }

    public function updatePromo(array $params): void
    {
        $this->requireAdmin();
        $id = (int)$params[0];
        if (PromoCode::find($id) === null) {
            Response::error('Промокод не найден', 404);
        }
        PromoCode::updatePromo($id, Request::body());
        Response::ok(PromoCode::find($id), 'Промокод обновлён');
    }

    public function deletePromo(array $params): void
    {
        $this->requireAdmin();
        PromoCode::deletePromo((int)$params[0]);
        Response::ok(null, 'Промокод удалён');
    }

    /* ------------------------------ Отзывы ------------------------------ */

    public function reviews(): void
    {
        $this->requireAdmin();
        Response::ok(Review::forAdmin());
    }

    public function moderateReview(array $params): void
    {
        $this->requireAdmin();
        $id = (int)$params[0];
        $status = (string)Request::input('status', '');
        if (!in_array($status, ['approved', 'hidden', 'pending'], true)) {
            Response::error('Недопустимый статус отзыва', 422);
        }
        if (Review::find($id) === null) {
            Response::error('Отзыв не найден', 404);
        }
        Review::setStatus($id, $status);
        Response::ok(Review::find($id), 'Статус отзыва обновлён');
    }
}
