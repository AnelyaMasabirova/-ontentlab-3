/* ==========================================================================
   Админ-панель: дашборд, заявки, залы, опции, промокоды, модерация отзывов
   ========================================================================== */
(function () {
    'use strict';

    const STATUS_LABEL = { 'new': 'Новая', scheduled: 'Съёмка назначена', completed: 'Завершена', cancelled: 'Отменена' };
    const PAYMENT_METHOD = { cash: 'наличные', sbp: 'СБП', card: 'карта' };
    const PAYMENT_STATUS = { unpaid: 'не оплачено', paid: 'оплачено', refunded: 'возврат' };
    const REVIEW_STATUS = { pending: 'На модерации', approved: 'Одобрен', hidden: 'Скрыт' };
    const REVIEW_BADGE = { pending: 'badge-pending', approved: 'badge-approved', hidden: 'badge-hidden' };

    const state = {
        tab: null,
        loaded: {},
        bookingsFilter: '',
        bookings: [],
        halls: [],
        options: [],
        promos: [],
        reviews: [],
        reviewFilter: 'all',
        hallPhotoTarget: null
    };

    const LOADERS = {
        dashboard: loadStats,
        bookings: loadBookings,
        halls: loadHalls,
        options: loadOptions,
        promos: loadPromos,
        reviews: loadReviews
    };

    /* ------------------------------ Общее -------------------------------- */

    function categoryLabel(category) {
        return category === 'service' ? 'Услуга' : 'Оборудование';
    }

    function compactMoney(value) {
        const n = Number(value) || 0;
        if (n >= 1000000) return (n / 1000000).toFixed(1).replace('.', ',') + ' млн';
        if (n >= 1000) return Math.round(n / 1000) + ' тыс.';
        return String(Math.round(n));
    }

    function adminEmpty(text) {
        return '<div class="admin-empty">' + CL.esc(text) + '</div>';
    }

    function loadingHtml(text) {
        return '<div class="loading-box"><div class="spinner"></div>' + CL.esc(text) + '</div>';
    }

    function hideError(id) {
        const el = CL.qs('#' + id);
        if (el) el.hidden = true;
    }

    function showError(id, message) {
        const el = CL.qs('#' + id);
        if (el) {
            el.textContent = message;
            el.hidden = false;
        }
    }

    function switchTab(tab) {
        if (!LOADERS[tab]) tab = 'dashboard';
        state.tab = tab;
        CL.qsa('[data-admin-tab]').forEach(function (btn) {
            btn.classList.toggle('is-active', btn.getAttribute('data-admin-tab') === tab);
        });
        CL.qsa('[data-admin-panel]').forEach(function (panel) {
            panel.hidden = panel.getAttribute('data-admin-panel') !== tab;
        });
        if (!state.loaded[tab]) {
            state.loaded[tab] = true;
            LOADERS[tab]();
        }
    }

    /* ------------------------------ Дашборд ------------------------------- */

    function monthBounds(offset) {
        const base = CL.parseDate(CL.todayISO());
        const first = new Date(base.getFullYear(), base.getMonth() + offset, 1);
        const last = new Date(base.getFullYear(), base.getMonth() + offset + 1, 0);
        return [CL.toISO(first), CL.toISO(last)];
    }

    function setPresetActive(preset) {
        CL.qsa('#statsPresets [data-preset]').forEach(function (btn) {
            btn.classList.toggle('is-active', btn.getAttribute('data-preset') === preset);
        });
    }

    function applyPreset(preset) {
        const today = CL.todayISO();
        let from = today;
        let to = today;

        if (preset === '7') {
            from = CL.addDays(today, -6);
        } else if (preset === '30') {
            from = CL.addDays(today, -29);
        } else if (preset === 'month') {
            from = today.slice(0, 8) + '01';
        } else if (preset === 'prev') {
            const bounds = monthBounds(-1);
            from = bounds[0];
            to = bounds[1];
        }

        const fromInput = CL.qs('#statsFrom');
        const toInput = CL.qs('#statsTo');
        if (fromInput) fromInput.value = from;
        if (toInput) toInput.value = to;
        setPresetActive(preset);
        loadStats();
    }

    function kpiHtml(label, value, hint, accent) {
        return '<div class="kpi' + (accent ? ' kpi-accent' : '') + '">' +
            '<span>' + CL.esc(label) + '</span>' +
            '<strong>' + value + '</strong>' +
            '<small>' + CL.esc(hint) + '</small>' +
            '</div>';
    }

    async function loadStats() {
        const fromInput = CL.qs('#statsFrom');
        const toInput = CL.qs('#statsTo');
        const kpi = CL.qs('#kpiGrid');
        if (!fromInput || !toInput || !kpi) return;

        const from = fromInput.value;
        const to = toInput.value;
        if (!from || !to) {
            CL.toast('Укажите обе даты периода.', 'info');
            return;
        }
        if (from > to) {
            CL.toast('Дата начала не может быть позже даты окончания.', 'error');
            return;
        }

        kpi.innerHTML = loadingHtml('Считаем показатели…');
        try {
            const res = await CL.api('/admin/stats', { query: { from: from, to: to } });
            renderStats(res.data);
        } catch (error) {
            kpi.innerHTML = adminEmpty(error.message || 'Не удалось загрузить статистику');
            const chart = CL.qs('#revenueChart');
            if (chart) chart.innerHTML = adminEmpty('Нет данных');
            const statuses = CL.qs('#statusBars');
            if (statuses) statuses.innerHTML = adminEmpty('Нет данных');
            const loads = CL.qs('#hallLoad');
            if (loads) loads.innerHTML = adminEmpty('Нет данных');
        }
    }

    function renderStats(data) {
        const kpi = CL.qs('#kpiGrid');
        if (kpi) {
            kpi.innerHTML =
                kpiHtml('Выручка', CL.money(data.revenue), 'за ' + data.period.days + ' дн. · ' + data.bookings + ' заявок', true) +
                kpiHtml('Заявок', String(data.bookings), data.period.from.split('-').reverse().join('.') + ' — ' + data.period.to.split('-').reverse().join('.')) +
                kpiHtml('Средний чек', CL.money(data.avg_check), 'на одну заявку') +
                kpiHtml('Часы съёмок', data.hours + ' ч', 'суммарно по всем залам') +
                kpiHtml('Загруженность', data.occupancy + '%', 'от фонда 15 ч × залы × дни');
        }

        renderRevenueChart(data);
        renderStatusBars(data);
        renderHallLoad(data);
    }

    function renderRevenueChart(data) {
        const wrap = CL.qs('#revenueChart');
        const hint = CL.qs('#revenueHint');
        if (!wrap) return;
        if (hint) {
            hint.textContent = data.grouping === 'week'
                ? 'Недельные интервалы · ' + CL.fmtDateDot(data.period.from) + ' — ' + CL.fmtDateDot(data.period.to)
                : 'Месячные интервалы · ' + CL.fmtDateDot(data.period.from) + ' — ' + CL.fmtDateDot(data.period.to);
        }

        const series = data.revenue_series || [];
        if (!series.length) {
            wrap.innerHTML = adminEmpty('За выбранный период выручки пока нет');
            return;
        }

        const max = Math.max.apply(null, series.map(function (row) { return Number(row.revenue) || 0; }).concat([1]));
        wrap.innerHTML = '<div class="bars">' + series.map(function (row) {
            const revenue = Number(row.revenue) || 0;
            const height = Math.max(2, Math.round((revenue / max) * 100));
            return '<div class="bar-col" title="' + CL.esc(row.label + ': ' + CL.money(revenue) + ', заявок: ' + row.bookings) + '">' +
                '<span class="bar-value">' + CL.esc(compactMoney(revenue)) + '</span>' +
                '<div class="bar-track"><div class="bar-fill" style="height:' + height + '%"></div></div>' +
                '<span class="bar-label">' + CL.esc(row.label) + '</span>' +
                '</div>';
        }).join('') + '</div>';
    }

    function renderStatusBars(data) {
        const wrap = CL.qs('#statusBars');
        const topBox = CL.qs('#topOption');
        const counts = {};
        (data.statuses || []).forEach(function (row) { counts[row.status] = Number(row.count) || 0; });
        const order = ['new', 'scheduled', 'completed', 'cancelled'];
        const total = order.reduce(function (sum, key) { return sum + (counts[key] || 0); }, 0);
        const colors = { 'new': '#ffb84d', scheduled: '#6aa9ff', completed: '#62d392', cancelled: '#ff6b6b' };

        if (wrap) {
            if (!total) {
                wrap.innerHTML = adminEmpty('За период нет заявок');
            } else {
                wrap.innerHTML = order.map(function (key) {
                    const count = counts[key] || 0;
                    const pct = Math.round((count / total) * 100);
                    return '<div class="status-bar-row">' +
                        '<span class="sb-name">' + CL.esc(STATUS_LABEL[key]) + '</span>' +
                        '<div class="status-bar-track"><div class="status-bar-fill" style="width:' + Math.max(count ? 3 : 0, pct) + '%; background:' + colors[key] + '"></div></div>' +
                        '<b>' + count + '</b>' +
                        '</div>';
                }).join('');
            }
        }

        if (topBox) {
            const top = data.top_option;
            if (!top) {
                topBox.innerHTML = '<div class="top-option-mark">★</div><div><strong>Популярная опция появится позже</strong><span>Пока нет заявок с дополнительными услугами</span></div>';
            } else {
                topBox.innerHTML = '<div class="top-option-mark">★</div><div><strong>' + CL.esc(top.name) + '</strong>' +
                    '<span>Выбирали ' + CL.esc(top.times) + ' раз · ' + CL.money(top.revenue || 0) + '</span></div>';
            }
        }
    }

    function renderHallLoad(data) {
        const wrap = CL.qs('#hallLoad');
        if (!wrap) return;
        const rows = data.hall_load || [];
        if (!rows.length) {
            wrap.innerHTML = adminEmpty('Нет активных залов');
            return;
        }
        wrap.innerHTML = rows.map(function (row) {
            const pct = Math.min(100, Math.max(0, Number(row.load_percent) || 0));
            return '<div class="load-item">' +
                '<div class="load-name">' + CL.esc(row.name) + '<small>' + CL.esc(row.hours) + ' ч занято</small></div>' +
                '<div class="progress"><span style="width:' + pct + '%"></span></div>' +
                '<div class="load-value">' + pct.toFixed(1).replace('.', ',') + '%<small>' + CL.money(row.revenue || 0) + '</small></div>' +
                '</div>';
        }).join('');
    }

    /* ------------------------------ Заявки -------------------------------- */

    function bookingStatusOptions(current) {
        return ['new', 'scheduled', 'completed', 'cancelled'].map(function (status) {
            return '<option value="' + status + '"' + (status === current ? ' selected' : '') + '>' + STATUS_LABEL[status] + '</option>';
        }).join('');
    }

    async function loadBookings() {
        const wrap = CL.qs('#adminBookings');
        if (!wrap) return;
        wrap.innerHTML = loadingHtml('Загружаем заявки…');
        try {
            const res = await CL.api('/admin/bookings', { query: { status: state.bookingsFilter } });
            state.bookings = res.data || [];
            renderBookings();
        } catch (error) {
            wrap.innerHTML = adminEmpty(error.message || 'Не удалось загрузить заявки');
        }
    }

    function renderBookings() {
        const wrap = CL.qs('#adminBookings');
        if (!wrap) return;

        const badge = CL.qs('#badgeBookings');
        if (badge) {
            badge.hidden = state.bookingsFilter !== '' || state.bookings.length === 0;
            badge.textContent = String(state.bookings.length);
        }

        if (!state.bookings.length) {
            wrap.innerHTML = adminEmpty(state.bookingsFilter ? 'Заявок с таким статусом нет' : 'Заявок пока нет');
            return;
        }

        const rows = state.bookings.map(function (b) {
            const current = String(b.status);
            return '<tr>' +
                '<td class="num">№' + CL.esc(b.id) + '</td>' +
                '<td><div class="td-strong">' + CL.esc(b.user_fio) + '</div><div class="td-muted">создана ' + CL.esc(CL.fmtDateDot(b.created_at)) + '</div></td>' +
                '<td>' + CL.esc(b.hall_name) + '</td>' +
                '<td class="nowrap">' + CL.esc(CL.fmtDateDot(b.shooting_date)) + '<div class="td-muted">' + CL.esc(CL.weekday(b.shooting_date, true)) + '</div></td>' +
                '<td class="num">' + CL.esc(CL.fmtTime(b.start_time)) + '–' + CL.esc(CL.fmtTime(b.end_time)) + '<div class="td-muted">' + CL.esc(b.duration_hours) + ' ч</div></td>' +
                '<td class="num td-strong">' + CL.money(b.total_price) + '</td>' +
                '<td><div class="td-muted">' + CL.esc(PAYMENT_METHOD[b.payment_method] || b.payment_method) + '</div><div>' + CL.esc(PAYMENT_STATUS[b.payment_status] || b.payment_status) + '</div></td>' +
                '<td><select class="input" data-booking-status="' + CL.esc(b.id) + '" data-current="' + CL.esc(current) + '" aria-label="Статус заявки ' + CL.esc(b.id) + '">' +
                bookingStatusOptions(current) + '</select></td>' +
                '</tr>';
        }).join('');

        wrap.innerHTML = '<table class="data">' +
            '<thead><tr><th>№</th><th>Клиент</th><th>Зал</th><th>Дата</th><th>Время</th><th>Сумма</th><th>Оплата</th><th>Статус</th></tr></thead>' +
            '<tbody>' + rows + '</tbody></table>';
    }

    async function changeBookingStatus(select) {
        const id = select.getAttribute('data-booking-status');
        const previous = select.getAttribute('data-current');
        const next = select.value;
        if (next === previous) return;

        const ok = await CL.confirm({
            title: 'Изменить статус заявки?',
            text: 'Заявка №' + id + ': «' + STATUS_LABEL[previous] + '» → «' + STATUS_LABEL[next] + '». Клиент получит уведомление, а занятость слота пересчитается.',
            okText: 'Изменить статус',
            danger: next === 'cancelled'
        });
        if (!ok) {
            select.value = previous;
            return;
        }

        select.disabled = true;
        try {
            const res = await CL.api('/admin/bookings/' + id + '/status', { method: 'PATCH', body: { status: next } });
            CL.toast(res.message || 'Статус обновлён');
            await loadBookings();
        } catch (error) {
            CL.showError(error);
            select.value = previous;
            select.disabled = false;
        }
    }

    /* ------------------------------- Залы --------------------------------- */

    async function loadHalls() {
        const wrap = CL.qs('#adminHalls');
        if (!wrap) return;
        wrap.innerHTML = loadingHtml('Загружаем залы…');
        try {
            const res = await CL.api('/admin/halls');
            state.halls = res.data || [];
            renderHalls();
        } catch (error) {
            wrap.innerHTML = adminEmpty(error.message || 'Не удалось загрузить залы');
        }
    }

    function renderHalls() {
        const wrap = CL.qs('#adminHalls');
        if (!wrap) return;
        if (!state.halls.length) {
            wrap.innerHTML = adminEmpty('Залов пока нет. Нажмите «Добавить зал», чтобы создать первый.');
            return;
        }

        wrap.innerHTML = state.halls.map(function (hall) {
            const images = hall.images || [];
            const cover = hall.image_path || (images[0] && images[0].image_path) || '';
            const active = Number(hall.is_active) === 1;

            let photos = images.map(function (image) {
                return '<div class="photo-thumb">' +
                    '<img src="' + CL.esc(CL.asset(image.image_path)) + '" alt="Фото зала ' + CL.esc(hall.name) + '" loading="lazy">' +
                    '<button class="photo-del" type="button" data-del-image="' + CL.esc(image.id) + '" title="Удалить фотографию" aria-label="Удалить фотографию">×</button>' +
                    '</div>';
            }).join('');
            if (!photos && cover) {
                photos = '<div class="photo-thumb"><img src="' + CL.esc(CL.asset(cover)) + '" alt="Фото зала ' + CL.esc(hall.name) + '" loading="lazy"></div>';
            }

            return '<article class="admin-hall">' +
                '<div class="admin-hall-cover">' +
                (cover ? '<img src="' + CL.esc(CL.asset(cover)) + '" alt="' + CL.esc(hall.name) + '" loading="lazy">' : '') +
                (active ? '<span class="badge badge-approved">Активен</span>' : '<span class="badge badge-hidden">Скрыт</span>') +
                '</div>' +
                '<div class="admin-hall-body">' +
                '<div class="admin-hall-top"><h3>' + CL.esc(hall.name) + '</h3><span class="admin-hall-price">' + CL.money(hall.price_per_hour) + ' / час</span></div>' +
                '<p class="admin-hall-desc">' + CL.esc(hall.description || 'Описание не заполнено') + '</p>' +
                '<div class="admin-hall-meta"><span>' + CL.esc(hall.area) + ' м²</span><span>потолки ' + CL.esc(hall.ceiling_height) + ' м</span><span>фото: ' + images.length + '</span></div>' +
                '<div class="photo-strip">' + photos +
                '<button class="btn btn-sm btn-ghost" type="button" data-upload-hall="' + CL.esc(hall.id) + '">+ Фото</button>' +
                '</div>' +
                '<div class="admin-hall-actions">' +
                '<button class="btn btn-sm btn-ghost" type="button" data-edit-hall="' + CL.esc(hall.id) + '">Редактировать</button>' +
                '<button class="btn btn-sm btn-danger" type="button" data-delete-hall="' + CL.esc(hall.id) + '">Удалить</button>' +
                '</div>' +
                '</div>' +
                '</article>';
        }).join('');
    }

    function openHallModal(hall) {
        const title = CL.qs('#hallModalTitle');
        if (title) title.textContent = hall ? 'Редактировать зал' : 'Новый зал';
        CL.qs('#hallId').value = hall ? hall.id : '';
        CL.qs('#hallName').value = hall ? (hall.name || '') : '';
        CL.qs('#hallPrice').value = hall ? hall.price_per_hour : 2500;
        CL.qs('#hallArea').value = hall ? hall.area : 50;
        CL.qs('#hallCeiling').value = hall ? hall.ceiling_height : 3;
        CL.qs('#hallDescription').value = hall ? (hall.description || '') : '';
        CL.qs('#hallRules').value = hall ? (hall.rules || '') : '';
        CL.qs('#hallEquipment').value = hall ? (hall.base_equipment || '') : '';
        CL.qs('#hallActive').checked = hall ? Number(hall.is_active) === 1 : true;
        hideError('hallError');
        CL.openModal('hallModal');
    }

    async function submitHall(event) {
        event.preventDefault();
        const id = CL.qs('#hallId').value;
        const button = CL.qs('#hallSubmit');
        hideError('hallError');

        const payload = {
            name: CL.qs('#hallName').value.trim(),
            description: CL.qs('#hallDescription').value.trim(),
            area: Number(CL.qs('#hallArea').value) || 0,
            ceiling_height: Number(CL.qs('#hallCeiling').value) || 0,
            price_per_hour: Number(CL.qs('#hallPrice').value) || 0,
            rules: CL.qs('#hallRules').value.trim(),
            base_equipment: CL.qs('#hallEquipment').value.trim(),
            is_active: CL.qs('#hallActive').checked ? 1 : 0
        };

        if (!payload.name) { showError('hallError', 'Укажите название зала.'); return; }
        if (payload.price_per_hour <= 0) { showError('hallError', 'Цена часа должна быть больше нуля.'); return; }

        CL.setLoading(button, true);
        try {
            const res = id
                ? await CL.api('/admin/halls/' + id, { method: 'PUT', body: payload })
                : await CL.api('/admin/halls', { method: 'POST', body: payload });
            CL.closeModal('hallModal');
            CL.toast(res.message || 'Зал сохранён');
            await loadHalls();
            if (!id) CL.toast('Зал создан — теперь можно загрузить фотографии', 'info');
        } catch (error) {
            showError('hallError', error.message);
        } finally {
            CL.setLoading(button, false);
        }
    }

    async function uploadHallPhoto(file) {
        const hallId = state.hallPhotoTarget;
        if (!hallId || !file) return;
        if (file.size > 5 * 1024 * 1024) {
            CL.toast('Файл больше 5 МБ. Сожмите фотографию и попробуйте снова.', 'error');
            return;
        }

        const form = new FormData();
        form.append('image', file);
        CL.toast('Загружаем фотографию…', 'info');
        try {
            const res = await CL.api('/admin/halls/' + hallId + '/image', { method: 'POST', form: form });
            CL.toast(res.message || 'Фотография загружена');
            await loadHalls();
        } catch (error) {
            CL.showError(error);
        }
    }

    /* ------------------------------- Опции -------------------------------- */

    async function loadOptions() {
        const wrap = CL.qs('#adminOptions');
        if (!wrap) return;
        wrap.innerHTML = loadingHtml('Загружаем опции…');
        try {
            const res = await CL.api('/admin/options');
            state.options = res.data || [];
            renderOptions();
        } catch (error) {
            wrap.innerHTML = adminEmpty(error.message || 'Не удалось загрузить опции');
        }
    }

    function renderOptions() {
        const wrap = CL.qs('#adminOptions');
        if (!wrap) return;
        if (!state.options.length) {
            wrap.innerHTML = adminEmpty('Опций пока нет. Добавьте первую — она появится в форме бронирования.');
            return;
        }

        const rows = state.options.map(function (option) {
            const active = Number(option.is_active) === 1;
            return '<tr>' +
                '<td><div class="td-strong">' + CL.esc(option.name) + '</div><div class="td-muted">' + CL.esc(option.description || '') + '</div></td>' +
                '<td>' + CL.esc(categoryLabel(option.category)) + '</td>' +
                '<td class="num td-strong">' + CL.money(option.price) + '</td>' +
                '<td><label class="switch"><input type="checkbox" data-option-active="' + CL.esc(option.id) + '"' + (active ? ' checked' : '') + '><span class="switch-track"></span></label></td>' +
                '<td><div class="table-actions">' +
                '<button class="btn btn-sm btn-ghost" type="button" data-option-edit="' + CL.esc(option.id) + '">Изменить</button>' +
                '<button class="btn btn-sm btn-danger" type="button" data-option-delete="' + CL.esc(option.id) + '">Удалить</button>' +
                '</div></td>' +
                '</tr>';
        }).join('');

        wrap.innerHTML = '<table class="data" style="min-width:680px;">' +
            '<thead><tr><th>Название</th><th>Категория</th><th>Цена</th><th>Доступна</th><th></th></tr></thead>' +
            '<tbody>' + rows + '</tbody></table>';
    }

    function openOptionModal(option) {
        const title = CL.qs('#optionModalTitle');
        if (title) title.textContent = option ? 'Редактировать опцию' : 'Новая опция';
        CL.qs('#optionId').value = option ? option.id : '';
        CL.qs('#optionName').value = option ? (option.name || '') : '';
        CL.qs('#optionCategory').value = option ? (option.category || 'equipment') : 'equipment';
        CL.qs('#optionPrice').value = option ? option.price : 500;
        CL.qs('#optionDescription').value = option ? (option.description || '') : '';
        CL.qs('#optionActive').checked = option ? Number(option.is_active) === 1 : true;
        hideError('optionError');
        CL.openModal('optionModal');
    }

    async function submitOption(event) {
        event.preventDefault();
        const id = CL.qs('#optionId').value;
        const button = CL.qs('#optionSubmit');
        hideError('optionError');

        const payload = {
            name: CL.qs('#optionName').value.trim(),
            category: CL.qs('#optionCategory').value,
            price: Number(CL.qs('#optionPrice').value) || 0,
            description: CL.qs('#optionDescription').value.trim(),
            is_active: CL.qs('#optionActive').checked ? 1 : 0
        };
        if (!payload.name) { showError('optionError', 'Укажите название опции.'); return; }

        CL.setLoading(button, true);
        try {
            const res = id
                ? await CL.api('/admin/options/' + id, { method: 'PUT', body: payload })
                : await CL.api('/admin/options', { method: 'POST', body: payload });
            CL.closeModal('optionModal');
            CL.toast(res.message || 'Опция сохранена');
            await loadOptions();
        } catch (error) {
            showError('optionError', error.message);
        } finally {
            CL.setLoading(button, false);
        }
    }

    /* ------------------------------ Промокоды ----------------------------- */

    async function loadPromos() {
        const wrap = CL.qs('#adminPromos');
        if (!wrap) return;
        wrap.innerHTML = loadingHtml('Загружаем промокоды…');
        try {
            const res = await CL.api('/admin/promos');
            state.promos = res.data || [];
            renderPromos();
        } catch (error) {
            wrap.innerHTML = adminEmpty(error.message || 'Не удалось загрузить промокоды');
        }
    }

    function promoPeriod(promo) {
        if (!promo.valid_from && !promo.valid_until) return 'без ограничений';
        const from = promo.valid_from ? CL.fmtDateDot(promo.valid_from) : '…';
        const until = promo.valid_until ? CL.fmtDateDot(promo.valid_until) : '…';
        return from + ' — ' + until;
    }

    function renderPromos() {
        const wrap = CL.qs('#adminPromos');
        if (!wrap) return;
        if (!state.promos.length) {
            wrap.innerHTML = adminEmpty('Промокодов пока нет. Создайте первый, чтобы давать скидки клиентам.');
            return;
        }

        const rows = state.promos.map(function (promo) {
            const active = Number(promo.is_active) === 1;
            const discount = promo.discount_type === 'percent'
                ? '−' + Number(promo.discount_value) + '%'
                : '−' + CL.money(promo.discount_value);
            const limit = promo.usage_limit === null || promo.usage_limit === undefined ? '∞' : promo.usage_limit;

            return '<tr>' +
                '<td><div class="td-strong" style="letter-spacing:.04em;">' + CL.esc(promo.code) + '</div><div class="td-muted">создан ' + CL.esc(CL.fmtDateDot(promo.created_at)) + '</div></td>' +
                '<td class="num td-strong">' + CL.esc(discount) + '</td>' +
                '<td class="nowrap">' + CL.esc(promoPeriod(promo)) + '</td>' +
                '<td class="num">' + CL.esc(promo.used_count) + ' / ' + CL.esc(limit) + '</td>' +
                '<td><label class="switch"><input type="checkbox" data-promo-active="' + CL.esc(promo.id) + '"' + (active ? ' checked' : '') + '><span class="switch-track"></span></label></td>' +
                '<td><div class="table-actions">' +
                '<button class="btn btn-sm btn-ghost" type="button" data-promo-edit="' + CL.esc(promo.id) + '">Изменить</button>' +
                '<button class="btn btn-sm btn-danger" type="button" data-promo-delete="' + CL.esc(promo.id) + '">Удалить</button>' +
                '</div></td>' +
                '</tr>';
        }).join('');

        wrap.innerHTML = '<table class="data" style="min-width:860px;">' +
            '<thead><tr><th>Код</th><th>Скидка</th><th>Период</th><th>Использовано</th><th>Активен</th><th></th></tr></thead>' +
            '<tbody>' + rows + '</tbody></table>';
    }

    function openPromoModal(promo) {
        const title = CL.qs('#promoModalTitle');
        if (title) title.textContent = promo ? 'Редактировать промокод' : 'Новый промокод';
        CL.qs('#promoId').value = promo ? promo.id : '';
        CL.qs('#promoCode').value = promo ? (promo.code || '') : '';
        CL.qs('#promoType').value = promo ? (promo.discount_type || 'percent') : 'percent';
        CL.qs('#promoValue').value = promo ? promo.discount_value : 10;
        CL.qs('#promoFrom').value = promo && promo.valid_from ? promo.valid_from : '';
        CL.qs('#promoUntil').value = promo && promo.valid_until ? promo.valid_until : '';
        CL.qs('#promoLimit').value = promo && promo.usage_limit !== null && promo.usage_limit !== undefined ? promo.usage_limit : '';
        CL.qs('#promoActive').checked = promo ? Number(promo.is_active) === 1 : true;
        hideError('promoError');
        CL.openModal('promoModal');
    }

    async function submitPromo(event) {
        event.preventDefault();
        const id = CL.qs('#promoId').value;
        const button = CL.qs('#promoSubmit');
        hideError('promoError');

        const payload = {
            code: CL.qs('#promoCode').value.trim().toUpperCase(),
            discount_type: CL.qs('#promoType').value,
            discount_value: Number(CL.qs('#promoValue').value) || 0,
            valid_from: CL.qs('#promoFrom').value || '',
            valid_until: CL.qs('#promoUntil').value || '',
            usage_limit: CL.qs('#promoLimit').value === '' ? '' : Number(CL.qs('#promoLimit').value),
            is_active: CL.qs('#promoActive').checked ? 1 : 0
        };

        if (!payload.code) { showError('promoError', 'Укажите код промокода.'); return; }
        if (payload.discount_value <= 0) { showError('promoError', 'Размер скидки должен быть больше нуля.'); return; }
        if (payload.discount_type === 'percent' && payload.discount_value > 100) {
            showError('promoError', 'Скидка в процентах не может превышать 100%.');
            return;
        }
        if (payload.valid_from && payload.valid_until && payload.valid_from > payload.valid_until) {
            showError('promoError', 'Дата окончания раньше даты начала.');
            return;
        }

        CL.setLoading(button, true);
        try {
            const res = id
                ? await CL.api('/admin/promos/' + id, { method: 'PUT', body: payload })
                : await CL.api('/admin/promos', { method: 'POST', body: payload });
            CL.closeModal('promoModal');
            CL.toast(res.message || 'Промокод сохранён');
            await loadPromos();
        } catch (error) {
            showError('promoError', error.message);
        } finally {
            CL.setLoading(button, false);
        }
    }

    /* ------------------------------- Отзывы ------------------------------- */

    async function loadReviews() {
        const wrap = CL.qs('#adminReviews');
        if (!wrap) return;
        wrap.innerHTML = loadingHtml('Загружаем отзывы…');
        try {
            const res = await CL.api('/admin/reviews');
            state.reviews = res.data || [];
            renderReviews();
        } catch (error) {
            wrap.innerHTML = adminEmpty(error.message || 'Не удалось загрузить отзывы');
        }
    }

    function updateReviewFilters() {
        const counts = { all: state.reviews.length, pending: 0, approved: 0, hidden: 0 };
        state.reviews.forEach(function (review) { counts[review.status] = (counts[review.status] || 0) + 1; });
        const labels = { all: 'Все', pending: 'На модерации', approved: 'Одобренные', hidden: 'Скрытые' };

        CL.qsa('#reviewFilters [data-review-filter]').forEach(function (btn) {
            const key = btn.getAttribute('data-review-filter');
            btn.classList.toggle('is-active', key === state.reviewFilter);
            btn.textContent = labels[key] + ' · ' + (counts[key] || 0);
        });

        const badge = CL.qs('#badgeReviews');
        if (badge) {
            badge.hidden = counts.pending === 0;
            badge.textContent = String(counts.pending);
        }
    }

    function reviewActions(review) {
        const buttons = [];
        if (review.status !== 'approved') {
            buttons.push('<button class="btn btn-sm" type="button" data-review-action="approved" data-id="' + CL.esc(review.id) + '">Одобрить</button>');
        }
        if (review.status !== 'hidden') {
            buttons.push('<button class="btn btn-sm btn-ghost" type="button" data-review-action="hidden" data-id="' + CL.esc(review.id) + '">Скрыть</button>');
        }
        if (review.status !== 'pending') {
            buttons.push('<button class="btn btn-sm btn-ghost" type="button" data-review-action="pending" data-id="' + CL.esc(review.id) + '">На модерацию</button>');
        }
        return buttons.join('');
    }

    function renderReviews() {
        const wrap = CL.qs('#adminReviews');
        if (!wrap) return;
        updateReviewFilters();

        const list = state.reviews.filter(function (review) {
            return state.reviewFilter === 'all' || review.status === state.reviewFilter;
        });

        if (!list.length) {
            wrap.innerHTML = adminEmpty(state.reviewFilter === 'all' ? 'Отзывов пока нет' : 'Отзывов с таким статусом нет');
            return;
        }

        wrap.innerHTML = list.map(function (review) {
            return '<article class="mod-review' + (review.status === 'pending' ? ' is-pending' : '') + '">' +
                '<div>' +
                '<div class="mod-review-head">' +
                '<strong>' + CL.esc(review.author) + '</strong>' +
                '<span>· ' + CL.esc(review.hall_name) + '</span>' +
                '<span class="badge ' + CL.esc(REVIEW_BADGE[review.status] || 'badge-pending') + '">' + CL.esc(REVIEW_STATUS[review.status] || review.status) + '</span>' +
                '</div>' +
                '<div style="margin-bottom:8px;">' + CL.starsHtml(review.rating) + ' <span class="review-row-date">' + CL.esc(CL.fmtDate(review.created_at)) + '</span></div>' +
                '<p>' + CL.esc(review.comment || 'Без комментария') + '</p>' +
                '</div>' +
                '<div class="mod-review-actions">' + reviewActions(review) + '</div>' +
                '</article>';
        }).join('');
    }

    async function moderateReview(button) {
        const id = button.getAttribute('data-id');
        const status = button.getAttribute('data-review-action');
        CL.setLoading(button, true);
        try {
            const res = await CL.api('/admin/reviews/' + id, { method: 'PATCH', body: { status: status } });
            CL.toast(res.message || 'Статус отзыва обновлён');
            await loadReviews();
        } catch (error) {
            CL.showError(error);
            CL.setLoading(button, false);
        }
    }

    /* ------------------------------ События ------------------------------- */

    function bindEvents() {
        CL.qsa('[data-admin-tab]').forEach(function (btn) {
            btn.addEventListener('click', function () { switchTab(btn.getAttribute('data-admin-tab')); });
        });

        // Дашборд
        const apply = CL.qs('#statsApply');
        if (apply) apply.addEventListener('click', function () {
            setPresetActive(null);
            loadStats();
        });
        const presets = CL.qs('#statsPresets');
        if (presets) presets.addEventListener('click', function (event) {
            const btn = event.target.closest('[data-preset]');
            if (btn) applyPreset(btn.getAttribute('data-preset'));
        });

        // Заявки
        const filter = CL.qs('#bookingsStatusFilter');
        if (filter) filter.addEventListener('change', function () {
            state.bookingsFilter = filter.value;
            loadBookings();
        });
        const refresh = CL.qs('#bookingsRefresh');
        if (refresh) refresh.addEventListener('click', loadBookings);
        const bookingsWrap = CL.qs('#adminBookings');
        if (bookingsWrap) bookingsWrap.addEventListener('change', function (event) {
            const select = event.target.closest('select[data-booking-status]');
            if (select) changeBookingStatus(select);
        });

        // Залы
        const addHall = CL.qs('#addHallBtn');
        if (addHall) addHall.addEventListener('click', function () { openHallModal(null); });
        const hallsWrap = CL.qs('#adminHalls');
        if (hallsWrap) hallsWrap.addEventListener('click', async function (event) {
            const upload = event.target.closest('[data-upload-hall]');
            if (upload) {
                state.hallPhotoTarget = upload.getAttribute('data-upload-hall');
                const input = CL.qs('#hallPhotoInput');
                if (input) {
                    input.value = '';
                    input.click();
                }
                return;
            }

            const delImage = event.target.closest('[data-del-image]');
            if (delImage) {
                const ok = await CL.confirm({
                    title: 'Удалить фотографию?',
                    text: 'Файл будет удалён с сервера. Если это была обложка, её место займёт следующее фото.',
                    okText: 'Удалить',
                    danger: true
                });
                if (!ok) return;
                try {
                    const res = await CL.api('/admin/halls/images/' + delImage.getAttribute('data-del-image'), { method: 'DELETE' });
                    CL.toast(res.message || 'Фотография удалена');
                    await loadHalls();
                } catch (error) {
                    CL.showError(error);
                }
                return;
            }

            const edit = event.target.closest('[data-edit-hall]');
            if (edit) {
                const hall = state.halls.find(function (h) { return Number(h.id) === Number(edit.getAttribute('data-edit-hall')); });
                if (hall) openHallModal(hall);
                return;
            }

            const del = event.target.closest('[data-delete-hall]');
            if (del) {
                const hall = state.halls.find(function (h) { return Number(h.id) === Number(del.getAttribute('data-delete-hall')); });
                const ok = await CL.confirm({
                    title: 'Удалить зал?',
                    text: 'Зал «' + (hall ? hall.name : '') + '» и его фотографии будут удалены. Если по залу уже есть заявки, удаление будет отклонено — такой зал можно только скрыть.',
                    okText: 'Удалить зал',
                    danger: true
                });
                if (!ok) return;
                try {
                    const res = await CL.api('/admin/halls/' + del.getAttribute('data-delete-hall'), { method: 'DELETE' });
                    CL.toast(res.message || 'Зал удалён');
                    await loadHalls();
                } catch (error) {
                    CL.showError(error);
                }
            }
        });

        const photoInput = CL.qs('#hallPhotoInput');
        if (photoInput) photoInput.addEventListener('change', async function () {
            const file = photoInput.files && photoInput.files[0];
            if (!file) return;
            await uploadHallPhoto(file);
            photoInput.value = '';
            state.hallPhotoTarget = null;
        });

        const hallForm = CL.qs('#hallForm');
        if (hallForm) hallForm.addEventListener('submit', submitHall);

        // Опции
        const addOption = CL.qs('#addOptionBtn');
        if (addOption) addOption.addEventListener('click', function () { openOptionModal(null); });
        const optionsWrap = CL.qs('#adminOptions');
        if (optionsWrap) {
            optionsWrap.addEventListener('click', async function (event) {
                const edit = event.target.closest('[data-option-edit]');
                if (edit) {
                    const option = state.options.find(function (o) { return Number(o.id) === Number(edit.getAttribute('data-option-edit')); });
                    if (option) openOptionModal(option);
                    return;
                }
                const del = event.target.closest('[data-option-delete]');
                if (del) {
                    const ok = await CL.confirm({
                        title: 'Удалить опцию?',
                        text: 'Если опция уже используется в заявках, удаление будет отклонено. В этом случае просто отключите её.',
                        okText: 'Удалить',
                        danger: true
                    });
                    if (!ok) return;
                    try {
                        const res = await CL.api('/admin/options/' + del.getAttribute('data-option-delete'), { method: 'DELETE' });
                        CL.toast(res.message || 'Опция удалена');
                        await loadOptions();
                    } catch (error) {
                        CL.showError(error);
                    }
                }
            });
            optionsWrap.addEventListener('change', async function (event) {
                const input = event.target.closest('input[data-option-active]');
                if (!input) return;
                const id = input.getAttribute('data-option-active');
                input.disabled = true;
                try {
                    const res = await CL.api('/admin/options/' + id, { method: 'PUT', body: { is_active: input.checked ? 1 : 0 } });
                    CL.toast(res.message || 'Опция обновлена');
                    await loadOptions();
                } catch (error) {
                    input.checked = !input.checked;
                    input.disabled = false;
                    CL.showError(error);
                }
            });
        }
        const optionForm = CL.qs('#optionForm');
        if (optionForm) optionForm.addEventListener('submit', submitOption);

        // Промокоды
        const addPromo = CL.qs('#addPromoBtn');
        if (addPromo) addPromo.addEventListener('click', function () { openPromoModal(null); });
        const promosWrap = CL.qs('#adminPromos');
        if (promosWrap) {
            promosWrap.addEventListener('click', async function (event) {
                const edit = event.target.closest('[data-promo-edit]');
                if (edit) {
                    const promo = state.promos.find(function (p) { return Number(p.id) === Number(edit.getAttribute('data-promo-edit')); });
                    if (promo) openPromoModal(promo);
                    return;
                }
                const del = event.target.closest('[data-promo-delete]');
                if (del) {
                    const ok = await CL.confirm({
                        title: 'Удалить промокод?',
                        text: 'Клиенты больше не смогут применить этот код. Уже созданные заявки сохранят свою скидку.',
                        okText: 'Удалить',
                        danger: true
                    });
                    if (!ok) return;
                    try {
                        const res = await CL.api('/admin/promos/' + del.getAttribute('data-promo-delete'), { method: 'DELETE' });
                        CL.toast(res.message || 'Промокод удалён');
                        await loadPromos();
                    } catch (error) {
                        CL.showError(error);
                    }
                }
            });
            promosWrap.addEventListener('change', async function (event) {
                const input = event.target.closest('input[data-promo-active]');
                if (!input) return;
                const id = input.getAttribute('data-promo-active');
                input.disabled = true;
                try {
                    const res = await CL.api('/admin/promos/' + id, { method: 'PUT', body: { is_active: input.checked ? 1 : 0 } });
                    CL.toast(res.message || 'Промокод обновлён');
                    await loadPromos();
                } catch (error) {
                    input.checked = !input.checked;
                    input.disabled = false;
                    CL.showError(error);
                }
            });
        }
        const promoForm = CL.qs('#promoForm');
        if (promoForm) promoForm.addEventListener('submit', submitPromo);

        // Отзывы
        const reviewFilters = CL.qs('#reviewFilters');
        if (reviewFilters) reviewFilters.addEventListener('click', function (event) {
            const btn = event.target.closest('[data-review-filter]');
            if (!btn) return;
            state.reviewFilter = btn.getAttribute('data-review-filter');
            renderReviews();
        });
        const reviewsWrap = CL.qs('#adminReviews');
        if (reviewsWrap) reviewsWrap.addEventListener('click', function (event) {
            const btn = event.target.closest('[data-review-action]');
            if (btn) moderateReview(btn);
        });
    }

    function initDateDefaults() {
        const today = CL.todayISO();
        const fromInput = CL.qs('#statsFrom');
        const toInput = CL.qs('#statsTo');
        if (fromInput) fromInput.value = today.slice(0, 8) + '01';
        if (toInput) toInput.value = today;
    }

    document.addEventListener('DOMContentLoaded', function () {
        initDateDefaults();
        bindEvents();
        switchTab('dashboard');
    });
})();
