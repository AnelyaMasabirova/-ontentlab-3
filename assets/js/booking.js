/* ==========================================================================
   Бронирование: календарь слотов, длительность 1–12 ч, живой расчёт и отправка
   ========================================================================== */
(function () {
    'use strict';

    const WORK_START = 8 * 60;   // 08:00
    const WORK_END = 23 * 60;    // 23:00
    const MAX_HOURS = 12;
    const SLOT_COUNT = 15;       // старты 08:00 … 22:00
    const ADVANCE_DAYS = 45;
    const STRIP_DAYS = 14;

    const state = {
        halls: [],
        hall: null,
        options: [],
        date: CL.todayISO(),
        start: null,
        hours: 2,
        selectedOptions: new Set(),
        payment: 'cash',
        promoApplied: '',
        promoMessage: '',
        busy: [],
        scheduleFrom: null,
        scheduleTo: null,
        scheduleHall: null,
        preview: null,
        previewKey: null,
        previewError: null,
        previewLoading: false,
        previewSeq: 0,
        submitting: false,
        nowMin: toMin(CL.nowTime || '00:00')
    };

    function toMin(value) {
        const parts = String(value || '00:00').split(':').map(Number);
        return (parts[0] || 0) * 60 + (parts[1] || 0);
    }

    function toTime(minutes) {
        return pad2(Math.floor(minutes / 60)) + ':' + pad2(minutes % 60);
    }

    function pad2(n) {
        return String(n).padStart(2, '0');
    }

    function todayStr() {
        return CL.todayISO();
    }

    function maxDateStr() {
        return CL.addDays(todayStr(), ADVANCE_DAYS);
    }

    function isPastSlot(date, startMin) {
        if (date < todayStr()) return true;
        if (date === todayStr() && startMin <= state.nowMin) return true;
        return false;
    }

    function busyFor(date) {
        return state.busy
            .filter(function (slot) { return String(slot.work_date).slice(0, 10) === date; })
            .map(function (slot) {
                return { start: toMin(slot.start_time), end: toMin(slot.end_time) };
            })
            .sort(function (a, b) { return a.start - b.start; });
    }

    function isBusy(date, fromMin, toMinute) {
        return busyFor(date).some(function (slot) {
            return slot.start < toMinute && slot.end > fromMin;
        });
    }

    function maxHours(date, startMin) {
        if (startMin < WORK_START || startMin >= WORK_END) return 0;
        if (isPastSlot(date, startMin)) return 0;
        if (isBusy(date, startMin, startMin + 1)) return 0;

        let limit = Math.min(WORK_END, startMin + MAX_HOURS * 60);
        busyFor(date).forEach(function (slot) {
            if (slot.end <= startMin) return;
            if (slot.start >= startMin) limit = Math.min(limit, slot.start);
        });
        return Math.max(0, Math.floor((limit - startMin) / 60));
    }

    function freeHours(date) {
        if (date < todayStr()) return null;
        let from = WORK_START;
        if (date === todayStr()) from = Math.max(WORK_START, state.nowMin);
        let free = Math.max(0, WORK_END - from);
        busyFor(date).forEach(function (slot) {
            const a = Math.max(slot.start, from);
            const b = Math.min(slot.end, WORK_END);
            if (b > a) free -= (b - a);
        });
        return Math.max(0, Math.round(free / 60));
    }

    /* ----------------------------- Отрисовка ------------------------------ */

    function renderHallPicks() {
        const wrap = CL.qs('#hallPicks');
        if (!wrap) return;

        wrap.innerHTML = state.halls.map(function (hall) {
            const active = state.hall && Number(hall.id) === Number(state.hall.id);
            const images = hall.images || [];
            const image = hall.image_path || (images[0] && images[0].image_path) || '';
            return '<button type="button" class="hall-pick' + (active ? ' is-active' : '') + '" data-hall-id="' + CL.esc(hall.id) + '" aria-pressed="' + (active ? 'true' : 'false') + '">' +
                (image ? '<img src="' + CL.esc(CL.asset(image)) + '" alt="' + CL.esc(hall.name) + '">' : '') +
                '<span class="hall-pick-body">' +
                '<strong>' + CL.esc(hall.name) + '</strong>' +
                '<span>' + CL.money(hall.price_per_hour) + '/час · ' + CL.esc(hall.area) + ' м²</span>' +
                '</span>' +
                '<span class="hall-pick-check" aria-hidden="true">\u2713</span>' +
                '</button>';
        }).join('');

        const rate = CL.qs('#hallRate');
        if (rate && state.hall) {
            rate.innerHTML = CL.money(state.hall.price_per_hour) + ' / час<br>' + CL.esc(state.hall.area) + ' м² · потолки ' + CL.esc(state.hall.ceiling_height) + ' м';
        }
    }

    function renderRules() {
        const name = CL.qs('#rulesHallName');
        const rules = CL.qs('#rulesText');
        const equipment = CL.qs('#baseEquipment');
        if (!state.hall) return;
        if (name) name.textContent = 'Зал «' + state.hall.name + '»';
        if (rules) rules.textContent = state.hall.rules || 'Правила для этого зала не указаны.';
        if (equipment) equipment.textContent = state.hall.base_equipment || 'Базовое оборудование не указано.';
    }

    function renderOptions() {
        const wrap = CL.qs('#optionGrid');
        if (!wrap) return;

        if (!state.options.length) {
            wrap.innerHTML = '<div class="empty" style="grid-column: 1 / -1;">Дополнительные опции пока не подключены — всё нужное уже входит в аренду.</div>';
            return;
        }

        const groups = [
            { key: 'equipment', title: 'Оборудование' },
            { key: 'service', title: 'Услуги' }
        ];
        let html = '';
        groups.forEach(function (group) {
            const items = state.options.filter(function (option) { return option.category === group.key; });
            if (!items.length) return;
            html += '<div class="option-group-label">' + group.title + '</div>';
            html += items.map(function (option) {
                const checked = state.selectedOptions.has(Number(option.id)) ? ' checked' : '';
                return '<label class="option-check">' +
                    '<input type="checkbox" value="' + CL.esc(option.id) + '" data-option-id="' + CL.esc(option.id) + '"' + checked + '>' +
                    '<span class="option-check-box" aria-hidden="true">\u2713</span>' +
                    '<span class="option-check-text">' +
                    '<strong>' + CL.esc(option.name) + '</strong>' +
                    '<span>' + CL.esc(option.description || '') + '</span>' +
                    '</span>' +
                    '<span class="option-check-price">+' + CL.money(option.price) + '</span>' +
                    '</label>';
            }).join('');
        });
        wrap.innerHTML = html;
    }

    function renderDateStrip() {
        const strip = CL.qs('#dateStrip');
        if (!strip) return;

        const days = [];
        const today = todayStr();
        for (let i = 0; i < STRIP_DAYS; i++) days.push(CL.addDays(today, i));
        if (days.indexOf(state.date) === -1) days.unshift(state.date);

        strip.innerHTML = days.map(function (date) {
            const d = CL.parseDate(date);
            const active = date === state.date;
            const free = freeHours(date);
            let loadText = '—';
            if (free !== null) loadText = free > 0 ? free + ' ч своб.' : 'нет мест';
            return '<button type="button" class="date-chip' + (active ? ' is-active' : '') + '" data-date="' + date + '" aria-pressed="' + (active ? 'true' : 'false') + '">' +
                '<span class="date-chip-week">' + CL.weekday(date, true) + '</span>' +
                '<span class="date-chip-day">' + d.getDate() + '</span>' +
                '<span class="date-chip-month">' + CL.monthsShort[d.getMonth()] + '</span>' +
                '<span class="date-chip-load">' + loadText + '</span>' +
                '</button>';
        }).join('');
    }

    function renderSlots() {
        const grid = CL.qs('#slotGrid');
        const hint = CL.qs('#slotHint');
        const empty = CL.qs('#slotEmpty');
        if (!grid || !state.hall) return;

        const date = state.date;
        const hours = state.hours;
        let freeCount = 0;
        let html = '';

        for (let i = 0; i < SLOT_COUNT; i++) {
            const startMin = WORK_START + i * 60;
            const busy = isBusy(date, startMin, startMin + 60);
            const past = isPastSlot(date, startMin);
            const disabled = busy || past;

            let cls = 'slot';
            if (busy) cls += ' is-busy';
            if (past) cls += ' is-past';
            if (!disabled) freeCount++;

            if (state.start !== null && !disabled) {
                if (startMin === state.start) {
                    cls += ' is-selected';
                } else if (startMin > state.start && startMin < state.start + hours * 60) {
                    cls += ' is-range';
                }
            }

            let title = 'Свободно';
            if (busy) title = 'Занято';
            if (past) title = 'Время уже прошло';

            html += '<button type="button" class="' + cls + '" data-start="' + startMin + '"' +
                (disabled ? ' disabled' : '') +
                ' title="' + title + '" aria-pressed="' + (state.start === startMin ? 'true' : 'false') + '">' +
                toTime(startMin) +
                '</button>';
        }

        grid.innerHTML = html;

        if (hint) {
            hint.textContent = CL.weekday(date, false) + ', ' + CL.fmtDate(date) + ' · свободно ' + freeCount + ' ч';
        }

        if (empty) {
            if (freeCount === 0) {
                empty.hidden = false;
                empty.textContent = 'На эту дату свободных слотов не осталось. Попробуйте выбрать другой день — в календаре видно количество свободных часов.';
            } else {
                empty.hidden = true;
            }
        }
    }

    function updateDurationUi() {
        const range = CL.qs('#durationRange');
        const value = CL.qs('#durationValue');
        const hint = CL.qs('#durationRangeHint');
        if (!range) return;

        const hasStart = state.start !== null;
        const max = hasStart ? Math.max(1, Math.min(MAX_HOURS, maxHours(state.date, state.start))) : MAX_HOURS;
        state.hours = Math.min(Math.max(1, state.hours), max);

        range.min = '1';
        range.max = String(max);
        range.value = String(state.hours);
        range.disabled = !hasStart || max <= 0;
        const pct = max > 1 ? ((state.hours - 1) / (max - 1)) * 100 : 0;
        range.style.setProperty('--fill', pct + '%');

        if (value) value.textContent = String(state.hours);
        if (hint) {
            if (!hasStart) hint.textContent = 'сначала выберите время начала';
            else if (max < MAX_HOURS) hint.textContent = 'до ' + max + ' ч — дальше слот занят или конец смены';
            else hint.textContent = 'до 12 часов';
        }
    }

    function previewPayload(promoOverride) {
        return {
            hall_id: state.hall.id,
            shooting_date: state.date,
            start_time: toTime(state.start),
            duration_hours: state.hours,
            option_ids: Array.from(state.selectedOptions),
            promo_code: promoOverride !== undefined ? promoOverride : (state.promoApplied || ''),
            payment_method: state.payment,
            comment: (CL.qs('#bookingComment') || {}).value || ''
        };
    }

    function currentKey() {
        return [
            state.hall ? state.hall.id : '',
            state.date,
            state.start,
            state.hours,
            Array.from(state.selectedOptions).sort(function (a, b) { return a - b; }).join(','),
            state.promoApplied || ''
        ].join('|');
    }

    function renderSummary() {
        const hallBox = CL.qs('#summaryHall');
        const lines = CL.qs('#summaryLines');
        const total = CL.qs('#summaryTotal');
        const note = CL.qs('#summaryNote');
        const submit = CL.qs('#submitBooking');
        if (!lines) return;

        if (state.hall && hallBox) {
            const images = state.hall.images || [];
            const image = state.hall.image_path || (images[0] && images[0].image_path) || '';
            hallBox.innerHTML =
                (image ? '<img src="' + CL.esc(CL.asset(image)) + '" alt="">' : '') +
                '<div><strong>' + CL.esc(state.hall.name) + '</strong>' +
                '<span>' + CL.money(state.hall.price_per_hour) + ' / час' + (state.start !== null ? ' · ' + CL.fmtDate(state.date) : '') + '</span></div>';
        }

        const ready = state.preview && state.previewKey === currentKey();

        if (state.start === null) {
            lines.innerHTML = '<div class="summary-line"><span>Выберите дату и время начала съёмки</span></div>';
            if (total) total.textContent = '—';
            if (note) {
                note.className = 'summary-note';
                note.textContent = 'Стоимость пересчитается автоматически: длительность, день недели, вечер и опции.';
            }
            if (submit) submit.disabled = true;
            return;
        }

        if (!ready) {
            lines.innerHTML = '<div class="summary-line"><span>Считаем стоимость…</span><b>…</b></div>';
            if (total) total.textContent = '…';
            if (note) {
                note.className = 'summary-note';
                note.textContent = state.previewError || 'Проверяем доступность времени и пересчитываем сумму.';
            }
            if (submit) submit.disabled = true;
            return;
        }

        const p = state.preview;
        const factors = [];
        if (Number(p.day_multiplier) > 1) {
            factors.push('<span class="factor is-up">Выходные +' + Math.round((Number(p.day_multiplier) - 1) * 100) + '%</span>');
        }
        if (Number(p.evening_multiplier) > 1) {
            factors.push('<span class="factor is-up">Вечер +' + Math.round((Number(p.evening_multiplier) - 1) * 100) + '%</span>');
        }
        if (Number(p.duration_multiplier) < 1) {
            factors.push('<span class="factor is-down">Длительность −' + Math.round((1 - Number(p.duration_multiplier)) * 100) + '%</span>');
        }

        let html = '';
        html += '<div class="summary-line"><span>Аренда ' + p.hours + ' ч · ' + CL.esc(CL.fmtTime(p.start_time)) + '–' + CL.esc(CL.fmtTime(p.end_time)) + '</span><b>' + CL.money(p.base_price) + '</b></div>';
        if (factors.length) html += '<div class="summary-factors">' + factors.join('') + '</div>';
        if (Number(p.options_price) > 0) {
            html += '<div class="summary-line"><span>Оборудование и услуги</span><b>' + CL.money(p.options_price) + '</b></div>';
        }
        if (Number(p.discount_amount) > 0) {
            html += '<div class="summary-line is-discount"><span>Промокод ' + CL.esc(p.promo_code || '') + '</span><b>−' + CL.money(p.discount_amount) + '</b></div>';
        }
        lines.innerHTML = html;

        if (total) total.textContent = CL.money(p.total_price);

        if (note) {
            if (p.available === false) {
                note.className = 'summary-note is-warning';
                note.textContent = 'Это время уже занято — выберите другой слот или измените длительность.';
            } else {
                note.className = 'summary-note is-ok';
                note.textContent = 'Слот свободен. Итог: ' + p.hours + ' ч, съёмка с ' + CL.fmtTime(p.start_time) + ' до ' + CL.fmtTime(p.end_time) + '.';
            }
        }

        if (submit) submit.disabled = !(p.available !== false) || state.previewLoading;
    }

    function setPromoMessage(text, kind) {
        const el = CL.qs('#promoStatus');
        if (!el) return;
        el.textContent = text;
        el.className = 'promo-status' + (kind ? ' is-' + kind : '');
    }

    /* --------------------------- Загрузка данных -------------------------- */

    let scheduleSeq = 0;

    async function loadSchedule(neededTo) {
        if (!state.hall) return;
        const from = todayStr();
        const to = neededTo || (state.date > CL.addDays(todayStr(), STRIP_DAYS - 1) ? state.date : CL.addDays(todayStr(), STRIP_DAYS - 1));
        const seq = ++scheduleSeq;
        try {
            const res = await CL.api('/halls/' + state.hall.id + '/schedule', { query: { from: from, to: to } });
            if (seq !== scheduleSeq) return;
            state.busy = (res.data && res.data.busy) || [];
            state.scheduleFrom = from;
            state.scheduleTo = to;
            state.scheduleHall = Number(state.hall.id);
        } catch (error) {
            if (seq !== scheduleSeq) return;
            state.busy = [];
            state.scheduleTo = to;
            state.scheduleHall = Number(state.hall.id);
            CL.showError(error, 'Не удалось загрузить расписание');
        }
    }

    async function ensureSchedule() {
        const needed = state.date > CL.addDays(todayStr(), STRIP_DAYS - 1) ? state.date : CL.addDays(todayStr(), STRIP_DAYS - 1);
        const sameHall = Number(state.scheduleHall) === Number(state.hall.id);
        if (!sameHall || !state.scheduleTo || state.scheduleTo < needed) {
            await loadSchedule(needed);
        }
    }

    /* ----------------------------- Действия ------------------------------- */

    let previewTimer = null;

    function schedulePreview(delay) {
        clearTimeout(previewTimer);
        previewTimer = setTimeout(function () { requestPreview(); }, delay === undefined ? 220 : delay);
    }

    async function requestPreview() {
        if (!state.hall || state.start === null) {
            state.preview = null;
            state.previewKey = null;
            state.previewError = null;
            state.previewLoading = false;
            renderSummary();
            return;
        }

        const seq = ++state.previewSeq;
        const key = currentKey();
        state.previewLoading = true;
        state.previewError = null;
        renderSummary();

        try {
            const res = await CL.api('/bookings/preview', { method: 'POST', body: previewPayload() });
            if (seq !== state.previewSeq) return;
            state.preview = res.data;
            state.previewKey = key;
            state.previewError = null;
        } catch (error) {
            if (seq !== state.previewSeq) return;
            state.preview = null;
            state.previewKey = key;
            state.previewError = error.message;
        }
        state.previewLoading = false;
        if (seq === state.previewSeq) renderSummary();
    }

    function setStart(startMin, auto) {
        if (startMin === null) return;
        if (isPastSlot(state.date, startMin) || isBusy(state.date, startMin, startMin + 60)) return;

        const max = maxHours(state.date, startMin);
        if (max < 1) {
            if (!auto) CL.toast('На это время нельзя поставить съёмку — не хватает места до конца смены.', 'error');
            return;
        }

        state.start = startMin;
        if (state.hours > max || state.hours < 1) {
            state.hours = Math.max(1, Math.min(max, state.hours || 1));
            if (!auto && state.hours === max) {
                CL.toast('Длительность уменьшена до ' + max + ' ч: дальше слот занят или заканчивается смена.', 'info');
            }
        }

        renderSlots();
        updateDurationUi();
        renderSummary();
        requestPreview();
    }

    function autoSelectFirst() {
        for (let i = 0; i < SLOT_COUNT; i++) {
            const startMin = WORK_START + i * 60;
            if (!isPastSlot(state.date, startMin) && maxHours(state.date, startMin) >= 1) {
                setStart(startMin, true);
                return;
            }
        }
        state.start = null;
        state.preview = null;
        renderSlots();
        updateDurationUi();
        renderSummary();
    }

    async function setDate(date) {
        if (!date) return;
        if (date < todayStr() || date > maxDateStr()) {
            CL.toast('Дата должна быть в пределах ' + ADVANCE_DAYS + ' дней от сегодняшней.', 'info');
            syncDateInput();
            return;
        }
        if (date === state.date) return;

        state.date = date;
        state.start = null;
        state.preview = null;
        state.previewKey = null;
        state.previewError = null;
        syncDateInput();

        const prevIndex = state.hall ? state.hall.id : null;
        await ensureSchedule();
        if (prevIndex === null) return;

        renderDateStrip();
        renderSlots();
        updateDurationUi();
        renderSummary();
        autoSelectFirst();
    }

    function syncDateInput() {
        const input = CL.qs('#bookingDate');
        if (!input) return;
        input.min = todayStr();
        input.max = maxDateStr();
        input.value = state.date;
    }

    async function setHall(hallId) {
        const hall = state.halls.find(function (item) { return Number(item.id) === Number(hallId); });
        if (!hall || (state.hall && Number(state.hall.id) === Number(hall.id))) return;

        state.hall = hall;
        state.options = hall.options || [];
        const available = new Set(state.options.map(function (o) { return Number(o.id); }));
        Array.from(state.selectedOptions).forEach(function (id) {
            if (!available.has(id)) state.selectedOptions.delete(id);
        });
        state.start = null;
        state.busy = [];
        state.scheduleTo = null;
        state.scheduleHall = null;
        state.preview = null;
        state.previewKey = null;
        state.previewError = null;
        state.previewSeq++;
        state.previewLoading = false;

        renderHallPicks();
        renderOptions();
        renderRules();
        renderDateStrip();
        renderSlots();
        updateDurationUi();
        renderSummary();

        await ensureSchedule();
        renderDateStrip();
        renderSlots();
        updateDurationUi();
        renderSummary();
        autoSelectFirst();

        if (window.history && window.history.replaceState) {
            const url = new URL(window.location.href);
            url.searchParams.set('hall', String(hall.id));
            window.history.replaceState(null, '', url.toString());
        }
    }

    async function applyPromo() {
        const input = CL.qs('#promoInput');
        const button = CL.qs('#promoApply');
        if (!input) return;
        const raw = input.value.trim().toUpperCase();

        if (!raw) {
            state.promoApplied = '';
            state.promoMessage = '';
            setPromoMessage('Промокод можно ввести один раз — до отправки заявки.');
            requestPreview();
            return;
        }
        if (state.start === null) {
            CL.toast('Сначала выберите зал, дату и время начала съёмки.', 'info');
            return;
        }

        const seq = ++state.previewSeq;
        const key = [state.hall.id, state.date, state.start, state.hours,
            Array.from(state.selectedOptions).sort(function (a, b) { return a - b; }).join(','), raw].join('|');

        CL.setLoading(button, true);
        try {
            const res = await CL.api('/bookings/preview', { method: 'POST', body: previewPayload(raw) });
            if (seq !== state.previewSeq) return;
            state.promoApplied = raw;
            state.promoMessage = 'применён';
            state.preview = res.data;
            state.previewKey = currentKey();
            state.previewError = null;
            state.previewLoading = false;
            setPromoMessage('Промокод «' + raw + '» применён: ' + (res.data.promo_code || raw), 'ok');
            CL.toast('Промокод применён');
        } catch (error) {
            if (seq !== state.previewSeq) return;
            state.promoApplied = '';
            state.preview = null;
            state.previewKey = null;
            state.previewError = null;
            state.previewLoading = false;
            setPromoMessage(error.message, 'error');
            requestPreview();
        } finally {
            CL.setLoading(button, false);
            renderSummary();
        }
    }

    function successRecap(app) {
        const rows = [];
        rows.push(['Зал', app.hall_name || (state.hall ? state.hall.name : '')]);
        rows.push(['Дата', CL.fmtDate(app.shooting_date) + ', ' + CL.weekday(app.shooting_date)]);
        rows.push(['Время', CL.fmtTime(app.start_time) + ' — ' + CL.fmtTime(app.end_time) + ' (' + app.duration_hours + ' ч)']);
        rows.push(['Оплата', { cash: 'наличными', sbp: 'СБП', card: 'картой' }[app.payment_method] || 'наличными']);
        let html = rows.map(function (row) {
            return '<div><span>' + CL.esc(row[0]) + '</span><b>' + CL.esc(row[1]) + '</b></div>';
        }).join('');
        html += '<div class="is-total"><span>Итого</span><b>' + CL.money(app.total_price) + '</b></div>';
        return html;
    }

    async function submitBooking() {
        if (state.submitting) return;
        if (!CL.state.user) {
            CL.openAuth('login');
            CL.toast('Войдите, чтобы отправить заявку.', 'info');
            return;
        }
        if (state.previewLoading || !state.preview || state.previewKey !== currentKey()) {
            CL.toast('Дождитесь, пока завершится расчёт стоимости.', 'info');
            return;
        }
        if (state.preview.available === false) {
            CL.toast('Это время уже занято. Выберите другой слот.', 'error');
            return;
        }

        const button = CL.qs('#submitBooking');
        state.submitting = true;
        CL.setLoading(button, true);
        try {
            const res = await CL.api('/bookings', { method: 'POST', body: previewPayload() });
            const app = res.data;

            const successId = CL.qs('#successId');
            const recap = CL.qs('#successRecap');
            if (successId) successId.textContent = String(app.id);
            if (recap) recap.innerHTML = successRecap(app);
            CL.openModal('bookingSuccess');
            CL.toast(res.message || 'Заявка создана');

            // Сбрасываем выбор, но остаёмся на той же дате
            state.start = null;
            state.preview = null;
            state.previewKey = null;
            state.previewError = null;
            state.previewSeq++;
            state.hours = 2;
            state.promoApplied = '';
            state.promoMessage = '';
            state.selectedOptions.clear();
            const promoInput = CL.qs('#promoInput');
            if (promoInput) promoInput.value = '';
            setPromoMessage('Промокод можно ввести один раз — до отправки заявки.');
            renderOptions();

            await ensureSchedule();
            renderDateStrip();
            renderSlots();
            updateDurationUi();
            renderSummary();
            CL.refreshUnread();
        } catch (error) {
            CL.showError(error);
            if (error.status === 422 || error.status === 409) requestPreview();
        } finally {
            state.submitting = false;
            CL.setLoading(button, false);
            renderSummary();
        }
    }

    /* ------------------------------ События ------------------------------- */

    function bindEvents() {
        const picks = CL.qs('#hallPicks');
        if (picks) {
            picks.addEventListener('click', function (event) {
                const btn = event.target.closest('.hall-pick');
                if (btn) setHall(btn.getAttribute('data-hall-id'));
            });
        }

        const strip = CL.qs('#dateStrip');
        if (strip) {
            strip.addEventListener('click', function (event) {
                const btn = event.target.closest('.date-chip');
                if (btn) setDate(btn.getAttribute('data-date'));
            });
        }

        const dateInput = CL.qs('#bookingDate');
        if (dateInput) {
            dateInput.addEventListener('change', function () { setDate(dateInput.value); });
        }

        const grid = CL.qs('#slotGrid');
        if (grid) {
            grid.addEventListener('click', function (event) {
                const btn = event.target.closest('.slot');
                if (btn && !btn.disabled) setStart(Number(btn.getAttribute('data-start')));
            });
        }

        const range = CL.qs('#durationRange');
        if (range) {
            range.addEventListener('input', function () {
                state.hours = Number(range.value) || 1;
                updateDurationUi();
                renderSlots();
                renderSummary();
                schedulePreview(180);
            });
        }

        const options = CL.qs('#optionGrid');
        if (options) {
            options.addEventListener('change', function (event) {
                const input = event.target.closest('input[data-option-id]');
                if (!input) return;
                const id = Number(input.getAttribute('data-option-id'));
                if (input.checked) state.selectedOptions.add(id);
                else state.selectedOptions.delete(id);
                renderSummary();
                schedulePreview(120);
            });
        }

        const promoApply = CL.qs('#promoApply');
        if (promoApply) promoApply.addEventListener('click', applyPromo);
        const promoInput = CL.qs('#promoInput');
        if (promoInput) {
            promoInput.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    applyPromo();
                }
            });
        }

        CL.qsa('input[name="payment_method"]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                if (radio.checked) state.payment = radio.value;
            });
        });

        const submit = CL.qs('#submitBooking');
        if (submit) submit.addEventListener('click', submitBooking);

        const more = CL.qs('#successMore');
        if (more) {
            more.addEventListener('click', function () {
                CL.closeModal('bookingSuccess');
                const target = CL.qs('#slotGrid');
                if (target) target.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
        }

        window.addEventListener('cl:auth', function (event) {
            const user = event.detail ? event.detail.user : null;
            const banner = CL.qs('#guestBanner');
            if (banner) banner.hidden = !!user;
            renderSummary();
        });
    }

    /* ------------------------------- Старт -------------------------------- */

    async function init() {
        const params = new URLSearchParams(window.location.search);
        const requestedHall = Number(params.get('hall'));
        const requestedDate = params.get('date');

        if (requestedDate && /^\d{4}-\d{2}-\d{2}$/.test(requestedDate) && requestedDate >= todayStr() && requestedDate <= maxDateStr()) {
            state.date = requestedDate;
        }
        syncDateInput();
        bindEvents();

        const banner = CL.qs('#guestBanner');
        if (banner) banner.hidden = !!CL.state.user;

        try {
            const res = await CL.api('/halls');
            state.halls = (res.data || []).filter(function (hall) { return Number(hall.is_active) === 1 || hall.is_active === true; });
        } catch (error) {
            const picks = CL.qs('#hallPicks');
            if (picks) picks.innerHTML = '<div class="empty" style="grid-column: 1 / -1;"><strong>Не удалось загрузить залы</strong>' + CL.esc(error.message) + '</div>';
            return;
        }

        if (!state.halls.length) {
            const picks = CL.qs('#hallPicks');
            if (picks) picks.innerHTML = '<div class="empty" style="grid-column: 1 / -1;"><strong>Пока нет доступных залов</strong>Загляните чуть позже.</div>';
            return;
        }

        state.hall = state.halls.find(function (hall) { return Number(hall.id) === requestedHall; }) || state.halls[0];
        state.options = state.hall.options || [];

        renderHallPicks();
        renderOptions();
        renderRules();
        renderDateStrip();
        renderSlots();
        updateDurationUi();
        renderSummary();

        await ensureSchedule();
        renderDateStrip();
        renderSlots();
        updateDurationUi();
        renderSummary();
        autoSelectFirst();
    }

    document.addEventListener('DOMContentLoaded', init);
})();
