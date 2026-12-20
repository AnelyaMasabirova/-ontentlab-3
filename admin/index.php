<?php
declare(strict_types=1);

use App\Core\Auth;

require_once dirname(__DIR__) . '/config/bootstrap.php';

if (!Auth::check()) {
    header('Location: ' . asset('index.php'));
    exit;
}
if (!Auth::isAdmin()) {
    header('Location: ' . asset('dashboard.php'));
    exit;
}

$pageSlug = 'admin';
$pageTitle = 'Админ-панель — ContentLab';
$pageDescription = 'Управление залами, заявками, промокодами и отзывами студии ContentLab.';
$pageScripts = ['assets/js/admin.js'];
$bodyClass = 'page-admin';

require dirname(__DIR__) . '/includes/header.php';
?>

<section class="page-head" style="padding-bottom: 26px;">
    <div class="container page-head-row">
        <div>
            <span class="eyebrow">Администрирование</span>
            <h1>Панель управления</h1>
            <p>Заявки, залы, фотографии, оборудование, промокоды и модерация отзывов — в одном месте.</p>
        </div>
        <a class="btn btn-ghost btn-sm" href="<?= e(asset('index.php')) ?>">На сайт</a>
    </div>
</section>

<section class="container admin-page">
    <div class="admin-shell">
        <aside class="admin-side">
            <div class="admin-side-label">Разделы</div>
            <nav class="admin-nav" aria-label="Разделы админ-панели">
                <button class="admin-tab is-active" type="button" data-admin-tab="dashboard">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3v18h18"/><path d="m7 14 4-4 4 4 4-6"/></svg>
                    Дашборд
                </button>
                <button class="admin-tab" type="button" data-admin-tab="bookings">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                    Заявки
                    <span class="admin-tab-badge" id="badgeBookings" hidden>0</span>
                </button>
                <button class="admin-tab" type="button" data-admin-tab="halls">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg>
                    Залы
                </button>
                <button class="admin-tab" type="button" data-admin-tab="options">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2v4M12 18v4M4.9 4.9l2.8 2.8M16.3 16.3l2.8 2.8M2 12h4M18 12h4M4.9 19.1l2.8-2.8M16.3 7.7l2.8-2.8"/><circle cx="12" cy="12" r="3"/></svg>
                    Опции
                </button>
                <button class="admin-tab" type="button" data-admin-tab="promos">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.6 13.4 11 3.8A2 2 0 0 0 9.6 3H4a1 1 0 0 0-1 1v5.6a2 2 0 0 0 .6 1.4l9.6 9.6a2 2 0 0 0 2.8 0l4.6-4.6a2 2 0 0 0 0-2.8z"/><circle cx="7.5" cy="7.5" r="1.2"/></svg>
                    Промокоды
                </button>
                <button class="admin-tab" type="button" data-admin-tab="reviews">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                    Отзывы
                    <span class="admin-tab-badge" id="badgeReviews" hidden>0</span>
                </button>
            </nav>
        </aside>

        <div class="admin-main">

            <!-- Дашборд -->
            <section class="admin-section" id="admin-dashboard" data-admin-panel="dashboard">
                <div class="admin-section-head">
                    <div>
                        <h2>Дашборд</h2>
                        <p>Выручка, заявки и загруженность залов за выбранный период</p>
                    </div>
                </div>

                <div class="filter-bar">
                    <label class="field-inline">
                        С даты
                        <input type="date" id="statsFrom">
                    </label>
                    <label class="field-inline">
                        По дату
                        <input type="date" id="statsTo">
                    </label>
                    <button class="btn btn-sm" type="button" id="statsApply">Показать</button>
                    <div class="preset-row" id="statsPresets">
                        <button class="preset-chip" type="button" data-preset="7">7 дней</button>
                        <button class="preset-chip" type="button" data-preset="30">30 дней</button>
                        <button class="preset-chip is-active" type="button" data-preset="month">Этот месяц</button>
                        <button class="preset-chip" type="button" data-preset="prev">Прошлый месяц</button>
                    </div>
                </div>

                <div class="kpi-grid" id="kpiGrid">
                    <div class="loading-box" style="grid-column: 1 / -1;"><div class="spinner"></div>Считаем показатели…</div>
                </div>

                <div class="admin-grid admin-grid--2">
                    <div class="panel">
                        <div class="panel-head">
                            <div>
                                <h3>Выручка по периодам</h3>
                                <p id="revenueHint">—</p>
                            </div>
                        </div>
                        <div class="chart-wrap" id="revenueChart"></div>
                    </div>
                    <div class="panel">
                        <div class="panel-head">
                            <div>
                                <h3>Статусы заявок</h3>
                                <p>Распределение за период</p>
                            </div>
                        </div>
                        <div class="status-bars" id="statusBars"></div>
                        <div class="top-option" id="topOption"></div>
                    </div>
                </div>

                <div class="panel">
                    <div class="panel-head">
                        <div>
                            <h3>Загруженность залов</h3>
                            <p>Доля занятых часов от доступного фонда: 15 часов в день на каждый зал</p>
                        </div>
                    </div>
                    <div class="load-list" id="hallLoad"></div>
                </div>
            </section>

            <!-- Заявки -->
            <section class="admin-section" id="admin-bookings" data-admin-panel="bookings" hidden>
                <div class="admin-section-head">
                    <div>
                        <h2>Заявки</h2>
                        <p>Смена статуса сразу отправляет клиенту уведомление</p>
                    </div>
                </div>

                <div class="filter-bar">
                    <label class="field-inline">
                        Статус
                        <select id="bookingsStatusFilter">
                            <option value="">Все статусы</option>
                            <option value="new">Новые</option>
                            <option value="scheduled">Назначенные</option>
                            <option value="completed">Завершённые</option>
                            <option value="cancelled">Отменённые</option>
                        </select>
                    </label>
                    <button class="btn btn-sm btn-ghost" type="button" id="bookingsRefresh">Обновить</button>
                </div>

                <div class="table-wrap" id="adminBookings">
                    <div class="loading-box"><div class="spinner"></div>Загружаем заявки…</div>
                </div>
            </section>

            <!-- Залы -->
            <section class="admin-section" id="admin-halls" data-admin-panel="halls" hidden>
                <div class="admin-section-head">
                    <div>
                        <h2>Залы и фотографии</h2>
                        <p>Загружайте до 5 МБ на фото: JPG, PNG или WEBP. Последнее загруженное фото становится обложкой</p>
                    </div>
                    <div class="head-actions">
                        <button class="btn btn-sm" type="button" id="addHallBtn">Добавить зал</button>
                    </div>
                </div>

                <div class="admin-halls" id="adminHalls">
                    <div class="loading-box" style="grid-column: 1 / -1;"><div class="spinner"></div>Загружаем залы…</div>
                </div>
                <input type="file" id="hallPhotoInput" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" hidden>
            </section>

            <!-- Опции -->
            <section class="admin-section" id="admin-options" data-admin-panel="options" hidden>
                <div class="admin-section-head">
                    <div>
                        <h2>Оборудование и услуги</h2>
                        <p>Опции, которые клиент может добавить к бронированию</p>
                    </div>
                    <div class="head-actions">
                        <button class="btn btn-sm" type="button" id="addOptionBtn">Добавить опцию</button>
                    </div>
                </div>
                <div class="table-wrap" id="adminOptions">
                    <div class="loading-box"><div class="spinner"></div>Загружаем опции…</div>
                </div>
            </section>

            <!-- Промокоды -->
            <section class="admin-section" id="admin-promos" data-admin-panel="promos" hidden>
                <div class="admin-section-head">
                    <div>
                        <h2>Промокоды</h2>
                        <p>Процентные и фиксированные скидки с ограничением срока и количества использований</p>
                    </div>
                    <div class="head-actions">
                        <button class="btn btn-sm" type="button" id="addPromoBtn">Новый промокод</button>
                    </div>
                </div>
                <div class="table-wrap" id="adminPromos">
                    <div class="loading-box"><div class="spinner"></div>Загружаем промокоды…</div>
                </div>
            </section>

            <!-- Отзывы -->
            <section class="admin-section" id="admin-reviews" data-admin-panel="reviews" hidden>
                <div class="admin-section-head">
                    <div>
                        <h2>Модерация отзывов</h2>
                        <p>На сайте показываются только одобренные отзывы</p>
                    </div>
                    <div class="preset-row" id="reviewFilters">
                        <button class="preset-chip is-active" type="button" data-review-filter="all">Все</button>
                        <button class="preset-chip" type="button" data-review-filter="pending">На модерации</button>
                        <button class="preset-chip" type="button" data-review-filter="approved">Одобренные</button>
                        <button class="preset-chip" type="button" data-review-filter="hidden">Скрытые</button>
                    </div>
                </div>
                <div class="mod-reviews" id="adminReviews">
                    <div class="loading-box"><div class="spinner"></div>Загружаем отзывы…</div>
                </div>
            </section>

        </div>
    </div>
