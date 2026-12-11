/* ==========================================================================
   Общий код всех экранов: помощники, иконки, тосты и запросы к API.
   Данные страницы приходят от контроллера в window.APP_DATA (та же форма,
   что была у window.MOCK в статическом фронте), изменения уходят в /api/...
   Шапка рисуется Blade-шаблоном (resources/views/partials/header-*.blade.php).
   ========================================================================== */
(function () {
  'use strict';

  var M = window.APP_DATA || {};

  /* ---------- Помощники ---------- */
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function $(sel, ctx) { return (ctx || document).querySelector(sel); }
  function $$(sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); }
  function chip(text, tone, extra) {
    return '<span class="chip' + (tone && tone !== 'gray' ? ' chip--' + tone : '') + (extra ? ' ' + extra : '') + '">' + esc(text) + '</span>';
  }
  function plural(n, one, few, many) {
    var m10 = n % 10, m100 = n % 100;
    if (m10 === 1 && m100 !== 11) return one;
    if (m10 >= 2 && m10 <= 4 && (m100 < 10 || m100 >= 20)) return few;
    return many;
  }
  function param(name) { return new URLSearchParams(location.search).get(name); }
  function url(path) { return '/' + String(path).replace(/^\/+/, ''); }

  var icons = {
    upload: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4M7 9l5-5 5 5M4 20h16"/></svg>',
    plus: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>',
    check: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>',
    cross: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>',
    warn: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#B86A00" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M12 8v5M12 17h.01"/><circle cx="12" cy="12" r="9"/></svg>',
    ok: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#1F7A4D" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>',
    info: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#0072BC" stroke-width="2" stroke-linecap="round" aria-hidden="true" style="flex:none"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>',
    search: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#5A6070" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>',
    flag: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 21V4M5 4h12l-2 4 2 4H5"/></svg>',
    clock: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2M9 2h6"/></svg>',
    x: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#5A6070" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>',
    more: '<svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.9"/><circle cx="12" cy="12" r="1.9"/><circle cx="19" cy="12" r="1.9"/></svg>',
    copy: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1"/></svg>',
    external: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>',
    download: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v11M7 10l5 5 5-5M4 20h16"/></svg>',
    chevron: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>'
  };
  // Число по-русски: 12,5 вместо 12.5; null — пусто
  function num(v) { return v == null ? '' : String(v).replace('.', ','); }

  /* ---------- Тост ---------- */
  var toastEl, toastTimer, liveStatus, liveAlert;
  function live(role) {
    var el = document.createElement('div');
    el.className = 'sr-only';
    el.setAttribute('role', role);
    el.setAttribute('aria-atomic', 'true');
    document.body.appendChild(el);
    return el;
  }
  function toast(text, isError) {
    if (!toastEl) {
      toastEl = document.createElement('div');
      toastEl.className = 'toast';
      toastEl.setAttribute('aria-hidden', 'true');   // зачитывают живые области ниже
      liveStatus = live('status');
      liveAlert = live('alert');
    }
    // Открыто модальное окно — тост кладём в него, иначе окно (верхний слой) закроет тост
    var host = document.querySelector('dialog[open]') || document.body;
    if (toastEl.parentNode !== host) host.appendChild(toastEl);
    toastEl.textContent = text;
    toastEl.classList.add('is-show');
    clearTimeout(toastTimer);
    toastEl.classList.toggle('is-error', !!isError);
    // Сначала очищаем: одинаковое сообщение подряд иначе не зачитается
    var region = isError ? liveAlert : liveStatus;
    liveStatus.textContent = liveAlert.textContent = '';
    setTimeout(function () { region.textContent = text; }, 60);
    toastTimer = setTimeout(function () {
      toastEl.classList.remove('is-show');
      liveStatus.textContent = liveAlert.textContent = '';
    }, isError ? 7000 : 2600);
  }

  /* ---------- Запросы к API ----------
     api('PATCH', 'questions/Q-121', {...}) → Promise с JSON ответа.
     body может быть FormData (загрузка файлов). Ошибки показываются тостом. */
  var csrfMeta = document.querySelector('meta[name="csrf-token"]');
  function csrf() { return csrfMeta ? csrfMeta.getAttribute('content') : ''; }

  // Сессия закончилась: отправляем на вход
  function authFailed(status) {
    if (status === 401) { location.href = '/login'; return true; }
    if (status === 419) { toast('Сессия устарела — обновите страницу (F5) и повторите действие', true); return true; }
    return false;
  }

  // quiet — без всплывающего сообщения: экран сам показывает состояние (автосохранение теста)
  function api(method, path, body, quiet) {
    var headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() };
    var opts = { method: method, headers: headers, credentials: 'same-origin' };
    if (body instanceof FormData) opts.body = body;
    else if (body !== undefined && body !== null && method !== 'GET' && method !== 'HEAD') { headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
    return fetch('/api/' + path, opts).catch(function (e) {
      // Запрос не дошёл до сервера: пропала сеть или сервер выключен — говорим об этом, а не молчим
      if (!quiet) toast('Нет связи с сервером. Проверьте интернет и повторите действие', true);
      e.network = true;
      throw e;
    }).then(function (r) {
      if (r.status === 204) return null;
      if (authFailed(r.status)) throw new Error('auth');
      return r.json().catch(function () { return {}; }).then(function (data) {
        if (!r.ok) {
          // Laravel кладёт подробности проверки в errors: первая ошибка понятнее общего «The given data…»
          var first = data && data.errors ? Object.keys(data.errors).map(function (k) { return data.errors[k][0]; })[0] : null;
          var msg = r.status === 429 ? 'Слишком много запросов подряд — подождите несколько секунд и повторите'
            : first || (r.status >= 500 && (!data || !data.message || data.message === 'Server Error')
              ? 'Сервер временно не отвечает — повторите через минуту'
              : (data && data.message) || ('Ошибка сервера: ' + r.status));
          if (!quiet) toast(msg, true);
          var err = new Error(msg); err.status = r.status; err.data = data;
          throw err;
        }
        return data;
      });
    });
  }

  /* ---------- Данные банка и очереди проверки ----------
     Изменения сразу применяются к локальной копии (экран перерисовывается без ожидания),
     а затем уходят на сервер. */
  function questions() { return M.questions || []; }
  function findQuestion(id) { return questions().filter(function (q) { return q.id === id; })[0]; }
  // Правка видна сразу, но если сервер её не принял — экран возвращается к прежним данным
  function snapshot(obj, patch) {
    var before = {};
    Object.keys(patch).forEach(function (k) { before[k] = obj[k]; });
    return before;
  }
  function saveQuestion(id, patch) {
    var q = findQuestion(id), before = q ? snapshot(q, patch) : null;
    if (q) Object.assign(q, patch);
    return api('PATCH', 'questions/' + encodeURIComponent(id), patch).then(function (fresh) {
      if (q && fresh) Object.assign(q, fresh);
      return fresh;
    }, function (err) {
      if (q) Object.assign(q, before);
      throw err;
    });
  }
  function reviews() { return M.reviews || []; }
  function saveReview(id, patch) {
    var r = reviews().filter(function (x) { return x.id === id; })[0], before = r ? snapshot(r, patch) : null;
    if (r) Object.assign(r, patch);
    return api('PATCH', 'reviews/' + id, { scores: patch.scores, comment: patch.comment }).catch(function (err) {
      if (r) Object.assign(r, before);
      throw err;
    });
  }

  // Переключатели-«свитчи»
  document.addEventListener('click', function (e) {
    var sw = e.target.closest('.sw');
    if (sw) sw.setAttribute('aria-pressed', sw.getAttribute('aria-pressed') === 'true' ? 'false' : 'true');
  });

  /* ---------- Выпадающие списки в стиле сайта ----------
     Каждый <select class="select"> получает свою кнопку и список. Сам select остаётся в DOM (скрытым):
     формы отправляют его значение, а код страниц по-прежнему читает .value и слушает change.
     Списки, которые страницы дорисовывают позже (innerHTML), подхватываются наблюдателем. */
  var CHEVRON = '<svg class="cselect__chev" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>';
  var openSelect = null;
  var uid = 0;

  function enhanceSelect(sel) {
    if (sel.__cs || sel.multiple || sel.hasAttribute('data-native')) return;
    var wrap = document.createElement('div');
    wrap.className = 'cselect' + (sel.classList.contains('select--sm') ? ' cselect--sm' : '');
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'cselect__btn';
    btn.setAttribute('role', 'combobox');
    btn.setAttribute('aria-haspopup', 'listbox');
    btn.setAttribute('aria-expanded', 'false');
    var list = document.createElement('ul');
    list.className = 'cselect__list';
    list.setAttribute('role', 'listbox');
    list.id = 'cs-' + (++uid);
    btn.id = list.id + '-btn';
    list.tabIndex = -1;
    list.hidden = true;
    btn.setAttribute('aria-controls', list.id);
    wrap.appendChild(btn);
    wrap.appendChild(list);
    // Внешний вид, заданный прямо у select (ширина, отступ, «пилюля»), переносим на новую кнопку
    var style = sel.getAttribute('style') || '';
    if (style) btn.setAttribute('style', style);
    if (/width:\s*auto/.test(style)) wrap.classList.add('cselect--auto');
    sel.parentNode.insertBefore(wrap, sel);
    sel.classList.add('cselect__native');
    sel.tabIndex = -1;
    sel.setAttribute('aria-hidden', 'true');

    // Подпись: aria-label select, <label for> или текст <label>, внутри которого стоит список
    var label = sel.getAttribute('aria-label');
    var lab = sel.id ? document.querySelector('label[for="' + sel.id + '"]') : null;
    var outer = wrap.parentNode.closest ? wrap.parentNode.closest('label') : null;
    if (label) btn.setAttribute('aria-label', label);
    else if (lab) {
      if (!lab.id) lab.id = 'cs-lbl-' + uid;
      btn.setAttribute('aria-labelledby', lab.id);
      lab.addEventListener('click', function (e) { e.preventDefault(); btn.focus(); });
    } else if (outer) {
      var text = Array.prototype.filter.call(outer.childNodes, function (n) { return n !== wrap && n !== sel; })
        .map(function (n) { return n.textContent; }).join(' ').replace(/\s+/g, ' ').trim();
      if (text) btn.setAttribute('aria-label', text);
    }
    list.setAttribute('aria-label', btn.getAttribute('aria-label') || (lab ? lab.textContent.trim() : 'Варианты'));

    var active = -1;
    function options() { return Array.prototype.slice.call(sel.options); }
    function sync() {
      var o = sel.options[sel.selectedIndex], text = o ? o.text : '';
      // Содержимое кнопки не пересоздаём: при открытии sync() вызывается прямо во время клика,
      // и новый span на месте нажатого выглядел бы для закрывающего обработчика кликом «снаружи»
      var span = btn.firstChild;
      if (!span || span.className !== 'cselect__text') {
        btn.innerHTML = '<span class="cselect__text"></span>' + CHEVRON;
        span = btn.firstChild;
      }
      if (span.textContent !== text) span.textContent = text;
      btn.disabled = sel.disabled;
      wrap.hidden = sel.hidden;
    }
    function build() {
      list.innerHTML = options().map(function (o, i) {
        return '<li role="option" id="' + list.id + '-' + i + '" data-i="' + i + '" aria-selected="' + (i === sel.selectedIndex) + '"' +
          (o.disabled ? ' aria-disabled="true"' : '') + '>' + esc(o.text) + '</li>';
      }).join('');
      sync();
    }
    function highlight(i, step) {
      var items = list.children;
      if (!items.length) return;
      i = Math.max(0, Math.min(items.length - 1, i));
      // Стрелки перешагивают недоступные пункты
      while (step && items[i] && items[i].getAttribute('aria-disabled') === 'true') i += step;
      if (!items[i] || items[i].getAttribute('aria-disabled') === 'true') return;
      active = i;
      Array.prototype.forEach.call(items, function (li, k) { li.classList.toggle('is-active', k === active); });
      btn.setAttribute('aria-activedescendant', items[active].id);
      var li = items[active];
      if (li.offsetTop < list.scrollTop) list.scrollTop = li.offsetTop;
      else if (li.offsetTop + li.offsetHeight > list.scrollTop + list.clientHeight) list.scrollTop = li.offsetTop + li.offsetHeight - list.clientHeight;
    }
    function open() {
      if (sel.disabled) return;
      if (openSelect && openSelect !== api) openSelect.close();
      build();
      list.hidden = false;
      wrap.classList.add('is-open');
      btn.setAttribute('aria-expanded', 'true');
      // Не помещается снизу — раскрываем вверх
      var r = btn.getBoundingClientRect();
      wrap.classList.toggle('is-up', window.innerHeight - r.bottom < Math.min(list.scrollHeight, 280) + 12 && r.top > window.innerHeight - r.bottom);
      openSelect = api;
      highlight(sel.selectedIndex);
    }
    function close(focus) {
      list.hidden = true;
      wrap.classList.remove('is-open');
      btn.setAttribute('aria-expanded', 'false');
      btn.removeAttribute('aria-activedescendant');
      if (openSelect === api) openSelect = null;
      if (focus) btn.focus();
    }
    function choose(i) {
      var o = sel.options[i];
      if (!o || o.disabled) return;
      var changed = sel.selectedIndex !== i;
      sel.selectedIndex = i;
      sync();
      close(true);
      if (changed) {
        sel.dispatchEvent(new Event('input', { bubbles: true }));
        sel.dispatchEvent(new Event('change', { bubbles: true }));
      }
    }
    var api = { close: close, wrap: wrap };

    btn.addEventListener('click', function () { list.hidden ? open() : close(); });
    list.addEventListener('mousedown', function (e) { e.preventDefault(); });
    list.addEventListener('click', function (e) {
      // Список внутри <label class="field">: без этого клик по пункту «нажал» бы подпись и снова открыл список
      e.preventDefault();
      var li = e.target.closest('li');
      if (li) choose(+li.getAttribute('data-i'));
    });
    list.addEventListener('mousemove', function (e) {
      var li = e.target.closest('li');
      if (li && +li.getAttribute('data-i') !== active) highlight(+li.getAttribute('data-i'));
    });
    var typed = '', typedAt = 0;
    btn.addEventListener('keydown', function (e) {
      var k = e.key;
      if (list.hidden) {
        if (k === 'ArrowDown' || k === 'ArrowUp' || k === 'Enter' || k === ' ') { e.preventDefault(); open(); }
        return;
      }
      if (k === 'ArrowDown') { e.preventDefault(); highlight(active + 1, 1); }
      else if (k === 'ArrowUp') { e.preventDefault(); highlight(active - 1, -1); }
      else if (k === 'Home') { e.preventDefault(); highlight(0, 1); }
      else if (k === 'End') { e.preventDefault(); highlight(list.children.length - 1, -1); }
      else if (k === 'Enter' || k === ' ') { e.preventDefault(); choose(active); }
      else if (k === 'Escape') { e.preventDefault(); close(true); }
      else if (k === 'Tab') close();
      else if (k.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
        // Поиск по первым буквам, как у обычного списка
        typed = (Date.now() - typedAt > 700 ? '' : typed) + k.toLowerCase();
        typedAt = Date.now();
        var hit = options().findIndex(function (o) { return o.text.toLowerCase().indexOf(typed) === 0; });
        if (hit >= 0) highlight(hit);
      }
    });

    // Firefox нажимает кнопку пробелом на keyup — после выбора пробелом список открылся бы снова
    btn.addEventListener('keyup', function (e) { if (e.key === ' ') e.preventDefault(); });
    // Фокус ушёл из списка (Tab, Alt+Tab, программный переход) — закрываем
    wrap.addEventListener('focusout', function (e) {
      if (!list.hidden && (!e.relatedTarget || !wrap.contains(e.relatedTarget))) close();
    });
    if (sel.form) sel.form.addEventListener('reset', function () { setTimeout(sync); });

    // Код страницы меняет select.value, innerHTML, hidden или disabled — кнопка и список следуют за ним
    var proto = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
    Object.defineProperty(sel, 'value', {
      configurable: true,
      get: function () { return proto.get.call(sel); },
      set: function (v) { proto.set.call(sel, v); sync(); }
    });
    var idx = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'selectedIndex');
    Object.defineProperty(sel, 'selectedIndex', {
      configurable: true,
      get: function () { return idx.get.call(sel); },
      set: function (v) { idx.set.call(sel, v); sync(); }
    });
    new MutationObserver(function () { list.hidden ? sync() : build(); })
      .observe(sel, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['hidden', 'disabled'] });
    sel.addEventListener('change', sync);
    sel.__cs = api;
    sync();
  }

  function enhanceAll(root) {
    if (root.matches && root.matches('select.select')) enhanceSelect(root);
    if (root.querySelectorAll) Array.prototype.forEach.call(root.querySelectorAll('select.select'), enhanceSelect);
  }
  document.addEventListener('click', function (e) {
    // Путь события, а не только target: элемент под курсором мог успеть перерисоваться и выпасть из DOM
    var path = e.composedPath ? e.composedPath() : [e.target];
    if (openSelect && path.indexOf(openSelect.wrap) < 0 && !openSelect.wrap.contains(e.target)) openSelect.close();
  });
  // На телефоне resize приходит и при прокрутке (прячется адресная строка) — закрываем только при смене ширины
  var lastWidth = window.innerWidth;
  window.addEventListener('resize', function () {
    if (window.innerWidth !== lastWidth && openSelect) openSelect.close();
    lastWidth = window.innerWidth;
  });
  function startSelects() {
    enhanceAll(document);
    new MutationObserver(function (records) {
      records.forEach(function (r) {
        // Пункты наших же списков пропускаем: их пересобирают при каждом открытии
        if (r.target.closest && r.target.closest('.cselect')) return;
        Array.prototype.forEach.call(r.addedNodes, function (n) { if (n.nodeType === 1) enhanceAll(n); });
      });
    }).observe(document.body, { childList: true, subtree: true });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', startSelects);
  else startSelects();

  /* ---------- Целые числа в сводках «набегают» от нуля при открытии страницы ---------- */
  function countUp() {
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    Array.prototype.forEach.call(document.querySelectorAll('.stat__value, .tile__value'), function (el) {
      var node = el.firstChild, m = node && node.nodeType === 3 && /^(\s*)(\d{1,6})(\s*)$/.exec(node.nodeValue);
      if (!m || +m[2] < 2) return;
      var to = +m[2], start = null;
      function step(t) {
        if (start === null) start = t;
        var k = Math.min(1, (t - start) / 700);
        node.nodeValue = m[1] + Math.round(to * (1 - Math.pow(1 - k, 3))) + m[3];
        if (k < 1) requestAnimationFrame(step);
      }
      requestAnimationFrame(step);
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', countUp);
  else countUp();

  /* ---------- Глазок у пароля: показать введённое, чтобы проверить опечатку ---------- */
  var EYE = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>';
  var EYE_OFF = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.7 5.1A10.4 10.4 0 0 1 12 5c6.4 0 10 7 10 7a17.6 17.6 0 0 1-2.4 3.3M6.6 6.6C3.9 8.4 2 12 2 12s3.6 7 10 7a9.7 9.7 0 0 0 5.4-1.6M9.9 9.9a3 3 0 0 0 4.2 4.2M2 2l20 20"/></svg>';
  function passwordToggles() {
    Array.prototype.forEach.call(document.querySelectorAll('input[type=password]'), function (input) {
      if (input.parentNode.classList.contains('pw-wrap')) return;
      var wrap = document.createElement('span');
      wrap.className = 'pw-wrap';
      input.parentNode.insertBefore(wrap, input);
      wrap.appendChild(input);
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'pw-toggle';
      btn.setAttribute('aria-pressed', 'false');
      btn.setAttribute('aria-label', 'Показать пароль');
      btn.innerHTML = EYE;
      wrap.appendChild(btn);
      btn.addEventListener('click', function () {
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.setAttribute('aria-pressed', String(show));
        btn.setAttribute('aria-label', show ? 'Скрыть пароль' : 'Показать пароль');
        btn.innerHTML = show ? EYE_OFF : EYE;
        input.focus();
      });
      // Перед отправкой пароль снова скрыт: браузер не запомнит его как обычный текст
      if (input.form) input.form.addEventListener('submit', function () { input.type = 'password'; });
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', passwordToggles);
  else passwordToggles();

  /* ---------- Окна вместо prompt() и confirm() ----------
     ask({ title, label, value, hint, placeholder, ok, required, validate, multiline, inputmode, maxlength }) → Promise<строка | null>
     confirm({ title, text, ok, danger }) → Promise<true | false>
     validate(значение) возвращает текст ошибки или ничего. */
  function dialog(opts, withInput) {
    return new Promise(function (resolve) {
      var id = 'dlg-' + (++uid), opener = document.activeElement, done = false;
      var fromMenu = opener && opener.closest && opener.closest('.menu');
      if (fromMenu) opener = fromMenu.querySelector('[data-menu]');
      var d = document.createElement('dialog');
      d.className = 'modal modal--sm';
      d.setAttribute('aria-labelledby', id + '-t');
      if (opts.text) d.setAttribute('aria-describedby', id + '-d');
      var attrs = ' id="' + id + '-in" aria-describedby="' + id + '-hint ' + id + '-err"' +
        (opts.placeholder ? ' placeholder="' + esc(opts.placeholder) + '"' : '') +
        (opts.inputmode ? ' inputmode="' + esc(opts.inputmode) + '"' : '') +
        ' maxlength="' + (opts.maxlength || 255) + '" autocomplete="off"';
      d.innerHTML = '<form class="modal__form" novalidate>' +
        '<div class="modal__head"><h2 class="card-title" id="' + id + '-t">' + esc(opts.title) + '</h2></div>' +
        '<div class="modal__body">' +
          (opts.text ? '<p class="modal__text" id="' + id + '-d">' + esc(opts.text) + '</p>' : '') +
          (opts.html ? opts.html + '<span class="field__error" id="' + id + '-err" role="alert"></span>' :
          opts.options ? '<fieldset class="choose" id="' + id + '-in" aria-describedby="' + id + '-err"><legend class="sr-only">' + esc(opts.label || opts.title) + '</legend>' +
            opts.options.map(function (o, i) {
              return '<label class="opt"><input type="radio" name="' + id + '-r" value="' + esc(o.value) + '"' + (String(o.value) === String(opts.value) || (opts.value == null && i === 0) ? ' checked' : '') + '>' +
                '<span><span class="strong">' + esc(o.label) + '</span>' + (o.hint ? '<span class="opt__desc" style="display: block">' + esc(o.hint) + '</span>' : '') + '</span></label>';
            }).join('') + '<span class="field__error" id="' + id + '-err" role="alert"></span></fieldset>' :
          withInput ? '<div class="field"><label for="' + id + '-in">' + esc(opts.label || '') + '</label>' +
            (opts.multiline ? '<textarea class="textarea" rows="4"' + attrs + '></textarea>' : '<input class="input"' + attrs + '>') +
            '<span class="field__hint" id="' + id + '-hint">' + esc(opts.hint || '') + '</span>' +
            '<span class="field__error" id="' + id + '-err" role="alert"></span></div>' : '') +
        '</div>' +
        '<div class="modal__foot"><button type="button" class="btn" data-cancel>' + esc(opts.cancel || 'Отмена') + '</button>' +
          '<button type="submit" class="btn ' + (opts.danger ? 'btn--danger' : 'btn--primary') + '">' + esc(opts.ok || 'Сохранить') + '</button></div>' +
      '</form>';
      document.body.appendChild(d);
      var input = d.querySelector('#' + id + '-in'), err = d.querySelector('#' + id + '-err');
      var none = withInput ? null : false;
      function finish(v) {
        if (done) return;
        done = true;
        d.close();
        d.remove();
        if (opener && opener.isConnected && opener.focus) opener.focus();
        resolve(v);
      }
      d.querySelector('form').addEventListener('submit', function (e) {
        e.preventDefault();
        if (!withInput) { finish(true); return; }
        if (opts.html) {
          var res = opts.collect(d);
          if (res && res.error) err.textContent = res.error; else finish(res ? res.value : true);
          return;
        }
        if (opts.options) {
          var picked = d.querySelector('input[type=radio]:checked');
          if (picked) finish(picked.value); else err.textContent = 'Выберите вариант';
          return;
        }
        var v = input.value.trim();
        var problem = opts.validate ? opts.validate(v) : (opts.required !== false && !v ? 'Заполните поле' : '');
        if (problem) {
          err.textContent = problem;
          input.setAttribute('aria-invalid', 'true');
          input.focus();
          return;
        }
        finish(v);
      });
      if (input && !opts.options && !opts.html) input.addEventListener('input', function () { err.textContent = ''; input.removeAttribute('aria-invalid'); });
      d.querySelector('[data-cancel]').addEventListener('click', function () { finish(none); });
      d.addEventListener('cancel', function (e) { e.preventDefault(); if (!opts.persist) finish(none); });
      // Клик по фону закрывает окно — но не выделение текста, отпущенное над фоном
      var downOnBackdrop = false;
      d.addEventListener('mousedown', function (e) { downOnBackdrop = e.target === d; });
      d.addEventListener('click', function (e) { if (e.target === d && downOnBackdrop && !opts.persist) finish(none); });
      d.showModal();
      if (opts.html) { var first = d.querySelector('.modal__body input, .modal__body select, .modal__body button'); if (first) first.focus(); }
      else if (opts.options) (d.querySelector('input[type=radio]:checked') || d.querySelector('input[type=radio]')).focus();
      else if (input) { input.value = opts.value == null ? '' : opts.value; input.focus(); input.select(); }
      // Опасное действие: фокус на «Отмене», чтобы случайный Enter ничего не удалил
      else d.querySelector(opts.danger ? '[data-cancel]' : '[type=submit]').focus();
    });
  }
  function ask(opts) { return dialog(opts, true); }
  // Выбор одного варианта: options [{ value, label, hint }] → Promise<value | null>
  function choose(opts) { return dialog(opts, true); }
  // Окно с произвольной формой: html — поля, collect(окно) → { value } или { error: 'текст' }
  function form(opts) { return dialog(opts, true); }
  function confirmBox(opts) { return dialog(Object.assign({ ok: 'Да' }, opts), false); }

  /* ---------- Меню «⋯» ----------
     <div class="menu"><button type="button" class="btn btn--xs btn--more" data-menu aria-haspopup="menu" aria-expanded="false" aria-label="…">…</button>
       <div class="menu__list" role="menu" hidden><button type="button" role="menuitem" …>…</button></div></div>
     Пункт меню — обычная кнопка или ссылка: страница ловит её клик своим делегированием, как раньше.
     Список позиционируется fixed — его не обрезает прокрутка таблицы. */
  var openMenu = null;
  function closeMenu(focus) {
    if (!openMenu) return;
    var m = openMenu;
    openMenu = null;
    m.list.hidden = true;
    m.wrap.classList.remove('is-open');
    m.btn.setAttribute('aria-expanded', 'false');
    if (focus && m.btn.isConnected && !document.querySelector('dialog[open]')) m.btn.focus();
  }
  function menuItems(list) { return $$('[role="menuitem"]:not([disabled])', list); }
  function placeMenu(m) {
    var r = m.btn.getBoundingClientRect(), w = m.list.offsetWidth, h = m.list.offsetHeight;
    var left = Math.max(8, Math.min(r.right - w, window.innerWidth - w - 8));
    var below = window.innerHeight - r.bottom - 8;
    m.list.style.left = left + 'px';
    m.list.style.top = (below < h + 6 && r.top > h + 14 ? r.top - h - 6 : r.bottom + 6) + 'px';
  }
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-menu]');
    if (btn) {
      var same = openMenu && openMenu.btn === btn;
      closeMenu();
      if (same) return;
      var wrap = btn.closest('.menu'), list = wrap.querySelector('.menu__list');
      openMenu = { wrap: wrap, btn: btn, list: list };
      list.hidden = false;
      wrap.classList.add('is-open');
      btn.setAttribute('aria-expanded', 'true');
      placeMenu(openMenu);
      // Открыли с клавиатуры (Enter/пробел дают click с detail 0) — фокус на первый пункт
      if (e.detail === 0) { var first = menuItems(list)[0]; if (first) first.focus(); }
      return;
    }
    if (openMenu && e.target.closest('[role="menuitem"]') && openMenu.wrap.contains(e.target)) closeMenu(true);
    else if (openMenu && !openMenu.wrap.contains(e.target)) closeMenu();
  });
  document.addEventListener('keydown', function (e) {
    if (!openMenu) return;
    var items = menuItems(openMenu.list), i = items.indexOf(document.activeElement);
    if (e.key === 'Escape') { e.preventDefault(); closeMenu(true); }
    else if (e.key === 'ArrowDown') { e.preventDefault(); (items[i + 1] || items[0]).focus(); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); (items[i - 1] || items[items.length - 1]).focus(); }
    else if (e.key === 'Home') { e.preventDefault(); items[0].focus(); }
    else if (e.key === 'End') { e.preventDefault(); items[items.length - 1].focus(); }
    else if (e.key === 'Tab') closeMenu();
  });
  // Прокрутка страницы или таблицы сдвигает кнопку — fixed-список закрываем, а не оставляем висеть
  window.addEventListener('scroll', function (e) {
    if (openMenu && !openMenu.list.contains(e.target)) closeMenu();
  }, true);
  var menuWidth = window.innerWidth;
  window.addEventListener('resize', function () {
    if (window.innerWidth !== menuWidth) closeMenu();
    menuWidth = window.innerWidth;
  });

  /* keepFocus(render): перерисовать часть страницы, не выбросив фокус клавиатуры в начало страницы.
     Элемент в фокусе узнаётся по data-атрибуту (data-sort, data-filter, …) или id и после перерисовки получает фокус снова. */
  var FOCUS_KEYS = ['data-sort', 'data-filter', 'data-tab', 'data-diff', 'data-done', 'data-copy', 'data-select', 'data-go', 'data-owner', 'id'];
  function keepFocus(render) {
    var el = document.activeElement, sel = null;
    if (el && el !== document.body && window.CSS && CSS.escape) {
      for (var i = 0; i < FOCUS_KEYS.length && !sel; i++) {
        var k = FOCUS_KEYS[i], v = el.getAttribute(k);
        if (v) sel = k === 'id' ? '#' + CSS.escape(v) : (el.closest('.menu') ? null : '[' + k + '="' + CSS.escape(v) + '"]');
      }
      // Пункт меню: возвращаемся на кнопку «⋯» той же строки
      if (!sel && el.closest('.menu')) {
        var b = el.closest('.menu').querySelector('[data-menu]');
        if (b && b.getAttribute('data-menu-key')) sel = '[data-menu-key="' + CSS.escape(b.getAttribute('data-menu-key')) + '"]';
        else if (b && b.getAttribute('aria-label')) sel = '[data-menu][aria-label="' + CSS.escape(b.getAttribute('aria-label')) + '"]';
      }
    }
    var result = render();
    if (sel && (!document.activeElement || document.activeElement === document.body || !document.activeElement.isConnected)) {
      var again = document.querySelector(sel);
      if (again) again.focus();
    }
    return result;
  }

  // Пункты меню: [подпись, атрибуты] → разметка; null пропускается, '-' — разделитель
  // key — постоянный ключ строки (код теста, id): по нему «⋯» находится снова после перерисовки и переименования
  function menu(label, items, key) {
    return '<div class="menu"><button type="button" class="btn btn--xs btn--more" data-menu' + (key != null ? ' data-menu-key="' + esc(key) + '"' : '') + ' aria-haspopup="menu" aria-expanded="false" aria-label="' + esc(label) + '" title="' + esc(label) + '">' + icons.more + '</button>' +
      '<div class="menu__list" role="menu" hidden>' + items.filter(Boolean).map(function (it) {
        if (it === '-') return '<div class="menu__sep" role="separator"></div>';
        return it.href
          ? '<a role="menuitem" class="menu__item" href="' + esc(it.href) + '">' + esc(it.label) + '</a>'
          : '<button type="button" role="menuitem" class="menu__item' + (it.danger ? ' menu__item--danger' : '') + '" ' + it.attrs + '>' + esc(it.label) + '</button>';
      }).join('') + '</div></div>';
  }

  /* ---------- Сортировка таблиц ----------
     sortBy(список, значение(x), 'asc'|'desc') — по-русски и с числами, пустые значения всегда внизу.
     sortTh(ключ, подпись, состояние) — заголовок-кнопка с aria-sort. */
  var collator = new Intl.Collator('ru', { numeric: true, sensitivity: 'base' });
  function sortBy(list, get, dir) {
    var k = dir === 'desc' ? -1 : 1;
    return list.map(function (x, i) { return [x, get(x), i]; }).sort(function (a, b) {
      var an = a[1] == null || a[1] === '', bn = b[1] == null || b[1] === '';
      if (an || bn) return an === bn ? a[2] - b[2] : (an ? 1 : -1);
      var c = typeof a[1] === 'number' && typeof b[1] === 'number' ? a[1] - b[1] : collator.compare(String(a[1]), String(b[1]));
      return c ? c * k : a[2] - b[2];
    }).map(function (x) { return x[0]; });
  }
  var SORT_ICON = '<svg class="th-sort__icon" width="12" height="12" viewBox="0 0 12 12" aria-hidden="true"><path d="M6 1.5 9 5H3zM6 10.5 3 7h6z" fill="currentColor"/></svg>';
  function sortTh(key, label, state, cls) {
    var on = state.key === key;
    return '<th' + (cls ? ' class="' + cls + '"' : '') + (on ? ' aria-sort="' + (state.dir === 'desc' ? 'descending' : 'ascending') + '"' : '') + '>' +
      '<button type="button" class="th-sort' + (on ? ' is-on is-' + state.dir : '') + '" data-sort="' + esc(key) + '">' + label + SORT_ICON + '</button></th>';
  }
  // Повторный клик по тому же столбцу меняет направление; новый столбец — со своего направления
  function nextSort(state, key, firstDir) {
    return state.key === key ? { key: key, dir: state.dir === 'asc' ? 'desc' : 'asc' } : { key: key, dir: firstDir || 'asc' };
  }
  // Кнопки-фильтры с числами: [[значение, подпись, число], …]
  function filterTabs(options, value, label) {
    return '<div class="ftabs" role="group" aria-label="' + esc(label) + '">' + options.map(function (o) {
      return '<button type="button" class="ftabs__btn' + (o[0] === value ? ' is-on' : '') + '" aria-pressed="' + (o[0] === value) + '" data-filter="' + esc(o[0]) + '">' +
        esc(o[1]) + (o[2] != null ? '<span class="ftabs__n">' + o[2] + '</span>' : '') + '</button>';
    }).join('') + '</div>';
  }
  /* ---------- Несколько преподавателей: «Мои / Все преподаватели» ----------
     Курс общий, но по умолчанию каждый видит своё. Один преподаватель — переключателя нет, видно всё.
     owner('tests', render): .match(запись) для фильтра, .html(записи) — сам переключатель (вставить в
     элемент [data-owner-box]), .by(запись) — фамилия автора чужой записи. Выбор помнится для страницы. */
  function owner(key, onChange) {
    var multi = (M.teacherCount || 1) > 1;
    var value = multi ? recall('owner.' + key, 'mine') : 'all';
    if (value !== 'mine' && value !== 'all') value = 'mine';
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-owner]');
      if (!b || b.getAttribute('data-owner') === value) return;
      value = b.getAttribute('data-owner');
      remember('owner.' + key, value);
      keepFocus(onChange);
    });
    return {
      multi: multi,
      value: function () { return value; },
      match: function (item) { return value === 'all' || !!item.mine; },
      html: function (items) {
        if (!multi) return '';
        var mine = items.filter(function (x) { return x.mine; }).length;
        return '<div class="ftabs" role="group" aria-label="Чьи записи показать">' + [['mine', 'Мои', mine], ['all', 'Все преподаватели', items.length]].map(function (o) {
          return '<button type="button" class="ftabs__btn' + (o[0] === value ? ' is-on' : '') + '" aria-pressed="' + (o[0] === value) + '" data-owner="' + o[0] + '">' +
            o[1] + '<span class="ftabs__n">' + o[2] + '</span></button>';
        }).join('') + '</div>';
      },
      by: function (item) { return multi && !item.mine && item.author ? item.author : ''; }
    };
  }

  // Запомнить выбор на странице (сортировку, фильтр) — только в этом браузере; без хранилища всё работает
  function recall(key, fallback) {
    try { var v = JSON.parse(localStorage.getItem('ptp:' + key)); return v == null ? fallback : v; } catch (e) { return fallback; }
  }
  function remember(key, value) {
    try { localStorage.setItem('ptp:' + key, JSON.stringify(value)); } catch (e) { /* приватный режим */ }
  }

  /* ---------- Иконка файла ----------
     Лист с загнутым углом и цветной плашкой типа: PDF красная, DOCX синяя, PPTX оранжевая… */
  var FILE_TONES = { PDF: '#D93025', DOCX: '#2B579A', DOC: '#2B579A', ODT: '#2B579A', RTF: '#2B579A', PPT: '#C4471F', ODP: '#C4471F', MD: '#5A6070', PPTX: '#C4471F', TXT: '#5A6070', MP4: '#7B3FC4', URL: '#0072BC' };
  function fileIcon(kind, size) {
    var k = String(kind || 'FILE').toUpperCase().slice(0, 4), c = FILE_TONES[k] || '#5A6070', s = size || 40;
    var w = k.length > 3 ? 25 : 20;
    return '<svg class="ficon" width="' + s + '" height="' + s + '" viewBox="0 0 40 40" aria-hidden="true" focusable="false">' +
      '<path d="M11 3h13.5L33 11.5V35a2 2 0 0 1-2 2H11a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z" fill="#fff" stroke="#C9CED8" stroke-width="1.4"/>' +
      '<path d="M24.5 3v6.5a2 2 0 0 0 2 2H33" fill="none" stroke="#C9CED8" stroke-width="1.4" stroke-linejoin="round"/>' +
      '<path d="M13 9.5h7M13 14h14M13 32.5h14" stroke="#E1E4EA" stroke-width="1.6" stroke-linecap="round"/>' +
      '<rect x="' + (k.length > 3 ? 3 : 4) + '" y="18" width="' + w + '" height="11" rx="2.5" fill="' + c + '"/>' +
      '<text x="' + ((k.length > 3 ? 3 : 4) + w / 2) + '" y="26" text-anchor="middle" font-size="' + (k.length > 3 ? 6.6 : 7) + '" font-weight="700" fill="#fff" font-family="Onest, system-ui, sans-serif" letter-spacing=".2">' + esc(k) + '</text>' +
    '</svg>';
  }

  /* Копирование в буфер. На http:// (не «безопасный контекст») — через выделение текста;
     execCommand может вернуть false без исключения — тогда промис отклоняется, а не делает вид, что скопировал. */
  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text);
    var t = document.createElement('textarea');
    t.value = text;
    t.setAttribute('readonly', '');
    t.style.position = 'fixed'; t.style.opacity = '0';
    (document.querySelector('dialog[open]') || document.body).appendChild(t);
    t.select();
    var ok = false;
    try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
    t.remove();
    return ok ? Promise.resolve() : Promise.reject(new Error('copy'));
  }

  // Исходные данные вопроса (схема отношения, зависимости, строки таблицы) — над формулировкой
  // Строки «KodS | Name | Dol» подряд (от двух) показываются таблицей, первая — шапка; остальное — как написано
  function context(text) {
    if (!text) return '';
    var isRow = function (l) { return /\S\s*\|\s*\S/.test(l); };
    var isRule = function (l) { return /\|/.test(l) && /^[\s|:\-]+$/.test(l) && /-{2,}/.test(l); };   // «---|---» из Markdown
    var cells = function (l) { return l.trim().replace(/^\|/, '').replace(/\|$/, '').split('|').map(function (c) { return c.trim(); }); };
    var blocks = [], lines = String(text).replace(/\r/g, '').split('\n');
    for (var i = 0; i < lines.length;) {
      if (isRow(lines[i])) {
        var rows = [];
        while (i < lines.length && (isRow(lines[i]) || isRule(lines[i]))) { if (!isRule(lines[i])) rows.push(cells(lines[i])); i++; }
        blocks.push(rows.length >= 2 ? { table: rows } : { text: rows[0].join(' | ') });
        continue;
      }
      var plain = [];
      while (i < lines.length && !isRow(lines[i])) plain.push(lines[i++]);
      if (plain.join('').trim()) blocks.push({ text: plain.join('\n').replace(/^\n+|\n+$/g, '') });
    }
    return blocks.map(function (b) {
      if (b.text != null) return '<pre class="q-context">' + esc(b.text) + '</pre>';
      var width = Math.max.apply(null, b.table.map(function (r) { return r.length; }));
      var row = function (r, tag) {
        var out = '';
        for (var k = 0; k < width; k++) out += '<' + tag + '>' + esc(r[k] || '') + '</' + tag + '>';
        return '<tr>' + out + '</tr>';
      };
      return '<div class="q-context q-context--table"><table><thead>' + row(b.table[0], 'th') + '</thead><tbody>' +
        b.table.slice(1).map(function (r) { return row(r, 'td'); }).join('') + '</tbody></table></div>';
    }).join('');
  }

  // Строки сданных попыток студента (M.studentDone): «Мои тесты» и «Результаты»
  function doneRows(list) {
    return list.map(function (d) {
      return '<a href="result?attempt=' + d.attemptId + '" class="done-row"><div style="flex: 1; min-width: 220px"><div class="strong">' + esc(d.title) + '</div>' +
        '<div class="muted small" style="margin-top: 2px">' + esc(d.meta) + '</div></div>' + chip(d.status[0], d.status[1]) +
        '<span class="done-row__score">' + esc(d.score) + '</span></a>';
    }).join('');
  }

  window.App = {
    M: M, esc: esc, context: context, $: $, $$: $$, chip: chip, plural: plural, param: param, url: url,
    icons: icons, toast: toast, api: api, csrf: csrf, authFailed: authFailed,
    questions: questions, saveQuestion: saveQuestion, reviews: reviews, saveReview: saveReview,
    ask: ask, choose: choose, form: form, confirm: confirmBox, keepFocus: keepFocus, menu: menu, closeMenu: closeMenu,
    sortBy: sortBy, sortTh: sortTh, nextSort: nextSort, filterTabs: filterTabs, recall: recall, remember: remember,
    fileIcon: fileIcon, num: num, copyText: copyText, doneRows: doneRows, owner: owner
  };
})();

