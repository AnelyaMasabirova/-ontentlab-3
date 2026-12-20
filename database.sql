-- ============================================================
--  ContentLab — база данных v2 (задание № 2)
--  Импортировать в пустую базу contentlab_db
-- ============================================================

CREATE DATABASE IF NOT EXISTS `contentlab_db`
    DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `contentlab_db`;

SET NAMES utf8mb4;
SET time_zone = '+03:00';

-- ------------------------------------------------------------
--  Пользователи
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `payments`;
DROP TABLE IF EXISTS `reviews`;
DROP TABLE IF EXISTS `schedules`;
DROP TABLE IF EXISTS `application_options`;
DROP TABLE IF EXISTS `applications`;
DROP TABLE IF EXISTS `promo_codes`;
DROP TABLE IF EXISTS `options`;
DROP TABLE IF EXISTS `hall_images`;
DROP TABLE IF EXISTS `halls`;
DROP TABLE IF EXISTS `users`;

CREATE TABLE `users` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `login`         VARCHAR(50)  NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `fio`           VARCHAR(150) NOT NULL,
    `phone`         VARCHAR(30)  NOT NULL,
    `email`         VARCHAR(150) NOT NULL,
    `role`          ENUM('user','admin') NOT NULL DEFAULT 'user',
    `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_login` (`login`),
    UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
