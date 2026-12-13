(function () {
  'use strict';

  var d = document.documentElement;
  var body = document.body;
  var mq = window.matchMedia('(prefers-color-scheme: dark)');
  var perPage = parseInt(d.getAttribute('data-per-page'), 10) || 25;

  /* ================= Theme ================= */
  function storedTheme() { try { return localStorage.getItem('theme'); } catch (e) { return null; } }
  function applyTheme(pref) { d.setAttribute('data-theme', pref === 'system' ? (mq.matches ? 'dark' : 'light') : pref); }

  document.addEventListener('click', function (e) {
    if (!e.target.closest('[data-theme-toggle]')) return;
    var next = d.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    try { localStorage.setItem('theme', next); } catch (err) {}
    applyTheme(next);
  });
  if (mq.addEventListener) {
    mq.addEventListener('change', function () {
      if ((storedTheme() || d.getAttribute('data-theme-default') || 'system') === 'system') applyTheme('system');
    });
  }

  /* ================= Sidebar & dropdowns ================= */
  function closeDropdowns(except) {
    document.querySelectorAll('[data-dropdown].open').forEach(function (el) {
      if (el === except) return;
      el.classList.remove('open');
      var t = el.querySelector('[data-dropdown-trigger]');
      if (t) t.setAttribute('aria-expanded', 'false');
    });
  }

  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-sidebar-toggle]')) { body.classList.toggle('sidebar-open'); return; }
    if (e.target.closest('[data-sidebar-close]')) { body.classList.remove('sidebar-open'); }

    var trigger = e.target.closest('[data-dropdown-trigger]');
    if (trigger) {
      var dd = trigger.closest('[data-dropdown]');
      var open = !dd.classList.contains('open');
      closeDropdowns(dd);
      dd.classList.toggle('open', open);
      trigger.setAttribute('aria-expanded', String(open));
      return;
    }
    if (!e.target.closest('.dropdown-menu')) closeDropdowns();
  });

  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    body.classList.remove('sidebar-open');
    closeDropdowns();
    closeModal();
  });

  /* ================= Password visibility ================= */
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-toggle-password]');
    if (!btn) return;
    var input = document.getElementById(btn.getAttribute('data-toggle-password'));
    if (!input) return;
    var show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.querySelector('.i-show').hidden = show;
    btn.querySelector('.i-hide').hidden = !show;
    btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
  });

  /* ================= Alerts ================= */
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-dismiss]');
    if (b) b.closest('.alert').remove();
  });
  setTimeout(function () {
    document.querySelectorAll('.alert[data-autohide]').forEach(function (a) { a.remove(); });
  }, 6000);

  function showAlert(container, message) {
    var div = document.createElement('div');
    div.className = 'alert alert-error';
    div.setAttribute('role', 'alert');
    div.textContent = message;
    container.prepend(div);
  }

  /* ================= Confirm modal ================= */
  var modal = document.getElementById('confirm-modal');
  var pendingForm = null;

  function openModal(form) {
    if (!modal) return false;
    pendingForm = form;
    modal.querySelector('[data-confirm-text]').textContent = form.getAttribute('data-confirm');
    var ok = modal.querySelector('[data-confirm-ok]');
    ok.textContent = form.getAttribute('data-confirm-button') || 'Confirm';
    ok.className = 'btn ' + (form.getAttribute('data-confirm-tone') === 'primary' ? 'btn-primary' : 'btn-danger');
    modal.hidden = false;
    ok.focus();
    return true;
  }
  function closeModal() {
    if (!modal || modal.hidden) return;
    modal.hidden = true;
    pendingForm = null;
  }
  if (modal) {
    modal.addEventListener('click', function (e) {
      if (e.target.closest('[data-modal-close]')) closeModal();
      if (e.target.closest('[data-confirm-ok]') && pendingForm) {
        var form = pendingForm;
        form.setAttribute('data-confirmed', '1');
        closeModal();
        if (form.requestSubmit) form.requestSubmit(); else form.submit();
      }
    });
  }

  /* ================= DataTables ================= */
  var dtInstances = new WeakMap();
  var dtLanguage = {
    search: '',
    searchPlaceholder: 'Search…',
    lengthMenu: '_MENU_ per page',
    info: 'Showing _START_–_END_ of _TOTAL_',
    infoEmpty: 'No entries',
    infoFiltered: '(filtered from _MAX_)',
    zeroRecords: 'No matching records',
    emptyTable: 'No data available',
    processing: 'Loading…',
    paginate: { first: '«', previous: '‹', next: '›', last: '»' }
  };

  function initDataTable(table) {
    if (typeof window.DataTable === 'undefined' || table.hasAttribute('data-dt-ready')) return;
    table.setAttribute('data-dt-ready', '');

    var ajaxUrl = table.getAttribute('data-ajax');
    var formSel = table.getAttribute('data-filter-form');
    var form = formSel ? document.querySelector(formSel) : null;
    var rowCount = table.tBodies[0] ? table.tBodies[0].rows.length : 0;
    var order = [];
    try { order = JSON.parse(table.getAttribute('data-order') || '[]'); } catch (e) {}
    // DataTables also reads data-* options off the <table> (HTML5 init) and they WIN over the options passed in:
    // data-ajax="url" would replace our ajax object (dropping the filter-form params) and data-order would undo the
    // serial-column shift. Keep the values under other names and remove the originals.
    ['ajax', 'order'].forEach(function (name) {
      if (!table.hasAttribute('data-' + name)) return;
      table.setAttribute('data-dt-' + name, table.getAttribute('data-' + name));
      table.removeAttribute('data-' + name);
    });

    // Serial-number column "#" on every table (opt out: data-serial="false").
    // Injected here so views keep their own column indexes; data-order indexes are shifted to match.
    var serial = table.getAttribute('data-serial') !== 'false';
    if (serial) {
      var headRow = table.tHead && table.tHead.rows[0];
      if (headRow) {
        var th = document.createElement('th');
        th.textContent = '#';
        th.setAttribute('data-orderable', 'false');
        th.setAttribute('data-searchable', 'false');
        th.setAttribute('data-class', 'dt-serial');
        headRow.insertBefore(th, headRow.firstChild);
      }
      if (!ajaxUrl && table.tBodies[0]) {
        Array.prototype.forEach.call(table.tBodies[0].rows, function (tr) {
          tr.insertBefore(document.createElement('td'), tr.firstChild);
        });
      }
      order = order.map(function (o) { return [o[0] + 1, o[1]]; });
    }

    var columns = Array.prototype.map.call(table.querySelectorAll('thead th'), function (th) {
      var col = {};
      if (ajaxUrl) col.data = th.getAttribute('data-data');
      if (th.getAttribute('data-orderable') === 'false') col.orderable = false;
      if (th.getAttribute('data-searchable') === 'false') col.searchable = false;
      if (th.getAttribute('data-class')) col.className = th.getAttribute('data-class');
      return col;
    });
    if (serial && columns.length) {
      columns[0].data = null;
      columns[0].defaultContent = '';
    }

    var options = {
      columns: columns,
      order: order,
      pageLength: perPage,
      lengthMenu: [10, 25, 50, 100],
      autoWidth: false,
      language: dtLanguage
    };

    if (table.getAttribute('data-paging') === 'false' || (!ajaxUrl && rowCount <= perPage)) {
      options.paging = false; // short client-side tables: no pager clutter
    }
    if (table.getAttribute('data-searching') === 'false') options.searching = false;

    if (ajaxUrl) {
      options.serverSide = true;
      options.processing = true;
      options.searchDelay = 350;
      options.ajax = {
        url: ajaxUrl,
        data: function (params) {
          if (form) new FormData(form).forEach(function (value, key) { params[key] = value; });
        }
      };
    }

    var api = new window.DataTable(table, options);
    dtInstances.set(table, api);

    // After every draw: (1) selects inside cells (spec values…) get Choices; (2) drop DataTables' auto
    // "numeric/date" alignment classes — they right-align columns whose cells use data-order and flip the
    // header icon. Sorting still uses the detected type. Real number columns use data-class="text-end".
    var tidy = function () {
      table.querySelectorAll('.dt-type-numeric, .dt-type-date').forEach(function (el) {
        el.classList.remove('dt-type-numeric', 'dt-type-date');
      });
      if (choicesMap) table.querySelectorAll('tbody select').forEach(enhanceSelect);
    };
    api.on('draw', tidy);
    tidy();

    if (serial) {
      var numberRows = function () {
        var start = api.page.info().start;
        api.column(0, { page: 'current', search: 'applied', order: 'applied' }).nodes().each(function (cell, i) {
          cell.textContent = start + i + 1;
        });
      };
      api.on('draw', numberRows);
      numberRows();
    }

    var container = api.table().container();
    // DataTables' own page-length select stays native (small, inside the table toolbar).
    // Only the page-length select — selects inside table cells (e.g. spec values) must still get Choices.
    container.querySelectorAll('.dt-length select').forEach(function (s) { s.setAttribute('data-no-choices', ''); });

    api.on('dt-error', function (e, settings, techNote, message) {
      showAlert(container, 'Could not load data. Your session may have expired — reload the page. (' + message + ')');
    });

    if (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        e.stopImmediatePropagation();
        api.ajax.reload();
      });
    }
  }

  if (window.DataTable) {
    window.DataTable.ext.errMode = 'none'; // handled by the dt-error listener above
    document.querySelectorAll('table[data-datatable]').forEach(initDataTable);
  }

  /* ================= Forms ================= */
  // Filter forms that apply on change (Choices fires native change events on the underlying select).
  document.addEventListener('change', function (e) {
    var form = e.target.closest && e.target.closest('form[data-auto-submit]');
    if (form) { if (form.requestSubmit) form.requestSubmit(); else form.dispatchEvent(new Event('submit', { cancelable: true })); }
  });

  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (e.defaultPrevented) return;

    // 1. Confirmation
    if (form.hasAttribute('data-confirm') && !form.hasAttribute('data-confirmed')) {
      if (openModal(form)) { e.preventDefault(); return; }
    }
    form.removeAttribute('data-confirmed');

    // 2. DataTables only keep matching/visible rows in the DOM; restore all rows so every input is submitted.
    form.querySelectorAll('table[data-dt-ready]').forEach(function (t) {
      var api = dtInstances.get(t);
      if (!api) return;
      api.search('');
      api.columns().search('');
      if (api.page.len() !== -1) api.page.len(-1);
      api.draw(false);
    });

    // 3. Loading state
    if (form.hasAttribute('data-loading')) {
      var btn = form.querySelector('[type=submit]');
      if (btn && !btn.disabled) {
        btn.setAttribute('data-label', btn.innerHTML);
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner"></span> ' + (btn.getAttribute('data-loading-text') || 'Please wait…');
      }
    }
  });

  window.addEventListener('pageshow', function () { // restore after back/forward cache
    document.querySelectorAll('[type=submit][data-label]').forEach(function (btn) {
      btn.disabled = false;
      btn.innerHTML = btn.getAttribute('data-label');
      btn.removeAttribute('data-label');
    });
  });

  // Export links carry the current filter form values + DataTables search.
  document.addEventListener('click', function (e) {
    var link = e.target.closest('[data-export-link]');
    if (!link) return;
    var table = document.querySelector(link.getAttribute('data-export-table'));
    var formSel = table && table.getAttribute('data-filter-form');
    var form = formSel ? document.querySelector(formSel) : null;
    var params = new URLSearchParams(form ? new FormData(form) : undefined);
    var api = table && dtInstances.get(table);
    if (api && api.search()) params.set('q', api.search());
    e.preventDefault();
    window.location.href = link.getAttribute('href').split('?')[0] + '?' + params.toString();
  });

  // <input type="checkbox" data-hide-when-checked="#selector">
  function syncHideWhenChecked(cb) {
    var target = document.querySelector(cb.getAttribute('data-hide-when-checked'));
    if (target) target.hidden = cb.checked;
  }
  document.querySelectorAll('[data-hide-when-checked]').forEach(syncHideWhenChecked);
  document.addEventListener('change', function (e) {
    if (e.target.matches && e.target.matches('[data-hide-when-checked]')) syncHideWhenChecked(e.target);
  });

  // Select-all checkbox + live counter
  function updateCounts() {
    document.querySelectorAll('[data-check-count]').forEach(function (el) {
      var n = document.querySelectorAll(el.getAttribute('data-check-count') + ':checked').length;
      el.textContent = n + ' selected';
    });
  }
  document.addEventListener('change', function (e) {
    var master = e.target.closest && e.target.closest('[data-check-all]');
    if (master) {
      document.querySelectorAll(master.getAttribute('data-check-all')).forEach(function (cb) { cb.checked = master.checked; });
    }
    if (e.target.type === 'checkbox') updateCounts();
  });
  // Clicking the select-all box must not sort the column.
  document.addEventListener('click', function (e) {
    if (e.target.closest && e.target.closest('th [data-check-all]')) e.stopPropagation();
  }, true);

  /* ================= Conditional sections: data-show-if="field:value1|value2" ================= */
  function syncShowIf(form) {
    form.querySelectorAll('[data-show-if]').forEach(function (el) {
      var parts = el.getAttribute('data-show-if').split(':');
      var field = form.querySelector('[name="' + parts[0] + '"]');
      // Radio groups: the checked option decides.
      if (field && field.type === 'radio') field = form.querySelector('[name="' + parts[0] + '"]:checked');
      var allowed = (parts[1] || '').split('|');
      el.hidden = !field || allowed.indexOf(field.value) === -1;
    });
  }
  document.querySelectorAll('form').forEach(function (form) {
    if (form.querySelector('[data-show-if]')) syncShowIf(form);
  });
  document.addEventListener('change', function (e) {
    var form = e.target.form || (e.target.closest && e.target.closest('form'));
    if (form && form.querySelector('[data-show-if]')) syncShowIf(form);
  });

  /* ================= Copy to clipboard: data-copy="text" ================= */
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-copy]');
    if (!btn) return;
    var text = btn.getAttribute('data-copy');
    var done = function () {
      var original = btn.innerHTML;
      btn.textContent = 'Copied';
      setTimeout(function () { btn.innerHTML = original; }, 1500);
    };
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(done);
    } else { // http:// dev hosts: fallback
      var ta = document.createElement('textarea');
      ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
      document.body.appendChild(ta); ta.select();
      try { document.execCommand('copy'); done(); } catch (err) {}
      ta.remove();
    }
  });

  /* ================= Auto refresh: data-auto-refresh="ms" data-auto-refresh-max="n" ================= */
  (function () {
    var el = document.querySelector('[data-auto-refresh]');
    if (!el) return;
    var key = 'autoRefresh:' + location.pathname;
    var count = parseInt(sessionStorage.getItem(key) || '0', 10);
    var max = parseInt(el.getAttribute('data-auto-refresh-max') || '20', 10);
    if (count >= max) { sessionStorage.removeItem(key); return; }
    setTimeout(function () {
      sessionStorage.setItem(key, String(count + 1));
      location.reload();
    }, parseInt(el.getAttribute('data-auto-refresh'), 10) || 5000);
  })();

  /* ================= Brand colour live preview (mirrors PHP helpers) ================= */
  function hexToRgb(h) { var n = parseInt(h.slice(1), 16); return [(n >> 16) & 255, (n >> 8) & 255, n & 255]; }
  function shade(h, p) {
    return '#' + hexToRgb(h).map(function (c) {
      var v = Math.round(Math.max(0, Math.min(255, p < 0 ? c * (1 + p / 100) : c + (255 - c) * (p / 100))));
      return v.toString(16).padStart(2, '0');
    }).join('');
  }
  function contrast(h) { var c = hexToRgb(h); return (0.299 * c[0] + 0.587 * c[1] + 0.114 * c[2]) / 255 > 0.6 ? '#111827' : '#ffffff'; }
  function setColor(v, h) {
    d.style.setProperty(v, h);
    d.style.setProperty(v + '-600', shade(h, -14));
    d.style.setProperty(v + '-rgb', hexToRgb(h).join(','));
    d.style.setProperty(v + '-contrast', contrast(h));
  }
  document.querySelectorAll('[data-color]').forEach(function (wrap) {
    var picker = wrap.querySelector('input[type=color]');
    var text = wrap.querySelector('input[type=text]');
    var cssVar = wrap.getAttribute('data-color');
    function sync(val, from) {
      if (!/^#[0-9a-f]{6}$/i.test(val)) return;
      val = val.toLowerCase();
      if (from !== picker) picker.value = val;
      if (from !== text) text.value = val;
      if (cssVar) setColor(cssVar, val);
    }
    picker.addEventListener('input', function () { sync(picker.value, picker); });
    text.addEventListener('input', function () { sync(text.value.trim(), text); });
  });

  /* ================= Image upload preview ================= */
  document.addEventListener('change', function (e) {
    var input = e.target;
    if (!input.matches || !input.matches('input[type=file][data-preview]')) return;
    var img = document.getElementById(input.getAttribute('data-preview'));
    var file = input.files && input.files[0];
    if (!img || !file) return;
    img.src = URL.createObjectURL(file);
    img.hidden = false;
    var ph = img.parentElement.querySelector('.placeholder');
    if (ph) ph.remove();
  });

  /* ================= GRN against an LPO: flag over-receipts =================
     input[data-outstanding] — when the quantity is above what is outstanding, the row is marked and its note
     field is highlighted (the server requires a note for over-receipts). */
  function flagOver(input) {
    var row = input.closest('[data-repeater-row]');
    if (!row) return;
    var over = parseFloat(input.value || '0') - parseFloat(input.getAttribute('data-outstanding') || '0');
    row.classList.toggle('is-over', over > 0.00005);
    row.classList.toggle('is-under', over < -0.00005 && parseFloat(input.value || '0') > 0);
    var note = row.querySelector('input[name$="[notes]"]');
    if (note) note.classList.toggle('needs-note', over > 0.00005 && !note.value.trim());
  }
  document.addEventListener('input', function (e) {
    if (e.target.matches && e.target.matches('input[data-outstanding]')) flagOver(e.target);
    if (e.target.matches && e.target.matches('input[name$="[notes]"]')) {
      var q = e.target.closest('[data-repeater-row]');
      var qi = q && q.querySelector('input[data-outstanding]');
      if (qi) flagOver(qi);
    }
  });
  document.querySelectorAll('input[data-outstanding]').forEach(flagOver);

  /* ================= Sidebar menu search =================
     Filters [data-nav-item] by label + data-keywords; search-only shortcuts appear only while searching.
     "/" or Ctrl/⌘+K focuses it, Enter opens the first match, ↑/↓ move through matches, Esc clears. */
  (function () {
    var input = document.querySelector('[data-nav-search]');
    var nav = document.querySelector('[data-nav]');
    if (!input || !nav) return;
    var items = Array.prototype.slice.call(nav.querySelectorAll('[data-nav-item]'));
    var groups = Array.prototype.slice.call(nav.querySelectorAll('[data-nav-group]'));
    var empty = nav.querySelector('[data-nav-empty]');
    items.forEach(function (a) {
      var span = a.querySelector('span');
      a._label = span ? span.textContent : a.textContent;
      a._hay = (a._label + ' ' + (a.getAttribute('data-keywords') || '')).toLowerCase();
    });

    function escapeHtml(t) { return t.replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]; }); }

    function visible() { return items.filter(function (a) { return !a.hidden; }); }

    function apply() {
      var q = input.value.trim().toLowerCase();
      var terms = q ? q.split(/\s+/) : [];
      items.forEach(function (a) {
        var span = a.querySelector('span');
        var searchOnly = a.classList.contains('search-only');
        var match = terms.every(function (t) { return a._hay.indexOf(t) !== -1; });
        a.hidden = q ? !match : searchOnly;
        a.classList.remove('is-first');
        if (span) {
          var label = a._label;
          if (q && match) {
            var i = label.toLowerCase().indexOf(terms[0]);
            span.innerHTML = i === -1 ? escapeHtml(label)
              : escapeHtml(label.slice(0, i)) + '<mark>' + escapeHtml(label.slice(i, i + terms[0].length)) + '</mark>' + escapeHtml(label.slice(i + terms[0].length));
          } else {
            span.textContent = label;
          }
        }
      });
      groups.forEach(function (g) {
        g.hidden = !g.querySelector('[data-nav-item]:not([hidden])');
      });
      var shown = visible();
      if (q && shown[0]) shown[0].classList.add('is-first');
      if (empty) empty.hidden = !q || shown.length > 0;
    }

    input.addEventListener('input', apply);
    input.addEventListener('keydown', function (e) {
      var shown = visible();
      if (e.key === 'Enter' && input.value.trim() && shown[0]) { e.preventDefault(); window.location.href = shown[0].href; }
      if (e.key === 'ArrowDown' && shown[0]) { e.preventDefault(); shown[0].focus(); }
      if (e.key === 'Escape') { input.value = ''; apply(); input.blur(); }
    });
    nav.addEventListener('keydown', function (e) {
      if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
      var shown = visible();
      var i = shown.indexOf(document.activeElement);
      if (i === -1) return;
      e.preventDefault();
      if (e.key === 'ArrowUp' && i === 0) { input.focus(); return; }
      var next = shown[i + (e.key === 'ArrowDown' ? 1 : -1)];
      if (next) next.focus();
    });
    document.addEventListener('keydown', function (e) {
      var t = e.target;
      var typing = t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName));
      if ((e.key === '/' && !typing && !e.ctrlKey && !e.metaKey && !e.altKey) || ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K'))) {
        e.preventDefault();
        document.body.classList.add('sidebar-open');   // mobile: open the drawer first
        input.focus();
        input.select();
      }
    });

    // Keep the current page's link in view on long menus.
    var active = nav.querySelector('.nav-link.active');
    if (active && active.offsetTop > nav.clientHeight - 60) {
      nav.scrollTop = active.offsetTop - nav.clientHeight / 2;
    }
  })();

  /* ================= Defaults from a select: data-fill-map='{"value":{"field":"x"}}' =================
     Picking an option fills the named fields of the same form when they are still empty
     (e.g. a product's category sets its unit and tax class). */
  document.addEventListener('change', function (e) {
    var src = e.target;
    if (!src.matches || !src.matches('select[data-fill-map]') || !src.form) return;
    var map = {};
    try { map = JSON.parse(src.getAttribute('data-fill-map')) || {}; } catch (err) { return; }
    var fills = map[src.value] || {};
    Object.keys(fills).forEach(function (name) {
      var el = src.form.elements[name];
      var value = fills[name];
      if (!el || el.value || value === null || value === undefined || value === '') return;
      var inst = choicesMap.get(el);
      if (inst) inst.setChoiceByValue(String(value)); else el.value = value;
    });
  });

  /* ================= Repeatable rows =================
     <div data-repeater data-repeater-next="3">
       <div data-repeater-list> …rows [data-repeater-row]… </div>
       <template data-repeater-template> …row using __i__ as the index… </template>
       <button data-repeater-add>  /  <button data-repeater-remove> inside a row
       optional [data-repeater-head] / [data-repeater-empty] toggled by row count */
  function syncRepeater(box) {
    var has = box.querySelectorAll('[data-repeater-list] [data-repeater-row]').length > 0;
    var head = box.querySelector('[data-repeater-head]');
    var empty = box.querySelector('[data-repeater-empty]');
    if (head) head.hidden = !has;
    if (empty) empty.hidden = has;
  }
  document.addEventListener('click', function (e) {
    var add = e.target.closest('[data-repeater-add]');
    if (add) {
      var box = add.closest('[data-repeater]');
      var tpl = box && box.querySelector('template[data-repeater-template]');
      var list = box && box.querySelector('[data-repeater-list]');
      if (!tpl || !list) return;
      var i = parseInt(box.getAttribute('data-repeater-next'), 10) || 0;
      box.setAttribute('data-repeater-next', String(i + 1));
      list.insertAdjacentHTML('beforeend', tpl.innerHTML.replace(/__i__/g, String(i)));
      var row = list.lastElementChild;
      var first = row && row.querySelector('input, select, textarea');
      if (first) first.focus();
      syncRepeater(box);
      return;
    }
    var remove = e.target.closest('[data-repeater-remove]');
    if (remove) {
      var r = remove.closest('[data-repeater-row]');
      var owner = remove.closest('[data-repeater]');
      if (r) r.remove();
      if (owner) syncRepeater(owner);
    }
  });

  /* ================= Multi-file preview + drop zones =================
     <input type="file" multiple data-preview-list="#box">  ·  <label class="dropzone"> wrapping a file input */
  function renderPreviews(input) {
    var box = document.querySelector(input.getAttribute('data-preview-list'));
    if (!box) return;
    box.innerHTML = '';
    Array.prototype.forEach.call(input.files || [], function (file) {
      var fig = document.createElement('figure');
      fig.className = 'preview-item';
      if (/^image\//.test(file.type)) {
        var img = document.createElement('img');
        img.src = URL.createObjectURL(file);
        img.alt = '';
        fig.appendChild(img);
      }
      var cap = document.createElement('figcaption');
      cap.textContent = file.name + ' · ' + Math.round(file.size / 1024) + ' KB';
      fig.appendChild(cap);
      box.appendChild(fig);
    });
  }
  document.addEventListener('change', function (e) {
    var input = e.target;
    if (input.matches && input.matches('input[type=file][data-preview-list]')) renderPreviews(input);
    if (input.matches && input.matches('.dropzone input[type=file]')) {
      var zone = input.closest('.dropzone');
      var names = Array.prototype.map.call(input.files || [], function (f) { return f.name; });
      zone.classList.toggle('has-files', names.length > 0);
      zone.setAttribute('data-files', names.length ? names.length + ' file' + (names.length > 1 ? 's' : '') + ' selected' : '');
    }
  });
  ['dragenter', 'dragover'].forEach(function (type) {
    document.addEventListener(type, function (e) {
      var zone = e.target.closest && e.target.closest('.dropzone');
      if (!zone) return;
      e.preventDefault();
      zone.classList.add('is-over');
    });
  });
  ['dragleave', 'drop'].forEach(function (type) {
    document.addEventListener(type, function (e) {
      var zone = e.target.closest && e.target.closest('.dropzone');
      if (!zone) return;
      zone.classList.remove('is-over');
      if (type !== 'drop') return;
      e.preventDefault();
      var input = zone.querySelector('input[type=file]');
      if (!input || !e.dataTransfer || !e.dataTransfer.files.length) return;
      try {
        input.files = e.dataTransfer.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
      } catch (err) {}
    });
  });

  /* ================= Choices.js on every <select> =================
     Forced globally, including selects added later (modals, AJAX partials).
     Escape hatch: <select data-no-choices>. Options: data-placeholder="…", data-search.
     Instance: RESLA.choices(selectEl). */
  var choicesMap = new WeakMap();

  function enhanceSelect(select) {
    if (typeof window.Choices === 'undefined' || choicesMap.has(select) || select.hasAttribute('data-no-choices')) return;

    var remote = select.getAttribute('data-remote'); // URL returning [{value, label}] for ?q=

    var instance = new window.Choices(select, {
      allowHTML: false,
      shouldSort: false,
      searchChoices: !remote,
      searchFloor: remote ? 2 : 1,
      searchEnabled: !!remote || select.multiple || select.options.length > 7 || select.hasAttribute('data-search'),
      searchResultLimit: 50,
      searchPlaceholderValue: 'Type to search…',
      itemSelectText: '',
      removeItemButton: select.multiple && !select.disabled,
      placeholder: select.hasAttribute('data-placeholder'),
      placeholderValue: select.getAttribute('data-placeholder'),
      noResultsText: 'No matches found',
      noChoicesText: 'No options available',
      position: 'auto'
    });

    if (select.classList.contains('is-invalid')) instance.containerOuter.element.classList.add('is-invalid');
    choicesMap.set(select, instance);
    floatDropdownOutOfClippers(select, instance);

    if (remote) {
      var timer = null;
      select.addEventListener('search', function (e) {
        var term = (e.detail && e.detail.value) || '';
        clearTimeout(timer);
        if (term.length < 2) return;
        timer = setTimeout(function () {
          fetch(remote + (remote.indexOf('?') === -1 ? '?' : '&') + 'q=' + encodeURIComponent(term), {
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
          }).then(function (r) { return r.ok ? r.json() : []; })
            .then(function (items) { instance.setChoices(items, 'value', 'label', true); })
            .catch(function () {});
        }, 250);
      });
    }
  }

  /* Selects inside scrolling containers (DataTables cells, .table-wrap…) had their dropdown clipped behind the
     container edge. Root cause: overflow-x:auto on an ancestor also clips vertically, and Choices' dropdown is
     position:absolute inside it. While open, the dropdown is pinned with position:fixed to the viewport. */
  function clippingAncestor(el) {
    for (var p = el.parentElement; p && p !== document.body; p = p.parentElement) {
      var cs = getComputedStyle(p);
      if (/(auto|scroll|hidden)/.test(cs.overflowX + cs.overflowY)) return p;
    }
    return null;
  }
  function floatDropdownOutOfClippers(select, instance) {
    var outer = instance.containerOuter.element, drop = instance.dropdown.element, pinned = false;
    function place() {
      var r = outer.getBoundingClientRect(), h = drop.offsetHeight || 260, below = window.innerHeight - r.bottom;
      var up = below < Math.min(h, 300) && r.top > below;
      drop.style.position = 'fixed';
      drop.style.left = r.left + 'px';
      drop.style.width = Math.max(r.width, 220) + 'px';
      drop.style.top = up ? 'auto' : (r.bottom + 2) + 'px';
      drop.style.bottom = up ? (window.innerHeight - r.top + 2) + 'px' : 'auto';
      drop.style.zIndex = 1080;
    }
    function unpin() {
      if (!pinned) return;
      pinned = false;
      ['position', 'left', 'width', 'top', 'bottom', 'zIndex'].forEach(function (k) { drop.style[k] = ''; });
      window.removeEventListener('scroll', onMove, true);
      window.removeEventListener('resize', onMove);
    }
    function onMove() { if (pinned) place(); }
    select.addEventListener('showDropdown', function () {
      if (!clippingAncestor(outer)) return;
      pinned = true;
      place();
      requestAnimationFrame(place);            // again once the list has its real height
      window.addEventListener('scroll', onMove, true);
      window.addEventListener('resize', onMove);
    });
    select.addEventListener('hideDropdown', unpin);
  }

  function enhanceWithin(root) {
    if (root.tagName === 'SELECT') { enhanceSelect(root); return; }
    if (root.querySelectorAll) root.querySelectorAll('select').forEach(enhanceSelect);
  }

  enhanceWithin(document);

  new MutationObserver(function (mutations) {
    mutations.forEach(function (m) {
      m.addedNodes.forEach(function (node) { if (node.nodeType === 1) enhanceWithin(node); });
    });
  }).observe(body, { childList: true, subtree: true });

  window.RESLA = window.RESLA || {};
  window.RESLA.enhanceSelect = enhanceSelect;
  window.RESLA.choices = function (select) { return choicesMap.get(select) || null; };
  window.RESLA.dataTable = function (table) { return dtInstances.get(table) || null; };
})();

