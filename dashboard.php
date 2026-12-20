<?php
declare(strict_types=1);

use App\Core\Auth;

require_once __DIR__ . '/config/bootstrap.php';

if (!Auth::check()) {
    header('Location: ' . asset('index.php'));
    exit;
}

$user = Auth::user();
$userParts = preg_split('/\s+/u', trim((string)$user['fio'])) ?: [];
$firstName = $userParts[0] ?? (string)$user['login'];

$pageSlug = 'dashboard';
$pageTitle = 'Личный кабинет — ContentLab';
$pageDescription = 'Управление бронированиями, профилем и отзывами в студии ContentLab.';
$pageScripts = ['assets/js/dashboard.js'];
$bodyClass = 'page-dashboard';

require __DIR__ . '/includes/header.php';
?>

<section class="page-head">
    <div class="container page-head-row">
        <div>
            <span class="eyebrow">Личный кабинет</span>
            <h1>Привет, <?= e($firstName) ?>!</h1>
            <p>Здесь собраны ваши брони, отзывы и настройки профиля. Статусы заявок приходят в уведомления.</p>
        </div>
        <a class="btn btn-sm" href="<?= e(asset('booking.php')) ?>">Новая заявка</a>
    </div>
</section>

<section class="container dash">
    <div class="dash-stats">
        <div class="dash-stat is-accent">
            <span>Активные брони</span>
            <strong id="statActive">—</strong>
        </div>
        <div class="dash-stat">
            <span>Завершено съёмок</span>
            <strong id="statDone">—</strong>
        </div>
        <div class="dash-stat">
            <span>Мои отзывы</span>
            <strong id="statReviews">—</strong>
        </div>
        <div class="dash-stat">
            <span>Непрочитанные</span>
            <strong id="statUnread">—</strong>
        </div>
    </div>

    <div class="tabs" id="dashTabs" role="tablist">
        <button class="tab is-active" type="button" data-tab="bookings" role="tab">Мои брони <span class="tab-count" id="countBookings">0</span></button>
        <button class="tab" type="button" data-tab="reviews" role="tab">Мои отзывы <span class="tab-count" id="countReviews">0</span></button>
        <button class="tab" type="button" data-tab="profile" role="tab">Профиль</button>
    </div>

    <div id="panel-bookings">
        <div class="booking-list" id="bookingsList">
            <div class="loading-box"><div class="spinner"></div>Загружаем ваши заявки…</div>
        </div>
    </div>

    <div id="panel-reviews" hidden>
        <div id="reviewsList">
            <div class="loading-box"><div class="spinner"></div>Загружаем ваши отзывы…</div>
        </div>
    </div>

    <div id="panel-profile" hidden>
        <div class="profile-grid">
            <div class="panel">
                <div class="profile-card-head">
                    <h2>Контактные данные</h2>
                    <p>Эти данные администратор увидит в заявке, чтобы связаться с вами.</p>
                </div>
                <form id="profileForm" novalidate>
                    <div class="form-error" id="profileError" hidden></div>
                    <label class="field">
                        <span>ФИО</span>
                        <input type="text" name="fio" value="<?= e($user['fio']) ?>" autocomplete="name" required>
                        <small class="hint">Только кириллица, пробелы и дефис</small>
                    </label>
                    <div class="field-row">
                        <label class="field">
                            <span>Телефон</span>
                            <input type="tel" name="phone" value="<?= e($user['phone']) ?>" data-phone-mask autocomplete="tel" required>
                        </label>
                        <label class="field">
                            <span>Email</span>
                            <input type="email" name="email" value="<?= e($user['email']) ?>" autocomplete="email" required>
                        </label>
                    </div>
                    <div class="profile-save">
                        <button class="btn" type="submit">Сохранить изменения</button>
                        <span class="muted" style="font-size:12.5px;">Логин <strong><?= e($user['login']) ?></strong> изменить нельзя</span>
                    </div>
                </form>
            </div>

            <div class="panel">
                <div class="profile-card-head">
                    <h2>Смена пароля</h2>
                    <p>Минимум 8 символов. После смены пароля текущая сессия останется активной.</p>
                </div>
                <form id="passwordForm" novalidate>
                    <div class="form-error" id="passwordError" hidden></div>
                    <label class="field">
                        <span>Текущий пароль</span>
                        <input type="password" name="current_password" autocomplete="current-password" required>
                    </label>
                    <label class="field">
                        <span>Новый пароль</span>
                        <input type="password" name="new_password" autocomplete="new-password" placeholder="Минимум 8 символов" required>
                    </label>
                    <label class="field">
                        <span>Повторите новый пароль</span>
                        <input type="password" name="confirm_password" autocomplete="new-password" required>
                    </label>
                    <button class="btn btn-ghost" type="submit">Изменить пароль</button>
                </form>
            </div>
        </div>
    </div>
