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

    // Bulk-select toolbar on the samples / reports lists. Checked rows are
    // collected and posted to the hidden bulk-delete form on demand (kept out of
    // the table so the per-row action forms don't nest).
    document.querySelectorAll('[data-bulk]').forEach(function (scope) {
        var form   = scope.querySelector('[data-bulk-form]');
        var submit = scope.querySelector('[data-bulk-submit]');
        var count  = scope.querySelector('[data-bulk-count]');
        var all    = scope.querySelector('[data-bulk-all]');
        if (!form || !submit) { return; }

        var items = function () {
            return Array.prototype.slice.call(scope.querySelectorAll('[data-bulk-item]'));
        };
        var checked = function () {
            return items().filter(function (i) { return i.checked; });
        };
        var sync = function () {
            var n = checked().length;
            submit.disabled = n === 0;
            if (count) { count.textContent = n ? (n + ' selected') : 'None selected'; }
            if (all)   { all.checked = n > 0 && n === items().length; }
        };

        if (all) {
            all.addEventListener('change', function () {
                items().forEach(function (i) { i.checked = all.checked; });
                sync();
            });
        }
        scope.addEventListener('change', function (e) {
            if (e.target && e.target.matches('[data-bulk-item]')) { sync(); }
        });
        submit.addEventListener('click', function () {
            var sel = checked();
            if (!sel.length) { return; }
            if (!window.confirm('Email a confirmation code to delete ' + sel.length + ' selected item(s)?')) { return; }
            // Move the checked ids into the hidden form and submit it.
            form.querySelectorAll('input[name="ids[]"]').forEach(function (n) { n.remove(); });
            sel.forEach(function (i) {
                var h = document.createElement('input');
                h.type = 'hidden'; h.name = 'ids[]'; h.value = i.value;
                form.appendChild(h);
            });
            form.submit();
        });
        sync();
    });

    // Close the mobile sidebar when a nav link is tapped (navigation would do it
    // anyway, but this also covers in-page anchors), or when pressing Escape.
    var navToggle = document.getElementById('nav-toggle');
    if (navToggle) {
        document.querySelectorAll('.side-nav a').forEach(function (a) {
            a.addEventListener('click', function () { navToggle.checked = false; });
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { navToggle.checked = false; }
        });
    }
}());
