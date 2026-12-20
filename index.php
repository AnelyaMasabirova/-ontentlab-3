<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';

$pageSlug = 'home';
$pageTitle = 'ContentLab — фотостудия с онлайн-бронированием';
$pageDescription = 'Три съёмочных зала, оборудование и услуги, прозрачные цены и бронирование онлайн за пару минут.';
$pageScripts = ['assets/js/index.js'];

require __DIR__ . '/includes/header.php';
?>

<section class="hero">
    <div class="container hero-grid">
        <div class="hero-copy-block">
            <span class="eyebrow">Фотостудия · Москва</span>
            <h1 class="hero-title">Свет, который<br>работает <em>на вас</em></h1>
            <p class="hero-copy">
                Три зала с характером, профессиональное оборудование и бронирование без звонков
                и переписок. Выберите дату, соберите смету и приходите снимать.
            </p>
            <div class="hero-actions">
                <a class="btn btn-lg" href="<?= e(asset('booking.php')) ?>">Забронировать зал</a>
                <a class="btn btn-lg btn-ghost" href="#halls">Смотреть залы</a>
            </div>
            <div class="hero-stats">
                <div class="hero-stat">
                    <strong id="statHalls">3</strong>
                    <span>съёмочных зала</span>
                </div>
                <div class="hero-stat">
                    <strong>15</strong>
                    <span>часов работы в день</span>
                </div>
                <div class="hero-stat">
                    <strong id="statRating">4.8</strong>
                    <span>средняя оценка</span>
                </div>
            </div>
        </div>

        <div class="hero-visual">
            <div class="hero-frame" aria-hidden="true"></div>
            <div class="hero-media">
                <img src="<?= e(asset('uploads/halls/cyclorama.jpg')) ?>" alt="Съёмочный зал «Циклорама»" width="480" height="320">
            </div>
            <div class="float-chip float-chip--top">
                <span class="float-chip-mark" aria-hidden="true">◆</span>
                <span>
                    <strong>от 2 000 ₽ / час</strong>
                    <span>честная цена без скрытых доплат</span>
                </span>
            </div>
            <div class="float-chip float-chip--bottom">
                <span class="float-chip-mark" aria-hidden="true">✦</span>
                <span>
                    <strong>Свободные слоты</strong>
                    <span>видны в календаре онлайн</span>
                </span>
            </div>
        </div>
    </div>
</section>

<section class="section" id="halls">
    <div class="container">
        <div class="section-head">
            <div>
                <span class="eyebrow">Пространство</span>
                <h2>Три зала — три настроения</h2>
            </div>
            <p>От белого циклорамы до неоновой темноты. В каждом зале — базовый свет, штативы и готовые сценарии.</p>
        </div>
        <div class="hall-grid" id="hallGrid">
            <div class="loading-box" style="grid-column: 1 / -1;"><div class="spinner"></div>Загружаем залы…</div>
        </div>
    </div>
</section>

<section class="section" style="padding-top: 0;">
    <div class="container">
        <div class="section-head">
            <div>
                <span class="eyebrow">Процесс</span>
                <h2>От идеи до кадра — три шага</h2>
            </div>
        </div>
        <div class="steps">
            <article class="step">
                <div class="step-num">01</div>
                <h3>Выберите зал и время</h3>
                <p>В календаре видно, какие часы свободны. Достаточно кликнуть по подходящему слоту и указать длительность — от 1 до 12 часов.</p>
            </article>
            <article class="step">
                <div class="step-num">02</div>
                <h3>Соберите смету</h3>
                <p>Добавьте оборудование, услуги и промокод. Стоимость пересчитывается на лету с учётом выходных, вечера и длительности съёмки.</p>
            </article>
            <article class="step">
                <div class="step-num">03</div>
                <h3>Получите подтверждение</h3>
                <p>Администратор назначает съёмку, а вы следите за статусом заявки в личном кабинете и в уведомлениях.</p>
            </article>
        </div>
    </div>
</section>

<section class="section" id="options" style="padding-top: 0;">
    <div class="container options-layout">
        <div class="options-lead">
            <span class="eyebrow">Оборудование и услуги</span>
            <h2 class="display" style="font-size: clamp(32px, 4vw, 50px); margin-top: 14px;">Всё, что нужно<br>для съёмки</h2>
            <p>Базовый комплект уже включён в аренду. Дополнительные опции можно добавить при бронировании — цена сразу появится в смете.</p>
            <div class="hero-actions">
                <a class="btn" href="<?= e(asset('booking.php')) ?>">Собрать смету</a>
            </div>
        </div>
        <div class="option-list" id="optionsList">
            <div class="loading-box" style="grid-column: 1 / -1;"><div class="spinner"></div>Загружаем опции…</div>
        </div>
    </div>
</section>

<section class="section" id="reviews" style="padding-top: 0;">
    <div class="container">
        <div class="section-head">
            <div>
                <span class="eyebrow">Отзывы</span>
                <h2>Что говорят фотографы</h2>
            </div>
            <p>Здесь только отзывы, прошедшие модерацию. Оставить свой можно в личном кабинете после завершённой съёмки.</p>
        </div>
        <div class="reviews-grid" id="reviewsGrid">
            <div class="loading-box" style="grid-column: 1 / -1;"><div class="spinner"></div>Загружаем отзывы…</div>
        </div>
    </div>
</section>

<section class="section" style="padding-top: 0;">
    <div class="container">
        <div class="cta-band">
            <div>
                <span class="eyebrow">Готовы снимать?</span>
                <h2 style="margin-top: 14px;">Свободные часы разбирают быстро</h2>
                <p>Забронируйте зал онлайн: выберите дату и время, а мы подтвердим заявку и пришлём уведомление.</p>
            </div>
            <a class="btn btn-lg btn-light" href="<?= e(asset('booking.php')) ?>">Выбрать время</a>
        </div>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
