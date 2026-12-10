/* Settings page: "Kopiëren" puts a shortcode on the clipboard. */
(function () {
    'use strict';

    var status = document.getElementById('rijritme-kopieer-status');

    function done(button) {
        var label = button.textContent;
        button.textContent = 'Gekopieerd';
        if (status) { status.textContent = 'Korte code gekopieerd'; }
        setTimeout(function () { button.textContent = label; }, 2000);
    }

    function fallback(code, button) {
        var field = document.createElement('textarea');
        field.value = code;
        field.setAttribute('readonly', '');
        field.style.position = 'absolute';
        field.style.left = '-10000px';
        document.body.appendChild(field);
        field.select();
        try { document.execCommand('copy'); done(button); } catch (e) { window.prompt('Kopieer deze korte code:', code); }
        field.remove();
    }

    Array.prototype.forEach.call(document.querySelectorAll('.rijritme-kopieer'), function (button) {
        button.addEventListener('click', function () {
            var code = button.getAttribute('data-code');
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(code).then(function () { done(button); }, function () { fallback(code, button); });
            } else {
                fallback(code, button);
            }
        });
    });
}());