/* ==========================================================================
   2.0 — общие детали нового интерфейса: иконки макета, значки типов вопросов,
   уведомления и меню профиля в шапке, переключатели «раскрыть».
   ========================================================================== */
(function () {
  'use strict';
  var A = window.App, esc = A.esc;

  var P = {
    bell: 'M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9|M10.3 21a1.94 1.94 0 0 0 3.4 0',
    back: 'M15 6l-6 6 6 6',
    chev: 'M9 6l6 6-6 6',
    down: 'M6 9l6 6 6-6',
    eye: 'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z|M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
    link: 'M10 14a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-1 1|M14 10a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l1-1',
    analytics: 'M4 20V10M10 20V4M16 20v-7M22 20H2',
    list: 'M9 6h11M9 12h11M9 18h11|M4 6h.01M4 12h.01M4 18h.01',
    sliders: 'M4 7h10M18 7h2M4 17h4M12 17h8|M16 5v4M10 15v4',
    close: 'M6 6l12 12M18 6L6 18',
    trash: 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v6M14 11v6',
    plus: 'M12 5v14M5 12h14',
    check: 'M5 12.5l4.5 4.5L19 7.5',
    sparkle: 'M12 3l1.8 4.7L18.5 9.5l-4.7 1.8L12 16l-1.8-4.7L5.5 9.5l4.7-1.8Z|M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8Z',
    pencil: 'M4 20l1-4L16 5l3 3L8 19Z|M14 7l3 3',
    folder: 'M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z',
    doc: 'M7 3h7l5 5v11a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z|M9 9h6M9 13h6M9 17h3',
    search: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14Z|M20 20l-3.5-3.5',
    clock: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Z|M12 7v5l3 2',
    users: 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z|M2 21a7 7 0 0 1 14 0|M17 3.5a4 4 0 0 1 0 7.5|M22 21a7 7 0 0 0-4-6.3',
    table: 'M3 5h18v14H3Z|M3 10h18M9 10v9',
    exportIn: 'M4 12h12M12 7l5 5-5 5|M20 5v14',
    copy: 'M9 9h11v11H9Z|M5 15H4V4h11v1',
    upload: 'M12 16V4M7 9l5-5 5 5|M4 20h16',
    download: 'M12 4v11M7 10l5 5 5-5|M4 20h16',
    image: 'M4 5h16v14H4Z|M8.5 11a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3Z|M20 16l-5-5-9 8',
    shuffle: 'M16 3h5v5|M4 20L21 3|M21 16v5h-5|M15 15l6 6|M4 4l5 5',
    grid: 'M4 4h7v7H4Z|M13 4h7v7h-7Z|M4 13h7v7H4Z|M13 13h7v7h-7Z',
    shield: 'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6Z|M12 8v4M12 16h.01',
    trend: 'M3 17l6-6 4 4 8-8|M15 7h6v6',
    logout: 'M15 4h4v16h-4|M10 8l-4 4 4 4|M6 12h10',
    user: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z|M4 21a8 8 0 0 1 16 0',
    filter: 'M3 5h18l-7 8v6l-4 2v-8Z',
    checkbox: 'M4 4h16v16H4Z|M8 12l3 3 5-6',
    alert: 'M12 3l10 18H2Z|M12 10v4M12 17h.01',
    info: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Z|M12 11v5M12 8h.01',
    dots: 'M5 12h.01M12 12h.01M19 12h.01',
    drag: 'M9 6h.01M15 6h.01M9 12h.01M15 12h.01M9 18h.01M15 18h.01',
    refresh: 'M20 11a8 8 0 1 0-2.3 5.7|M20 4v7h-7',
    play: 'M7 4l13 8-13 8Z',
    flag: 'M5 21V4M5 4h12l-2 4 2 4H5'
  };
  function ic(name, size, stroke) {
    var d = P[name] || P.dots, s = size || 18;
    return '<svg width="' + s + '" height="' + s + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' + (stroke || 1.9) + '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' +
      d.split('|').map(function (p) { return '<path d="' + p + '"/>'; }).join('') + '</svg>';
  }

  // Типы вопросов: значок и цвета, как в макете
  var TYPES = {
    single: { label: 'Один верный', full: 'Один верный ответ', d: 'M21 12a9 9 0 1 1-18 0a9 9 0 0 1 18 0Z|M15 12a3 3 0 1 1-6 0a3 3 0 0 1 6 0Z', ink: '#0072BC', bg: '#E1F2FB', tip: 'Студент выбирает один вариант из нескольких' },
    multiple: { label: 'Несколько верных', full: 'Несколько верных', d: 'M3 4h7v7H3Z|M3 13h7v7H3Z|M4.8 7.6l1.5 1.5 2.4-2.6|M4.8 16.6l1.5 1.5 2.4-2.6|M14 7.5h7|M14 16.5h7', ink: '#5B3BA8', bg: '#EFE8FB', tip: 'Нужно отметить все верные варианты' },
    tf: { label: 'Верно / неверно', full: 'Верно / неверно', d: 'M2 12.5l3.5 3.5L12 9|M15 9l6 6|M21 9l-6 6', ink: '#1F6B45', bg: '#E2F3EA', tip: 'Утверждение, которое нужно оценить' },
    match: { label: 'Сопоставление', full: 'Сопоставление', d: 'M7 6a2 2 0 1 1-4 0a2 2 0 0 1 4 0Z|M7 18a2 2 0 1 1-4 0a2 2 0 0 1 4 0Z|M21 6a2 2 0 1 1-4 0a2 2 0 0 1 4 0Z|M21 18a2 2 0 1 1-4 0a2 2 0 0 1 4 0Z|M7 6.8L17 17.2|M7 17.2L17 6.8', ink: '#8A5300', bg: '#FFF1DC', tip: 'Соединить понятия и определения' },
    sql: { label: 'SQL-запрос', full: 'SQL-запрос', d: 'M4 6c0-1.7 3.6-3 8-3s8 1.3 8 3-3.6 3-8 3-8-1.3-8-3Z|M4 6v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6|M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3', ink: '#0B2E4F', bg: '#E8EDF3', tip: 'Запрос выполняется на учебной базе и сравнивается с эталоном' },
    open: { label: 'Развёрнутый', full: 'Развёрнутый ответ', d: 'M4 5h12|M4 9h12|M4 13h6|M13 20l.8-3.2L19.5 11l2.5 2.5-5.7 5.7Z', ink: '#A3201A', bg: '#FDE8E6', tip: 'Свободный ответ, ИИ оценивает по критериям' }
  };
  var TYPE_ORDER = ['single', 'multiple', 'tf', 'match', 'sql', 'open'];
  function typeIcon(type, big) {
    var t = TYPES[type] || TYPES.single;
    return '<span class="ticon' + (big ? ' ticon--lg' : '') + '" style="background:' + t.bg + ';color:' + t.ink + '"><svg width="' + (big ? 20 : 16) + '" height="' + (big ? 20 : 16) + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
      t.d.split('|').map(function (p) { return '<path d="' + p + '"/>'; }).join('') + '</svg></span>';
  }
  var DIFF = { easy: 'Лёгкий', medium: 'Средний', hard: 'Сложный' };
  function diffDot(d) { return d && DIFF[d] ? '<span class="dotl d-' + d + '">' + DIFF[d] + '</span>' : ''; }
  function pts(n) { return n + ' ' + A.plural(Math.round(Number(String(n).replace(',', '.'))) || 0, 'балл', 'балла', 'баллов'); }

  // Обложка теста: картинка или мягкий цвет со значком документа
  function coverStyle(c) {
    if (!c) return '';
    return c.image ? 'background-image:url(\'' + esc(c.image) + '\');background-color:' + c.bg : 'background:' + c.bg;
  }
  function stateChip(state, label) {
    return '<span class="chip chip-state--' + esc(state) + '">' + esc(label) + '</span>';
  }

  /* ---------- Окно 2.0: произвольная разметка, закрытие по Esc и фону ---------- */
  function sheet(opts) {
    var d = document.createElement('dialog');
    d.className = 'modal ' + (opts.size ? 'modal--' + opts.size : 'modal--md');
    d.setAttribute('aria-label', opts.title || '');
    d.innerHTML = '<div class="mx">' +
      (opts.title != null ? '<div class="mx__head"><div class="grow">' + (opts.eyebrow ? '<div class="eyebrow">' + esc(opts.eyebrow) + '</div>' : '') + '<h2>' + esc(opts.title) + '</h2>' + (opts.sub ? '<div class="sub">' + opts.sub + '</div>' : '') + '</div>' +
        '<button type="button" class="iconbtn iconbtn--plain" data-x aria-label="Закрыть">' + ic('close') + '</button></div>' : '') +
      '<div class="mx__body">' + (opts.body || '') + '</div>' +
      (opts.foot ? '<div class="mx__foot">' + opts.foot + '</div>' : '') + '</div>';
    document.body.appendChild(d);
    var closed = false, onClose = opts.onClose;
    function close(v) {
      if (closed) return; closed = true;
      d.close(); d.remove();
      if (onClose) onClose(v);
    }
    d.addEventListener('cancel', function (e) { e.preventDefault(); close(); });
    var down = false;
    d.addEventListener('mousedown', function (e) { down = e.target === d; });
    d.addEventListener('click', function (e) {
      if (e.target === d && down) close();
      if (e.target.closest('[data-x]')) close();
    });
    d.showModal();
    var api = {
      el: d, close: close,
      $: function (s) { return d.querySelector(s); },
      $$: function (s) { return Array.prototype.slice.call(d.querySelectorAll(s)); },
      body: function (html) { d.querySelector('.mx__body').innerHTML = html; },
      foot: function (html) { var f = d.querySelector('.mx__foot'); if (f) f.innerHTML = html; }
    };
    if (opts.init) opts.init(api);
    return api;
  }

  /* ---------- Попапы шапки ---------- */
  var openPop = null;
  function closePop() {
    if (!openPop) return;
    openPop.pop.hidden = true;
    openPop.btn.setAttribute('aria-expanded', 'false');
    openPop = null;
  }
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-pop]');
    if (btn) {
      var pop = document.getElementById(btn.getAttribute('data-pop'));
      var same = openPop && openPop.btn === btn;
      closePop();
      if (same || !pop) return;
      pop.hidden = false;
      btn.setAttribute('aria-expanded', 'true');
      openPop = { btn: btn, pop: pop };
      if (pop.id === 'notif') loadNotifications();
      return;
    }
    if (openPop && !openPop.pop.contains(e.target)) closePop();
    if (e.target.closest('[data-pop-close]')) closePop();
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && openPop) { var b = openPop.btn; closePop(); b.focus(); }
  });

  var NI = {
    generated: ['sparkle', '#EFE8FB', '#5B3BA8'], failed: ['alert', '#FDE8E6', '#A3201A'],
    closing: ['clock', '#FDE8E6', '#C42B1C'], all: ['checkbox', '#E1F2FB', '#0072BC'],
    transfer: ['exportIn', '#E2F3EA', '#1F6B45'], review: ['pencil', '#FFF1DC', '#8A5300']
  };
  function setBadge(n) {
    var b = document.querySelector('.bell__n');
    if (!b) return;
    b.textContent = n > 9 ? '9+' : n;
    b.hidden = !n;
  }
  function loadNotifications() {
    var list = document.getElementById('notif-list');
    if (!list) return;
    list.innerHTML = '<div class="notif__empty"><span class="spin spin--dark" style="display:inline-block"></span></div>';
    A.api('GET', 'notifications', null, true).then(function (r) {
      setBadge(r.unread);
      if (!r.items.length) { list.innerHTML = '<div class="notif__empty">Новых событий нет. Здесь появятся готовые генерации, сроки тестов и баллы для Модеуса.</div>'; return; }
      list.innerHTML = r.items.map(function (n) {
        var k = NI[n.kind] || NI.generated;
        return '<div class="ni' + (n.unread ? ' is-unread' : '') + '">' +
          '<span class="ni__icon" style="background:' + k[1] + ';color:' + k[2] + '">' + ic(k[0], 17) + '</span>' +
          '<div class="ni__body"><div class="ni__title">' + (n.unread ? '<span style="color:#0072BC">●</span> ' : '') + esc(n.title) + '</div>' +
          '<div class="ni__text">' + esc(n.text) + '</div><div class="ni__ago" style="margin-top:4px">' + esc(n.ago || '') + '</div></div>' +
          (n.action ? '<a class="btn btn--xs ' + (n.unread ? 'btn--primary' : 'btn--soft') + '" style="align-self:center" href="' + esc(n.action[1]) + '">' + esc(n.action[0]) + '</a>' : '') +
        '</div>';
      }).join('');
    }).catch(function () { list.innerHTML = '<div class="notif__empty">Не удалось загрузить уведомления</div>'; });
  }
  document.addEventListener('click', function (e) {
    if (!e.target.closest('[data-read-all]')) return;
    A.api('POST', 'notifications/read', {}, true).then(function () {
      setBadge(0);
      A.$$('.ni.is-unread').forEach(function (el) {
        el.classList.remove('is-unread');
        var dot = el.querySelector('.ni__title span'); if (dot) dot.remove();
        var b = el.querySelector('.btn--primary'); if (b) { b.classList.remove('btn--primary'); b.classList.add('btn--soft'); }
      });
    });
  });

  // Копировать: <button data-copy-text="...">
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy-text]');
    if (!b) return;
    A.copyText(b.getAttribute('data-copy-text')).then(function () { A.toast(b.getAttribute('data-copy-done') || 'Скопировано'); },
      function () { A.toast('Не удалось скопировать — выделите текст и нажмите Ctrl+C', true); });
  });

  // Запрос с файлом (FormData): тот же CSRF и разбор ошибок, что у A.api
  function upload(path, formData) {
    return fetch('/api/' + path, {
      method: 'POST', credentials: 'same-origin', body: formData,
      headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': A.csrf(), 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (data) {
        if (r.ok) return data;
        var first = data && data.errors ? Object.keys(data.errors).map(function (k) { return data.errors[k][0]; })[0] : null;
        var msg = first || data.message || 'Не удалось загрузить файл';
        A.toast(msg, true);
        var err = new Error(msg); err.status = r.status; err.data = data; throw err;
      });
    });
  }

  function debounce(fn, ms) {
    var t;
    return function () { var a = arguments, self = this; clearTimeout(t); t = setTimeout(function () { fn.apply(self, a); }, ms); };
  }

  Object.assign(A, {
    ic: ic, P: P, TYPES: TYPES, TYPE_ORDER: TYPE_ORDER, typeIcon: typeIcon, DIFF: DIFF, diffDot: diffDot, pts: pts,
    coverStyle: coverStyle, stateChip: stateChip, sheet: sheet, upload: upload, debounce: debounce, setBadge: setBadge
  });
})();