/* Patch 6: keep narrow pop-overs on screen — flip them to open rightwards when the left edge would be cut off. */
document.addEventListener('toggle', function (e) {
    var d = e.target;
    if (!d.classList || !d.classList.contains('inline-pop') || d.classList.contains('inline-pop-wide') || !d.open) return;
    d.classList.remove('pop-left');
    var body = d.querySelector(':scope > .inline-pop-body');
    if (!body) return;
    if (d.closest('table, .dt-wrap')) {
        // Inside a scrolling table: position against the viewport so the scroll container cannot clip it.
        var r = d.querySelector(':scope > summary').getBoundingClientRect();
        d.classList.add('pop-fixed');
        var w = body.offsetWidth;
        var left = Math.max(8, Math.min(r.right - w, window.innerWidth - w - 8));
        var top = r.bottom + 4;
        if (top + body.offsetHeight > window.innerHeight - 8) top = Math.max(8, r.top - body.offsetHeight - 4);
        body.style.left = left + 'px';
        body.style.top = top + 'px';
        return;
    }
    if (body.getBoundingClientRect().left < 8) d.classList.add('pop-left');
}, true);

/* A fixed pop-over would drift from its button on scroll: close it instead. */
window.addEventListener('scroll', function () {
    document.querySelectorAll('details.inline-pop.pop-fixed[open]').forEach(function (d) {
        if (!d.contains(document.activeElement)) d.open = false;
    });
}, true);

