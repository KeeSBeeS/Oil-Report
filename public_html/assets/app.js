/* Progressive enhancement only - the app works fully without JS. */
(function () {
    'use strict';

    // Confirm destructive actions.
    document.addEventListener('submit', function (e) {
        var form = e.target;
        var msg  = form.getAttribute('data-confirm');
        if (msg && !window.confirm(msg)) {
            e.preventDefault();
        }
    });

    // Filter the unit dropdown to the selected client on the upload form.
    var clientSelect = document.getElementById('client_id');
    var assetSelect  = document.getElementById('asset_id');

    if (clientSelect && assetSelect) {
        var allOptions = Array.prototype.slice.call(assetSelect.options);

        var syncAssets = function () {
            var clientId = clientSelect.value;
            assetSelect.innerHTML = '';

            allOptions.forEach(function (opt) {
                if (!opt.value || opt.dataset.client === clientId) {
                    assetSelect.appendChild(opt.cloneNode(true));
                }
            });
            assetSelect.disabled = !clientId;
        };

        clientSelect.addEventListener('change', syncAssets);
        syncAssets();
    }

    // Auto-refresh a sample page while its analysis is still running.
    var pending = document.querySelector('[data-poll-status]');
    if (pending) {
        window.setTimeout(function () { window.location.reload(); }, 15000);
    }

    // Add another blank finding / recommendation row on the review screen.
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-add-row]');
        if (!btn) { return; }
        e.preventDefault();

        var target   = document.querySelector(btn.getAttribute('data-add-row'));
        var template = target.querySelector('[data-row-template]');
        if (!template) { return; }

        var clone = template.cloneNode(true);
        clone.removeAttribute('data-row-template');
        clone.hidden = false;
        clone.querySelectorAll('input, textarea, select').forEach(function (el) {
            el.disabled = false;
            if (el.tagName === 'SELECT') { el.selectedIndex = 0; } else { el.value = ''; }
        });
        target.insertBefore(clone, template);
    });

    // Close the nav dropdown when clicking outside it or pressing Escape.
    document.addEventListener('click', function (e) {
        document.querySelectorAll('details.nav-dd[open]').forEach(function (dd) {
            if (!dd.contains(e.target)) { dd.removeAttribute('open'); }
        });
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('details.nav-dd[open]').forEach(function (dd) {
                dd.removeAttribute('open');
            });
        }
    });
}());