/* ==========================================================================
   Редактор вопроса (2.0): один и тот же в ручной сборке теста и в карточке вопроса.
   A.qeditor(box, вопрос, { onChange }) → { get() — данные для PATCH /api/questions/{id}, error() — что не заполнено }
   ========================================================================== */
(function () {
  'use strict';
  var A = window.App, esc = A.esc, ic = A.ic;
  var LET = 'АБВГДЕЖЗИК';

  function splitPair(t) {
    t = String(t || '');
    var m = t.match(/^(.*?)\s*—\s*(.*)$/s);
    return m ? [m[1].trim(), m[2].trim()] : [t.trim(), ''];
  }

  function qeditor(box, src, opts) {
    opts = opts || {};
    var q = JSON.parse(JSON.stringify(src));
    q.options = q.options || [];
    q.criteria = q.criteria || [];
    var showExpl = !!q.explanation;
    var locked = !!q.answered;   // на вопрос отвечали: ключ, тип и баллы не меняются

    function changed() { if (opts.onChange) opts.onChange(); }

    function optionsHtml() {
      if (q.type === 'match') {
        return '<div><span class="lbl2">Пары — понятие и его определение</span><div class="qed" style="gap:8px">' +
          q.options.map(function (o, i) {
            var p = splitPair(o.text);
            return '<div class="opt-ed" style="gap:8px"><span class="mono small muted">' + (i + 1) + '</span>' +
              '<input type="text" data-pair="' + i + '" data-side="0" value="' + esc(p[0]) + '" placeholder="Понятие" aria-label="Понятие ' + (i + 1) + '" style="flex:.8"' + (locked ? ' disabled' : '') + '>' +
              '<span class="muted">—</span><input type="text" data-pair="' + i + '" data-side="1" value="' + esc(p[1]) + '" placeholder="Определение" aria-label="Определение ' + (i + 1) + '"' + (locked ? ' disabled' : '') + '>' +
              (q.options.length > 2 && !locked ? '<button type="button" class="iconbtn iconbtn--plain" data-del-opt="' + i + '" aria-label="Убрать пару" style="width:28px;height:28px">' + ic('close', 14) + '</button>' : '') + '</div>';
          }).join('') + '</div>' +
          (locked ? '' : '<button type="button" class="linkbtn mt-s" data-add-opt>+ пара</button>') + '</div>';
      }
      var multi = q.type === 'multiple', tf = q.type === 'tf';
      return '<div><span class="lbl2">Варианты <span class="muted" style="font-weight:400">— нажмите на кружок, чтобы отметить ' + (multi ? 'верные' : 'верный') + '</span></span><div class="qed" style="gap:8px">' +
        q.options.map(function (o, i) {
          return '<label class="opt-ed' + (o.correct ? ' is-right' : '') + '"><input type="' + (multi ? 'checkbox' : 'radio') + '" name="qe-right" data-right="' + i + '"' + (o.correct ? ' checked' : '') + (locked ? ' disabled' : '') + ' aria-label="Верный вариант ' + LET[i] + '">' +
            '<span class="mono small muted" style="width:14px">' + (LET[i] || i + 1) + '</span>' +
            '<input type="text" data-opt="' + i + '" value="' + esc(o.text) + '" placeholder="Вариант ответа"' + (tf || locked ? ' readonly' : '') + '>' +
            (o.correct ? '<span class="xsmall" style="color:var(--green-text);font-weight:600">верный</span>' : '') +
            (!tf && !locked && q.options.length > 2 ? '<button type="button" class="iconbtn iconbtn--plain" data-del-opt="' + i + '" aria-label="Убрать вариант" style="width:28px;height:28px">' + ic('close', 14) + '</button>' : '') + '</label>';
        }).join('') + '</div>' +
        (!tf && !locked && q.options.length < 10 ? '<button type="button" class="linkbtn mt-s" data-add-opt>+ вариант</button>' : '') + '</div>';
    }

    function criteriaHtml() {
      var sum = q.criteria.reduce(function (s, c) { return s + (Number(c[1]) || 0); }, 0);
      var ok = sum === Number(q.points);
      return '<div><div class="row" style="justify-content:space-between"><span class="lbl2" style="margin:0">Критерии</span>' +
        '<span class="xsmall" style="font-weight:700;color:' + (ok ? 'var(--green-text)' : 'var(--red-text)') + '">' + sum + ' из ' + q.points + ' б.' + (ok ? '' : ' — должно совпадать') + '</span></div>' +
        '<div class="qed mt-s" style="gap:8px">' + q.criteria.map(function (c, i) {
          return '<div class="crit-ed"><input class="input" data-crit="' + i + '" value="' + esc(c[0]) + '" placeholder="Что должно быть в ответе"' + (locked ? ' disabled' : '') + '>' +
            '<div class="unit pts"><input class="input" type="number" min="1" max="20" data-critp="' + i + '" value="' + esc(c[1]) + '"' + (locked ? ' disabled' : '') + '><span>б.</span></div>' +
            (locked ? '' : '<button type="button" class="iconbtn iconbtn--plain" data-del-crit="' + i + '" aria-label="Убрать критерий">' + ic('close', 14) + '</button>') + '</div>';
        }).join('') + '</div>' +
        (locked || q.criteria.length >= 8 ? '' : '<button type="button" class="linkbtn mt-s" data-add-crit>+ критерий</button>') + '</div>';
    }

    function render() {
      var fix = q.fix && q.options[q.fix.optionIndex] ? q.fix : null;
      box.innerHTML = '<div class="qed">' +
        (locked ? '<div class="note note--warn xsmall">На вопрос уже отвечали студенты: можно поправить формулировку и пояснение, а ключ, баллы и критерии — нет.</div>' : '') +
        (q.flag && q.flag.text ? '<div class="flagnote">' + ic('sparkle', 16) + '<span class="grow"><b>Критик:</b> ' + esc(q.flag.text) + '</span></div>' : '') +
        '<div><label class="lbl2" for="qe-text">Вопрос</label><textarea id="qe-text" class="textarea textarea--lg" rows="3" placeholder="Сформулируйте вопрос">' + esc(q.text) + '</textarea></div>' +
        (q.context != null && q.context !== '' ? '<div><label class="lbl2" for="qe-context">Исходные данные <span class="muted" style="font-weight:400">— таблица или схема над вопросом</span></label><textarea id="qe-context" class="textarea mono" rows="3">' + esc(q.context) + '</textarea></div>' : '') +
        (fix ? '<div class="flagnote" style="align-items:center">' + ic('sparkle', 16) + '<span class="grow">Вариант ' + (LET[fix.optionIndex] || '') + ' → «' + esc(fix.text) + '»</span>' +
          '<button type="button" class="linkbtn" data-fix="no" style="color:#8A5300">Не нужно</button><button type="button" class="btn btn--xs" data-fix="yes" style="background:#8A5300;border-color:#8A5300;color:#fff">Применить</button></div>' : '') +
        (['single', 'multiple', 'tf', 'match'].indexOf(q.type) >= 0 ? optionsHtml() : '') +
        (q.type === 'sql' ? (q.sqlSchema ? '<div class="small muted">Таблицы учебной базы: <span class="mono">' + esc(q.sqlSchema) + '</span></div>' : '') +
          '<div><label class="lbl2" for="qe-ref">Эталонный запрос</label><textarea id="qe-ref" class="textarea mono" rows="4" placeholder="SELECT …"' + (locked ? ' readonly' : '') + '>' + esc(q.reference || '') + '</textarea></div>' : '') +
        (q.type === 'open' ? '<div><label class="lbl2" for="qe-ref">Эталонный ответ</label><textarea id="qe-ref" class="textarea" rows="4" placeholder="Что должен написать сильный студент"' + (locked ? ' readonly' : '') + '>' + esc(q.reference || '') + '</textarea></div>' + criteriaHtml() : '') +
        '<div class="row" style="flex-wrap:wrap;gap:12px;padding-top:12px;border-top:1px solid var(--divider)">' +
          '<span class="small" style="font-weight:600">Баллы</span><span class="stepper"><button type="button" data-pts="-1" aria-label="Меньше"' + (locked ? ' disabled' : '') + '>−</button><input type="number" id="qe-points" min="1" max="100" value="' + esc(q.points) + '" aria-label="Баллы"' + (locked ? ' readonly' : '') + '><button type="button" data-pts="1" aria-label="Больше"' + (locked ? ' disabled' : '') + '>+</button></span>' +
          '<label class="small row gap-s">Сложность <select class="select" id="qe-diff" style="min-height:36px;width:auto">' + Object.keys(A.DIFF).map(function (k) { return '<option value="' + k + '"' + (q.difficulty === k ? ' selected' : '') + '>' + A.DIFF[k] + '</option>'; }).join('') + '</select></label>' +
          (q.type !== 'open' && q.type !== 'sql' && !showExpl ? '<button type="button" class="linkbtn" data-expl>+ пояснение к ответу</button>' : '') +
        '</div>' +
        (showExpl && q.type !== 'open' ? '<div><label class="lbl2" for="qe-expl">Пояснение <span class="muted" style="font-weight:400">— студент увидит его в тренировке</span></label><textarea id="qe-expl" class="textarea" rows="2">' + esc(q.explanation || '') + '</textarea></div>' : '') +
      '</div>';
    }

    function readInputs() {
      var t = box.querySelector('#qe-text'); if (t) q.text = t.value;
      var c = box.querySelector('#qe-context'); if (c) q.context = c.value;
      var r = box.querySelector('#qe-ref'); if (r) q.reference = r.value;
      var e = box.querySelector('#qe-expl'); if (e) q.explanation = e.value;
      var d = box.querySelector('#qe-diff'); if (d) q.difficulty = d.value;
      var p = box.querySelector('#qe-points'); if (p) q.points = Math.max(1, Math.min(100, parseInt(p.value, 10) || 1));
    }

    box.addEventListener('input', function (e) {
      var el = e.target;
      if (el.hasAttribute('data-opt')) q.options[+el.getAttribute('data-opt')].text = el.value;
      else if (el.hasAttribute('data-pair')) {
        var i = +el.getAttribute('data-pair'), p = splitPair(q.options[i].text);
        p[+el.getAttribute('data-side')] = el.value;
        q.options[i].text = p[0] + ' — ' + p[1];
      } else if (el.hasAttribute('data-crit')) q.criteria[+el.getAttribute('data-crit')][0] = el.value;
      else if (el.hasAttribute('data-critp')) { q.criteria[+el.getAttribute('data-critp')][1] = parseInt(el.value, 10) || 0; refreshCriteriaSum(); }
      else readInputs();
      changed();
    });
    box.addEventListener('change', function (e) {
      var el = e.target;
      if (el.hasAttribute('data-right')) {
        var i = +el.getAttribute('data-right');
        if (q.type === 'multiple') q.options[i].correct = el.checked;
        else q.options.forEach(function (o, k) { o.correct = k === i; });
        readInputs(); A.keepFocus(render); changed();
      } else if (el.id === 'qe-points' || el.id === 'qe-diff') { readInputs(); if (q.type === 'open') refreshCriteriaSum(); changed(); }
    });
    function refreshCriteriaSum() {
      readInputs();
      var focus = document.activeElement && document.activeElement.getAttribute('data-critp');
      var start = document.activeElement && document.activeElement.selectionStart;
      render();
      if (focus != null) { var f = box.querySelector('[data-critp="' + focus + '"]'); if (f) { f.focus(); try { f.setSelectionRange(start, start); } catch (x) { /* number */ } } }
    }
    box.addEventListener('click', function (e) {
      var b = e.target.closest('button');
      if (!b) return;
      readInputs();
      if (b.hasAttribute('data-add-opt')) { q.options.push({ text: q.type === 'match' ? ' — ' : '', correct: false }); render(); var ins = box.querySelectorAll(q.type === 'match' ? '[data-side="0"]' : '[data-opt]'); if (ins.length) ins[ins.length - 1].focus(); }
      else if (b.hasAttribute('data-del-opt')) { q.options.splice(+b.getAttribute('data-del-opt'), 1); if (q.type !== 'multiple' && q.type !== 'match' && !q.options.some(function (o) { return o.correct; }) && q.options[0]) q.options[0].correct = true; render(); }
      else if (b.hasAttribute('data-add-crit')) { q.criteria.push(['', 1]); render(); var cs = box.querySelectorAll('[data-crit]'); cs[cs.length - 1].focus(); }
      else if (b.hasAttribute('data-del-crit')) { q.criteria.splice(+b.getAttribute('data-del-crit'), 1); render(); }
      else if (b.hasAttribute('data-pts')) { q.points = Math.max(1, Math.min(100, Number(q.points) + Number(b.getAttribute('data-pts')))); render(); }
      else if (b.hasAttribute('data-expl')) { showExpl = true; render(); box.querySelector('#qe-expl').focus(); }
      else if (b.hasAttribute('data-fix')) {
        if (b.getAttribute('data-fix') === 'yes') q.options[q.fix.optionIndex].text = q.fix.text;
        q.fixApplied = true; q.fix = null; render();
      } else return;
      changed();
    });

    render();
    return {
      q: q,
      get: function () {
        readInputs();
        var out = { text: q.text, points: Number(q.points), difficulty: q.difficulty };
        if (q.context != null) out.context = q.context;
        if (['single', 'multiple', 'tf', 'match'].indexOf(q.type) >= 0) out.options = q.options.map(function (o) { return { text: o.text, correct: !!o.correct }; });
        if (q.type === 'match') out.options.forEach(function (o) { delete o.correct; });
        if (q.type === 'open' || q.type === 'sql') out.reference = q.reference || '';
        if (q.type === 'open') out.criteria = q.criteria.filter(function (c) { return String(c[0]).trim(); }).map(function (c) { return [String(c[0]).trim(), Math.max(1, Number(c[1]) || 1)]; });
        if (q.type !== 'open') out.explanation = q.explanation || '';
        if (q.fixApplied) out.fixApplied = true;
        if (locked) { delete out.options; delete out.points; delete out.reference; delete out.criteria; }
        return out;
      },
      error: function () {
        readInputs();
        if (!String(q.text || '').trim()) return 'Напишите текст вопроса';
        if (['single', 'multiple'].indexOf(q.type) >= 0) {
          if (q.options.some(function (o) { return !String(o.text).trim(); })) return 'Заполните все варианты или уберите пустые';
          if (!q.options.some(function (o) { return o.correct; })) return 'Отметьте верный вариант';
        }
        if (q.type === 'match' && q.options.some(function (o) { var p = splitPair(o.text); return !p[0] || !p[1]; })) return 'Заполните обе части каждой пары';
        if (q.type === 'open') {
          var sum = q.criteria.reduce(function (s, c) { return s + (Number(c[1]) || 0); }, 0);
          if (!q.criteria.length) return 'Добавьте хотя бы один критерий оценки';
          if (sum !== Number(q.points)) return 'Сумма баллов критериев (' + sum + ') должна совпадать с баллами вопроса (' + q.points + ')';
        }
        if (q.type === 'sql' && !String(q.reference || '').trim()) return 'Напишите эталонный запрос';
        return null;
      }
    };
  }

  // Сохранить вопрос: PATCH и свежие данные вопроса для списка
  function saveQ(id, payload, quiet) {
    return A.api('PATCH', 'questions/' + encodeURIComponent(id), payload, quiet);
  }

  Object.assign(A, { qeditor: qeditor, saveQ: saveQ, splitPair: splitPair });
})();