/* Patch 14 — signature pad: <div data-signature="fieldName"><canvas></canvas><button type="button" data-signature-clear>…</button></div>
   Writes a PNG data URL into a hidden input of that name on submit; empty if nothing was drawn. */
document.querySelectorAll('[data-signature]').forEach(function (box) {
    var canvas = box.querySelector('canvas');
    var input = document.createElement('input');
    input.type = 'hidden';
    input.name = box.getAttribute('data-signature');
    box.appendChild(input);
    var ctx = canvas.getContext('2d');
    var drawn = false, down = false, last = null;
    function size() {
        var r = canvas.getBoundingClientRect(), ratio = window.devicePixelRatio || 1;
        if (!r.width) return;
        canvas.width = r.width * ratio; canvas.height = r.height * ratio;
        ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
        ctx.lineWidth = 2; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#111827';
        drawn = false; input.value = '';
    }
    function pos(e) { var r = canvas.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top }; }
    canvas.addEventListener('pointerdown', function (e) { if (!canvas.width) size(); down = true; last = pos(e); canvas.setPointerCapture(e.pointerId); e.preventDefault(); });
    canvas.addEventListener('pointermove', function (e) {
        if (!down) return;
        var p = pos(e);
        ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke();
        last = p; drawn = true;
    });
    ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (ev) { canvas.addEventListener(ev, function () { down = false; }); });
    var clear = box.querySelector('[data-signature-clear]');
    if (clear) clear.addEventListener('click', function () { ctx.clearRect(0, 0, canvas.width, canvas.height); drawn = false; input.value = ''; });
    var form = box.closest('form');
    if (form) form.addEventListener('submit', function () { input.value = drawn ? canvas.toDataURL('image/png') : ''; });
    // Canvases inside closed <details> have no size until opened.
    var det = box.closest('details');
    if (det) det.addEventListener('toggle', function () { if (det.open) size(); });
    size();
});

