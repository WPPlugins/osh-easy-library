/* License input is submitted only to the authenticated WordPress AJAX bridge. */
(function () {
    'use strict';
    var form = document.getElementById('elib-license-key-form');
    if (!form) { return; }
    var key = document.getElementById('elib-license-key');
    var feedback = document.getElementById('elib-license-feedback');
    var button = form.querySelector('button[type="submit"]');
    var originalLabel = button.textContent;
    var busy = false;
    document.querySelectorAll('[data-elib-focus-license]').forEach(function (link) {
        link.addEventListener('click', function () { key.focus({preventScroll: true}); });
    });
    function error(code) {
        feedback.hidden = false;
        feedback.textContent = form.dataset.error + (code ? " (" + code + ")" : "");
        busy = false;
        button.disabled = false;
        button.textContent = originalLabel;
    }
    form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (busy) { return; }
        if (!key.value.trim()) { key.focus(); return; }
        busy = true;
        button.disabled = true;
        button.textContent = form.dataset.loading;
        feedback.hidden = false;
        feedback.textContent = form.dataset.loading;
        var payload = new URLSearchParams(new FormData(form));
        payload.set('license_key', key.value.trim());
        // The hidden input named action shadows form.action in the HTML DOM.
        // Read the actual attribute, not the named control.
        var endpoint;
        try {
            endpoint = new URL(form.getAttribute('action'), document.baseURI);
            if (!form.getAttribute('action') || endpoint.origin !== window.location.origin) {
                throw new Error('Invalid endpoint');
            }
        } catch (e) { error('INVALID_ENDPOINT'); return; }
        fetch(endpoint.href, {method: 'POST', credentials: 'same-origin', cache: 'no-store', body: payload})
            .then(function (response) {
                if (!response.ok) { throw new Error('HTTP ' + response.status); }
                return response.json().catch(function () { throw new Error('INVALID_RESPONSE'); });
            })
            .then(function (result) {
                if (!result || result.success !== true) { error('ACTIVATION_REJECTED'); return; }
                key.value = '';
                window.location.assign(form.dataset.return);
            }).catch(function (failure) {
                var code = failure && failure.message;
                error(typeof code === 'string' && /^(HTTP [1-5][0-9]{2}|INVALID_RESPONSE)$/.test(code) ? code : 'NETWORK_ERROR');
            });
    });
}());