/* ==========================================================================
   Публикация теста (2.0): проверка показывает только проблемы; красные не дают опубликовать.
   ========================================================================== */
(function () {
  'use strict';
  var A = window.App, esc = A.esc, ic = A.ic;
  function publish(test) {
    var s = A.sheet({
      title: 'Перед публикацией', size: 'md', body: '<div class="row" style="justify-content:center;padding:24px"><span class="spin spin--dark"></span></div>',
      foot: '<button type="button" class="btn" data-x>Оставить черновиком</button><button type="button" class="btn btn--primary" id="pub-go" disabled>' + ic('check', 16, 2.4) + 'Опубликовать</button>',
      init: function (sh) {
        sh.el.addEventListener('click', function (e) {
          var b = e.target.closest('[data-fixp]');
          if (b) {
            var code = b.getAttribute('data-fixp');
            if (code === 'pending') { b.disabled = true; A.api('POST', 'tests/' + test.id + '/bank/approve', {}).then(check); }
            else if (code === 'adaptive_reduce') {
              b.disabled = true;
              A.api('PATCH', 'tests/' + test.id, { adaptive_count: Number(b.dataset.count) })
                .then(function (r) {
                  document.dispatchEvent(new CustomEvent('test-settings-changed', { detail: r }));
                  check();
                })
                .catch(function () { b.disabled = false; });
            }
            else if (code === 'groups' || code === 'dates') location.href = test.urls.settings + (code === 'groups' ? '#groups' : '#dates');
            else if (code === 'adaptive_bank') location.href = test.urls.questions + '?add=1';
            else { sh.close(); location.href = test.urls.questions; }
          }
          if (e.target.closest('#pub-go')) go();
        });
      }
    });
    function check() {
      A.api('POST', 'tests/' + test.id + '/publish', { check: true }).then(function (r) {
        var red = r.problems.some(function (p) { return p.level === 'red'; });
        var FIX = { groups: 'Выбрать группу', pending: 'Одобрить все', dates: 'Изменить срок', questions: 'Добавить вопросы', criteria: 'Открыть вопросы', bank: 'Открыть вопросы', adaptive_bank: 'Пополнить банк' };
        s.body(r.problems.length ? r.problems.map(function (p) {
          return '<div class="prob prob--' + p.level + (p.code === 'adaptive_bank' ? ' prob--bank' : '') + '"><span class="rv-mark rv-mark--' + (p.level === 'red' ? 'no' : 'part') + '">' + (p.level === 'red' ? ic('close', 12, 3) : '!') + '</span>' +
            '<div class="grow"><b>' + esc(p.title) + '</b><span>' + esc(p.text) + '</span></div>' +
            (p.code === 'adaptive_bank' ? '<div class="prob__actions">' : '') +
            (FIX[p.code] ? '<button type="button" class="btn btn--xs ' + (p.level === 'red' ? 'btn--danger' : '') + '" data-fixp="' + p.code + '">' + FIX[p.code] + '</button>' : '') +
            (p.code === 'adaptive_bank' ? (p.availablePerLevel > 0 ? '<button type="button" class="btn btn--xs" data-fixp="adaptive_reduce" data-count="' + p.availablePerLevel + '">Сократить до ' + p.availablePerLevel + ' на каждом уровне</button>' : '') + '</div>' : '') + '</div>';
        }).join('') + (red ? '' : '<p class="hint">Жёлтые пометки не мешают публикации.</p>')
          : '<div class="okhero"><div class="okhero__icon">' + ic('check', 28, 2.4) + '</div><h3 class="h3" style="margin-top:12px">Всё готово</h3><p class="muted small" style="margin:6px 0 0">Студенты выбранных групп увидят тест' + (test.state === 'soon' ? ' в день открытия' : ' сразу') + '.</p></div>');
        s.$('#pub-go').disabled = red;
      }).catch(function () { s.close(); });
    }
    function go() {
      var b = s.$('#pub-go'); b.disabled = true;
      A.api('POST', 'tests/' + test.id + '/publish', {}).then(function (r) {
        if (r.published) { A.toast('Тест опубликован'); setTimeout(function () { location.reload(); }, 500); }
        else check();
      }).catch(function () { b.disabled = false; });
    }
    check();
  }
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-publish]') && A.M.test) publish(A.M.test);
  });
  A.publish = publish;
})();

