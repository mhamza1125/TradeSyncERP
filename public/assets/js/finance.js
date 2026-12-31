/**
 * Small behaviours shared by the finance and payroll screens (no library).
 *   [data-reason-action]  opens the shared "reason" modal and posts to that URL
 *   form[data-once]       can be submitted only once per page load
 *   form[data-confirm]    asks before submitting
 *   [data-lines]          table with repeating rows from its <template data-row> ("__i__" = row index)
 *   [data-sum]            shows the total of the inputs matching the selector (exact, in whole paisa)
 *   [data-show-if]        currency field of a form[data-base]: hidden unless the chosen accounts or currency need it
 *   form[data-collect]    sends every ticked checkbox matching the selector
 *   [data-check-all]      ticks or clears every checkbox matching the selector
 *   [data-paid-to]        filled from the first select[data-party] of its form until the user types in it
 */
(function () {
    'use strict';

    // Amounts are added as whole paisa (BigInt), so screen totals match the server's decimals.
    function paisa(value) {
        var m = String(value || '').trim().match(/^(-?)(\d*)(?:\.(\d*))?$/);
        if (!m) return 0n;
        var n = BigInt(m[2] || '0') * 100n + BigInt(((m[3] || '') + '00').slice(0, 2));
        return m[1] ? -n : n;
    }
    function show(n) {
        var neg = n < 0n; if (neg) n = -n;
        var whole = (n / 100n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        return (neg ? '-' : '') + whole + '.' + (n % 100n).toString().padStart(2, '0');
    }
    function updateSums() {
        document.querySelectorAll('[data-sum]').forEach(function (out) {
            var total = 0n;
            document.querySelectorAll(out.dataset.sum).forEach(function (el) { if (!el.disabled) total += paisa(el.value); });
            (out.dataset.sumMinus ? document.querySelectorAll(out.dataset.sumMinus) : []).forEach(function (el) { if (!el.disabled) total -= paisa(el.value); });
            out.textContent = show(total);
            if (out.hasAttribute('data-sum-zero')) out.classList.toggle('text-danger', total !== 0n);
        });
    }
    window.tsFinance = { paisa: paisa, show: show, updateSums: updateSums };

    // Voucher "Paid to / Received from": filled from the first line's related party until someone types in it.
    function fillPaidTo(form) {
        var paidTo = form && form.querySelector('[data-paid-to]');
        if (!paidTo || (paidTo.value.trim() !== '' && !paidTo.dataset.auto)) return;
        var name = '';
        form.querySelectorAll('select[data-party]').forEach(function (s) {
            if (!name && s.value) name = s.options[s.selectedIndex].text.trim();
        });
        paidTo.value = name;
        if (name) paidTo.dataset.auto = '1'; else delete paidTo.dataset.auto;
    }

    // Currency fields are shown only when they mean something, and a hidden field is not sent.
    function currencyFields(form) {
        if (!form || !form.dataset.base) return;
        var base = form.dataset.base, of = function (name) {
            var s = form.querySelector('select[name="' + name + '"]');
            return s && s.dataset.currencies && s.value ? JSON.parse(s.dataset.currencies)[s.value] : null;
        };
        var from = of('account_id'), to = of('to_account_id'), doc = form.querySelector('select[name="currency_code"]');
        var show = {
            'foreign': !!from && from !== base,
            'differ': !!from && !!to && from !== to,
            'both-foreign': !!from && !!to && from !== base && to !== base,
            'currency': !!doc && doc.value !== base
        };
        form.querySelectorAll('[data-show-if]').forEach(function (f) {
            var on = show[f.dataset.showIf];
            f.disabled = !on; f.required = on;
            f.closest('.mb-3').hidden = !on;
        });
    }

    document.addEventListener('input', function (e) {
        if (e.target.matches && e.target.matches('[data-paid-to]')) delete e.target.dataset.auto;
        updateSums();
    });
    document.addEventListener('change', function (e) {
        var all = e.target.dataset && e.target.dataset.checkAll;
        if (all) document.querySelectorAll(all).forEach(function (b) { b.checked = e.target.checked; });
        if (e.target.matches && e.target.matches('select[data-party]')) fillPaidTo(e.target.form);
        currencyFields(e.target.form);
        updateSums();
    });

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-reason-action]');
        if (btn) {
            var modal = document.getElementById('reasonModal');
            var form = modal.querySelector('form');
            form.action = btn.dataset.reasonAction;
            modal.querySelector('.modal-title').textContent = btn.dataset.reasonTitle || btn.textContent.trim();
            modal.querySelector('[data-reason-help]').textContent = btn.dataset.reasonHelp || '';
            var date = modal.querySelector('[name=date]');
            var wanted = btn.dataset.reasonDate;
            modal.querySelector('[data-reason-date]').hidden = !wanted;
            date.disabled = !wanted; date.required = !!wanted; date.value = wanted || '';
            bootstrap.Modal.getOrCreateInstance(modal).show();
            return;
        }

        var add = e.target.closest('[data-add-row]');
        if (add) {
            var table = document.querySelector(add.dataset.addRow);
            var next = Number(table.dataset.next || table.querySelectorAll('tbody tr').length);
            table.dataset.next = next + 1;
            var holder = document.createElement('tbody');
            holder.innerHTML = table.querySelector('template[data-row]').innerHTML.replace(/__i__/g, next);
            table.querySelector('tbody').appendChild(holder.firstElementChild);
            updateSums();
            return;
        }
        var remove = e.target.closest('[data-remove-row]');
        if (remove) {
            var body = remove.closest('tbody');
            var form = remove.closest('form');
            if (body.children.length > 1) remove.closest('tr').remove();
            fillPaidTo(form);
            updateSums();
        }
    });

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) { e.preventDefault(); return; }
        // Two forms may act on the same ticks (post, delete), so the ticks are copied into the one that is sent.
        if (form.dataset.collect) {
            form.querySelectorAll('[data-collected]').forEach(function (i) { i.remove(); });
            document.querySelectorAll(form.dataset.collect).forEach(function (box) {
                var i = document.createElement('input');
                i.type = 'hidden'; i.name = box.name; i.value = box.value; i.setAttribute('data-collected', '');
                form.appendChild(i);
            });
        }
        if (!form.hasAttribute('data-once')) return;
        if (form.dataset.sent) { e.preventDefault(); return; }
        form.dataset.sent = '1';
        // After this event, so the clicked button's own name/value is still posted.
        setTimeout(function () {
            form.querySelectorAll('button[type=submit], button:not([type])').forEach(function (b) { b.disabled = true; });
        });
    });
    // Back button: the browser may restore a page whose form was already sent.
    window.addEventListener('pageshow', function (e) {
        if (!e.persisted) return;
        document.querySelectorAll('form[data-sent]').forEach(function (f) {
            delete f.dataset.sent;
            f.querySelectorAll('button').forEach(function (b) { b.disabled = false; });
        });
    });
    document.querySelectorAll('form[data-base]').forEach(currencyFields);
    updateSums();
})();
