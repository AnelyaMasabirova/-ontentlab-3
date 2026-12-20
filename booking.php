<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';

$pageSlug = 'booking';
$pageTitle = 'Бронирование зала — ContentLab';
$pageDescription = 'Выберите зал, дату и время съёмки: календарь свободных слотов, расчёт стоимости онлайн и бронирование в пару кликов.';
$pageScripts = ['assets/js/booking.js'];
$bodyClass = 'page-booking';
$isAuthed = App\Core\Auth::check();

require __DIR__ . '/includes/header.php';
?>

<section class="page-head">
    <div class="container page-head-row">
        <div>
            <span class="eyebrow">Онлайн-бронирование</span>
            <h1>Соберите свою съёмку</h1>
            <p>Выберите зал и свободный слот, добавьте оборудование — стоимость пересчитается на лету, а заявка сразу появится в кабинете.</p>
        </div>
        <a class="btn btn-ghost btn-sm" href="<?= e(asset('dashboard.php')) ?>">Мои заявки</a>
    </div>
</section>

<section class="container booking-layout">
    <div class="booking-main">

        <div class="panel">
            <div class="panel-head">
                <div>
                    <h2>1. Выберите зал</h2>
                    <p>Цена указана за час аренды без дополнительных опций.</p>
                </div>
            </div>
            <div class="hall-picks" id="hallPicks">
                <div class="loading-box" style="grid-column: 1 / -1;"><div class="spinner"></div>Загружаем залы…</div>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head">
                <div>
                    <h2>2. Дата и время</h2>
                    <p>Слоты, отмеченные штриховкой, уже заняты. Студия работает с 08:00 до 23:00.</p>
                </div>
                <div id="hallRate" class="muted" style="font-size:13px; text-align:right;"></div>
            </div>

            <div class="date-strip" id="dateStrip" aria-label="Ближайшие даты"></div>

            <div class="date-row">
                <span class="muted" style="font-size:13px;">Можно выбрать дату в пределах 45 дней:</span>
                <label class="field">
                    <span>Дата съёмки</span>
                    <input type="date" id="bookingDate">
                </label>
            </div>

            <div class="slot-head">
                <h3>Свободные слоты</h3>
                <span id="slotHint"></span>
            </div>
            <div class="slot-grid" id="slotGrid"></div>
            <div class="slot-empty" id="slotEmpty" hidden></div>
            <div class="slot-legend">
                <span><i class="legend-dot free"></i>Свободно</span>
                <span><i class="legend-dot busy"></i>Занято</span>
                <span><i class="legend-dot selected"></i>Выбрано</span>
            </div>

            <div class="duration-block">
                <div class="duration-top">
                    <div>
                        <strong>Длительность съёмки</strong>
                        <div class="muted" style="font-size:12.5px; margin-top:3px;">Чем дольше съёмка, тем выгоднее час</div>
                    </div>
                    <div class="duration-value"><span id="durationValue">2</span><small>ч</small></div>
                </div>
                <input class="range" type="range" id="durationRange" min="1" max="12" step="1" value="2" aria-label="Длительность съёмки в часах">
                <div class="duration-meta">
                    <span>1 час</span>
                    <span id="durationRangeHint">до 12 часов</span>
                </div>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head">
                <div>
                    <h2>3. Оборудование и услуги</h2>
                    <p>Базовый комплект уже входит в стоимость аренды.</p>
                </div>
            </div>
            <div class="option-grid" id="optionGrid"></div>

            <div class="duration-block">
                <div class="panel-head" style="margin-bottom: 12px;">
                    <div>
                        <h2 style="font-size:22px;">Промокод</h2>
                        <p>Скидка применится к итоговой сумме заказа.</p>
                    </div>
                </div>
                <div class="promo-row">
                    <input class="input" id="promoInput" type="text" placeholder="Например, CONTENT10" autocomplete="off" aria-label="Промокод">
                    <button class="btn btn-ghost" id="promoApply" type="button">Применить</button>
                </div>
                <div class="promo-status" id="promoStatus">Промокод можно ввести один раз — до отправки заявки.</div>
            </div>
        </div>

        <div class="panel" id="payment">
            <div class="panel-head">
                <div>
                    <h2>4. Оплата и комментарий</h2>
                    <p>Оплата проходит в студии. Способ поможет администратору подготовиться к съёмке.</p>
                </div>
            </div>
            <div class="pay-grid" role="radiogroup" aria-label="Способ оплаты">
                <label class="pay-option">
                    <input type="radio" name="payment_method" value="cash" checked>
                    <span>Наличные</span>
                </label>
                <label class="pay-option">
                    <input type="radio" name="payment_method" value="card">
                    <span>Карта</span>
                </label>
                <label class="pay-option">
                    <input type="radio" name="payment_method" value="sbp">
                    <span>СБП</span>
                </label>
            </div>
            <label class="field" style="margin-top:16px; margin-bottom:0;">
                <span>Комментарий к съёмке (необязательно)</span>
                <textarea id="bookingComment" maxlength="500" placeholder="Например: нужна помощь со светом, съёмка для портфолио"></textarea>
            </label>
        </div>

        <div class="panel" id="rules">
            <div class="panel-head">
                <div>
                    <h2>Правила зала</h2>
                    <p id="rulesHallName">Выберите зал, чтобы увидеть его правила.</p>
                </div>
            </div>
            <p class="muted" id="rulesText" style="font-size:14px; line-height:1.7;">—</p>
            <div class="duration-block">
                <h3 style="font-size:16px;">Базовое оборудование</h3>
                <p class="muted" id="baseEquipment" style="margin-top:8px; font-size:14px; line-height:1.7;">—</p>
            </div>
        </div>
    </div>

    <aside class="booking-aside">
        <div class="guest-banner" id="guestBanner" <?= $isAuthed ? 'hidden' : '' ?>>
            <span>Вы не авторизованы. Войдите, чтобы отправить заявку.</span>
            <button class="btn btn-sm" type="button" data-auth-open="login">Войти</button>
        </div>

        <div class="card summary" id="summary">
            <div class="summary-title">
                <h2>Ваша заявка</h2>
            </div>

            <div class="summary-hall" id="summaryHall">
                <div>
                    <strong>Зал не выбран</strong>
                    <span>Выберите зал, дату и время</span>
                </div>
            </div>

            <div class="summary-lines" id="summaryLines">
                <div class="summary-line"><span>Здесь появится расчёт стоимости</span></div>
            </div>

            <div class="summary-total">
                <span>Итого</span>
                <strong id="summaryTotal">—</strong>
            </div>

            <div class="summary-note" id="summaryNote">Стоимость пересчитается автоматически.</div>

            <button class="btn btn-block btn-lg" id="submitBooking" type="button" disabled>Отправить заявку</button>
            <p class="form-note">После отправки заявка получит статус «Новая». Администратор подтвердит съёмку, а вы получите уведомление.</p>
        </div>
    </aside>
</section>

<div class="modal" id="bookingSuccess" role="dialog" aria-modal="true" aria-labelledby="successTitle" hidden>
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-card modal-sm booking-success">
        <button class="modal-x" type="button" data-modal-close aria-label="Закрыть">×</button>
        <div class="success-mark" aria-hidden="true">✓</div>
        <h2 id="successTitle">Заявка №<span id="successId">—</span> создана</h2>
        <p>Администратор проверит заявку и подтвердит съёмку. Уведомление о смене статуса появится в колокольчике.</p>
        <div class="success-recap" id="successRecap"></div>
        <div class="modal-actions" style="justify-content: center;">
            <a class="btn btn-ghost btn-sm" href="<?= e(asset('dashboard.php')) ?>">В личный кабинет</a>
            <button class="btn btn-sm" id="successMore" type="button">Забронировать ещё</button>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
