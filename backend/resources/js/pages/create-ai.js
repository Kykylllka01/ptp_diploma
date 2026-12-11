/* Новый тест с ИИ: название, что важно проверить, материалы, сколько вопросов и каких типов.
   Материалы загружаются сразу (POST /api/materials), генерация — POST /api/tests/ai. */
(function () {
  var A = window.App, M = A.M, esc = A.esc, ic = A.ic;
  var KIND = { PDF: ['#FDE8E6', '#A3201A'], PPTX: ['#FFF1DC', '#8A5300'], PPT: ['#FFF1DC', '#8A5300'], DOCX: ['#E1F2FB', '#005A94'], DOC: ['#E1F2FB', '#005A94'], URL: ['#E2F3EA', '#1F6B45'] };
  var st = {
    title: '', notes: '', count: M.defaultCount || 10,
    types: A.recall('ai.types', ['single', 'multiple', 'match', 'open']),
    difficulty: [], adaptive: false, more: false, mats: [], busy: false
  };
  var uid = 0;

  function matHtml(m) {
    var k = KIND[m.kind] || ['rgba(11,46,79,.07)', '#3D4250'];
    return '<div class="mat' + (m.error ? ' mat--err' : '') + (m.uploading ? ' mat--busy' : '') + '">' +
      '<span class="mat__kind" style="background:' + k[0] + ';color:' + k[1] + '">' + esc(m.kind || '…') + '</span>' +
      '<span class="mat__name">' + esc(m.title) + '</span>' +
      '<span class="mat__meta">' + (m.uploading ? 'Загружаем и читаем текст…' : m.error ? esc(m.error) : esc([m.size, m.meta].filter(Boolean).join(' · ')) + (m.hasText === false ? ' · <b style="color:#A3201A">текст не найден</b>' : '')) + '</span>' +
      (m.uploading ? '' : '<button type="button" class="mat__x" data-rm="' + m.key + '" aria-label="Убрать «' + esc(m.title) + '»">' + ic('close', 14) + '</button>') + '</div>';
  }

  function summary() {
    var ready = st.mats.filter(function (m) { return m.id && m.hasText !== false; }).length;
    var mins = Math.max(1, Math.round(st.count / 5));
    return 'Агенты составят ' + st.count + ' ' + A.plural(st.count, 'вопрос', 'вопроса', 'вопросов') +
      (ready ? ' по ' + ready + ' ' + A.plural(ready, 'материалу', 'материалам', 'материалам') : '') +
      ', ' + st.types.length + ' ' + A.plural(st.types.length, 'тип', 'типа', 'типов') + ' — примерно ' + mins + ' ' + A.plural(mins, 'минута', 'минуты', 'минут') + '.';
  }

  function render() {
    A.$('#app').innerHTML =
      (M.aiEnabled ? '' : '<div class="note note--warn" style="margin-bottom:14px">Ключ нейросети не подключён — работает демо-режим: агенты составят учебные вопросы-заготовки. Чтобы вопросы писала нейросеть, впишите LLM_API_KEY в файл .env и поставьте AGENTS_DRIVER=llm.</div>') +
      '<div class="formcols">' +
      '<section class="glass glass--pad" style="display:flex;flex-direction:column;gap:16px">' +
        '<div><label class="lbl2" for="title">Название теста</label><input class="input input--lg" id="title" maxlength="255" value="' + esc(st.title) + '" placeholder="Например, Нормальные формы: 1НФ–3НФ" autocomplete="off"></div>' +
        '<div><label class="lbl2" for="notes">Что важно проверить</label><textarea class="textarea" id="notes" rows="3" maxlength="2000" placeholder="Например: сделай упор на функциональные зависимости, примеры — из учебной базы «Университет»">' + esc(st.notes) + '</textarea></div>' +
        '<div><div class="row" style="justify-content:space-between;margin-bottom:8px"><span class="lbl2" style="margin:0">Материалы</span><span class="xsmall muted">PDF, DOCX, PPTX, ссылка</span></div>' +
          '<div class="mats" id="mats">' + st.mats.map(matHtml).join('') +
          '<label class="mat mat--add" id="drop" tabindex="0"><span class="plus">' + ic('plus', 18) + '</span><span>Добавить</span><small>или перетащите сюда</small>' +
            '<input type="file" id="file" accept="' + esc(M.accept) + '" multiple hidden></label></div>' +
          (M.materialUrlEnabled ? '<button type="button" class="linkbtn mt-s" id="add-link">+ ссылка на страницу</button>' : '') + '</div>' +
        '<label class="row"><input type="checkbox" id="adaptive"' + (st.adaptive ? ' checked' : '') + '>Адаптивная сложность</label>' +
        (st.adaptive ? '<p class="hint">Для трёх уровней требуется по 15 вопросов каждой сложности. После генерации вы сможете пополнить банк или изменить число заданий на уровень.</p>' : '') +
        '<div class="row" style="gap:16px"><span class="small" style="font-weight:600">Сколько вопросов сгенерировать</span>' +
          '<span class="stepper"><button type="button" data-step="-1" aria-label="Меньше">−</button><input type="number" id="count" min="1" max="60" value="' + st.count + '" aria-label="Сколько вопросов"><button type="button" data-step="1" aria-label="Больше">+</button></span></div>' +
        '<div><button type="button" class="disclose" id="more" aria-expanded="' + st.more + '">' + ic('chev', 14, 2.4) + 'Дополнительно <span class="xsmall muted" style="font-weight:400">сложность</span></button>' +
          (st.more ? '<div class="mt"><span class="lbl2">Сложность вопросов</span><div class="pills">' + Object.keys(A.DIFF).map(function (d) {
            var on = st.difficulty.indexOf(d) >= 0;
            return '<button type="button" class="pill dotl d-' + d + (on ? ' is-on' : '') + '" data-diff="' + d + '" aria-pressed="' + on + '">' + A.DIFF[d] + '</button>';
          }).join('') + '</div><p class="hint mt-s">Ничего не выбрано — агенты смешают уровни сами.</p></div>' : '') + '</div>' +
      '</section>' +
      '<section class="glass glass--pad"><div class="row" style="justify-content:space-between;margin-bottom:12px"><h2 class="h3">Типы вопросов</h2><span class="xsmall muted">Выбрано: ' + st.types.length + ' из 6</span></div>' +
        '<div class="typechips">' + A.TYPE_ORDER.map(function (t) {
          var on = st.types.indexOf(t) >= 0;
          return '<button type="button" class="typechip' + (on ? ' is-on' : '') + '" data-type="' + t + '" aria-pressed="' + on + '" title="' + esc(A.TYPES[t].tip) + '">' + A.typeIcon(t) + '<span>' + esc(A.TYPES[t].label) + '</span><span class="tick">' + (on ? ic('check', 12, 3) : '') + '</span></button>';
        }).join('') + '</div></section>' +
      '</div>' +
      '<div class="glass stickybar"><span class="stickybar__icon">' + ic('clock', 18) + '</span><span class="grow small" id="sum">' + summary() + '</span>' +
        '<a class="btn btn--ghost" href="/teacher">Отмена</a>' +
        '<button type="button" class="btn btn--primary btn--lg" id="go"' + (st.busy ? ' disabled' : '') + '>' + (st.busy ? '<span class="spin"></span>Запускаем агентов…' : ic('sparkle') + 'Сгенерировать вопросы') + '</button></div>';
  }

  function refresh() {
    A.keepFocus(render);
  }

  function addFiles(files) {
    Array.prototype.forEach.call(files, function (f) {
      var m = { key: ++uid, title: f.name.replace(/\.[^.]+$/, ''), kind: (f.name.split('.').pop() || '').toUpperCase(), uploading: true };
      st.mats.push(m);
      var fd = new FormData();
      fd.append('file', f);
      A.api('POST', 'materials', fd).then(function (r) {
        Object.assign(m, r, { uploading: false });
        if (!st.title) st.title = r.title;
        refresh();
      }).catch(function (err) { m.uploading = false; m.error = err.message || 'Не загрузился'; refresh(); });
    });
    refresh();
  }

  var app = A.$('#app');
  app.addEventListener('input', function (e) {
    if (e.target.id === 'title') st.title = e.target.value;
    if (e.target.id === 'notes') st.notes = e.target.value;
    if (e.target.id === 'count') { st.count = Math.max(1, Math.min(60, parseInt(e.target.value, 10) || 1)); A.$('#sum').textContent = summary(); }
  });
  app.addEventListener('change', function (e) {
    if (e.target.id === 'adaptive') { st.adaptive = e.target.checked; if (st.adaptive) { st.count = 45; st.difficulty = ['easy', 'medium', 'hard']; } refresh(); }
    if (e.target.id === 'file' && e.target.files.length) addFiles(e.target.files);
    if (e.target.id === 'count') refresh();
  });
  app.addEventListener('keydown', function (e) {
    if (e.target.id === 'drop' && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); A.$('#file').click(); }
  });
  app.addEventListener('dragover', function (e) { var d = e.target.closest('#drop, #mats'); if (d) { e.preventDefault(); A.$('#drop').classList.add('is-drag'); } });
  app.addEventListener('dragleave', function (e) { if (e.target.id === 'drop') A.$('#drop').classList.remove('is-drag'); });
  app.addEventListener('drop', function (e) {
    if (!e.target.closest('#drop, #mats')) return;
    e.preventDefault();
    if (e.dataTransfer.files.length) addFiles(e.dataTransfer.files);
  });
  app.addEventListener('click', function (e) {
    var b;
    if ((b = e.target.closest('[data-type]'))) {
      var t = b.getAttribute('data-type'), i = st.types.indexOf(t);
      if (i >= 0) { if (st.types.length > 1) st.types.splice(i, 1); else A.toast('Нужен хотя бы один тип вопросов'); } else st.types.push(t);
      st.types.sort(function (a, c) { return A.TYPE_ORDER.indexOf(a) - A.TYPE_ORDER.indexOf(c); });
      A.remember('ai.types', st.types);
      refresh();
    } else if ((b = e.target.closest('[data-step]'))) {
      st.count = Math.max(1, Math.min(60, st.count + Number(b.getAttribute('data-step'))));
      refresh();
    } else if ((b = e.target.closest('[data-diff]'))) {
      var d = b.getAttribute('data-diff'), k = st.difficulty.indexOf(d);
      if (k >= 0) st.difficulty.splice(k, 1); else st.difficulty.push(d);
      refresh();
    } else if ((b = e.target.closest('[data-rm]'))) {
      var key = Number(b.getAttribute('data-rm'));
      st.mats = st.mats.filter(function (m) { return m.key !== key; });
      refresh();
    } else if (e.target.closest('#more')) { st.more = !st.more; refresh(); }
    else if (e.target.closest('#add-link')) {
      A.ask({ title: 'Ссылка на страницу', label: 'Адрес страницы с материалом', placeholder: 'https://…', ok: 'Добавить' }).then(function (url) {
        if (!url) return;
        var m = { key: ++uid, title: url, kind: 'URL', uploading: true };
        st.mats.push(m); refresh();
        A.api('POST', 'materials', { url: url }).then(function (r) { Object.assign(m, r, { uploading: false }); refresh(); })
          .catch(function (err) { m.uploading = false; m.error = err.message; refresh(); });
      });
    } else if (e.target.closest('#go')) go();
  });

  function go() {
    if (!st.title.trim()) { A.toast('Назовите тест', true); A.$('#title').focus(); return; }
    if (st.mats.some(function (m) { return m.uploading; })) { A.toast('Подождите, материалы ещё загружаются'); return; }
    var ids = st.mats.filter(function (m) { return m.id; }).map(function (m) { return m.id; });
    if (!ids.length) { A.toast('Добавьте хотя бы один материал', true); return; }
    st.busy = true; refresh();
    A.api('POST', 'tests/ai', {
      title: st.title.trim(), notes: st.notes.trim() || null, material_ids: ids, count: st.count,
      types: st.types, difficulty: st.difficulty, adaptive: st.adaptive
    }).then(function (r) { location.href = r.url; }).catch(function () { st.busy = false; refresh(); });
  }

  render();
})();
