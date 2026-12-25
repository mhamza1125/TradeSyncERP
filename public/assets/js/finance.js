/**
 * Small behaviours shared by the finance and payroll screens (no library).
 *   [data-reason-action]  opens the shared "reason" modal and posts to that URL
 *   form[data-once]       can be submitted only once per page load
 *   form[data-confirm]    asks before submitting
 *   [data-lines]          table with repeating rows from its <template data-row> ("__i__" = row index)
 *   [data-sum]            shows the total of the inputs matching the selector (exact, in whole paisa)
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

    document.addEventListener('input', updateSums);
    document.addEventListener('change', updateSums);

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
            if (body.children.length > 1) remove.closest('tr').remove();
            updateSums();
        }
    });

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) { e.preventDefault(); return; }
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
    updateSums();
})();