--  Залы и галерея залов
-- ------------------------------------------------------------
CREATE TABLE `halls` (
    `id`             INT UNSIGNED   NOT NULL AUTO_INCREMENT,
    `name`           VARCHAR(150)   NOT NULL,
    `description`    TEXT           NULL,
    `area`           DECIMAL(6,1)   NOT NULL DEFAULT 0,
    `ceiling_height` DECIMAL(4,1)   NOT NULL DEFAULT 0,
    `rules`          TEXT           NULL,
    `base_equipment` TEXT           NULL,
    `price_per_hour` DECIMAL(10,2)  NOT NULL DEFAULT 0,
    `image_path`     VARCHAR(255)   NULL,
    `is_active`      TINYINT(1)     NOT NULL DEFAULT 1,
    `created_at`     DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `hall_images` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `hall_id`    INT UNSIGNED NOT NULL,
    `image_path` VARCHAR(255) NOT NULL,
    `sort_order` INT NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_hall_images_hall` (`hall_id`),
    CONSTRAINT `fk_hall_images_hall` FOREIGN KEY (`hall_id`)
        REFERENCES `halls` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
--  Дополнительное оборудование и услуги
-- ------------------------------------------------------------
CREATE TABLE `options` (
    `id`          INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `name`        VARCHAR(150)  NOT NULL,
    `description` VARCHAR(255)  NULL,
    `category`    ENUM('equipment','service') NOT NULL DEFAULT 'equipment',
    `price`       DECIMAL(10,2) NOT NULL DEFAULT 0,
    `is_active`   TINYINT(1)    NOT NULL DEFAULT 1,
    `created_at`  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
--  Промокоды
-- ------------------------------------------------------------
CREATE TABLE `promo_codes` (
    `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `code`           VARCHAR(50)   NOT NULL,
    `discount_type`  ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
    `discount_value` DECIMAL(10,2) NOT NULL DEFAULT 0,
    `valid_from`     DATE          NULL,
    `valid_until`    DATE          NULL,
    `usage_limit`    INT           NULL,
    `used_count`     INT           NOT NULL DEFAULT 0,
    `is_active`      TINYINT(1)    NOT NULL DEFAULT 1,
    `created_at`     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_promo_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
--  Заявки на съёмку
-- ------------------------------------------------------------
CREATE TABLE `applications` (
    `id`               INT UNSIGNED   NOT NULL AUTO_INCREMENT,
    `user_id`          INT UNSIGNED   NOT NULL,
    `hall_id`          INT UNSIGNED   NOT NULL,
    `shooting_date`    DATE           NOT NULL,
    `start_time`       TIME           NOT NULL,
    `duration_hours`   TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `end_time`         TIME           NOT NULL,
    `status`           ENUM('new','scheduled','completed','cancelled') NOT NULL DEFAULT 'new',
    `base_price`       DECIMAL(10,2)  NOT NULL DEFAULT 0,
    `options_price`    DECIMAL(10,2)  NOT NULL DEFAULT 0,
    `discount_amount`  DECIMAL(10,2)  NOT NULL DEFAULT 0,
    `total_price`      DECIMAL(10,2)  NOT NULL DEFAULT 0,
    `promo_code_id`    INT UNSIGNED   NULL,
    `payment_method`   ENUM('cash','sbp','card') NOT NULL DEFAULT 'cash',
    `payment_status`   ENUM('unpaid','paid','refunded') NOT NULL DEFAULT 'unpaid',
    `comment`          TEXT           NULL,
    `created_at`       DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`       DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_app_user` (`user_id`),
    KEY `idx_app_hall_date` (`hall_id`, `shooting_date`),
    KEY `idx_app_status` (`status`),
    KEY `idx_app_promo` (`promo_code_id`),
    CONSTRAINT `fk_app_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_app_hall` FOREIGN KEY (`hall_id`) REFERENCES `halls` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_app_promo` FOREIGN KEY (`promo_code_id`) REFERENCES `promo_codes` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- выбранные опции заявки (многие-ко-многим с фиксацией цены на момент заказа)
CREATE TABLE `application_options` (
    `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `application_id` INT UNSIGNED  NOT NULL,
    `option_id`      INT UNSIGNED  NOT NULL,
    `price`          DECIMAL(10,2) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_app_option` (`application_id`, `option_id`),
    KEY `idx_ao_option` (`option_id`),
    CONSTRAINT `fk_ao_app` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ao_option` FOREIGN KEY (`option_id`) REFERENCES `options` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
--  Расписание: занятые интервалы зала
-- ------------------------------------------------------------
CREATE TABLE `schedules` (
    `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `hall_id`        INT UNSIGNED NOT NULL,
    `application_id` INT UNSIGNED NULL,
    `work_date`      DATE         NOT NULL,
    `start_time`     TIME         NOT NULL,
    `end_time`       TIME         NOT NULL,
    `status`         ENUM('booked','cancelled') NOT NULL DEFAULT 'booked',
    `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_schedule_lookup` (`hall_id`, `work_date`, `status`),
    KEY `idx_schedule_app` (`application_id`),
    CONSTRAINT `fk_schedule_hall` FOREIGN KEY (`hall_id`) REFERENCES `halls` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_schedule_app` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
--  Платежи
-- ------------------------------------------------------------
CREATE TABLE `payments` (
    `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `application_id` INT UNSIGNED  NOT NULL,
    `user_id`        INT UNSIGNED  NOT NULL,
    `amount`         DECIMAL(10,2) NOT NULL DEFAULT 0,
    `method`         ENUM('cash','sbp','card') NOT NULL DEFAULT 'cash',
    `status`         ENUM('pending','paid','refunded') NOT NULL DEFAULT 'pending',
    `paid_at`        DATETIME      NULL,
    `created_at`     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_payments_app` (`application_id`),
    KEY `idx_payments_user` (`user_id`),
    CONSTRAINT `fk_payments_app` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_payments_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
--  Отзывы (модерация администратором)
-- ------------------------------------------------------------
CREATE TABLE `reviews` (
    `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `application_id` INT UNSIGNED NOT NULL,
    `user_id`        INT UNSIGNED NOT NULL,
    `hall_id`        INT UNSIGNED NOT NULL,
    `rating`         TINYINT UNSIGNED NOT NULL DEFAULT 5,
    `comment`        TEXT         NULL,
    `status`         ENUM('pending','approved','hidden') NOT NULL DEFAULT 'pending',
    `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_review_app` (`application_id`),
    KEY `idx_review_hall` (`hall_id`),
    KEY `idx_review_status` (`status`),
    CONSTRAINT `fk_review_app` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_review_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_review_hall` FOREIGN KEY (`hall_id`) REFERENCES `halls` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
--  Уведомления (центр уведомлений)
-- ------------------------------------------------------------
CREATE TABLE `notifications` (
    `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`        INT UNSIGNED NOT NULL,
    `application_id` INT UNSIGNED NULL,
    `type`           VARCHAR(50)  NOT NULL DEFAULT 'system',
    `title`          VARCHAR(255) NOT NULL,
    `message`        TEXT         NULL,
    `is_read`        TINYINT(1)   NOT NULL DEFAULT 0,
    `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_notify_user` (`user_id`, `is_read`),
    CONSTRAINT `fk_notify_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  Данные
-- ============================================================
-- Пароли: admin — admin123, ivanov — ivan12345
INSERT INTO `users` (`id`, `login`, `password_hash`, `fio`, `phone`, `email`, `role`) VALUES
(1, 'admin',  '$2y$12$T6o1MoIyALJGfmtA9OUH9OcZuAgtjU9fa5YoXseqAdPOR4KI4Z3UW', 'Администратор ContentLab', '+7(999)000-00-01', 'admin@contentlab.ru', 'admin'),
(2, 'ivanov', '$2y$12$xyf11q8wIqhLSOESAJSNqOXQ4QG/uHDmuQzpZAQDwd.Ji.UN1Luj.', 'Иванов Иван Иванович', '+7(999)123-45-67', 'ivanov@example.com', 'user');

INSERT INTO `halls` (`id`, `name`, `description`, `area`, `ceiling_height`, `rules`, `base_equipment`, `price_per_hour`, `image_path`, `is_active`) VALUES
(1, 'Циклорама', 'Большой зал с белым циклорамным фоном для предметной и студийной съёмки. Фон вращается, есть гримёрная зона.', 60.0, 4.5,
 'Сменная обувь обязательна. Курение запрещено. Запрещено использование открытого огня и пиротехники. Уборка после съёмки — силами арендатора.',
 '2 импульсных прибора, софтбокс 80×80, отражатель 5-в-1, штативы (2 шт.), стойка под фон.', 2500.00, 'uploads/halls/cyclorama.jpg', 1),
(2, 'Интерьерный зал', 'Зал с фактурными стенами и мебелью в стиле лофт. Подходит для портретной и семейной съёмки.', 45.0, 3.2,
 'Сменная обувь обязательна. Мебель перемещать только с разрешения администратора. Курение запрещено.',
 '1 импульсный прибор, октобокс 120 см, отражатель, штативы (2 шт.), мебельная группа «лофт».', 2000.00, 'uploads/halls/interior.jpg', 1),
(3, 'Неоновый зал', 'Тёмный зал с неоновой подсветкой и цветными гелями. Идеален для креативных и музыкальных съёмок.', 35.0, 3.0,
 'Сменная обувь обязательна. Не отключать неоновые лампы без администратора. Курение запрещено.',
 '2 импульсных прибора, цветные гель-фильтры, LED-панель, штативы (2 шт.), дым-машина (по запросу).', 2200.00, 'uploads/halls/neon.jpg', 1);

INSERT INTO `hall_images` (`hall_id`, `image_path`, `sort_order`) VALUES
(1, 'uploads/halls/cyclorama.jpg', 1),
(1, 'uploads/halls/interior.jpg', 2),
(2, 'uploads/halls/interior.jpg', 1),
(3, 'uploads/halls/neon.jpg', 1);

INSERT INTO `options` (`id`, `name`, `description`, `category`, `price`, `is_active`) VALUES
(1, 'Профессиональный свет', 'Два дополнительных импульсных прибора с насадками', 'equipment', 700.00, 1),
(2, 'Объектив 50 мм', 'Светосильный портретный объектив', 'equipment', 400.00, 1),
(3, 'Гримёрная комната', 'Отдельная комната с зеркалом и гримёрным столом', 'service', 500.00, 1),
(4, 'Помощник фотографа', 'Помощь в установке света и работе с реквизитом', 'service', 900.00, 1),
(5, 'Дым-машина', 'Расходная жидкость включена в стоимость', 'equipment', 600.00, 1),
(6, 'Реквизит (набор)', 'Бокс с реквизитом на выбор: стулья, ткани, сухие цветы', 'service', 300.00, 1);

INSERT INTO `promo_codes` (`id`, `code`, `discount_type`, `discount_value`, `valid_from`, `valid_until`, `usage_limit`, `used_count`, `is_active`) VALUES
(1, 'CONTENT10', 'percent', 10.00, DATE_SUB(CURDATE(), INTERVAL 30 DAY), DATE_ADD(CURDATE(), INTERVAL 365 DAY), 100, 0, 1),
(2, 'STUDIO500', 'fixed', 500.00, DATE_SUB(CURDATE(), INTERVAL 30 DAY), DATE_ADD(CURDATE(), INTERVAL 180 DAY), 50, 0, 1);

-- Заявки: одна новая, две завершённые (для отзывов), одна отменённая
INSERT INTO `applications`
(`id`, `user_id`, `hall_id`, `shooting_date`, `start_time`, `duration_hours`, `end_time`, `status`,
 `base_price`, `options_price`, `discount_amount`, `total_price`, `promo_code_id`,
 `payment_method`, `payment_status`, `comment`, `created_at`) VALUES
(1, 2, 1, DATE_SUB(CURDATE(), INTERVAL 45 DAY), '10:00:00', 3, '13:00:00', 'completed',
 7500.00, 700.00, 0.00, 8200.00, NULL, 'card', 'paid', 'Съёмка для портфолио', DATE_SUB(NOW(), INTERVAL 50 DAY)),
(2, 2, 2, DATE_SUB(CURDATE(), INTERVAL 15 DAY), '14:00:00', 2, '16:00:00', 'completed',
 4000.00, 500.00, 450.00, 4050.00, 1, 'sbp', 'paid', 'Семейная съёмка', DATE_SUB(NOW(), INTERVAL 20 DAY)),
(3, 2, 3, DATE_ADD(CURDATE(), INTERVAL 5 DAY), '18:00:00', 4, '22:00:00', 'new',
 8800.00, 1200.00, 0.00, 10000.00, NULL, 'cash', 'unpaid', 'Креативная съёмка с дымом', NOW()),
(4, 2, 1, DATE_SUB(CURDATE(), INTERVAL 70 DAY), '12:00:00', 2, '14:00:00', 'cancelled',
 5000.00, 0.00, 0.00, 5000.00, NULL, 'cash', 'unpaid', 'Планы изменились', DATE_SUB(NOW(), INTERVAL 75 DAY));

INSERT INTO `application_options` (`application_id`, `option_id`, `price`) VALUES
(1, 1, 700.00),
(2, 3, 500.00),
(3, 1, 700.00),
(3, 5, 600.00),
(3, 3, 500.00);

INSERT INTO `schedules` (`hall_id`, `application_id`, `work_date`, `start_time`, `end_time`, `status`) VALUES
(1, 1, DATE_SUB(CURDATE(), INTERVAL 45 DAY), '10:00:00', '13:00:00', 'booked'),
(2, 2, DATE_SUB(CURDATE(), INTERVAL 15 DAY), '14:00:00', '16:00:00', 'booked'),
(3, 3, DATE_ADD(CURDATE(), INTERVAL 5 DAY), '18:00:00', '22:00:00', 'booked');

INSERT INTO `payments` (`application_id`, `user_id`, `amount`, `method`, `status`, `paid_at`) VALUES
(1, 2, 8200.00, 'card', 'paid', DATE_SUB(NOW(), INTERVAL 45 DAY)),
(2, 2, 4050.00, 'sbp', 'paid', DATE_SUB(NOW(), INTERVAL 15 DAY)),
(3, 2, 10000.00, 'cash', 'pending', NULL);

-- fk_review_app -> applications: отзыв только к завершённой заявке
-- (поля user_id, hall_id дублируются для удобства выборок и денормализации)
INSERT INTO `reviews` (`application_id`, `user_id`, `hall_id`, `rating`, `comment`, `status`, `created_at`) VALUES
(1, 2, 1, 5, 'Отличная циклорама, ровный свет и очень удобная гримёрная. Обязательно вернусь!', 'approved', DATE_SUB(NOW(), INTERVAL 44 DAY));

INSERT INTO `notifications` (`user_id`, `application_id`, `type`, `title`, `message`, `is_read`) VALUES
(2, 3, 'booking_created', 'Заявка создана', 'Ваша заявка №3 на зал «Неоновый зал» ожидает подтверждения администратором.', 0),
(2, 2, 'booking_status', 'Съёмка назначена', 'Заявка №2 на зал «Интерьерный зал» подтверждена. Ждём вас!', 1);

-- ============================================================
--  Представление для аналитики выручки (удобно для дашборда)
-- ============================================================
CREATE OR REPLACE VIEW `v_revenue_by_day` AS
SELECT DATE(`shooting_date`) AS `day`,
       COUNT(*) AS `bookings`,
       SUM(`total_price`) AS `revenue`
FROM `applications`
WHERE `status` <> 'cancelled'
GROUP BY DATE(`shooting_date`);
