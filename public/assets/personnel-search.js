/*!
 * Searchable personnel selector.
 *
 * Any <select data-personnel-search> is replaced by a type-ahead search box
 * while the original <select> stays in the form (hidden) so existing PHP and
 * page scripts keep working. Typing filters by the option label and its
 * data-* hints (force/serial number, rank, names, file number).
 */
(function () {
  'use strict';

  var MAX_RESULTS = 200;

  function ready(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else {
      fn();
    }
  }

  function init(select) {
    if (!select || select.dataset.psReady === '1') return;
    select.dataset.psReady = '1';

    var wrap = document.createElement('div');
    wrap.className = 'ps-wrap';
    select.parentNode.insertBefore(wrap, select);
    wrap.appendChild(select);
    select.classList.add('ps-native');

    var required = select.hasAttribute('required');
    if (required) {
      select.removeAttribute('required');
      select.dataset.psRequired = '1';
    }

    var input = document.createElement('input');
    input.type = 'search';
    input.className = 'ps-input';
    input.autocomplete = 'off';
    input.spellcheck = false;
    input.placeholder = select.dataset.psPlaceholder
      || 'Search force/serial number, rank or name…';
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'false');

    var list = document.createElement('div');
    list.className = 'ps-list';
    list.setAttribute('role', 'listbox');
    list.hidden = true;

    var message = document.createElement('div');
    message.className = 'ps-msg';
    message.hidden = true;

    wrap.appendChild(input);
    wrap.appendChild(list);
    wrap.appendChild(message);

    var options = Array.prototype.slice.call(select.options).filter(function (o) {
      return o.value !== '';
    });
    var matches = [];
    var active = -1;

    function selectedOption() {
      var o = select.options[select.selectedIndex];
      return o && o.value !== '' ? o : null;
    }

    function showSelected() {
      var o = selectedOption();
      input.value = o ? o.textContent.replace(/\s+/g, ' ').trim() : '';
    }

    function closeList() {
      list.hidden = true;
      input.setAttribute('aria-expanded', 'false');
      active = -1;
    }

    function searchableText(option) {
      var parts = [option.textContent];
      Object.keys(option.dataset).forEach(function (k) {
        if (option.dataset[k]) parts.push(option.dataset[k]);
      });
      return parts.join(' ').toLowerCase();
    }

    function render(query) {
      var terms = query.toLowerCase().trim().split(/\s+/).filter(Boolean);
      matches = options.filter(function (o) {
        var hay = searchableText(o);
        return terms.every(function (t) { return hay.indexOf(t) !== -1; });
      }).slice(0, MAX_RESULTS);

      list.innerHTML = '';
      if (!matches.length) {
        var empty = document.createElement('div');
        empty.className = 'ps-empty';
        empty.textContent = 'No matching personnel found.';
        list.appendChild(empty);
      } else {
        matches.forEach(function (o) {
          var row = document.createElement('div');
          row.className = 'ps-item';
          row.setAttribute('role', 'option');
          row.textContent = o.textContent.replace(/\s+/g, ' ').trim();
          row.addEventListener('mousedown', function (ev) {
            ev.preventDefault();
            choose(o);
          });
          list.appendChild(row);
        });
      }
      list.hidden = false;
      input.setAttribute('aria-expanded', 'true');
      active = -1;
    }

    function choose(option) {
      select.value = option.value;
      input.value = option.textContent.replace(/\s+/g, ' ').trim();
      message.hidden = true;
      wrap.classList.remove('ps-invalid');
      closeList();
      select.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function move(delta) {
      var rows = list.querySelectorAll('.ps-item');
      if (!rows.length) return;
      active = (active + delta + rows.length) % rows.length;
      Array.prototype.forEach.call(rows, function (row, i) {
        row.classList.toggle('is-active', i === active);
      });
      rows[active].scrollIntoView({ block: 'nearest' });
    }

    input.addEventListener('input', function () {
      if (select.value && (!selectedOption() || input.value !== selectedOption().textContent.replace(/\s+/g, ' ').trim())) {
        select.value = '';
        select.dispatchEvent(new Event('change', { bubbles: true }));
      }
      render(input.value);
    });

    input.addEventListener('focus', function () {
      if (!input.value.trim()) {
        render('');
      } else if (selectedOption()) {
        input.select();
      }
    });

    input.addEventListener('keydown', function (ev) {
      if (ev.key === 'ArrowDown') {
        if (list.hidden) render(input.value);
        ev.preventDefault();
        move(1);
      } else if (ev.key === 'ArrowUp') {
        ev.preventDefault();
        move(-1);
      } else if (ev.key === 'Enter') {
        if (!list.hidden && active >= 0 && matches[active]) {
          ev.preventDefault();
          choose(matches[active]);
        }
      } else if (ev.key === 'Escape') {
        closeList();
        showSelected();
      }
    });

    document.addEventListener('click', function (ev) {
      if (!wrap.contains(ev.target)) {
        closeList();
        showSelected();
      }
    });

    var form = select.closest('form');
    if (form) {
      form.addEventListener('submit', function (ev) {
        if (select.dataset.psRequired === '1' && !select.value) {
          ev.preventDefault();
          message.textContent = select.dataset.psMessage
            || 'Search and select an officer before saving.';
          message.hidden = false;
          wrap.classList.add('ps-invalid');
          input.focus();
        }
      });
    }

    select.addEventListener('change', showSelected);
    showSelected();
  }

  function initAll(root) {
    (root || document).querySelectorAll('select[data-personnel-search]').forEach(init);
  }

  ready(function () { initAll(document); });

  window.PersonnelSearch = { init: init, initAll: initAll };
})();
