/* ==========================================================================
   ContentLab — общий клиент: fetch-обёртка, авторизация, уведомления, модалки
   ========================================================================== */
(function () {
    'use strict';

    const CFG = window.CL || {};
    const state = {
        user: CFG.user || null,
        csrf: (document.querySelector('meta[name="csrf-token"]') || {}).content || ''
    };

    /* ------------------------------ Утилиты ------------------------------- */

    const qs = (sel, root) => (root || document).querySelector(sel);
    const qsa = (sel, root) => Array.prototype.slice.call((root || document).querySelectorAll(sel));

    function esc(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function money(value) {
        const number = Number(value) || 0;
        return new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 0 }).format(number) + ' \u20BD';
    }

    function pad2(n) {
        return String(n).padStart(2, '0');
    }

    function parseDate(dateStr) {
        if (dateStr instanceof Date) return dateStr;
        const parts = String(dateStr || '').slice(0, 10).split('-').map(Number);
        if (parts.length !== 3 || !parts[0]) return new Date();
        return new Date(parts[0], parts[1] - 1, parts[2]);
    }

    function toISO(date) {
        return date.getFullYear() + '-' + pad2(date.getMonth() + 1) + '-' + pad2(date.getDate());
    }

    function addDays(dateStr, days) {
        const d = parseDate(dateStr);
        d.setDate(d.getDate() + days);
        return toISO(d);
    }

    function todayISO() {
        return CFG.today || toISO(new Date());
    }

    const MONTHS = ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'];
    const MONTHS_SHORT = ['янв', 'фев', 'мар', 'апр', 'май', 'июн', 'июл', 'авг', 'сен', 'окт', 'ноя', 'дек'];
    const WEEKDAYS_SHORT = ['вс', 'пн', 'вт', 'ср', 'чт', 'пт', 'сб'];
    const WEEKDAYS_FULL = ['воскресенье', 'понедельник', 'вторник', 'среда', 'четверг', 'пятница', 'суббота'];

    function fmtDate(dateStr, withYear) {
        const d = parseDate(dateStr);
        const showYear = withYear === undefined ? d.getFullYear() !== parseDate(todayISO()).getFullYear() : withYear;
        return d.getDate() + ' ' + MONTHS[d.getMonth()] + (showYear ? ' ' + d.getFullYear() : '');
    }

    function fmtDateDot(dateStr) {
        const d = parseDate(dateStr);
        return pad2(d.getDate()) + '.' + pad2(d.getMonth() + 1) + '.' + d.getFullYear();
    }

    function weekday(dateStr, short) {
        const d = parseDate(dateStr);
        return (short ? WEEKDAYS_SHORT : WEEKDAYS_FULL)[d.getDay()];
    }

    function fmtTime(value) {
        return String(value || '').slice(0, 5);
    }

    function parseDateTime(value) {
        const raw = String(value || '').replace(' ', 'T');
        const d = new Date(raw);
        return isNaN(d.getTime()) ? new Date() : d;
    }

    function timeAgo(value) {
        const d = parseDateTime(value);
        const diff = Math.max(0, Date.now() - d.getTime());
        const minutes = Math.floor(diff / 60000);
        if (minutes < 1) return 'только что';
        if (minutes < 60) return minutes + ' мин назад';
        const hours = Math.floor(minutes / 60);
        if (hours < 24) return hours + ' ч назад';
        const days = Math.floor(hours / 24);
        if (days === 1) return 'вчера';
        if (days < 7) return days + ' дн назад';
        return fmtDateDot(toISO(d));
    }

    function initials(fio) {
        const parts = String(fio || '').trim().split(/\s+/).filter(Boolean);
        if (!parts.length) return 'CL';
        return (parts[0][0] + (parts[1] ? parts[1][0] : '')).toUpperCase();
    }

    function phoneMask(value) {
        let digits = String(value || '').replace(/\D/g, '');
        if (!digits) return '';
        if (digits[0] === '8') digits = '7' + digits.slice(1);
        if (digits[0] !== '7') digits = '7' + digits;
        digits = digits.slice(0, 11);
        let res = '+7';
        if (digits.length > 1) res += '(' + digits.slice(1, 4);
        if (digits.length >= 5) res += ')' + digits.slice(4, 7);
        if (digits.length >= 8) res += '-' + digits.slice(7, 9);
        if (digits.length >= 10) res += '-' + digits.slice(9, 11);
        return res;
    }

    function debounce(fn, delay) {
        let timer = null;
        return function () {
            const args = arguments;
            const ctx = this;
            clearTimeout(timer);
            timer = setTimeout(function () { fn.apply(ctx, args); }, delay);
        };
    }

    function asset(path) {
        if (!path) return '';
        if (/^https?:\/\//i.test(path)) return path;
        return (CFG.base || '') + '/' + String(path).replace(/^\/+/, '');
    }

    function starsHtml(rating) {
        const r = Math.max(0, Math.min(5, Math.round(Number(rating) || 0)));
        return '<span class="stars" aria-label="Оценка ' + r + ' из 5">' + '\u2605'.repeat(r) + '\u2606'.repeat(5 - r) + '</span>';
    }

    /* ------------------------------ API ---------------------------------- */

    class ApiError extends Error {
        constructor(message, status, errors) {
            super(message);
            this.name = 'ApiError';
            this.status = status || 0;
            this.errors = errors || null;
        }
    }

    async function api(path, options) {
        const opts = options || {};
        const method = (opts.method || 'GET').toUpperCase();
        const headers = { Accept: 'application/json' };
        const init = { method: method, headers: headers, credentials: 'same-origin' };

        let url = (CFG.api || '/api') + path;
        if (opts.query) {
            const params = new URLSearchParams();
            Object.keys(opts.query).forEach(function (key) {
                if (opts.query[key] !== undefined && opts.query[key] !== null && opts.query[key] !== '') {
                    params.append(key, opts.query[key]);
                }
            });
            const qsStr = params.toString();
            if (qsStr) url += '?' + qsStr;
        }

        if (method !== 'GET' && method !== 'HEAD') {
            headers['X-CSRF-Token'] = state.csrf;
        }

        if (opts.form instanceof FormData) {
            init.body = opts.form;
        } else if (opts.body !== undefined) {
            headers['Content-Type'] = 'application/json';
            init.body = JSON.stringify(opts.body);
        }

        let response;
        try {
            response = await fetch(url, init);
        } catch (networkError) {
            throw new ApiError('Нет связи с сервером. Проверьте подключение и попробуйте ещё раз.', 0);
        }

        let payload = null;
        try {
            payload = await response.json();
        } catch (parseError) {
            payload = null;
        }

        if (!response.ok || !payload || payload.success === false) {
            const message = (payload && payload.message) || 'Не удалось выполнить запрос (код ' + response.status + ').';
            throw new ApiError(message, response.status, payload && payload.errors);
        }

        return payload;
    }

    /* ------------------------------ Тосты -------------------------------- */

    function toast(message, type) {
        const stack = qs('#toastStack');
        if (!stack) return;
        const el = document.createElement('div');
        el.className = 'toast' + (type ? ' is-' + type : '');
        el.setAttribute('role', 'status');
        el.innerHTML = '<span class="toast-dot"></span><span>' + esc(message) + '</span>';
        stack.appendChild(el);
        setTimeout(function () {
            el.classList.add('is-leaving');
            setTimeout(function () { el.remove(); }, 260);
        }, 4200);
    }

    function showError(error, fallback) {
        toast((error && error.message) || fallback || 'Произошла ошибка', 'error');
    }

    function setLoading(button, loading) {
        if (!button) return;
        if (loading) {
            button.classList.add('is-loading');
            button.disabled = true;
        } else {
            button.classList.remove('is-loading');
            button.disabled = false;
        }
    }

    function showFormError(el, message) {
        if (!el) return;
        el.textContent = message;
        el.hidden = false;
    }

    function hideFormError(el) {
        if (el) el.hidden = true;
    }

    /* ------------------------------ Модалки ------------------------------ */

    function syncBodyLock() {
        const opened = qsa('.modal').some(function (modal) { return !modal.hidden; });
        document.body.classList.toggle('modal-open', opened);
    }

    function openModal(id) {
        const modal = document.getElementById(id);
        if (!modal) return;
        modal.hidden = false;
        syncBodyLock();
        const focusable = qs('input:not([type="hidden"]), select, textarea, button', modal);
        if (focusable) {
            setTimeout(function () { try { focusable.focus(); } catch (e) {} }, 60);
        }
    }

    function closeModal(id) {
        const modal = document.getElementById(id);
        if (!modal) return;
        modal.hidden = true;
        syncBodyLock();
    }

    let confirmResolve = null;

    function confirmDialog(options) {
        const opts = options || {};
        return new Promise(function (resolve) {
            confirmResolve = resolve;
            const icon = qs('#confirmIcon');
            const title = qs('#confirmTitle');
            const text = qs('#confirmText');
            const ok = qs('#confirmOk');
            const cancel = qs('#confirmCancel');

            if (icon) {
                icon.textContent = opts.danger ? '!' : '?';
                icon.classList.toggle('is-danger', !!opts.danger);
            }
            if (title) title.textContent = opts.title || 'Подтвердите действие';
            if (text) text.textContent = opts.text || '';
            if (ok) {
                ok.textContent = opts.okText || 'Подтвердить';
                ok.className = 'btn btn-sm' + (opts.danger ? ' btn-danger' : '');
            }
            if (cancel) cancel.textContent = opts.cancelText || 'Отмена';
            openModal('confirmModal');
        });
    }

    function settleConfirm(result) {
        closeModal('confirmModal');
        if (confirmResolve) {
            const resolve = confirmResolve;
            confirmResolve = null;
            resolve(result);
        }
    }

    /* ------------------------------ Авторизация -------------------------- */

    function switchAuthTab(tab) {
        qsa('[data-auth-tab]').forEach(function (btn) {
            btn.classList.toggle('is-active', btn.getAttribute('data-auth-tab') === tab);
        });
        const login = qs('#loginForm');
        const register = qs('#registerForm');
        if (login) login.hidden = tab !== 'login';
        if (register) register.hidden = tab !== 'register';
        const title = qs('#authModalTitle');
        if (title) title.textContent = tab === 'login' ? 'Рады видеть вас снова' : 'Создайте аккаунт';
        hideFormError(qs('#loginError'));
        hideFormError(qs('#registerError'));
    }

    function openAuth(tab) {
        switchAuthTab(tab === 'register' ? 'register' : 'login');
        openModal('authModal');
    }

    function updateUser(user) {
        state.user = user || null;
        if (window.CL) window.CL.user = state.user;

        qsa('.js-guest').forEach(function (el) { el.hidden = !!user; });
        qsa('.js-auth').forEach(function (el) { el.hidden = !user; });
        qsa('[data-auth-only]').forEach(function (el) { el.hidden = !user; });
        qsa('[data-admin-only]').forEach(function (el) { el.hidden = !(user && user.role === 'admin'); });
        const notif = qs('#notif');
        if (notif) notif.hidden = !user;

        if (!user) {
            stopPolling();
            return;
        }

        const badge = qs('#notifBadge');
        if (badge && typeof user.unread === 'number') setUnread(user.unread);

        const nameEl = qs('#userName');
        if (nameEl) nameEl.textContent = String(user.fio || user.login || 'Профиль').split(/\s+/)[0];
        const avatar = qs('#userAvatar');
        if (avatar) avatar.textContent = initials(user.fio);
        const fullName = qs('#userDropdownName');
        if (fullName) fullName.textContent = user.fio || '';
        const email = qs('#userDropdownEmail');
        if (email) email.textContent = user.email || '';
        startPolling();
    }

    let pollTimer = null;

    function startPolling() {
        if (pollTimer) return;
        pollTimer = setInterval(function () {
            if (!state.user) return;
            refreshUnread();
        }, 60000);
    }

    function stopPolling() {
        if (pollTimer) {
            clearInterval(pollTimer);
            pollTimer = null;
        }
    }

    async function refreshUnread() {
        if (!state.user) return;
        try {
            const res = await api('/auth/me');
            if (res.data && res.data.authenticated) setUnread(Number(res.data.unread) || 0);
        } catch (e) { /* тихо: повторим на следующем тике */ }
    }

    function setUnread(count) {
        const n = Math.max(0, Number(count) || 0);
        if (state.user) state.user.unread = n;

        const badge = qs('#notifBadge');
        if (badge) {
            badge.textContent = n > 99 ? '99+' : String(n);
            badge.hidden = n === 0;
        }
        const text = qs('#notifUnreadText');
        if (text) text.textContent = n > 0 ? 'Непрочитанных: ' + n : 'Все прочитаны';
    }

    function renderNotifications(items) {
        const list = qs('#notifList');
        if (!list) return;
        if (!items || !items.length) {
            list.innerHTML = '<div class="notif-empty">Пока нет уведомлений.<br>Здесь появятся новости о статусах ваших заявок.</div>';
            return;
        }
        list.innerHTML = items.map(function (item) {
            const unread = Number(item.is_read) === 0;
            return '<button type="button" class="notif-item' + (unread ? ' is-unread' : '') + '" data-notif-id="' + esc(item.id) + '" data-unread="' + (unread ? '1' : '0') + '">' +
                '<span class="notif-dot"></span>' +
                '<span class="notif-item-main">' +
                '<span class="notif-item-title">' + esc(item.title) + '</span>' +
                '<span class="notif-item-text">' + esc(item.message || '') + '</span>' +
                '<span class="notif-item-time">' + esc(timeAgo(item.created_at)) + '</span>' +
                '</span>' +
                '</button>';
        }).join('');
    }

    async function loadNotifications() {
        const list = qs('#notifList');
        if (list) list.innerHTML = '<div class="notif-empty">Загрузка…</div>';
        try {
            const res = await api('/notifications');
            renderNotifications(res.data.items || []);
            setUnread(res.data.unread);
        } catch (error) {
            if (list) list.innerHTML = '<div class="notif-empty">Не удалось загрузить уведомления.</div>';
            if (error.status === 401) updateUser(null);
        }
    }

    function initHeader() {
        const header = qs('#siteHeader');
        const navToggle = qs('#navToggle');

        if (header) {
            const onScroll = function () {
                header.classList.toggle('is-scrolled', window.scrollY > 8);
            };
            onScroll();
            window.addEventListener('scroll', onScroll, { passive: true });
        }

        if (navToggle && header) {
            navToggle.addEventListener('click', function () {
                const open = header.classList.toggle('is-nav-open');
                navToggle.setAttribute('aria-expanded', String(open));
            });
        }

        // Меню пользователя
        const userChip = qs('#userChip');
        const userDropdown = qs('#userDropdown');
        if (userChip && userDropdown) {
            userChip.addEventListener('click', function (event) {
                event.stopPropagation();
                const willOpen = userDropdown.hidden;
                userDropdown.hidden = !willOpen;
                userChip.setAttribute('aria-expanded', String(willOpen));
            });
        }

        // Колокольчик
        const notifBtn = qs('#notifBtn');
        const notifPanel = qs('#notifPanel');
        if (notifBtn && notifPanel) {
            notifBtn.addEventListener('click', function (event) {
                event.stopPropagation();
                const willOpen = notifPanel.hidden;
                notifPanel.hidden = !willOpen;
                notifBtn.setAttribute('aria-expanded', String(willOpen));
                if (willOpen) loadNotifications();
            });
        }

        const notifList = qs('#notifList');
        if (notifList) {
            notifList.addEventListener('click', async function (event) {
                const item = event.target.closest('.notif-item');
                if (!item) return;
                if (item.getAttribute('data-unread') !== '1') return;
                const id = item.getAttribute('data-notif-id');
                try {
                    const res = await api('/notifications/' + id + '/read', { method: 'PATCH' });
                    item.classList.remove('is-unread');
                    item.setAttribute('data-unread', '0');
                    setUnread(res.data.unread);
                } catch (error) {
                    showError(error);
                }
            });
        }

        const readAll = qs('#notifReadAll');
        if (readAll) {
            readAll.addEventListener('click', async function () {
                try {
                    await api('/notifications/read-all', { method: 'POST', body: {} });
                    qsa('.notif-item', notifList).forEach(function (item) {
                        item.classList.remove('is-unread');
                        item.setAttribute('data-unread', '0');
                    });
                    setUnread(0);
                    toast('Все уведомления прочитаны', 'info');
                } catch (error) {
                    showError(error);
                }
            });
        }

        // Закрытие выпадающих меню по клику вне
        document.addEventListener('click', function (event) {
            if (userDropdown && !userDropdown.hidden && !event.target.closest('#userMenuWrap')) {
                userDropdown.hidden = true;
                if (userChip) userChip.setAttribute('aria-expanded', 'false');
            }
            if (notifPanel && !notifPanel.hidden && !event.target.closest('#notif')) {
                notifPanel.hidden = true;
                if (notifBtn) notifBtn.setAttribute('aria-expanded', 'false');
            }
            if (header && header.classList.contains('is-nav-open') && !event.target.closest('#mainNav') && !event.target.closest('#navToggle')) {
                header.classList.remove('is-nav-open');
                if (navToggle) navToggle.setAttribute('aria-expanded', 'false');
            }
        });

        // Выход
        qsa('[data-logout]').forEach(function (btn) {
            btn.addEventListener('click', async function () {
                try {
                    const res = await api('/auth/logout', { method: 'POST', body: {} });
                    if (res.data && res.data.csrf_token) {
                        state.csrf = res.data.csrf_token;
                        const meta = qs('meta[name="csrf-token"]');
                        if (meta) meta.setAttribute('content', res.data.csrf_token);
                    }
                    updateUser(null);
                    toast(res.message || 'Вы вышли из системы', 'info');
                    window.dispatchEvent(new CustomEvent('cl:auth', { detail: { user: null } }));
                    if (CFG.page === 'dashboard' || CFG.page === 'admin') {
                        window.location.href = asset('index.php');
                    }
                } catch (error) {
                    showError(error);
                }
            });
        });

        // Открытие окна входа
        qsa('[data-auth-open]').forEach(function (btn) {
            btn.addEventListener('click', function (event) {
                event.preventDefault();
                openAuth(btn.getAttribute('data-auth-open') || 'login');
            });
        });
        qsa('[data-goto]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const target = btn.getAttribute('data-goto');
                if (target) window.location.href = asset(target);
            });
        });

        // Телефонная маска
        qsa('[data-phone-mask]').forEach(function (input) {
            input.addEventListener('input', function () {
                const digits = input.value.replace(/\D/g, '');
                input.value = digits ? phoneMask(input.value) : '';
            });
            input.addEventListener('focus', function () {
                if (!input.value) input.value = '+7(';
            });
            input.addEventListener('blur', function () {
                if (input.value === '+7(' || input.value === '+7') input.value = '';
            });
        });

        // Вкладки авторизации
        qsa('[data-auth-tab]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                switchAuthTab(btn.getAttribute('data-auth-tab'));
            });
        });

        // Закрытие модалок
        document.addEventListener('click', function (event) {
            const closer = event.target.closest('[data-modal-close]');
            if (closer) {
                const modal = closer.closest('.modal');
                if (modal) closeModal(modal.id);
            }
            const confirmClose = event.target.closest('[data-confirm-close]');
            if (confirmClose) settleConfirm(false);
        });

        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape') return;
            const confirmModal = qs('#confirmModal');
            if (confirmModal && !confirmModal.hidden) {
                settleConfirm(false);
                return;
            }
            const opened = qsa('.modal').filter(function (modal) { return !modal.hidden; });
            if (opened.length) closeModal(opened[opened.length - 1].id);
        });

        const confirmOk = qs('#confirmOk');
        const confirmCancel = qs('#confirmCancel');
        if (confirmOk) confirmOk.addEventListener('click', function () { settleConfirm(true); });
        if (confirmCancel) confirmCancel.addEventListener('click', function () { settleConfirm(false); });

        initAuthForms();
        updateUser(state.user);
    }

    function initAuthForms() {
        const loginForm = qs('#loginForm');
        if (loginForm) {
            loginForm.addEventListener('submit', async function (event) {
                event.preventDefault();
                const button = qs('button[type="submit"]', loginForm);
                const errorBox = qs('#loginError');
                hideFormError(errorBox);
                const data = new FormData(loginForm);
                if (!String(data.get('login') || '').trim() || !String(data.get('password') || '')) {
                    showFormError(errorBox, 'Заполните логин и пароль.');
                    return;
                }
                setLoading(button, true);
                try {
                    const res = await api('/auth/login', {
                        method: 'POST',
                        body: { login: String(data.get('login')).trim(), password: String(data.get('password')) }
                    });
                    loginForm.reset();
                    closeModal('authModal');
                    updateUser(res.data);
                    toast(res.message || 'Добро пожаловать!');
                    window.dispatchEvent(new CustomEvent('cl:auth', { detail: { user: res.data } }));
                } catch (error) {
                    showFormError(errorBox, error.message);
                } finally {
                    setLoading(button, false);
                }
            });
        }

        const registerForm = qs('#registerForm');
        if (registerForm) {
            registerForm.addEventListener('submit', async function (event) {
                event.preventDefault();
                const button = qs('button[type="submit"]', registerForm);
                const errorBox = qs('#registerError');
                hideFormError(errorBox);
                const data = new FormData(registerForm);
                const payload = {
                    fio: String(data.get('fio') || '').trim(),
                    login: String(data.get('login') || '').trim(),
                    phone: String(data.get('phone') || '').trim(),
                    email: String(data.get('email') || '').trim(),
                    password: String(data.get('password') || ''),
                    agree: !!data.get('agree')
                };
                setLoading(button, true);
                try {
                    await api('/auth/register', { method: 'POST', body: payload });
                    const loginRes = await api('/auth/login', {
                        method: 'POST',
                        body: { login: payload.login, password: payload.password }
                    });
                    registerForm.reset();
                    closeModal('authModal');
                    updateUser(loginRes.data);
                    toast('Аккаунт создан. Добро пожаловать в ContentLab!');
                    window.dispatchEvent(new CustomEvent('cl:auth', { detail: { user: loginRes.data } }));
                } catch (error) {
                    showFormError(errorBox, error.message);
                } finally {
                    setLoading(button, false);
                }
            });
        }
    }

    /* ------------------------------ Экспорт ------------------------------ */

    const CL = Object.assign({}, CFG, {
        state: state,
        api: api,
        esc: esc,
        money: money,
        qs: qs,
        qsa: qsa,
        toast: toast,
        showError: showError,
        setLoading: setLoading,
        showFormError: showFormError,
        hideFormError: hideFormError,
        openModal: openModal,
        closeModal: closeModal,
        confirm: confirmDialog,
        openAuth: openAuth,
        updateUser: updateUser,
        setUnread: setUnread,
        refreshUnread: refreshUnread,
        asset: asset,
        starsHtml: starsHtml,
        initials: initials,
        phoneMask: phoneMask,
        debounce: debounce,
        // даты и время
        parseDate: parseDate,
        toISO: toISO,
        addDays: addDays,
        todayISO: todayISO,
        fmtDate: fmtDate,
        fmtDateDot: fmtDateDot,
        weekday: weekday,
        fmtTime: fmtTime,
        timeAgo: timeAgo,
        monthsShort: MONTHS_SHORT,
        months: MONTHS,
        weekdaysShort: WEEKDAYS_SHORT,
        weekdaysFull: WEEKDAYS_FULL
    });

    window.CL = CL;
    window.ContentLab = CL;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initHeader);
    } else {
        initHeader();
    }
})();