</section>

<!-- Модалка зала -->
<div class="modal" id="hallModal" role="dialog" aria-modal="true" aria-labelledby="hallModalTitle" hidden>
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-card modal-md">
        <button class="modal-x" type="button" data-modal-close aria-label="Закрыть">×</button>
        <div class="modal-head">
            <h2 id="hallModalTitle">Новый зал</h2>
            <p>Фотографии можно загрузить после сохранения зала.</p>
        </div>
        <form id="hallForm" novalidate>
            <div class="form-error" id="hallError" hidden></div>
            <input type="hidden" id="hallId">
            <div class="form-grid">
                <label class="field field--full">
                    <span>Название</span>
                    <input type="text" id="hallName" required placeholder="Например, «Белый циклорама»">
                </label>
                <label class="field">
                    <span>Цена за час, ₽</span>
                    <input type="number" id="hallPrice" min="1" step="50" required>
                </label>
                <label class="field">
                    <span>Площадь, м²</span>
                    <input type="number" id="hallArea" min="1" step="0.5">
                </label>
                <label class="field">
                    <span>Высота потолков, м</span>
                    <input type="number" id="hallCeiling" min="1" step="0.1">
                </label>
                <label class="field" style="justify-content: flex-end;">
                    <span>Статус</span>
                    <span class="switch" style="height:46px;">
                        <input type="checkbox" id="hallActive" checked>
                        <span class="switch-track"></span>
                        <span>Зал активен и доступен для брони</span>
                    </span>
                </label>
                <label class="field field--full">
                    <span>Описание</span>
                    <textarea id="hallDescription" placeholder="Чем зал отличается и для каких съёмок подходит"></textarea>
                </label>
                <label class="field field--full">
                    <span>Правила</span>
                    <textarea id="hallRules" placeholder="Что можно и нельзя делать в зале"></textarea>
                </label>
                <label class="field field--full">
                    <span>Базовое оборудование</span>
                    <textarea id="hallEquipment" placeholder="Свет, штативы, фоны — что уже входит"></textarea>
                </label>
            </div>
            <div class="modal-actions">
                <button class="btn btn-ghost" type="button" data-modal-close>Отмена</button>
                <button class="btn" type="submit" id="hallSubmit">Сохранить зал</button>
            </div>
        </form>
    </div>
