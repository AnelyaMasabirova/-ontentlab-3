<?php
declare(strict_types=1);

use App\Core\Auth;
use App\Models\Notification;

if (!defined('APP_ROOT')) {
    require_once dirname(__DIR__) . '/config/bootstrap.php';
}

$currentUser = Auth::user();
$unreadCount = $currentUser ? Notification::unreadCount((int)$currentUser['id']) : 0;

$pageSlug = $pageSlug ?? '';
$pageTitle = $pageTitle ?? 'ContentLab — фотостудия в Москве';
$pageDescription = $pageDescription ?? 'ContentLab — три съёмочных зала, честные цены и бронирование онлайн.';
$bodyClass = $bodyClass ?? '';

$initials = 'CL';
$shortName = '';
if ($currentUser !== null) {
    $parts = preg_split('/\s+/u', trim((string)$currentUser['fio'])) ?: [];
    $initials = mb_strtoupper(mb_substr($parts[0] ?? 'U', 0, 1))
        . mb_strtoupper(mb_substr($parts[1] ?? '', 0, 1));
    $shortName = $parts[0] ?? (string)$currentUser['login'];
}

$jsUser = null;
if ($currentUser !== null) {
    $jsUser = [
        'id'     => (int)$currentUser['id'],
        'login'  => $currentUser['login'],
        'fio'    => $currentUser['fio'],
        'phone'  => $currentUser['phone'],
        'email'  => $currentUser['email'],
        'role'   => $currentUser['role'],
        'unread' => $unreadCount,
    ];
}

$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?></title>
    <meta name="description" content="<?= e($pageDescription) ?>">
    <meta name="csrf-token" content="<?= e(Auth::csrfToken()) ?>">
    <meta name="color-scheme" content="dark">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='16' fill='%230b0c0f'/%3E%3Ccircle cx='32' cy='32' r='13' fill='%23ffb84d'/%3E%3Ccircle cx='32' cy='32' r='5' fill='%230b0c0f'/%3E%3C/svg%3E">
    <link rel="stylesheet" href="<?= e(asset('assets/css/style.css')) ?>?v=2">
    <script>
        window.CL = {
            base: <?= json_encode(BASE_URL, $jsonFlags) ?>,
            api: <?= json_encode(BASE_URL . '/api', $jsonFlags) ?>,
            page: <?= json_encode($pageSlug, $jsonFlags) ?>,
            user: <?= json_encode($jsUser, $jsonFlags) ?>,
            today: <?= json_encode(date('Y-m-d'), $jsonFlags) ?>,
            nowTime: <?= json_encode(date('H:i'), $jsonFlags) ?>
        };
    </script>
</head>
<body class="<?= e($bodyClass) ?>">
<a class="skip-link" href="#main">К содержанию</a>

<header class="site-header" id="siteHeader">
    <div class="container header-inner">
        <a class="logo" href="<?= e(asset('index.php')) ?>" aria-label="ContentLab — на главную">
            <span class="logo-mark" aria-hidden="true"></span>
            <span class="logo-text">Content<em>Lab</em></span>
        </a>

        <nav class="main-nav" id="mainNav" aria-label="Основная навигация">
            <a class="nav-link <?= $pageSlug === 'home' ? 'is-active' : '' ?>" href="<?= e(asset('index.php')) ?>">Главная</a>
            <a class="nav-link" href="<?= e(asset('index.php')) ?>#halls">Залы</a>
            <a class="nav-link <?= $pageSlug === 'booking' ? 'is-active' : '' ?>" href="<?= e(asset('booking.php')) ?>">Бронирование</a>
            <a class="nav-link" href="<?= e(asset('index.php')) ?>#reviews">Отзывы</a>
            <a class="nav-link <?= $pageSlug === 'dashboard' ? 'is-active' : '' ?>" href="<?= e(asset('dashboard.php')) ?>" data-auth-only <?= $currentUser === null ? 'hidden' : '' ?>>Кабинет</a>
            <a class="nav-link <?= $pageSlug === 'admin' ? 'is-active' : '' ?>" href="<?= e(asset('admin/index.php')) ?>" data-admin-only <?= ($currentUser === null || $currentUser['role'] !== 'admin') ? 'hidden' : '' ?>>Админ</a>
        </nav>

        <div class="header-actions">
            <div class="notif" id="notif" <?= $currentUser === null ? 'hidden' : '' ?>>
                <button class="icon-btn" id="notifBtn" type="button" aria-label="Уведомления" aria-expanded="false">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M18 8a6 6 0 0 0-12 0c0 7-3 8-3 8h18s-3-1-3-8"/>
                        <path d="M13.7 21a2 2 0 0 1-3.4 0"/>
                    </svg>
                    <span class="notif-badge" id="notifBadge" <?= $unreadCount > 0 ? '' : 'hidden' ?>><?= $unreadCount > 99 ? '99+' : (int)$unreadCount ?></span>
                </button>
                <div class="notif-panel" id="notifPanel" hidden>
                    <div class="notif-panel-head">
                        <h3>Уведомления</h3>
                        <button class="btn-link" id="notifReadAll" type="button">Прочитать все</button>
                    </div>
                    <div class="notif-list" id="notifList">
                        <div class="notif-empty">Загрузка…</div>
                    </div>
                    <div class="notif-panel-foot">
                        <a href="<?= e(asset('dashboard.php')) ?>">Открыть кабинет</a>
                        <span id="notifUnreadText"></span>
                    </div>
                </div>
            </div>

            <button class="btn btn-sm btn-ghost js-guest" type="button" data-auth-open="login" <?= $currentUser !== null ? 'hidden' : '' ?>>Войти</button>

            <div class="user-menu js-auth" id="userMenuWrap" <?= $currentUser === null ? 'hidden' : '' ?>>
                <button class="user-chip" id="userChip" type="button" aria-expanded="false" aria-label="Меню пользователя">
                    <span class="avatar" id="userAvatar"><?= e($initials) ?></span>
                    <span class="user-chip-name" id="userName"><?= e($shortName) ?></span>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="m6 9 6 6 6-6"/>
                    </svg>
                </button>
                <div class="user-dropdown" id="userDropdown" hidden>
                    <div class="user-dropdown-head">
                        <strong id="userDropdownName"><?= e($currentUser['fio'] ?? '') ?></strong>
                        <span id="userDropdownEmail"><?= e($currentUser['email'] ?? '') ?></span>
                    </div>
                    <a class="menu-item" href="<?= e(asset('dashboard.php')) ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        Личный кабинет
                    </a>
                    <a class="menu-item" href="<?= e(asset('dashboard.php')) ?>#reviews">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                        Мои отзывы
                    </a>
                    <a class="menu-item" href="<?= e(asset('admin/index.php')) ?>" data-admin-only <?= ($currentUser === null || $currentUser['role'] !== 'admin') ? 'hidden' : '' ?>>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z"/><path d="M9 12l2 2 4-4"/></svg>
                        Админ-панель
                    </a>
                    <button class="menu-item danger" type="button" data-logout>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></svg>
                        Выйти
                    </button>
                </div>
            </div>

            <button class="nav-toggle" id="navToggle" type="button" aria-label="Открыть меню" aria-expanded="false"><span></span></button>
        </div>
    </div>
</header>

<main id="main">
