/* Ручная сборка теста: слева типы вопросов, справа лента вопросов, раскрытый — в редакторе.
   Каждый вопрос сохраняется сам (через секунду после правки и при сворачивании). */
(function () {
  var A = window.App, M = A.M, esc = A.esc, ic = A.ic;
  var T = M.test, Q = M.questions;
  var openId = null, ed = null, dirty = false, saving = Promise.resolve(true), finishing = false;
  var locked = T.started;

  function total() { return Q.reduce(function (s, q) { return s + Number(q.points || 0); }, 0); }

  function renderTypes() {
    A.$('#types').innerHTML = '<div class="h3" style="margin:2px 2px 12px">Добавить вопрос</div><div class="qed" style="gap:8px">' +
      A.TYPE_ORDER.map(function (t) {
        return '<div class="glass glass--solid row" style="padding:8px 8px 8px 10px;border-radius:14px;box-shadow:none;border:1px solid var(--border)">' + A.typeIcon(t) +
          '<span class="grow small" style="font-weight:600">' + esc(A.TYPES[t].full) + '</span>' +
          '<span class="info" tabindex="0" data-tip="' + esc(A.TYPES[t].tip) + '">?</span>' +
          '<button type="button" class="iconbtn" style="width:30px;height:30px;color:var(--tsu-blue)" data-add="' + t + '" aria-label="Добавить: ' + esc(A.TYPES[t].full) + '"' + (locked ? ' disabled' : '') + '>' + ic('plus', 16, 2.2) + '</button></div>';
      }).join('') + '</div>' +
      (locked ? '<p class="hint mt">Тест уже проходили — состав вопросов менять нельзя.</p>' : '');
  }

  function insertLink(after) {
    return locked ? '<div style="height:10px"></div>' : '<div style="text-align:center;margin:4px 0"><button type="button" class="linkbtn muted" style="color:var(--muted);font-weight:500" data-insert="' + esc(after || '') + '">' + ic('plus', 13) + ' вставить</button></div>';
  }

  function rowHtml(q, i) {
    if (q.id === openId) {
      return '<div class="glass" style="border:1.5px solid var(--tsu-blue);padding:16px 18px" data-q="' + esc(q.id) + '">' +
        '<div class="row" style="margin-bottom:12px"><span class="small muted" style="width:20px">' + (i + 1) + '</span>' +
        '<span class="chip" style="background:' + A.TYPES[q.type].bg + ';color:' + A.TYPES[q.type].ink + ';gap:6px">' + esc(A.TYPES[q.type].full) + '</span><span class="grow"></span>' +
        '<span class="xsmall muted" id="save-state"></span>' +
        (locked ? '' : '<button type="button" class="iconbtn" data-copy-q="' + esc(q.id) + '" aria-label="Копировать вопрос" title="Копировать">' + ic('copy', 16) + '</button>' +
          '<button type="button" class="iconbtn" style="color:var(--red-text)" data-del="' + esc(q.id) + '" aria-label="Удалить вопрос" title="Удалить">' + ic('trash', 16) + '</button>') +
        '<button type="button" class="iconbtn" data-toggle="' + esc(q.id) + '" aria-label="Свернуть" title="Свернуть">' + ic('down', 16) + '</button></div>' +
        '<div id="editor"></div></div>';
    }
    return '<button type="button" class="glass qrow" style="border-radius:16px;border:1px solid var(--glass-border)" data-toggle="' + esc(q.id) + '">' +
      '<span class="qrow__n">' + (i + 1) + '</span>' + A.typeIcon(q.type) +
      '<span class="grow qrow__text' + (q.text ? '' : ' is-empty') + '">' + esc(q.text || 'Вопрос без текста — нажмите, чтобы заполнить') + '</span>' +
      '<span class="qrow__side"><span class="xsmall muted">' + A.pts(q.points) + '</span>' + ic('down', 16) + '</span></button>';
  }

  function renderList() {
    var box = A.$('#list');
    if (!Q.length) {
      box.innerHTML = '<div class="glass empty-hero"><div class="empty-hero__icon">' + ic('pencil', 30) + '</div><h2>Добавьте первый вопрос</h2><p>Выберите тип слева — пустая карточка вопроса откроется здесь.</p></div>';
      ed = null;
      return;
    }
    box.innerHTML = Q.map(function (q, i) { return (i === 0 ? '' : insertLink(Q[i - 1].id)) + rowHtml(q, i); }).join('') + insertLink(Q[Q.length - 1].id) +
      (locked ? '' : '<button type="button" class="glass" style="width:100%;padding:16px;border:1.5px dashed rgba(0,114,188,.35);background:rgba(255,255,255,.4);box-shadow:none;color:var(--tsu-blue-dark);font:600 14px var(--font);cursor:pointer" data-insert="' + esc(Q[Q.length - 1].id) + '">' + ic('plus', 16) + ' Новый вопрос</button>');
    ed = null;
    var q = find(openId);
    if (q) {
      ed = A.qeditor(A.$('#editor'), q, { onChange: function () { dirty = true; state('Есть изменения…'); autosave(); } });
    }
  }

  function renderBar() {
    var n = Q.length;
    A.$('#bar').innerHTML = '<span class="grow small"><b>' + n + ' ' + A.plural(n, 'вопрос', 'вопроса', 'вопросов') + ' в банке</b> <span class="muted">· ' + A.pts(total()) + '</span></span>' +
      (T.adaptive ? '<span class="small">Адаптивная сложность · по ' + T.adaptiveCount + ' на уровень</span>' :
      T.individual ? '<span class="small row" style="gap:8px">Каждому студенту <span class="stepper"><button type="button" data-bank="-1" aria-label="Меньше"' + (locked ? ' disabled' : '') + '>−</button><input type="number" id="bank" min="1" max="500" value="' + (T.bankSize || Math.min(10, n || 10)) + '" aria-label="Вопросов каждому студенту"' + (locked ? ' readonly' : '') + '><button type="button" data-bank="1" aria-label="Больше"' + (locked ? ' disabled' : '') + '>+</button></span> из банка</span>' : '') +
      '<a class="btn" href="' + esc(T.urls.questions) + '" data-leave>Сохранить черновик</a>' +
      '<button type="button" class="btn btn--primary btn--lg" id="done">' + ic('check', 18, 2.4) + 'Готово</button>';
  }

  function render() { renderList(); renderBar(); }
  function find(id) { return Q.filter(function (q) { return q.id === id; })[0]; }
  function state(t) { var s = A.$('#save-state'); if (s) s.textContent = t; }

  var autosave = A.debounce(function () { save(); }, 1000);
  function save() {
    if (!ed || !dirty) return saving;
    var id = openId, payload = ed.get();
    dirty = false;
    state('Сохраняем…');
    saving = saving.then(function () {
      return A.saveQ(id, payload, true).then(function () {
        var q = find(id);
        if (q) Object.assign(q, payload, { fix: payload.fixApplied ? null : q.fix });
        state('Сохранено');
        renderBar();
        return true;
      }).catch(function (err) {
        dirty = true;
        state('');
        A.toast(err.message || 'Не удалось сохранить вопрос', true);
        return false;
      });
    });
    return saving;
  }

  function open(id) {
    save().then(function (saved) {
      if (!saved) return;
      openId = openId === id ? null : id;
      render();
      var el = A.$('[data-q="' + (window.CSS ? CSS.escape(openId || '') : openId) + '"]');
      if (el) { el.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); var t = A.$('#qe-text'); if (t && !t.value) t.focus(); }
    });
  }

  function add(type, after, copy) {
    return save().then(function (saved) {
      if (!saved) return;
      return A.api('POST', 'tests/' + T.id + '/bank', { type: type, after: after || (Q.length ? Q[Q.length - 1].id : null), copy: copy || null });
    }).then(function (r) {
      if (!r) return;
      Q = r.questions; openId = r.question.id; render();
      var el = A.$('[data-q="' + r.question.id + '"]');
      if (el) el.scrollIntoView({ block: 'center', behavior: 'smooth' });
      var t = A.$('#qe-text'); if (t) t.focus();
    });
  }

  function pickType(after) {
    A.sheet({
      title: 'Какой вопрос добавить?', size: 'md',
      body: '<div class="addgrid">' + A.TYPE_ORDER.map(function (t) {
        return '<button type="button" class="addtile" data-pick="' + t + '">' + A.typeIcon(t, true) + '<b>' + esc(A.TYPES[t].full) + '</b><span>' + esc(A.TYPES[t].tip) + '</span></button>';
      }).join('') + '</div>',
      init: function (s) {
        s.el.addEventListener('click', function (e) {
          var b = e.target.closest('[data-pick]');
          if (b) { s.close(); add(b.getAttribute('data-pick'), after); }
        });
      }
    });
  }

  document.addEventListener('click', function (e) {
    var b;
    if ((b = e.target.closest('[data-add]'))) add(b.getAttribute('data-add'));
    else if ((b = e.target.closest('[data-insert]'))) pickType(b.getAttribute('data-insert'));
    else if ((b = e.target.closest('[data-toggle]'))) open(b.getAttribute('data-toggle'));
    else if ((b = e.target.closest('[data-copy-q]'))) { var src = find(b.getAttribute('data-copy-q')); add(src.type, src.id, src.id); }
    else if ((b = e.target.closest('[data-del]'))) {
      var id = b.getAttribute('data-del');
      A.confirm({ title: 'Удалить вопрос?', text: 'Вопрос уберётся из банка этого теста.', ok: 'Удалить', danger: true }).then(function (yes) {
        if (!yes) return;
        dirty = false;
        A.api('DELETE', 'tests/' + T.id + '/bank', { ids: [id] }).then(function (r) { Q = r.questions; openId = null; render(); A.toast('Вопрос удалён'); });
      });
    } else if ((b = e.target.closest('[data-bank]'))) {
      var inp = A.$('#bank');
      inp.value = Math.max(1, (parseInt(inp.value, 10) || 1) + Number(b.getAttribute('data-bank')));
      saveBank();
    } else if (e.target.closest('#done')) done();
    else if ((b = e.target.closest('[data-leave]'))) { e.preventDefault(); save().then(function (saved) { if (saved) location.href = b.href; }); }
  });
  document.addEventListener('change', function (e) { if (e.target.id === 'bank') saveBank(); });
  var saveBank = A.debounce(function () {
    var v = Math.max(1, parseInt(A.$('#bank').value, 10) || 1);
    A.api('PATCH', 'tests/' + T.id, { bank_size: v }).then(function (r) { T.bankSize = r.test.bankSize; });
  }, 500);

  async function done() {
    if (finishing) return;
    var error = ed && ed.error();
    if (error) { A.toast(error, true); return; }
    finishing = true;
    try {
      if (!await save() || dirty) return;
      if (Q.some(function (q) { return !String(q.text || '').trim(); })) {
        A.toast('Есть вопросы без текста — заполните или удалите их', true);
        return;
      }
      location.href = T.urls.questions + '?publish=1';
    } finally { finishing = false; }
  }

  window.addEventListener('beforeunload', function (e) { if (dirty) { save(); e.preventDefault(); e.returnValue = ''; } });

  renderTypes();
  if (Q.length && !Q.some(function (q) { return q.text; })) openId = Q[0].id;
  render();
})();
