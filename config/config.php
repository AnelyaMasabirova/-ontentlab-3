<?php
/**
 * Основная конфигурация проекта ContentLab.
 * При переносе на хостинг достаточно поправить учётные данные БД.
 */
declare(strict_types=1);

define('DB_HOST', getenv('CL_DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('CL_DB_NAME') ?: 'contentlab_db');
define('DB_USER', getenv('CL_DB_USER') ?: 'root');
define('DB_PASS', getenv('CL_DB_PASS') ?: '');
define('DB_CHARSET', 'utf8mb4');

define('APP_NAME', 'ContentLab');
define('APP_ROOT', dirname(__DIR__));
define('UPLOAD_DIR', APP_ROOT . '/uploads');
define('MAX_UPLOAD_SIZE', 5 * 1024 * 1024); // 5 МБ на изображение

// Параметры расчёта стоимости (используются PriceCalculator и JS-калькулятором)
define('PRICE_WEEKEND_MULTIPLIER', 1.2);   // суббота, воскресенье
define('PRICE_EVENING_MULTIPLIER', 1.1);   // начало съёмки с 18:00
define('BOOKING_MIN_HOURS', 1);
define('BOOKING_MAX_HOURS', 12);
define('BOOKING_RESCHEDULE_HOURS', 24);    // перенос не позднее чем за 24 часа
define('BOOKING_WORKDAY_START', '08:00');
define('BOOKING_WORKDAY_END', '22:00');

date_default_timezone_set('Europe/Moscow');
