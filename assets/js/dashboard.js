/* ==========================================================================
   Личный кабинет: брони, отзывы, профиль
   ========================================================================== */
(function () {
    'use strict';

    const STATUS_LABEL = { 'new': 'Новая', scheduled: 'Съёмка назначена', completed: 'Завершена', cancelled: 'Отменена' };
    const PAYMENT_METHOD = { cash: 'наличными', sbp: 'СБП', card: 'картой' };
    const PAYMENT_STATUS = { unpaid: 'к оплате', paid: 'оплачено', refunded: 'возврат' };
    const REVIEW_STATUS = { pending: 'На модерации', approved: 'Опубликован', hidden: 'Скрыт' };
    const REVIEW_BADGE = { pending: 'badge-pending', approved: 'badge-approved', hidden: 'badge-hidden' };

    const state = {
        bookings: [],
        reviews: [],
        unread: 0,
        tab: 'bookings',
        review: { id: null, applicationId: null, rating: 5 },
        rescheduleBooking: null,
        rescheduleSeq: 0,
        rescheduleTimer: null
    };

    function shortDate(dateStr) {
        return CL.weekday(dateStr, true) + ', ' + CL.fmtDate(dateStr);
    }

    function statusBadge(status) {
        return '<span class="badge badge-' + CL.esc(status) + '">' + CL.esc(STATUS_LABEL[status] || status) + '</span>';
    }

    /* ------------------------------ Загрузка ------------------------------ */

    async function loadAll(initial) {
        try {
            const results = await Promise.all([
                CL.api('/bookings'),
                CL.api('/reviews/mine'),
                CL.api('/notifications')
            ]);
            state.bookings = results[0].data || [];
            state.reviews = results[1].data || [];
            state.unread = Number(results[2].data.unread) || 0;
            CL.setUnread(state.unread);
            renderAll();
        } catch (error) {
            if (error.status === 401) {
                window.location.href = CL.asset('index.php');
                return;
            }
            CL.showError(error, 'Не удалось загрузить данные кабинета');
            if (initial) {
                const list = CL.qs('#bookingsList');
                if (list) list.innerHTML = '<div class="empty"><strong>Не удалось загрузить заявки</strong>' + CL.esc(error.message) + '</div>';
            }
        }
    }

    function renderAll() {
        renderStats();
        renderBookings();
        renderReviews();
    }

    function renderStats() {
        const active = state.bookings.filter(function (b) { return b.status === 'new' || b.status === 'scheduled'; }).length;
        const done = state.bookings.filter(function (b) { return b.status === 'completed'; }).length;

        const set = function (id, value) {
            const el = CL.qs('#' + id);
            if (el) el.textContent = String(value);
        };
        set('statActive', active);
        set('statDone', done);
        set('statReviews', state.reviews.length);
        set('statUnread', state.unread);
        set('countBookings', state.bookings.length);
        set('countReviews', state.reviews.length);

        const unreadEl = CL.qs('#statUnread');
        if (unreadEl) unreadEl.style.color = state.unread > 0 ? 'var(--accent)' : '';
    }

    /* ------------------------------ Брони --------------------------------- */

    function bookingCardHtml(b) {
        const image = b.hall_image || '';
        const canReview = b.status === 'completed' && !b.review_id;

        const actions = [];
        if (canReview) {
            actions.push('<button class="btn btn-sm" type="button" data-action="review" data-id="' + CL.esc(b.id) + '">Оставить отзыв</button>');
        }
        if (b.can_reschedule) {
            actions.push('<button class="btn btn-sm btn-ghost" type="button" data-action="reschedule" data-id="' + CL.esc(b.id) + '">Перенести</button>');
        }
        if (b.can_cancel) {
            actions.push('<button class="btn btn-sm btn-danger" type="button" data-action="cancel" data-id="' + CL.esc(b.id) + '">Отменить</button>');
        }

        let reviewNote = '';
        if (b.review_id) {
            reviewNote = '<div class="booking-review-note">Ваш отзыв: ' + CL.esc(REVIEW_STATUS[b.review_status] || b.review_status || '') + '</div>';
        }

        const options = (b.options || []).map(function (option) {
            return '<span class="chip">' + CL.esc(option.name) + '</span>';
        }).join('');

        return '<article class="booking-card' + (b.status === 'cancelled' ? ' is-cancelled' : '') + '">' +
            '<a class="booking-thumb" href="' + CL.esc(CL.asset('booking.php?hall=' + encodeURIComponent(b.hall_id))) + '" aria-label="' + CL.esc(b.hall_name) + '">' +
            (image ? '<img src="' + CL.esc(CL.asset(image)) + '" alt="' + CL.esc(b.hall_name) + '" loading="lazy">' : '') +
            '</a>' +
            '<div class="booking-body">' +
            '<div class="booking-top">' + statusBadge(b.status) + '<span class="booking-id">Заявка №' + CL.esc(b.id) + '</span></div>' +
            '<h3>' + CL.esc(b.hall_name) + '</h3>' +
            '<p class="booking-when">' + CL.esc(shortDate(b.shooting_date)) + ' · ' + CL.esc(CL.fmtTime(b.start_time)) + '–' + CL.esc(CL.fmtTime(b.end_time)) + ' · ' + CL.esc(b.duration_hours) + ' ч</p>' +
            (options ? '<div class="chips">' + options + '</div>' : '') +
            '<p class="booking-sub">Оплата: ' + CL.esc(PAYMENT_METHOD[b.payment_method] || b.payment_method || '—') + ' · ' + CL.esc(PAYMENT_STATUS[b.payment_status] || b.payment_status || '—') + '</p>' +
            (b.comment ? '<p class="booking-sub">Комментарий: ' + CL.esc(b.comment) + '</p>' : '') +
            '</div>' +
            '<div class="booking-side">' +
            '<div class="booking-total">' + CL.money(b.total_price) + '<small>№' + CL.esc(b.id) + ' от ' + CL.esc(CL.fmtDateDot(b.created_at)) + '</small></div>' +
            (actions.length ? '<div class="booking-actions">' + actions.join('') + '</div>' : '') +
            reviewNote +
            '</div>' +
            '</article>';
    }

    function renderBookings() {
        const list = CL.qs('#bookingsList');
        if (!list) return;

        if (!state.bookings.length) {
            list.innerHTML = '<div class="empty"><strong>У вас пока нет заявок</strong>' +
                'Выберите зал и свободное время — заявка появится здесь сразу после отправки.' +
                '<div style="margin-top:16px;"><a class="btn btn-sm" href="' + CL.esc(CL.asset('booking.php')) + '">Забронировать зал</a></div></div>';
            return;
        }

        const activeStatuses = ['new', 'scheduled'];
        const active = state.bookings.filter(function (b) { return activeStatuses.indexOf(b.status) !== -1; })
            .sort(function (a, b) { return (a.shooting_date + ' ' + a.start_time).localeCompare(b.shooting_date + ' ' + b.start_time); });
        const history = state.bookings.filter(function (b) { return activeStatuses.indexOf(b.status) === -1; })
            .sort(function (a, b) { return (b.shooting_date + ' ' + b.start_time).localeCompare(a.shooting_date + ' ' + a.start_time); });

        let html = '';
        if (active.length) {
            html += '<div class="list-heading">Актуальные</div>' + active.map(bookingCardHtml).join('');
        }
        if (history.length) {
            html += '<div class="list-heading">История</div>' + history.map(bookingCardHtml).join('');
        }
        list.innerHTML = html;
    }

    /* ------------------------------ Отзывы -------------------------------- */

    function reviewCandidates() {
        return state.bookings.filter(function (b) { return b.status === 'completed' && !b.review_id; });
    }

    function reviewRowHtml(review) {
        const actions = '<button class="btn btn-sm btn-ghost" type="button" data-action="edit-review" data-id="' + CL.esc(review.id) + '">Редактировать</button>' +
            '<button class="btn btn-sm btn-danger" type="button" data-action="delete-review" data-id="' + CL.esc(review.id) + '">Удалить</button>';

        return '<article class="review-row" style="margin-bottom:12px;">' +
            '<div class="review-row-main">' +
            '<div class="review-row-top">' +
            '<h3>' + CL.esc(review.hall_name) + '</h3>' +
            '<span class="badge ' + CL.esc(REVIEW_BADGE[review.status] || 'badge-pending') + '">' + CL.esc(REVIEW_STATUS[review.status] || review.status) + '</span>' +
            CL.starsHtml(review.rating) +
            '<span class="review-row-date">' + CL.esc(CL.fmtDate(review.created_at)) + '</span>' +
            '</div>' +
            '<p class="review-row-text">' + CL.esc(review.comment || 'Без комментария') + '</p>' +
            '</div>' +
            '<div class="review-row-actions">' + actions + '</div>' +
            '</article>';
    }

    function reviewInviteHtml(booking) {
        return '<article class="review-row" style="margin-bottom:12px;">' +
            '<div class="review-row-main">' +
            '<div class="review-row-top"><h3>' + CL.esc(booking.hall_name) + '</h3><span class="review-row-date">' + CL.esc(shortDate(booking.shooting_date)) + '</span></div>' +
            '<p class="muted" style="font-size:13.5px;">Съёмка завершена. Расскажите, как всё прошло, — отзыв появится на сайте после модерации.</p>' +
            '</div>' +
            '<div class="review-row-actions">' +
            '<button class="btn btn-sm" type="button" data-action="review" data-id="' + CL.esc(booking.id) + '">Оставить отзыв</button>' +
            '</div>' +
            '</article>';
    }

    function renderReviews() {
        const list = CL.qs('#reviewsList');
        if (!list) return;

        const candidates = reviewCandidates();
        let html = '';

        if (candidates.length) {
            html += '<div class="list-heading">Можно оставить отзыв</div>' + candidates.map(reviewInviteHtml).join('');
        }
        if (state.reviews.length) {
            html += '<div class="list-heading">Ваши отзывы</div>' + state.reviews.map(reviewRowHtml).join('');
        }
        if (!state.reviews.length && !candidates.length) {
            html = '<div class="empty"><strong>Вы ещё не оставляли отзывов</strong>' +
                'Отзыв можно оставить к завершённой съёмке — он появится здесь и на главной странице после модерации.</div>';
        }

        list.innerHTML = html;
    }

    /* ------------------------------ Вкладки ------------------------------- */

    function switchTab(tab) {
        if (['bookings', 'reviews', 'profile'].indexOf(tab) === -1) tab = 'bookings';
        state.tab = tab;
        CL.qsa('#dashTabs [data-tab]').forEach(function (btn) {
            btn.classList.toggle('is-active', btn.getAttribute('data-tab') === tab);
        });
        ['bookings', 'reviews', 'profile'].forEach(function (name) {
            const panel = CL.qs('#panel-' + name);
            if (panel) panel.hidden = name !== tab;
        });
        if (window.history && window.history.replaceState) {
            window.history.replaceState(null, '', window.location.pathname + window.location.search + (tab === 'bookings' ? '' : '#' + tab));
        }
    }

    /* ------------------------------ Отзыв: модалка ------------------------ */

    function setReviewRating(rating) {
        state.review.rating = Math.max(1, Math.min(5, Number(rating) || 5));
        CL.qsa('#starPicker [data-star]').forEach(function (btn) {
            const n = Number(btn.getAttribute('data-star'));
            btn.classList.toggle('is-on', n <= state.review.rating);
        });
        const label = CL.qs('#reviewRatingText');
        if (label) label.textContent = state.review.rating + ' из 5';
    }

    function openReviewModal(applicationId, review) {
        state.review = {
            id: review ? Number(review.id) : null,
            applicationId: applicationId ? Number(applicationId) : (review ? Number(review.application_id) : null),
            rating: review ? Number(review.rating) : 5
        };

        const title = CL.qs('#reviewModalTitle');
        const hint = CL.qs('#reviewModalHint');
        const comment = CL.qs('#reviewComment');
        const submit = CL.qs('#reviewSubmit');
        const error = CL.qs('#reviewError');

        if (title) title.textContent = review ? 'Редактировать отзыв' : 'Отзыв о съёмке';
        if (hint) {
            hint.textContent = review
                ? 'После правки отзыв снова отправится на модерацию и временно исчезнет с сайта.'
                : 'Расскажите, как прошла съёмка. Отзыв появится на сайте после проверки модератором.';
        }
        if (comment) comment.value = review ? (review.comment || '') : '';
        if (submit) submit.textContent = review ? 'Сохранить изменения' : 'Отправить отзыв';
        if (error) CL.hideFormError(error);

        updateReviewCounter();
        setReviewRating(state.review.rating);
        CL.openModal('reviewModal');
    }

    function updateReviewCounter() {
        const comment = CL.qs('#reviewComment');
        const counter = CL.qs('#reviewCharCount');
        if (comment && counter) counter.textContent = String(comment.value.length);
    }

    async function submitReview() {
        const comment = (CL.qs('#reviewComment') || {}).value || '';
        const errorBox = CL.qs('#reviewError');
        const button = CL.qs('#reviewSubmit');
        CL.hideFormError(errorBox);

        if (comment.trim().length < 3) {
            CL.showFormError(errorBox, 'Напишите пару слов о съёмке — так отзыв будет полезнее.');
            return;
        }

        CL.setLoading(button, true);
        try {
            let res;
            if (state.review.id) {
                res = await CL.api('/reviews/' + state.review.id, {
                    method: 'PUT',
                    body: { rating: state.review.rating, comment: comment.trim() }
                });
            } else {
                res = await CL.api('/reviews', {
                    method: 'POST',
                    body: { application_id: state.review.applicationId, rating: state.review.rating, comment: comment.trim() }
                });
            }
            CL.closeModal('reviewModal');
            CL.toast(res.message || 'Спасибо за отзыв!');
            await loadAll();
            switchTab('reviews');
        } catch (error) {
            CL.showFormError(errorBox, error.message);
        } finally {
            CL.setLoading(button, false);
        }
    }

    /* ------------------------------ Перенос ------------------------------- */

    function initRescheduleSelects() {
        const start = CL.qs('#rescheduleStart');
        if (start && !start.options.length) {
            for (let h = 8; h <= 22; h++) {
                const value = String(h).padStart(2, '0') + ':00';
                const option = document.createElement('option');
                option.value = value;
                option.textContent = value;
                start.appendChild(option);
            }
        }
        const duration = CL.qs('#rescheduleDuration');
        if (duration && !duration.options.length) {
            for (let h = 1; h <= 12; h++) {
                const option = document.createElement('option');
                option.value = String(h);
                option.textContent = h + ' ч';
                duration.appendChild(option);
            }
        }
    }

    function openReschedule(id) {
        const booking = state.bookings.find(function (b) { return Number(b.id) === Number(id); });
        if (!booking) return;

        initRescheduleSelects();
        state.rescheduleBooking = booking;

        const date = CL.qs('#rescheduleDate');
        const start = CL.qs('#rescheduleStart');
        const duration = CL.qs('#rescheduleDuration');
        const info = CL.qs('#rescheduleInfo');
        const errorBox = CL.qs('#rescheduleError');

        const today = CL.todayISO();
        if (date) {
            date.min = today;
            date.max = CL.addDays(today, 60);
            date.value = booking.shooting_date >= today ? booking.shooting_date : CL.addDays(today, 1);
        }
        if (start) start.value = CL.fmtTime(booking.start_time) || '10:00';
        if (duration) duration.value = String(booking.duration_hours || 2);
        if (info) {
            info.innerHTML = 'Заявка №' + CL.esc(booking.id) + ' · ' + CL.esc(booking.hall_name) + '<br>' +
                'Сейчас: ' + CL.esc(shortDate(booking.shooting_date)) + ' в ' + CL.esc(CL.fmtTime(booking.start_time)) +
                ', ' + CL.esc(booking.duration_hours) + ' ч.';
        }
        if (errorBox) CL.hideFormError(errorBox);

        CL.openModal('rescheduleModal');
        previewReschedule();
    }

    function reschedulePayload() {
        const booking = state.rescheduleBooking;
        return {
            hall_id: booking.hall_id,
            shooting_date: (CL.qs('#rescheduleDate') || {}).value,
            start_time: (CL.qs('#rescheduleStart') || {}).value,
            duration_hours: Number((CL.qs('#rescheduleDuration') || {}).value) || 1,
            option_ids: (booking.options || []).map(function (o) { return Number(o.option_id); }),
            promo_code: '',
            exclude_application_id: booking.id
        };
    }

    async function previewReschedule() {
        const booking = state.rescheduleBooking;
        if (!booking) return;

        const date = (CL.qs('#rescheduleDate') || {}).value;
        const start = (CL.qs('#rescheduleStart') || {}).value;
        const hours = Number((CL.qs('#rescheduleDuration') || {}).value) || 1;
        const box = CL.qs('#rescheduleResult');
        const submit = CL.qs('#rescheduleSubmit');
        const errorBox = CL.qs('#rescheduleError');
        if (errorBox) CL.hideFormError(errorBox);

        if (!date || !start) return;

        const setResult = function (stateName, html) {
            if (!box) return;
            box.className = 'reschedule-result' + (stateName ? ' is-' + stateName : '');
            box.innerHTML = html;
        };

        if (date < CL.todayISO() || (date === CL.todayISO() && start <= (CL.nowTime || '00:00'))) {
            setResult('error', '<span>Нельзя перенести съёмку на прошедшее время</span>');
            if (submit) submit.disabled = true;
            return;
        }

        const seq = ++state.rescheduleSeq;
        if (submit) submit.disabled = true;
        setResult('', '<span class="spinner" style="margin:0;"></span><span>Проверяем доступность времени…</span>');

        try {
            const res = await CL.api('/bookings/preview', { method: 'POST', body: reschedulePayload() });
            if (seq !== state.rescheduleSeq) return;
            if (res.data.available === false) {
                setResult('error', '<span>Это время уже занято. Выберите другой слот.</span>');
                if (submit) submit.disabled = true;
            } else {
                setResult('ok', '<span>Слот свободен · ' + CL.esc(CL.fmtTime(res.data.start_time)) + '–' + CL.esc(CL.fmtTime(res.data.end_time)) + '</span><b>' + CL.money(res.data.total_price) + '</b>');
                if (submit) submit.disabled = false;
                if (res.data.promo_code === null && booking.promo_code_id) {
                    setResult('ok', '<span>Слот свободен. Итог пересчитается с учётом промокода заявки.</span>');
                }
            }
        } catch (error) {
            if (seq !== state.rescheduleSeq) return;
            setResult('error', '<span>' + CL.esc(error.message) + '</span>');
            if (submit) submit.disabled = true;
        }
    }

    function scheduleReschedulePreview() {
        clearTimeout(state.rescheduleTimer);
        state.rescheduleTimer = setTimeout(previewReschedule, 260);
    }

    async function submitReschedule(event) {
        event.preventDefault();
        const booking = state.rescheduleBooking;
        const submit = CL.qs('#rescheduleSubmit');
        const errorBox = CL.qs('#rescheduleError');
        if (!booking || (submit && submit.disabled)) return;

        const payload = {
            shooting_date: (CL.qs('#rescheduleDate') || {}).value,
            start_time: (CL.qs('#rescheduleStart') || {}).value,
            duration_hours: Number((CL.qs('#rescheduleDuration') || {}).value) || 1
        };

        CL.hideFormError(errorBox);
        CL.setLoading(submit, true);
        try {
            const res = await CL.api('/bookings/' + booking.id + '/reschedule', { method: 'PATCH', body: payload });
            CL.closeModal('rescheduleModal');
            CL.setLoading(submit, false);
            CL.toast(res.message || 'Съёмка перенесена');
            state.rescheduleBooking = null;
            await loadAll();
            CL.refreshUnread();
        } catch (error) {
            CL.showFormError(errorBox, error.message);
            CL.setLoading(submit, false);
        }
    }

    /* ------------------------------ Профиль ------------------------------- */

    function submitProfile(event) {
        event.preventDefault();
        const form = event.currentTarget;
        const button = CL.qs('button[type="submit"]', form);
        const errorBox = CL.qs('#profileError');
        const data = new FormData(form);
        CL.hideFormError(errorBox);

        CL.setLoading(button, true);
        CL.api('/profile', {
            method: 'PATCH',
            body: {
                fio: String(data.get('fio') || '').trim(),
                phone: String(data.get('phone') || '').trim(),
                email: String(data.get('email') || '').trim()
            }
        }).then(function (res) {
            const merged = Object.assign({}, CL.state.user || {}, res.data);
            CL.updateUser(merged);
            CL.toast(res.message || 'Профиль сохранён');
        }).catch(function (error) {
            CL.showFormError(errorBox, error.message);
        }).finally(function () {
            CL.setLoading(button, false);
        });
    }

    function submitPassword(event) {
        event.preventDefault();
        const form = event.currentTarget;
        const button = CL.qs('button[type="submit"]', form);
        const errorBox = CL.qs('#passwordError');
        const data = new FormData(form);
        CL.hideFormError(errorBox);

        const next = String(data.get('new_password') || '');
        const confirm = String(data.get('confirm_password') || '');
        if (next.length < 8) {
            CL.showFormError(errorBox, 'Новый пароль: минимум 8 символов.');
            return;
        }
        if (next !== confirm) {
            CL.showFormError(errorBox, 'Пароли не совпадают.');
            return;
        }

        CL.setLoading(button, true);
        CL.api('/profile/password', {
            method: 'PATCH',
            body: {
                current_password: String(data.get('current_password') || ''),
                new_password: next,
                confirm_password: confirm
            }
        }).then(function (res) {
            form.reset();
            CL.toast(res.message || 'Пароль изменён');
        }).catch(function (error) {
            CL.showFormError(errorBox, error.message);
        }).finally(function () {
            CL.setLoading(button, false);
        });
    }

    /* ------------------------------ События ------------------------------- */

    function bindEvents() {
        const tabs = CL.qs('#dashTabs');
        if (tabs) {
            tabs.addEventListener('click', function (event) {
                const btn = event.target.closest('[data-tab]');
                if (btn) switchTab(btn.getAttribute('data-tab'));
            });
        }

        const bookings = CL.qs('#bookingsList');
        if (bookings) {
            bookings.addEventListener('click', async function (event) {
                const btn = event.target.closest('[data-action]');
                if (!btn) return;
                const action = btn.getAttribute('data-action');
                const id = Number(btn.getAttribute('data-id'));
                if (!id) return;

                if (action === 'review') {
                    openReviewModal(id, null);
                } else if (action === 'reschedule') {
                    openReschedule(id);
                } else if (action === 'cancel') {
                    const ok = await CL.confirm({
                        title: 'Отменить заявку?',
                        text: 'Заявка получит статус «Отменена», слот освободится, а администратор увидит изменение. Это действие нельзя отменить.',
                        okText: 'Отменить заявку',
                        danger: true
                    });
                    if (!ok) return;
                    try {
                        const res = await CL.api('/bookings/' + id + '/cancel', { method: 'PATCH', body: {} });
                        CL.toast(res.message || 'Заявка отменена');
                        await loadAll();
                        CL.refreshUnread();
                    } catch (error) {
                        CL.showError(error);
                    }
                }
            });
        }

        const reviews = CL.qs('#reviewsList');
        if (reviews) {
            reviews.addEventListener('click', async function (event) {
                const btn = event.target.closest('[data-action]');
                if (!btn) return;
                const action = btn.getAttribute('data-action');
                const id = Number(btn.getAttribute('data-id'));

                if (action === 'review') {
                    openReviewModal(id, null);
                } else if (action === 'edit-review') {
                    const review = state.reviews.find(function (r) { return Number(r.id) === id; });
                    if (review) openReviewModal(null, review);
                } else if (action === 'delete-review') {
                    const ok = await CL.confirm({
                        title: 'Удалить отзыв?',
                        text: 'Отзыв исчезнет из кабинета и с сайта. Если он вам ещё нужен, лучше отредактировать его.',
                        okText: 'Удалить',
                        danger: true
                    });
                    if (!ok) return;
                    try {
                        const res = await CL.api('/reviews/' + id, { method: 'DELETE' });
                        CL.toast(res.message || 'Отзыв удалён');
                        await loadAll();
                    } catch (error) {
                        CL.showError(error);
                    }
                }
            });
        }

        const starPicker = CL.qs('#starPicker');
        if (starPicker) {
            starPicker.addEventListener('click', function (event) {
                const btn = event.target.closest('[data-star]');
                if (btn) setReviewRating(btn.getAttribute('data-star'));
            });
        }

        const reviewComment = CL.qs('#reviewComment');
        if (reviewComment) reviewComment.addEventListener('input', updateReviewCounter);

        const reviewForm = CL.qs('#reviewForm');
        if (reviewForm) reviewForm.addEventListener('submit', function (event) { event.preventDefault(); submitReview(); });

        const rescheduleForm = CL.qs('#rescheduleForm');
        if (rescheduleForm) rescheduleForm.addEventListener('submit', submitReschedule);
        ['#rescheduleDate', '#rescheduleStart', '#rescheduleDuration'].forEach(function (selector) {
            const el = CL.qs(selector);
            if (el) el.addEventListener('change', scheduleReschedulePreview);
        });

        const profileForm = CL.qs('#profileForm');
        if (profileForm) profileForm.addEventListener('submit', submitProfile);
        const passwordForm = CL.qs('#passwordForm');
        if (passwordForm) passwordForm.addEventListener('submit', submitPassword);
    }

    document.addEventListener('DOMContentLoaded', function () {
        bindEvents();
        initRescheduleSelects();
        const hash = window.location.hash.replace('#', '');
        switchTab(['bookings', 'reviews', 'profile'].indexOf(hash) !== -1 ? hash : 'bookings');
        loadAll(true);
    });
})();