/* Patch 33: client-side pager for short lists — <ul data-paginate="5"> shows 5 items per page with ‹ › under it. */
(function () {
    document.querySelectorAll('[data-paginate]').forEach(function (list) {
        var size = parseInt(list.getAttribute('data-paginate'), 10) || 5;
        var items = Array.prototype.slice.call(list.children);
        if (items.length <= size) return;
        var pages = Math.ceil(items.length / size), page = 0;
        var bar = document.createElement('nav');
        bar.className = 'pagination list-pager';
        bar.innerHTML = '<div class="pagination-info"></div><ul class="pagination-list">' +
            '<li><button type="button" class="page" data-dir="-1" aria-label="Previous">‹</button></li>' +
            '<li><button type="button" class="page" data-dir="1" aria-label="Next">›</button></li></ul>';
        list.insertAdjacentElement('afterend', bar);
        var info = bar.querySelector('.pagination-info'), prev = bar.querySelector('[data-dir="-1"]'), next = bar.querySelector('[data-dir="1"]');
        function show() {
            items.forEach(function (li, i) { li.hidden = Math.floor(i / size) !== page; });
            info.textContent = (page * size + 1) + '–' + Math.min(items.length, (page + 1) * size) + ' of ' + items.length;
            prev.disabled = page === 0; next.disabled = page === pages - 1;
            prev.classList.toggle('disabled', prev.disabled); next.classList.toggle('disabled', next.disabled);
        }
        bar.addEventListener('click', function (e) {
            var b = e.target.closest('[data-dir]');
            if (!b || b.disabled) return;
            page = Math.max(0, Math.min(pages - 1, page + parseInt(b.getAttribute('data-dir'), 10)));
            show();
        });
        show();
    });
})();