</section>

<!-- Отзыв -->
<div class="modal" id="reviewModal" role="dialog" aria-modal="true" aria-labelledby="reviewModalTitle" hidden>
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-card modal-md">
        <button class="modal-x" type="button" data-modal-close aria-label="Закрыть">×</button>
        <div class="modal-head">
            <h2 id="reviewModalTitle">Отзыв о съёмке</h2>
            <p id="reviewModalHint">Расскажите, как прошла съёмка. Отзыв появится на сайте после проверки модератором.</p>
        </div>
        <form id="reviewForm" novalidate>
            <div class="form-error" id="reviewError" hidden></div>
            <div class="field">
                <span>Оценка <em id="reviewRatingText" style="font-style: normal; color: var(--accent);">5 из 5</em></span>
                <div class="star-picker" id="starPicker" role="group" aria-label="Оценка">
                    <button type="button" data-star="1" aria-label="1 из 5">★</button>
                    <button type="button" data-star="2" aria-label="2 из 5">★</button>
                    <button type="button" data-star="3" aria-label="3 из 5">★</button>
                    <button type="button" data-star="4" aria-label="4 из 5">★</button>
                    <button type="button" data-star="5" aria-label="5 из 5">★</button>
                </div>
            </div>
            <label class="field">
                <span>Комментарий</span>
                <textarea id="reviewComment" name="comment" maxlength="2000" placeholder="Что понравилось? Что стоит улучшить?"></textarea>
                <small class="hint"><span id="reviewCharCount">0</span> / 2000 символов</small>
            </label>
            <div class="modal-actions">
                <button class="btn btn-ghost" type="button" data-modal-close>Отмена</button>
                <button class="btn" type="submit" id="reviewSubmit">Отправить отзыв</button>
            </div>
        </form>
    </div>
</div>

<!-- Перенос съёмки -->
<div class="modal" id="rescheduleModal" role="dialog" aria-modal="true" aria-labelledby="rescheduleTitle" hidden>
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-card modal-md">
        <button class="modal-x" type="button" data-modal-close aria-label="Закрыть">×</button>
        <div class="modal-head">
            <h2 id="rescheduleTitle">Перенести съёмку</h2>
            <p>Перенос возможен не позднее чем за 24 часа до начала. Свободное время проверяется на сервере.</p>
        </div>
        <div class="reschedule-info" id="rescheduleInfo"></div>
        <form id="rescheduleForm" novalidate>
            <div class="form-error" id="rescheduleError" hidden></div>
            <div class="field-row--3 field-row">
                <label class="field">
                    <span>Новая дата</span>
                    <input type="date" id="rescheduleDate" required>
                </label>
                <label class="field">
                    <span>Начало</span>
                    <select id="rescheduleStart"></select>
                </label>
                <label class="field">
                    <span>Длительность</span>
                    <select id="rescheduleDuration"></select>
                </label>
            </div>
            <div class="reschedule-result" id="rescheduleResult">
                <span>Выберите новые дату и время</span>
            </div>
            <div class="modal-actions">
                <button class="btn btn-ghost" type="button" data-modal-close>Отмена</button>
                <button class="btn" type="submit" id="rescheduleSubmit">Перенести съёмку</button>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
