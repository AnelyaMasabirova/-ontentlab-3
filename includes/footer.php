<?php
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    require_once dirname(__DIR__) . '/config/bootstrap.php';
}

$pageScripts = $pageScripts ?? [];
?>
</main>

<footer class="site-footer">
    <div class="container">
        <div class="footer-grid">
            <div class="footer-brand">
                <a class="logo" href="<?= e(asset('index.php')) ?>">
                    <span class="logo-mark" aria-hidden="true"></span>
                    <span class="logo-text">Content<em>Lab</em></span>
                </a>
                <p>Съёмочная студия с характером: три зала, профессиональный свет и бронирование, которое занимает минуту.</p>
            </div>
            <div class="footer-col">
                <h4>Студия</h4>
                <ul>
                    <li><a href="<?= e(asset('index.php')) ?>#halls">Наши залы</a></li>
                    <li><a href="<?= e(asset('index.php')) ?>#options">Оборудование</a></li>
                    <li><a href="<?= e(asset('index.php')) ?>#reviews">Отзывы</a></li>
                    <li><a href="<?= e(asset('booking.php')) ?>">Бронирование</a></li>
                </ul>
            </div>
            <div class="footer-col">
                <h4>Клиентам</h4>
                <ul>
                    <li><a href="<?= e(asset('dashboard.php')) ?>">Личный кабинет</a></li>
                    <li><a href="<?= e(asset('booking.php')) ?>#rules">Правила студии</a></li>
                    <li><a href="<?= e(asset('dashboard.php')) ?>#reviews">Мои отзывы</a></li>
                </ul>
            </div>
            <div class="footer-col">
                <h4>Контакты</h4>
                <ul>
                    <li><a href="tel:+74950000000">+7 (495) 000-00-00</a></li>
                    <li><a href="mailto:hello@contentlab.ru">hello@contentlab.ru</a></li>
                    <li><span>Москва, ул. Съёмочная, 1</span></li>
                    <li><span>Ежедневно, 08:00–23:00</span></li>
                </ul>
            </div>
        </div>
        <div class="footer-bottom">
            <span>© <?= date('Y') ?> ContentLab. Все права защищены.</span>
            <span>Дипломный проект · бронирование и учёт заявок</span>
        </div>
    </div>
</footer>

<!-- Модальное окно входа и регистрации -->
<div class="modal" id="authModal" role="dialog" aria-modal="true" aria-labelledby="authModalTitle" hidden>
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-card modal-sm">
        <button class="modal-x" type="button" data-modal-close aria-label="Закрыть">×</button>

        <div class="auth-tabs" role="tablist">
            <button class="auth-tab is-active" type="button" data-auth-tab="login">Вход</button>
            <button class="auth-tab" type="button" data-auth-tab="register">Регистрация</button>
        </div>

        <form id="loginForm" class="auth-form" novalidate>
            <h2 id="authModalTitle">Рады видеть вас снова</h2>
            <p>Войдите, чтобы бронировать залы, управлять заявками и получать уведомления.</p>
            <div class="form-error" id="loginError" hidden></div>
            <label class="field">
                <span>Логин</span>
                <input type="text" name="login" autocomplete="username" placeholder="ivanov" required>
            </label>
            <label class="field">
                <span>Пароль</span>
                <input type="password" name="password" autocomplete="current-password" placeholder="••••••••" required>
            </label>
            <button class="btn btn-block" type="submit">Войти</button>
            <div class="auth-demo">Демо-доступ: <code>ivanov / ivan12345</code> или <code>admin / admin123</code></div>
        </form>

        <form id="registerForm" class="auth-form" novalidate hidden>
            <h2>Создайте аккаунт</h2>
            <p>Это займёт меньше минуты. После регистрации вы автоматически войдёте в кабинет.</p>
            <div class="form-error" id="registerError" hidden></div>
            <label class="field">
                <span>ФИО</span>
                <input type="text" name="fio" autocomplete="name" placeholder="Иванов Иван Иванович" required>
            </label>
            <div class="field-row">
                <label class="field">
                    <span>Логин</span>
                    <input type="text" name="login" autocomplete="username" placeholder="ivanov" required>
                    <small class="hint">Минимум 6 латинских букв и цифр</small>
                </label>
                <label class="field">
                    <span>Телефон</span>
                    <input type="tel" name="phone" autocomplete="tel" placeholder="+7(999)123-45-67" data-phone-mask required>
                </label>
            </div>
            <label class="field">
                <span>Email</span>
                <input type="email" name="email" autocomplete="email" placeholder="ivanov@example.com" required>
            </label>
            <label class="field">
                <span>Пароль</span>
                <input type="password" name="password" autocomplete="new-password" placeholder="Минимум 8 символов" required>
            </label>
            <label class="check">
                <input type="checkbox" name="agree">
                <span>Согласен на обработку персональных данных</span>
            </label>
            <button class="btn btn-block" type="submit">Зарегистрироваться</button>
        </form>
    </div>
</div>

<!-- Универсальное окно подтверждения -->
<div class="modal" id="confirmModal" role="alertdialog" aria-modal="true" aria-labelledby="confirmTitle" hidden>
    <div class="modal-backdrop" data-confirm-close></div>
    <div class="modal-card modal-sm">
        <div class="confirm-icon" id="confirmIcon">!</div>
        <h3 id="confirmTitle">Подтвердите действие</h3>
        <p class="confirm-text" id="confirmText"></p>
        <div class="modal-actions">
            <button class="btn btn-ghost btn-sm" type="button" id="confirmCancel">Отмена</button>
            <button class="btn btn-sm" type="button" id="confirmOk">Подтвердить</button>
        </div>
    </div>
</div>

<div class="toast-stack" id="toastStack" aria-live="polite" aria-atomic="false"></div>

<script src="<?= e(asset('assets/js/app.js')) ?>?v=2"></script>
<?php foreach ($pageScripts as $script): ?>
    <script src="<?= e(asset($script)) ?>?v=2"></script>
<?php endforeach; ?>
</body>
</html>