/* Patch 35: any bare <table> scrolls inside its card on small screens instead of widening the page. */
(function () {
    document.querySelectorAll('table').forEach(function (t) {
        if (t.closest('.table-wrap,.dt-wrap,.dt-container,.dt-scroll,[data-no-wrap]')) return;
        if (t.hasAttribute('data-datatable')) return;   // DataTables builds its own scroll container
        var w = document.createElement('div');
        w.className = 'table-wrap';
        t.parentNode.insertBefore(w, t);
        w.appendChild(t);
    });
})();

/* Patch 36: tables become cards on phones. Each cell gets data-label from its column header; CSS does the rest.
   Re-labels after DataTables redraws (paging, search, sort). Opt out with <table data-no-cards>. */
(function () {
    function label(t) {
        if (t.closest('[data-no-cards]') || !t.tHead || !t.tHead.rows.length) return;
        var hr = t.tHead.rows[t.tHead.rows.length - 1], heads = [];
        Array.prototype.forEach.call(hr.cells, function (c) {
            var txt = (c.getAttribute('data-label') || c.textContent || '').replace(/\s+/g, ' ').trim();
            for (var i = 0; i < (c.colSpan || 1); i++) heads.push(txt);
        });
        t.classList.add('table-cards');
        var sections = Array.prototype.slice.call(t.tBodies);
        if (t.tFoot) sections.push(t.tFoot);
        sections.forEach(function (sec) {
            Array.prototype.forEach.call(sec.rows, function (r) {
                var idx = 0, titled = false;
                Array.prototype.forEach.call(r.cells, function (c) {
                    var h = heads[idx] || '';
                    idx += c.colSpan || 1;
                    c.classList.remove('cell-title', 'cell-index');
                    if (r.cells.length === 1 || c.colSpan > 2) { c.setAttribute('data-label', ''); return; }
                    if (h === '#') { c.setAttribute('data-label', h); c.classList.add('cell-index'); return; }
                    c.setAttribute('data-label', h);
                    if (!titled && h && sec.tagName === 'TBODY') { c.classList.add('cell-title'); titled = true; }
                });
            });
        });
    }

    function watch(t) {
        if (t.__cards) return;
        t.__cards = true;
        label(t);
        var queued = false;
        new MutationObserver(function () {
            if (queued) return;
            queued = true;
            requestAnimationFrame(function () { queued = false; label(t); });
        }).observe(t, { childList: true, subtree: true });
    }

    function scan() { document.querySelectorAll('table.table').forEach(watch); }
    scan();
    // Tables added later (DataTables, popovers, AJAX partials).
    new MutationObserver(function (m) {
        for (var i = 0; i < m.length; i++) if (m[i].addedNodes.length) { scan(); break; }
    }).observe(document.body, { childList: true, subtree: true });
})();

