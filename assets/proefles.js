/*
 * Trial lessons: the calendar of free moments ([rijritme_agenda], also the moment picker inside
 * [rijritme_proefles]) and sending the form without leaving the page. Without this script the calendar is a
 * list of links and the form a normal form with a select.
 */
(function () {
    'use strict';

    var each = function (list, fn) { Array.prototype.forEach.call(list, fn); };

    function el(tag, attrs, text) {
        var node = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (name) { node.setAttribute(name, attrs[name]); });
        if (text) { node.textContent = text; }
        return node;
    }

    function withQuery(url, params) {
        var query = Object.keys(params).map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(params[k]); }).join('&');
        return url + (url.indexOf('?') === -1 ? '?' : '&') + query;
    }

    function getOffer(url, params) {
        return fetch(params ? withQuery(url, params) : url, { headers: { Accept: 'application/json' }, credentials: 'omit' })
            .then(function (response) { return response.ok ? response.json() : null; })
            .catch(function () { return null; });
    }

    function formFor(agenda) {
        return agenda.closest('form.rijritme-proefles') || document.querySelector('form.rijritme-proefles');
    }

    function clearError(form, name) {
        var field = form.querySelector('[data-veld="' + name + '"]');
        if (!field) { return; }
        field.querySelector('.rijritme-proefles__fout').textContent = '';
        var control = field.querySelector('input, select, textarea');
        if (control) { control.removeAttribute('aria-invalid'); }
    }

    /* The calendar: week window, day buttons, the chosen day's times in a live region. */
    function setupAgenda(agenda) {
        var grid = agenda.querySelector('.rijritme-agenda__raster');
        if (!grid) { return; }
        var list = agenda.querySelector('.rijritme-agenda__lijst');
        var times = agenda.querySelector('.rijritme-agenda__tijden');
        var hint = agenda.querySelector('.rijritme-agenda__hint');
        var weeks = agenda.querySelectorAll('.rijritme-agenda__week');
        var prev = agenda.querySelector('[data-nav="vorige"]');
        var next = agenda.querySelector('[data-nav="volgende"]');
        var visible = parseInt(agenda.getAttribute('data-zichtbaar'), 10) || 2;
        var maxStart = parseInt(agenda.getAttribute('data-max-start'), 10) || 0;
        var start = parseInt(agenda.getAttribute('data-start'), 10) || 0;
        var form = formFor(agenda);
        var select = form ? form.querySelector('select[name="start"]') : null;

        grid.hidden = false;
        if (list) { list.hidden = true; }
        if (select && agenda.getAttribute('data-modus') === 'formulier') {
            select.closest('.rijritme-proefles__moment').classList.add('rijritme-proefles__moment--kiezer');
        }

        function showWeeks(first) {
            start = Math.max(0, Math.min(maxStart, first));
            each(weeks, function (week) {
                var index = parseInt(week.getAttribute('data-week'), 10);
                week.hidden = index < start || index >= start + visible;
                // The month above the first week in view, and above a week where the month changes.
                var month = week.querySelector('.rijritme-agenda__maand');
                if (month) { month.hidden = index !== start && month.getAttribute('data-nieuw') !== '1'; }
            });
            prev.disabled = start <= 0;
            next.disabled = start >= maxStart;
        }

        function pressTime(value) {
            each(times.querySelectorAll('.rijritme-agenda__tijd'), function (b) {
                if (b.tagName === 'BUTTON') { b.setAttribute('aria-pressed', b.getAttribute('data-start') === value ? 'true' : 'false'); }
            });
        }

        function chooseDay(date) {
            each(agenda.querySelectorAll('.rijritme-agenda__dag[data-date]'), function (b) {
                b.setAttribute('aria-pressed', b.getAttribute('data-date') === date ? 'true' : 'false');
            });
            var source = agenda.querySelector('.rijritme-agenda__dagtijden[data-date="' + date + '"]');
            times.textContent = '';
            if (!source) { return; }
            each(source.children, function (child) { times.appendChild(child.cloneNode(true)); });
            if (hint) { hint.hidden = true; }
            if (select) { pressTime(select.value); }
        }

        prev.addEventListener('click', function () { showWeeks(start - 1); });
        next.addEventListener('click', function () { showWeeks(start + 1); });

        each(agenda.querySelectorAll('.rijritme-agenda__dag[data-date]'), function (button) {
            button.addEventListener('click', function () { chooseDay(button.getAttribute('data-date')); });
        });

        times.addEventListener('click', function (event) {
            var target = event.target.closest('.rijritme-agenda__tijd');
            if (!target || !select) { return; }
            var option = select.querySelector('option[value="' + target.getAttribute('data-start') + '"]');
            if (!option) { return; }
            event.preventDefault();
            select.value = option.value;
            pressTime(option.value);
            select.dispatchEvent(new Event('change'));
            clearError(form, 'start');
            if (!agenda.closest('form')) {
                form.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });

        // A moment that is already chosen (from the address, after an error or in another calendar) opens its day.
        function followSelect() {
            var chosen = select && select.value ? select.value.slice(0, 10) : '';
            var day = chosen ? agenda.querySelector('.rijritme-agenda__dag[data-date="' + chosen + '"]') : null;
            if (!day) { return false; }
            var index = parseInt(day.closest('.rijritme-agenda__week').getAttribute('data-week'), 10);
            showWeeks(index < start || index >= start + visible ? index : start);
            chooseDay(chosen);
            return true;
        }

        if (!followSelect()) { showWeeks(start); }
        if (select && agenda.closest('form')) {
            if (select.rijritmeFollow) { select.removeEventListener('change', select.rijritmeFollow); }
            select.rijritmeFollow = followSelect;
            select.addEventListener('change', followSelect);
        }
    }

    /* Fetch fresh markup (pages may come from a cache) and set the calendar up again. */
    function refreshAgenda(agenda, offerParams) {
        return getOffer(agenda.getAttribute('data-rijritme-rest'), Object.assign({
            agenda: 1,
            modus: agenda.getAttribute('data-modus'),
            dagen: agenda.getAttribute('data-dagen'),
            compact: agenda.getAttribute('data-compact'),
            link: agenda.getAttribute('data-link') || ''
        }, offerParams || {})).then(function (offer) {
            if (!offer || offer.state !== 'ok' || !offer.agenda) {
                if (offer && offer.state === 'off') { agenda.hidden = true; }
                return { offer: offer, agenda: agenda };
            }
            var holder = el('div');
            holder.innerHTML = offer.agenda;
            var fresh = holder.firstElementChild;
            agenda.replaceWith(fresh);
            return { offer: offer, agenda: fresh };
        });
    }

    function fillMoments(select, days) {
        var chosen = select.value;
        each(select.querySelectorAll('optgroup'), function (group) { group.remove(); });
        days.forEach(function (day) {
            var group = el('optgroup', { label: day.label.charAt(0).toUpperCase() + day.label.slice(1) });
            day.slots.forEach(function (slot) {
                var option = el('option', { value: slot.start }, day.label + ' om ' + slot.time);
                if (slot.start === chosen) { option.selected = true; }
                group.appendChild(option);
            });
            select.appendChild(group);
        });
    }

    function showResult(form, result) {
        var notice = form.querySelector('.rijritme-proefles__melding');
        each(form.querySelectorAll('[data-veld]'), function (field) { clearError(form, field.getAttribute('data-veld')); });
        Object.keys(result.errors || {}).forEach(function (name) {
            var field = form.querySelector('[data-veld="' + name + '"]');
            if (!field) { return; }
            field.querySelector('.rijritme-proefles__fout').textContent = result.errors[name];
            var control = field.querySelector('input, select, textarea');
            if (control) { control.setAttribute('aria-invalid', 'true'); }
        });
        notice.textContent = result.message;
        notice.hidden = false;
        notice.focus();
    }

    function setupForm(form) {
        var url = form.getAttribute('data-rijritme-rest');
        var select = form.querySelector('select[name="start"]');
        var nonce = form.querySelector('input[name="_rijritme_nonce"]');
        var button = form.querySelector('.rijritme-proefles__verstuur');
        // The calendar replaces the select, so the browser's own check would point at a hidden field.
        form.noValidate = true;

        function refresh() {
            var agenda = form.querySelector('.rijritme-agenda');
            if (!agenda) { return Promise.resolve(); }
            return refreshAgenda(agenda).then(function (result) {
                if (result.offer && result.offer.nonce) { nonce.value = result.offer.nonce; }
                if (result.offer && result.offer.state === 'ok' && result.offer.days) { fillMoments(select, result.offer.days); }
                setupAgenda(result.agenda);
            });
        }

        refresh();

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            var data = {};
            new FormData(form).forEach(function (value, name) { data[name] = value; });
            var label = button.textContent;
            button.disabled = true;
            button.textContent = 'Bezig met versturen...';

            fetch(url, { method: 'POST', credentials: 'omit', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(data) })
                .then(function (response) { return response.json().catch(function () { return null; }); })
                .then(function (result) {
                    if (!result || !result.status) {
                        result = { status: 'error', message: 'Versturen lukt nu niet. Probeer het over een paar minuten opnieuw of neem contact op met de rijschool.', errors: {} };
                    }
                    if (result.status === 'sent') {
                        var done = el('div', { id: 'rijritme-proefles', class: 'rijritme-proefles rijritme-proefles--klaar', role: 'status', tabindex: '-1' });
                        done.appendChild(el('p', { class: 'rijritme-proefles__bedankt' }, result.message));
                        if (result.moment) { done.appendChild(el('p', {}, 'Je koos: ' + result.moment + '.')); }
                        form.replaceWith(done);
                        done.focus();
                        return;
                    }
                    showResult(form, result);
                    if (result.errors && result.errors.start) { refresh(); }
                })
                .catch(function () {
                    showResult(form, { message: 'Versturen lukt nu niet. Controleer je internetverbinding en probeer het opnieuw.', errors: {} });
                })
                .then(function () { button.disabled = false; button.textContent = label; });
        });
    }

    function refreshNext(node) {
        getOffer(node.getAttribute('data-rijritme-rest')).then(function (offer) {
            var moment = node.querySelector('.rijritme-volgende-proefles__moment');
            if (offer && offer.state === 'ok' && offer.next && moment) { moment.textContent = offer.next; }
            if (offer && (offer.state === 'off' || (offer.state === 'ok' && !offer.next))) { node.hidden = true; }
        });
    }

    function start() {
        if (!window.fetch || !window.FormData || !Element.prototype.closest) { return; }
        each(document.querySelectorAll('form.rijritme-proefles[data-rijritme-rest]'), setupForm);
        each(document.querySelectorAll('.rijritme-agenda[data-modus="los"]'), function (agenda) {
            refreshAgenda(agenda).then(function (result) { setupAgenda(result.agenda); });
        });
        each(document.querySelectorAll('.rijritme-volgende-proefles[data-rijritme-rest]'), refreshNext);
    }

    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', start); } else { start(); }
}());