</div>

<!-- Модалка опции -->
<div class="modal" id="optionModal" role="dialog" aria-modal="true" aria-labelledby="optionModalTitle" hidden>
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-card modal-md">
        <button class="modal-x" type="button" data-modal-close aria-label="Закрыть">×</button>
        <div class="modal-head">
            <h2 id="optionModalTitle">Новая опция</h2>
            <p>Цена опции добавляется к заказу один раз, независимо от длительности.</p>
        </div>
        <form id="optionForm" novalidate>
            <div class="form-error" id="optionError" hidden></div>
            <input type="hidden" id="optionId">
            <div class="form-grid">
                <label class="field field--full">
                    <span>Название</span>
                    <input type="text" id="optionName" required placeholder="Например, «Дополнительный свет»">
                </label>
                <label class="field">
                    <span>Категория</span>
                    <select id="optionCategory">
                        <option value="equipment">Оборудование</option>
                        <option value="service">Услуга</option>
                    </select>
                </label>
                <label class="field">
                    <span>Цена, ₽</span>
                    <input type="number" id="optionPrice" min="0" step="50" required>
                </label>
                <label class="field field--full">
                    <span>Описание</span>
                    <input type="text" id="optionDescription" maxlength="255" placeholder="Коротко, что входит">
                </label>
                <label class="field field--full">
                    <span>Статус</span>
                    <span class="switch">
                        <input type="checkbox" id="optionActive" checked>
                        <span class="switch-track"></span>
                        <span>Опция доступна для выбора</span>
                    </span>
                </label>
            </div>
            <div class="modal-actions">
                <button class="btn btn-ghost" type="button" data-modal-close>Отмена</button>
                <button class="btn" type="submit" id="optionSubmit">Сохранить опцию</button>
            </div>
        </form>
    </div>
</div>

<!-- Модалка промокода -->
<div class="modal" id="promoModal" role="dialog" aria-modal="true" aria-labelledby="promoModalTitle" hidden>
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-card modal-md">
        <button class="modal-x" type="button" data-modal-close aria-label="Закрыть">×</button>
        <div class="modal-head">
            <h2 id="promoModalTitle">Новый промокод</h2>
            <p>Код всегда сохраняется заглавными буквами.</p>
        </div>
        <form id="promoForm" novalidate>
            <div class="form-error" id="promoError" hidden></div>
            <input type="hidden" id="promoId">
            <div class="form-grid">
                <label class="field field--full">
                    <span>Код</span>
                    <input type="text" id="promoCode" required placeholder="CONTENT10" style="text-transform: uppercase;">
                </label>
                <label class="field">
                    <span>Тип скидки</span>
                    <select id="promoType">
                        <option value="percent">Процент</option>
                        <option value="fixed">Фиксированная сумма, ₽</option>
                    </select>
                </label>
                <label class="field">
                    <span>Размер скидки</span>
                    <input type="number" id="promoValue" min="1" step="1" required>
                </label>
                <label class="field">
                    <span>Действует с</span>
                    <input type="date" id="promoFrom">
                </label>
                <label class="field">
                    <span>Действует до</span>
                    <input type="date" id="promoUntil">
                </label>
                <label class="field">
                    <span>Лимит использований</span>
                    <input type="number" id="promoLimit" min="1" step="1" placeholder="Без лимита">
                </label>
                <label class="field" style="justify-content: flex-end;">
                    <span>Статус</span>
                    <span class="switch" style="height:46px;">
                        <input type="checkbox" id="promoActive" checked>
                        <span class="switch-track"></span>
                        <span>Промокод активен</span>
                    </span>
                </label>
            </div>
            <div class="modal-actions">
                <button class="btn btn-ghost" type="button" data-modal-close>Отмена</button>
                <button class="btn" type="submit" id="promoSubmit">Сохранить промокод</button>
            </div>
        </form>
    </div>
</div>

<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