/* Patch 39: scrollable tab bars — centre the active tab (on load, on click, on resize) and fade the edges
   that have more tabs hidden, so the current section is never off-screen on phones. */
(function () {
    function activeTab(bar) {
        return bar.querySelector('.tab.active, .tab[aria-current="page"], .tab[aria-selected="true"]');
    }
    function centre(bar, tab, smooth) {
        if (!tab || bar.scrollWidth <= bar.clientWidth) return update(bar);
        var target = tab.offsetLeft - bar.offsetLeft - (bar.clientWidth - tab.offsetWidth) / 2;
        target = Math.max(0, Math.min(target, bar.scrollWidth - bar.clientWidth));
        if (smooth && bar.scrollTo) bar.scrollTo({ left: target, behavior: 'smooth' }); else bar.scrollLeft = target;
        update(bar);
    }
    function update(bar) {
        var max = bar.scrollWidth - bar.clientWidth;
        bar.classList.toggle('tabs-more-left', max > 2 && bar.scrollLeft > 2);
        bar.classList.toggle('tabs-more-right', max > 2 && bar.scrollLeft < max - 2);
    }
    var bars = Array.prototype.slice.call(document.querySelectorAll('.tabs'));
    bars.forEach(function (bar) {
        if (getComputedStyle(bar).position === 'static') bar.style.position = 'relative';   // offsetLeft relative to the bar
        centre(bar, activeTab(bar), false);
        bar.addEventListener('scroll', function () { update(bar); }, { passive: true });
        bar.addEventListener('click', function (e) {
            var t = e.target.closest('.tab');
            if (t) setTimeout(function () { centre(bar, activeTab(bar) || t, true); }, 0);
        });
    });
    var rt;
    window.addEventListener('resize', function () {
        clearTimeout(rt);
        rt = setTimeout(function () { bars.forEach(function (b) { centre(b, activeTab(b), false); }); }, 150);
    });
    window.addEventListener('load', function () { bars.forEach(function (b) { centre(b, activeTab(b), false); }); });
})();

/* Show/hide a target element: <button data-toggle-target="#id"> (inline edit rows). */
document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-toggle-target]');
    if (!btn) return;
    var t = document.querySelector(btn.getAttribute('data-toggle-target'));
    if (t) { t.hidden = !t.hidden; btn.setAttribute('aria-expanded', String(!t.hidden)); }
});
