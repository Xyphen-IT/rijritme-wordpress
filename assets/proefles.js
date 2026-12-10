/* Trial lesson form: pick a day, then a time; send without leaving the page. Without this script the form still works. */
(function () {
    'use strict';

    function el(tag, attrs, text) {
        var node = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (name) { node.setAttribute(name, attrs[name]); });
        if (text) { node.textContent = text; }
        return node;
    }

    function getOffer(url) {
        return fetch(url, { headers: { Accept: 'application/json' }, credentials: 'omit' })
            .then(function (response) { return response.ok ? response.json() : null; })
            .catch(function () { return null; });
    }

    function fillMoments(select, days) {
        var chosen = select.value;
        while (select.options.length > 1) { select.remove(1); }
        Array.prototype.slice.call(select.querySelectorAll('optgroup')).forEach(function (group) { group.remove(); });
        days.forEach(function (day) {
            var group = el('optgroup', { label: day.label.charAt(0).toUpperCase() + day.label.slice(1) });
            day.slots.forEach(function (slot) {
                var option = el('option', { value: slot.start, 'data-date': day.date }, day.label + ' om ' + slot.time);
                if (slot.start === chosen) { option.selected = true; }
                group.appendChild(option);
            });
            select.appendChild(group);
        });
    }

    function buildPicker(form, select) {
        var field = form.querySelector('.rijritme-proefles__moment');
        var old = form.querySelector('.rijritme-kiezer');
        if (old) { old.remove(); }
        var picker = el('div', { class: 'rijritme-kiezer' });
        var dayRow = el('div', { class: 'rijritme-kiezer__dagen', role: 'group', 'aria-label': 'Kies een dag' });
        var timeRow = el('div', { class: 'rijritme-kiezer__tijden', role: 'group', 'aria-label': 'Kies een tijd' });
        var groups = Array.prototype.slice.call(select.querySelectorAll('optgroup'));

        function showTimes(group, dayButton) {
            Array.prototype.forEach.call(dayRow.children, function (b) { b.setAttribute('aria-pressed', b === dayButton ? 'true' : 'false'); });
            timeRow.textContent = '';
            Array.prototype.forEach.call(group.querySelectorAll('option'), function (option) {
                var time = option.textContent.split(' om ').pop();
                var button = el('button', { type: 'button', class: 'rijritme-kiezer__knop', 'aria-pressed': option.selected ? 'true' : 'false' }, time);
                button.addEventListener('click', function () {
                    select.value = option.value;
                    Array.prototype.forEach.call(timeRow.children, function (b) { b.setAttribute('aria-pressed', b === button ? 'true' : 'false'); });
                    clearError(form, 'start');
                });
                timeRow.appendChild(button);
            });
        }

        groups.forEach(function (group, index) {
            var label = group.label.split(' ');
            var button = el('button', { type: 'button', class: 'rijritme-kiezer__knop', 'aria-pressed': 'false' });
            button.appendChild(el('span', { class: 'rijritme-kiezer__dag' }, label[0]));
            button.appendChild(el('span', {}, label.slice(1).join(' ')));
            button.addEventListener('click', function () {
                if (select.selectedOptions[0] && select.selectedOptions[0].parentNode !== group) { select.value = ''; }
                showTimes(group, button);
            });
            dayRow.appendChild(button);
            if (group.querySelector('option:checked') || (index === 0 && !select.value)) { showTimes(group, button); }
        });

        picker.appendChild(el('p', { class: 'rijritme-kiezer__kop' }, 'Kies een dag'));
        picker.appendChild(dayRow);
        picker.appendChild(el('p', { class: 'rijritme-kiezer__kop' }, 'Kies een tijd'));
        picker.appendChild(timeRow);
        field.appendChild(picker);
        field.classList.add('rijritme-proefles__moment--kiezer');
    }

    function clearError(form, name) {
        var field = form.querySelector('[data-veld="' + name + '"]');
        if (!field) { return; }
        field.querySelector('.rijritme-proefles__fout').textContent = '';
        var control = field.querySelector('input, select, textarea');
        if (control) { control.removeAttribute('aria-invalid'); }
    }

    function showResult(form, result) {
        var notice = form.querySelector('.rijritme-proefles__melding');
        Array.prototype.forEach.call(form.querySelectorAll('[data-veld]'), function (field) { clearError(form, field.getAttribute('data-veld')); });
        var first = null;
        Object.keys(result.errors || {}).forEach(function (name) {
            var field = form.querySelector('[data-veld="' + name + '"]');
            if (!field) { return; }
            field.querySelector('.rijritme-proefles__fout').textContent = result.errors[name];
            var control = field.querySelector('input, select, textarea');
            if (control) { control.setAttribute('aria-invalid', 'true'); first = first || control; }
        });
        notice.textContent = result.message;
        notice.hidden = false;
        notice.focus();
    }

    function setup(form) {
        var url = form.getAttribute('data-rijritme-rest');
        var select = form.querySelector('select[name="start"]');
        var nonce = form.querySelector('input[name="_rijritme_nonce"]');
        var button = form.querySelector('.rijritme-proefles__verstuur');
        // The visible day and time buttons replace the select, so the browser's own check would point at a hidden field.
        form.noValidate = true;

        function refresh() {
            return getOffer(url).then(function (offer) {
                if (!offer) { buildPicker(form, select); return; }
                if (offer.nonce) { nonce.value = offer.nonce; }
                if (offer.state === 'ok' && offer.days) { fillMoments(select, offer.days); }
                buildPicker(form, select);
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
        if (!window.fetch || !window.FormData) { return; }
        Array.prototype.forEach.call(document.querySelectorAll('form.rijritme-proefles[data-rijritme-rest]'), setup);
        Array.prototype.forEach.call(document.querySelectorAll('.rijritme-volgende-proefles[data-rijritme-rest]'), refreshNext);
    }

    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', start); } else { start(); }
}());
