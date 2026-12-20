/* ==========================================================================
   Главная: залы, опции и отзывы подгружаются через REST API
   ========================================================================== */
(function () {
    'use strict';

    function bookingLink(hallId) {
        return CL.asset('booking.php') + '?hall=' + encodeURIComponent(hallId);
    }

    function renderHalls(halls) {
        const grid = CL.qs('#hallGrid');
        if (!grid) return;

        if (!halls.length) {
            grid.innerHTML = '<div class="empty" style="grid-column: 1 / -1;"><strong>Пока нет активных залов</strong>Загляните чуть позже — мы готовим новые пространства.</div>';
            return;
        }

        grid.innerHTML = halls.map(function (hall, index) {
            const images = hall.images || [];
            const image = hall.image_path || (images[0] && images[0].image_path) || '';
            const rating = hall.rating || { avg: 0, count: 0 };
            const avg = Number(rating.avg) || 0;
            const count = Number(rating.count) || 0;

            return '<article class="hall-card" style="animation-delay: ' + (index * 70) + 'ms;">' +
                '<a class="hall-card-media" href="' + CL.esc(bookingLink(hall.id)) + '" aria-label="Забронировать зал ' + CL.esc(hall.name) + '">' +
                (image ? '<img src="' + CL.esc(CL.asset(image)) + '" alt="' + CL.esc(hall.name) + '" loading="lazy">' : '') +
                '<span class="hall-price">' + CL.money(hall.price_per_hour) + '<small>/час</small></span>' +
                '<span class="hall-rating">\u2605 ' + (avg > 0 ? avg.toFixed(1) : '—') + ' <small>' + (count > 0 ? count + ' отз.' : 'нет отзывов') + '</small></span>' +
                '</a>' +
                '<div class="hall-card-body">' +
                '<h3>' + CL.esc(hall.name) + '</h3>' +
                '<p>' + CL.esc(hall.description || '') + '</p>' +
                '<div class="hall-meta">' +
                '<span><strong>' + CL.esc(hall.area) + ' м²</strong> площадь</span>' +
                '<span><strong>' + CL.esc(hall.ceiling_height) + ' м</strong> потолки</span>' +
                '</div>' +
                '<div class="hall-card-foot">' +
                '<span class="hl">' + (count > 0 ? 'Оценка ' + avg.toFixed(1) + ' из 5' : 'Новый зал') + '</span>' +
                '<a class="btn btn-sm" href="' + CL.esc(bookingLink(hall.id)) + '">Забронировать</a>' +
                '</div>' +
                '</div>' +
                '</article>';
        }).join('');

        // Обновляем цифры в hero
        const statHalls = CL.qs('#statHalls');
        if (statHalls) statHalls.textContent = String(halls.length);
        const statRating = CL.qs('#statRating');
        if (statRating) {
            let sum = 0;
            let weights = 0;
            halls.forEach(function (hall) {
                const r = hall.rating || {};
                sum += (Number(r.avg) || 0) * (Number(r.count) || 0);
                weights += Number(r.count) || 0;
            });
            if (weights > 0) statRating.textContent = (sum / weights).toFixed(1);
        }
    }

    function renderOptions(halls) {
        const container = CL.qs('#optionsList');
        if (!container) return;

        const first = halls[0];
        const options = (first && first.options) || [];
        if (!options.length) {
            container.innerHTML = '<div class="empty" style="grid-column: 1 / -1;">Список опций пока пуст.</div>';
            return;
        }

        const groups = [
            { key: 'equipment', title: 'Оборудование' },
            { key: 'service', title: 'Услуги' }
        ];

        let html = '';
        groups.forEach(function (group) {
            const items = options.filter(function (option) { return option.category === group.key; });
            if (!items.length) return;
            html += '<div class="option-group-label" style="grid-column: 1 / -1;">' + group.title + '</div>';
            html += items.map(function (option) {
                return '<div class="option-item">' +
                    '<div><strong>' + CL.esc(option.name) + '</strong><span>' + CL.esc(option.description || '') + '</span></div>' +
                    '<b>' + CL.money(option.price) + '</b>' +
                    '</div>';
            }).join('');
        });

        container.innerHTML = html;
    }

    function renderReviews(reviews) {
        const grid = CL.qs('#reviewsGrid');
        if (!grid) return;

        if (!reviews.length) {
            grid.innerHTML = '<div class="empty" style="grid-column: 1 / -1;"><strong>Отзывов пока нет</strong>Станьте первым, кто расскажет о съёмке в ContentLab.</div>';
            return;
        }

        grid.innerHTML = reviews.map(function (review) {
            return '<article class="review-card">' +
                '<div class="review-quote" aria-hidden="true">“</div>' +
                CL.starsHtml(review.rating) +
                '<p class="review-text">' + CL.esc(review.comment || 'Без комментария — но с отличным настроением.') + '</p>' +
                '<div class="review-author">' +
                '<span class="avatar">' + CL.esc(CL.initials(review.author)) + '</span>' +
                '<div><strong>' + CL.esc(review.author) + '</strong><span>' + CL.esc(review.hall_name) + ' · ' + CL.esc(CL.fmtDate(review.created_at)) + '</span></div>' +
                '</div>' +
                '</article>';
        }).join('');
    }

    async function loadHalls() {
        const grid = CL.qs('#hallGrid');
        try {
            const res = await CL.api('/halls');
            const halls = res.data || [];
            renderHalls(halls);
            renderOptions(halls);
        } catch (error) {
            if (grid) {
                grid.innerHTML = '<div class="empty" style="grid-column: 1 / -1;"><strong>Не удалось загрузить залы</strong>' + CL.esc(error.message) + '</div>';
            }
        }
    }

    async function loadReviews() {
        const grid = CL.qs('#reviewsGrid');
        try {
            const res = await CL.api('/reviews', { query: { limit: 6 } });
            renderReviews(res.data || []);
        } catch (error) {
            if (grid) {
                grid.innerHTML = '<div class="empty" style="grid-column: 1 / -1;"><strong>Не удалось загрузить отзывы</strong>' + CL.esc(error.message) + '</div>';
            }
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        loadHalls();
        loadReviews();
    });
})();
