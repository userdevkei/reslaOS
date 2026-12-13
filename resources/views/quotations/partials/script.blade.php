{{-- Quotation editor: vehicles follow the customer; each line looks up price, floor and stock. --}}
<script>
    (function () {
        var form = document.querySelector('[data-quote-form]');
        if (!form) return;
        var lookupUrl = @json(route('quotations.lookup'));
        var vehiclesUrl = @json(route('customers.vehicles', '__id__'));
        var money = function (v) { return Number(v).toLocaleString('en-KE', {minimumFractionDigits: 2, maximumFractionDigits: 2}); };
        var val = function (name) { var el = form.querySelector('[name="' + name + '"]'); return el ? el.value : ''; };

        // Customer → vehicles
        var cust = form.querySelector('select[name="customer_id"]'), veh = form.querySelector('select[name="vehicle_id"]');
        if (cust && veh) cust.addEventListener('change', function () {
            var ch = window.RESLA && RESLA.choices(veh);
            if (!cust.value) return;
            fetch(vehiclesUrl.replace('__id__', cust.value), {credentials: 'same-origin', headers: {Accept: 'application/json'}})
                .then(function (r) { return r.ok ? r.json() : []; })
                .then(function (items) {
                    items.unshift({value: '', label: 'Not for a specific vehicle'});
                    if (ch) { ch.clearStore(); ch.setChoices(items, 'value', 'label', true); ch.setChoiceByValue(''); }
                });
        });

        function lookup(row) {
            var product = row.querySelector('select[name$="[product_id]"]'), info = row.querySelector('[data-line-info]');
            if (!product || !product.value || !info) return;
            var qty = row.querySelector('[data-q-qty]').value || 1;
            var q = new URLSearchParams({product_id: product.value, customer_id: val('customer_id'), warehouse_id: val('warehouse_id'), quantity: qty});
            fetch(lookupUrl + '?' + q, {credentials: 'same-origin', headers: {Accept: 'application/json'}})
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (d) {
                    if (!d) return;
                    var price = row.querySelector('[data-q-price]'), lead = row.querySelector('[data-q-lead]');
                    if (price) price.placeholder = d.reference_price !== null ? Number(d.reference_price).toFixed(2) : 'Enter price';
                    if (lead && !lead.value) lead.placeholder = d.lead_time;
                    var parts = [d.reference_price !== null ? d.source_label + ' ' + money(d.reference_price) : 'No list price — enter one'];
                    if (d.floor !== null) parts.push('floor ' + money(d.floor));
                    if (d.cost !== undefined && d.cost !== null) parts.push('cost ' + money(d.cost));
                    parts.push(Number(d.available).toLocaleString() + ' ' + (d.unit || '') + ' in stock');
                    info.textContent = parts.join(' · ');
                    if (!d.sellable) info.textContent += ' · NOT SELLABLE';
                });
        }
        // Line totals and subtotal (blank price → the looked-up list price shown as the placeholder).
        var num = function (v) { var n = parseFloat(String(v || '').replace(/,/g, '')); return isNaN(n) ? null : n; };
        function totals() {
            var sum = 0, n = 0;
            form.querySelectorAll('[data-quote-line]').forEach(function (row) {
                var qty = num(row.querySelector('[data-q-qty]').value), priceEl = row.querySelector('[data-q-price]');
                var price = num(priceEl.value); if (price === null) price = num(priceEl.placeholder);
                var disc = num((row.querySelector('[name$="[discount_percent]"]') || {}).value) || 0;
                var alt = num((row.querySelector('[name$="[alternative_of]"]') || {}).value);
                var cell = row.querySelector('[data-q-total]');
                if (qty === null || price === null) { if (cell) cell.textContent = '—'; return; }
                var t = qty * price * (1 - Math.min(disc, 100) / 100);
                if (cell) { cell.textContent = money(t); cell.classList.toggle('is-alt', alt !== null); cell.title = alt !== null ? 'Alternative to line ' + alt + ' — not in the subtotal' : ''; }
                if (alt === null) { sum += t; n++; }
            });
            var s = form.querySelector('[data-q-subtotal]'), c = form.querySelector('[data-q-count]');
            if (s) s.textContent = n ? 'KES ' + money(sum) : '—';
            if (c) c.textContent = n ? '· ' + n + ' line' + (n === 1 ? '' : 's') : '';
        }
        form.addEventListener('input', function (e) { if (e.target.closest('[data-quote-line]')) totals(); });
        form.addEventListener('click', function (e) { if (e.target.closest('[data-repeater-remove]')) setTimeout(totals, 0); });
        // Recalculate when a looked-up price lands in a placeholder, or rows are added/removed (not on our own text updates).
        new MutationObserver(totals).observe(form, {subtree: true, attributes: true, attributeFilter: ['placeholder']});
        var list = form.querySelector('[data-repeater-list]');
        if (list) new MutationObserver(totals).observe(list, {childList: true});
        totals();

        form.addEventListener('change', function (e) {
            var row = e.target.closest('[data-quote-line]');
            if (row && (e.target.matches('select[name$="[product_id]"]') || e.target.matches('[data-q-qty]'))) lookup(row);
            if (e.target.matches('select[name="warehouse_id"]') || e.target.matches('select[name="customer_id"]')) form.querySelectorAll('[data-quote-line]').forEach(lookup);
        });
    })();
</script>
