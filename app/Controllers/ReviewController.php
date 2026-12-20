<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Models\Application;
use App\Models\Review;

final class ReviewController extends BaseController
{
    /** Одобренные отзывы (главная страница). */
    public function index(): void
    {
        $limit = max(1, min(24, (int)Request::input('limit', 6)));
        $reviews = Review::approved($limit);
        Response::ok($reviews);
    }

    /** Отзывы текущего пользователя. */
    public function mine(): void
    {
        $user = $this->requireAuth();
        Response::ok(Review::byUser((int)$user['id']));
    }

    public function store(): void
    {
        $user = $this->requireAuth();
        $applicationId = (int)Request::input('application_id', 0);
        $rating = (int)Request::input('rating', 0);
        $comment = trim((string)Request::input('comment', ''));

        if ($rating < 1 || $rating > 5) {
            Response::error('Оценка должна быть от 1 до 5', 422);
        }
        if (mb_strlen($comment) > 2000) {
            Response::error('Комментарий слишком длинный', 422);
        }

        $application = Application::find($applicationId);
        if ($application === null || (int)$application['user_id'] !== (int)$user['id']) {
            Response::error('Заявка не найдена', 404);
        }
        if ($application['status'] !== 'completed') {
            Response::error('Отзыв можно оставить только к завершённой съёмке', 422);
        }
        $existing = $this->db->fetch('SELECT id FROM reviews WHERE application_id = ?', [$applicationId]);
        if ($existing !== null) {
            Response::error('Отзыв к этой заявке уже оставлен', 409);
        }

        $id = Review::createReview(
            $applicationId,
            (int)$user['id'],
            (int)$application['hall_id'],
            $rating,
            $comment
        );
        Response::ok(Review::find($id), 'Спасибо! Отзыв отправлен на модерацию.', 201);
    }

    public function update(array $params): void
    {
        $user = $this->requireAuth();
        $review = Review::find((int)$params[0]);
        if ($review === null || (int)$review['user_id'] !== (int)$user['id']) {
            Response::error('Отзыв не найден', 404);
        }
        $rating = (int)Request::input('rating', (int)$review['rating']);
        $comment = trim((string)Request::input('comment', (string)$review['comment']));
        if ($rating < 1 || $rating > 5) {
            Response::error('Оценка должна быть от 1 до 5', 422);
        }
        Review::updateReview((int)$review['id'], $rating, $comment);
        Response::ok(Review::find((int)$review['id']), 'Отзыв обновлён и отправлен на модерацию');
    }

    public function destroy(array $params): void
    {
        $user = $this->requireAuth();
        $review = Review::find((int)$params[0]);
        if ($review === null || (int)$review['user_id'] !== (int)$user['id']) {
            Response::error('Отзыв не найден', 404);
        }
        Review::deleteReview((int)$review['id']);
        Response::ok(null, 'Отзыв удалён');
    }
}
