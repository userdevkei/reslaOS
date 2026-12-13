{{-- Live duplicate check: re-queries /parties/check when identity fields change. --}}
<script>
    (function () {
        var target = document.querySelector(@json($target));
        if (!target) return;
        var form = target.closest('form');
        var fields = @json($fields);   // input name => check parameter (numeric keys = same name)
        var url = @json(route('parties.check'));
        var timer = null, last = '';

        function params() {
            var p = new URLSearchParams();
            Object.keys(fields).forEach(function (k) {
                var name = isNaN(k) ? k : fields[k], param = fields[k];
                var el = form.querySelector('[name="' + name + '"]');
                if (el && el.value.trim() !== '' && !p.has(param)) p.set(param, el.value.trim());
            });
            @if (! empty($except)) p.set('except', @json($except)); @endif
            @if (! empty($selectable)) p.set('selectable', '1'); @endif
            return p;
        }
        function run() {
            var p = params(), q = p.toString();
            if (q === last) return;
            last = q;
            var chosen = form.querySelector('input[name="party_id"]:checked');
            fetch(url + '?' + q, {headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html'}, credentials: 'same-origin'})
                .then(function (r) { return r.ok ? r.text() : ''; })
                .then(function (html) {
                    target.innerHTML = html;
                    if (chosen) { var again = target.querySelector('input[name="party_id"][value="' + chosen.value + '"]'); if (again) again.checked = true; }
                })
                .catch(function () {});
        }
        Object.keys(fields).forEach(function (k) {
            var el = form.querySelector('[name="' + (isNaN(k) ? k : fields[k]) + '"]');
            if (el) el.addEventListener('change', function () { clearTimeout(timer); timer = setTimeout(run, 250); });
        });
    })();
</script>