/* ==========================================================================
   Разбор попытки (2.0): студенту — без правильных ответов, только верно/неверно, баллы и что повторить;
   преподавателю — то же плюс ключ и ручная оценка развёрнутых ответов.
   ========================================================================== */
(function () {
  'use strict';
  var A = window.App, esc = A.esc, ic = A.ic;
  var STATE = { ok: ['выполнено', 'chip--green'], part: ['частично', 'chip--amber'], no: ['не выполнено', 'chip--red'] };

  // Подсветка ответа приходит экранированной, с <mark>; оставляем только <mark>
  function marked(html) {
    return String(html || '').replace(/<(?!\/?mark\b)[^>]*>/gi, '').replace(/<mark[^>]*>/gi, '<mark class="ok">');
  }

  function openItem(it, teacher) {
    var html = '<div class="glass openrv" id="q-' + esc(it.id) + '"><div class="row" style="flex-wrap:wrap"><span class="small muted" style="font-weight:600">Вопрос ' + it.n + '</span>' +
      '<span class="chip chip--red" style="background:#FDE8E6">' + esc(A.TYPES.open.full) + '</span><span class="grow"></span>' +
      (it.state === 'checking' ? '<span class="chip chip--gray">ИИ проверяет…</span>' : '<span><b style="font-size:18px">' + esc(it.score) + '</b> <span class="small muted">из ' + it.max + ' ' + A.plural(it.max, 'балла', 'баллов', 'баллов') + '</span></span>') + '</div>' +
      '<h3 style="font-size:16px;margin:12px 0 0;line-height:1.4">' + esc(it.text) + '</h3>' +
      '<div class="lbl2" style="margin-top:14px">' + (teacher ? 'Ответ студента' : 'Ваш ответ') + '</div><div class="openrv__ans">' + (it.highlighted ? marked(it.highlighted) : esc(it.answer)) + '</div>' +
      (it.highlighted ? '<div class="row xsmall muted mt-s"><span class="row gap-s"><span style="width:10px;height:10px;border-radius:3px;background:#D4F0DF"></span>засчитано</span></div>' : '');
    if (it.criteria.length) {
      html += '<div class="lbl2" style="margin-top:16px">Баллы по критериям</div>' + it.criteria.map(function (c, k) {
        var s = STATE[c.state] || STATE.no;
        return '<div class="crit2"><span class="crit2__s crit2__s--' + c.state + '">' + (teacher && it.reviewId ? '<input type="number" min="0" max="' + c.max + '" value="' + esc(String(c.score).replace(',', '.')) + '" data-rv="' + it.reviewId + '" data-k="' + k + '" aria-label="Балл по критерию" style="width:34px;border:none;background:none;font:700 12px var(--font);text-align:right;color:inherit">' : esc(c.score)) + ' / ' + c.max + '</span>' +
          '<div class="grow"><b>' + esc(c.label) + '</b>' + (c.note ? '<p>' + esc(c.note) + '</p>' : '') + '</div><span class="chip ' + s[1] + '">' + s[0] + '</span></div>';
      }).join('');
    }
    if (teacher && it.key) html += '<div class="note mt" style="white-space:pre-wrap"><b>Эталон.</b> ' + esc(it.key) + '</div>';
    if (teacher && it.reviewId) html += '<div class="row mt" style="justify-content:flex-end"><span class="xsmall muted grow">' + (it.reviewPending ? 'Автооценка выключена — поставьте баллы по критериям.' : 'Можно поправить баллы: итог пересчитается в журнале.') + '</span><button type="button" class="btn btn--primary btn--sm" data-rv-save="' + it.reviewId + '">Сохранить оценку</button></div>';
    return html + '</div>';
  }

  function shortItem(it, teacher) {
    var mark = it.state === 'ok' ? ic('check', 13, 3) : it.state === 'checking' ? '…' : it.state === 'part' ? '½' : ic('close', 12, 3);
    return '<div class="rv-item rv-item--' + it.state + '" id="q-' + esc(it.id) + '"><span class="rv-mark rv-mark--' + it.state + '">' + mark + '</span>' +
      '<div class="grow"><div class="small" style="font-weight:600">' + it.n + '. ' + esc(it.text) + '</div>' +
      '<div class="rv-ans">' + (teacher ? 'Ответ студента' : 'Ваш ответ') + ': <b>' + esc(it.answer) + '</b></div>' +
      (teacher && it.key ? '<div class="rv-ans">Верный ответ: <b style="color:var(--green-text)">' + esc(it.key) + '</b></div>' : '') +
      (it.state !== 'ok' && it.topic && !teacher ? '<span class="repeat">' + ic('sparkle', 11) + 'Повторите: ' + esc(it.topic) + '</span>' : '') +
      (teacher && it.criteria.length ? '<div class="xsmall muted" style="margin-top:4px">' + it.criteria.map(function (c) { return esc(c.label) + ': ' + esc(c.score) + '/' + c.max; }).join(' · ') + '</div>' : '') +
      '</div><b class="small" style="white-space:nowrap">' + esc(it.score) + ' / ' + it.max + '</b></div>';
  }

  function reviewItems(items, filter, teacher) {
    var list = items.filter(function (it) {
      return filter === 'all' || (filter === 'wrong' ? it.state !== 'ok' : it.type === 'open');
    });
    var opens = list.filter(function (it) { return it.type === 'open'; });
    var rest = list.filter(function (it) { return it.type !== 'open'; });
    return opens.map(function (it) { return openItem(it, teacher); }).join('<div style="height:12px"></div>') +
      (rest.length ? '<div class="glass' + (opens.length ? ' mt' : '') + '" style="overflow:hidden;padding:0">' + rest.map(function (it) { return shortItem(it, teacher); }).join('') + '</div>' : '') +
      (list.length ? '' : '<p class="muted">' + (filter === 'wrong' ? 'Ошибок нет — отличная работа!' : 'Таких вопросов нет.') + '</p>');
  }

  function reviewTabs(items, filter) {
    var wrong = items.filter(function (it) { return it.state !== 'ok'; }).length, open = items.filter(function (it) { return it.type === 'open'; }).length;
    return '<div class="seg" role="group" aria-label="Показать">' + [['all', 'Все ' + items.length], ['wrong', 'Ошибки ' + wrong]].concat(open ? [['open', 'Развёрнутые ' + open]] : []).map(function (o) {
      return '<button type="button" data-rf="' + o[0] + '" class="' + (filter === o[0] ? 'is-on' : '') + '" aria-pressed="' + (filter === o[0]) + '">' + o[1] + '</button>';
    }).join('') + '</div>';
  }

  function topCard(a, teacher) {
    var pending = a.autoGrade ? 'ИИ проверяет развёрнутые ответы' : 'Развёрнутые ответы ждут проверки';
    var score = '<div class="bigscore" style="margin-top:6px">' + esc(a.points) + '<small>из ' + esc(a.maxPoints) + ' ' + A.plural(Math.round(Number(String(a.maxPoints).replace(',', '.'))), 'балла', 'баллов', 'баллов') + '</small></div>';
    var badge = a.training ? '<span class="chip chip--violet mt-s">Тренировка — в журнал не идёт</span>'
      : a.final ? '<span class="chip chip--green mt-s">' + ic('check', 12, 3) + 'Баллы в журнале</span>'
      : '<span class="chip chip--gray mt-s">' + esc(pending) + '</span>';
    if (a.adaptiveLevel) {
      score = a.final ? '<div class="bigscore" style="margin-top:6px">' + esc(String(a.levelPercent).replace('.', ',')) + '%<small> за уровень</small></div>' : '';
      badge = !a.final ? '<span class="chip chip--gray mt-s">Уровень на проверке</span>'
        : a.adaptiveScore == null ? '<span class="chip chip--red mt-s">Уровень не пройден</span>'
        : '<span class="chip chip--green mt-s">' + esc(a.adaptiveScore) + ' из 100 за уровень</span>';
      if (a.adaptiveBestScore != null) {
        badge += '<div class="small mt-s">Лучший балл за тест — ' + esc(a.adaptiveBestScore) + ' из 100</div>';
      }
    }
    return '<div class="glass review-top"><div class="grow"><div class="small muted">' + esc(a.label) + '</div>' +
      score + badge + '</div>' +
      (teacher && a.who ? '<div class="small" style="min-width:200px"><b>' + esc(a.who.name) + '</b><div class="muted xsmall">' + esc(a.who.email) + (a.who.group ? ' · ' + esc(a.who.group) : '') + '</div></div>' : '') +
      (a.total ? '<div class="minikpi minikpi--green"><b>' + a.right + '</b><span>верных из ' + a.total + '</span></div>' : '') +
      '<div class="minikpi"><b>' + a.minutes + ' мин</b><span>' + (a.limit ? 'из ' + a.limit : 'без лимита') + '</span></div></div>';
  }

  Object.assign(A, { reviewItems: reviewItems, reviewTabs: reviewTabs, reviewTop: topCard });
})();

/* Вход и регистрация: подсказка о подключении SSO */
(function () {
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-sso]')) { var n = document.getElementById('sso-note'); if (n) n.hidden = false; }
  });
})();
