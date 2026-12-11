/* Страница теста → «Вопросы»: банк вопросов теста, фильтры, карточка вопроса с аналитикой,
   добавление (генерация, вручную, из других тестов) и ход генерации. */
(function () {
  var A = window.App, M = A.M, esc = A.esc, ic = A.ic;
  var T = M.test, Q = M.questions, run = M.run;
  var f = { q: '', types: [], diff: [] };
  var locked = T.started;

  /* ---------- Фильтры ---------- */
  function renderFilters() {
    var has = function (t) { return Q.some(function (q) { return q.type === t; }); };
    A.$('#filters').innerHTML = '<div class="filters__h"><b>Фильтры</b><button type="button" class="linkbtn" data-reset' + (f.q || f.types.length || f.diff.length ? '' : ' hidden') + '>Сбросить все</button></div>' +
      '<label class="searchbox">' + ic('search', 15) + '<input type="search" id="fq" placeholder="Поиск" aria-label="Поиск по вопросам" value="' + esc(f.q) + '" style="box-shadow:none"></label>' +
      '<div class="lab">Тип</div><div class="pills">' + A.TYPE_ORDER.filter(has).map(function (t) {
        var on = f.types.indexOf(t) >= 0;
        return '<button type="button" class="pill' + (on ? ' is-on' : '') + '" data-ft="' + t + '" aria-pressed="' + on + '">' + esc(A.TYPES[t].label) + '</button>';
      }).join('') + '</div>' +
      '<div class="lab">Сложность</div><div class="pills">' + Object.keys(A.DIFF).map(function (d) {
        var on = f.diff.indexOf(d) >= 0;
        return '<button type="button" class="pill dotl d-' + d + (on ? ' is-on' : '') + '" data-fd="' + d + '" aria-pressed="' + on + '">' + A.DIFF[d] + '</button>';
      }).join('') + '</div>';
  }
  function visible() {
    var q = f.q.toLowerCase();
    return Q.filter(function (x) {
      return (!f.types.length || f.types.indexOf(x.type) >= 0) && (!f.diff.length || f.diff.indexOf(x.difficulty) >= 0) &&
        (!q || String(x.text).toLowerCase().indexOf(q) >= 0);
    });
  }

  /* ---------- Баннер генерации ---------- */
  function banner() {
    if (!run) return '';
    if (run.status === 'failed') return '<div class="banner banner--err"><span class="banner__icon" style="background:#C42B1C">' + ic('alert', 18) + '</span><div class="grow"><b class="small">Генерация не удалась</b><div class="xsmall muted">' + esc(run.error || 'Агенты остановились с ошибкой') + '</div></div><button type="button" class="btn btn--xs" data-gen>Попробовать ещё</button><button type="button" class="iconbtn iconbtn--plain" data-hide-run aria-label="Скрыть">' + ic('close', 14) + '</button></div>';
    if (run.status === 'done') return '<div class="banner banner--ai"><span class="banner__icon">' + ic('check', 18, 2.4) + '</span><div class="grow"><b class="small">Готово: агенты добавили ' + (run.checked - run.rejected) + ' ' + A.plural(run.checked - run.rejected, 'вопрос', 'вопроса', 'вопросов') + '</b><div class="xsmall muted">Новые вопросы отмечены «Новый», спорные — «Правка от Критика»' + (run.rejected ? ' · отбраковано ' + run.rejected : '') + '</div></div><button type="button" class="iconbtn iconbtn--plain" data-hide-run aria-label="Скрыть">' + ic('close', 14) + '</button></div>';
    if (run.status === 'cancelled') return '';
    var pct = run.total ? Math.round((run.written + run.checked) / (run.total * 2) * 100) : 5;
    return '<div class="banner banner--ai"><span class="banner__icon"><span class="spin"></span></span><div class="grow"><b class="small">Агенты составляют вопросы · ' + run.checked + ' из ' + run.total + '</b>' +
      '<div class="xsmall muted" style="margin:2px 0 8px">' + esc(run.stage || 'Готовимся') + '. Можно уйти со страницы — пришлём уведомление.</div><div class="bar"><i style="width:' + Math.max(5, pct) + '%"></i></div></div>' +
      '<button type="button" class="btn btn--xs" data-cancel-run>Остановить</button></div>';
  }
  var pollTimer;
  function poll() {
    clearTimeout(pollTimer);
    if (!run || ['done', 'failed', 'cancelled'].indexOf(run.status) >= 0) return;
    pollTimer = setTimeout(function () {
      A.api('GET', 'generation-runs/' + run.id, null, true).then(function (r) {
        var before = run.checked;
        run = r.run;
        if (run.checked !== before || ['done', 'failed', 'cancelled'].indexOf(run.status) >= 0) reload(); else renderMain();
        poll();
      }).catch(function () { poll(); });
    }, 2500);
  }
  function reload() {
    return A.api('GET', 'tests/' + T.id + '/bank', null, true).then(function (r) { Q = r.questions; T.count = Q.length; A.$('#t-count').textContent = Q.length; render(); });
  }

  /* ---------- Список ---------- */
  function row(q) {
    var badge = q.badge === 'critic' ? '<span class="chip chip--amber">Правка от Критика</span>' : q.badge === 'new' ? '<span class="chip chip--blue">Новый</span>' : '';
    return '<button type="button" class="qrow" data-open="' + esc(q.id) + '"><span class="qrow__n">' + q.n + '</span>' + A.typeIcon(q.type) +
      '<span class="grow"><span class="qrow__text' + (q.text ? '' : ' is-empty') + '">' + esc(q.text || 'Без текста') + '</span>' +
      '<span class="dmeta" style="margin-top:3px"><span>' + esc(A.TYPES[q.type].label) + '</span><span class="sep"></span><span>' + A.pts(q.points) + '</span><span class="sep"></span>' + A.diffDot(q.difficulty) + '</span></span>' +
      '<span class="qrow__side">' + badge + '</span></button>';
  }
  function renderMain() {
    var box = A.$('#main');
    if (!Q.length && !(run && ['queued', 'running'].indexOf(run.status) >= 0)) {
      box.innerHTML = banner() + '<div class="glass empty-hero" style="padding:40px 24px"><div class="empty-hero__icon">' + ic('doc', 32) + '</div><h2>В банке этого теста пока нет вопросов</h2>' +
        '<p>Выберите, как наполнить тест. Способы можно сочетать: например, сгенерировать основу по материалам и добавить пару своих вопросов.</p></div>' +
        '<div class="three mt">' +
          '<button type="button" class="addtile glass" style="border:1.5px solid var(--tsu-blue)" data-gen><span class="ticon ticon--lg" style="background:#0072BC;color:#fff">' + ic('sparkle', 20) + '</span><b>Сгенерировать по материалам</b><span>Загрузите материал — агенты составят и проверят вопросы за пару минут</span><span class="xsmall" style="color:var(--tsu-blue-dark);font-weight:700">Рекомендуем</span></button>' +
          '<a class="addtile glass" href="' + esc(T.urls.edit) + '" style="text-decoration:none"><span class="ticon ticon--lg" style="background:#E2F3EA;color:#1F6B45">' + ic('pencil', 20) + '</span><b>Написать вручную</b><span>Выберите тип вопроса и заполните его сами</span></a>' +
          '<button type="button" class="addtile glass" data-import><span class="ticon ticon--lg" style="background:#EFE8FB;color:#5B3BA8">' + ic('folder', 20) + '</span><b>Взять из других тестов</b><span>Скопируйте готовые вопросы из банков ваших тестов</span></button></div>';
      return;
    }
    var list = visible();
    var pending = Q.filter(function (q) { return q.status === 'pending'; }).length;
    box.innerHTML = '<div class="head" style="margin-bottom:14px;align-items:center"><h2 class="h2">Банк вопросов теста</h2><div class="head__end">' +
        (pending ? '<button type="button" class="btn btn--ghost btn--sm" data-approve>' + ic('check', 16, 2.4) + 'Одобрить все (' + pending + ')</button>' : '') +
        (locked ? '' : '<a class="btn" href="' + esc(T.urls.edit) + '">Изменить</a><button type="button" class="btn btn--primary" data-add>' + ic('plus', 16, 2.2) + 'Добавить</button>') + '</div></div>' +
      banner() +
      (T.adaptive ? '<div class="note note--info" style="margin-bottom:12px">' + A.icons.info + '<span>Адаптивная сложность. Для каждого из трёх уровней требуется по ' + T.adaptiveCount + ' ' + A.plural(T.adaptiveCount, 'вопросу', 'вопроса', 'вопросов') + ' соответствующей сложности.</span></div>' :
      T.individual && T.bankSize ? '<div class="note note--info" style="margin-bottom:12px">' + A.icons.info + '<span>Каждый студент получит ' + T.bankSize + ' ' + A.plural(T.bankSize, 'случайный вопрос', 'случайных вопроса', 'случайных вопросов') + ' из ' + Q.length + ' — поровну лёгких, средних и сложных.</span></div>' : '') +
      (locked ? '<div class="note note--warn" style="margin-bottom:12px">Тест уже проходили — вопросы можно поправить по тексту, но не добавить и не удалить.</div>' : '') +
      '<div class="glass qlist">' + (list.length ? list.map(row).join('') : '<p class="muted" style="padding:20px">Под фильтр ничего не подходит.</p>') + '</div>';
  }
  function render() { renderFilters(); renderMain(); }

  /* ---------- Карточка вопроса ---------- */
  function openCard(id, tab) {
    var q = Q.filter(function (x) { return x.id === id; })[0];
    if (!q) return;
    var ed, dirty = false, activeTab;
    var s = A.sheet({
      size: 'xl', title: null,
      body: '<div style="display:grid;grid-template-columns:200px minmax(0,1fr);min-height:520px;margin:-4px -22px -18px">' +
        '<div style="background:rgba(11,46,79,.035);padding:14px 10px;display:flex;flex-direction:column;gap:4px;border-radius:24px 0 0 24px">' +
          '<div class="tabs2" style="flex-direction:column;background:none;padding:0;gap:4px">' +
            '<button type="button" data-tab="edit" style="display:flex;align-items:center;gap:8px;text-align:left">' + ic('pencil', 16) + 'Вопрос</button>' +
            '<button type="button" data-tab="stats" style="display:flex;align-items:center;gap:8px;text-align:left">' + ic('analytics', 16) + 'Аналитика</button></div>' +
          '<span class="grow"></span>' +
          (locked || q.answered ? '' : '<button type="button" class="pop__item" style="color:var(--red-text)" data-delq>' + ic('trash', 16) + 'Удалить вопрос</button>') +
        '</div>' +
        '<div style="padding:18px 22px 18px;display:flex;flex-direction:column;min-width:0"><div class="row" style="margin-bottom:14px">' +
          '<span class="chip" style="background:' + A.TYPES[q.type].bg + ';color:' + A.TYPES[q.type].ink + ';height:30px;padding:0 12px">' + esc(A.TYPES[q.type].full) + '</span>' +
          (q.status === 'pending' ? '<span class="chip ' + (q.badge === 'critic' ? 'chip--amber' : 'chip--blue') + '">' + (q.badge === 'critic' ? 'Правка от Критика' : 'Новый') + '</span>' : '') +
          '<span class="grow"></span><button type="button" class="iconbtn" data-x aria-label="Закрыть">' + ic('close') + '</button></div>' +
          '<div class="grow" style="overflow-y:auto;max-height:calc(100vh - 230px);padding-right:4px"><div id="card-editor" hidden></div><div id="card-stats" hidden></div></div>' +
          '<div class="row" id="card-foot" style="justify-content:flex-end;margin-top:14px"></div></div></div>',
      init: function (sh) {
        sh.el.addEventListener('click', function (e) {
          var b = e.target.closest('[data-tab]');
          if (b) show(b.getAttribute('data-tab'));
          if (e.target.closest('#card-save')) save(true);
          if (e.target.closest('#card-approve')) { A.saveQ(q.id, { status: 'approved' }).then(function () { q.status = 'approved'; q.badge = null; sh.close(); reload(); A.toast('Вопрос одобрен'); }); }
          if (e.target.closest('#ins-go')) insight(e.target.closest('#ins-go'));
          if (e.target.closest('[data-delq]')) {
            A.confirm({ title: 'Удалить вопрос?', text: 'Вопрос уберётся из банка этого теста.', ok: 'Удалить', danger: true }).then(function (yes) {
              if (!yes) return;
              A.api('DELETE', 'tests/' + T.id + '/bank', { ids: [q.id] }).then(function () { sh.close(); reload(); A.toast('Вопрос удалён'); });
            });
          }
        });
      },
      onClose: function () { if (dirty && ed && !ed.error()) save(false); }
    });
    s.el.querySelector('.mx__body').style.padding = '4px 22px 18px';
    function show(which) {
      if (which === activeTab) return;
      activeTab = which;
      s.$$('[data-tab]').forEach(function (b) { b.classList.toggle('is-on', b.getAttribute('data-tab') === which); });
      var editorBody = s.$('#card-editor'), statsBody = s.$('#card-stats'), foot = s.$('#card-foot');
      editorBody.hidden = which !== 'edit';
      statsBody.hidden = which !== 'stats';
      if (which === 'edit') {
        if (!ed) ed = A.qeditor(editorBody, q, { onChange: function () { dirty = true; } });
        foot.innerHTML = (q.status === 'pending' ? '<button type="button" class="btn" id="card-approve">' + ic('check', 16, 2.4) + 'Одобрить как есть</button>' : '') +
          '<button type="button" class="btn btn--primary btn--lg" id="card-save">Сохранить</button>';
      } else {
        if (dirty && ed && !ed.error()) save(false);
        foot.innerHTML = '';
        statsBody.innerHTML = '<div class="row" style="justify-content:center;padding:40px"><span class="spin spin--dark"></span></div>';
        A.api('GET', 'questions/' + encodeURIComponent(q.id) + '/stats?test=' + encodeURIComponent(T.id), null, true).then(function (st) { statsBody.innerHTML = statsHtml(st); })
          .catch(function () { statsBody.innerHTML = '<p class="muted">Не удалось загрузить аналитику.</p>'; });
      }
    }
    function save(close) {
      if (!ed) return;
      var err = ed.error();
      if (err && close) { A.toast(err, true); return; }
      var payload = ed.get();
      if (q.status === 'pending') payload.status = 'approved';
      dirty = false;
      A.saveQ(q.id, payload).then(function () {
        if (close) { s.close(); A.toast('Вопрос сохранён'); }
        reload();
      }).catch(function () { dirty = true; });
    }
    function insight(btn) {
      btn.disabled = true; btn.innerHTML = '<span class="spin spin--dark"></span> Аналитик читает ответы…';
      A.api('POST', 'questions/' + encodeURIComponent(q.id) + '/insight?test=' + encodeURIComponent(T.id), {}).then(function (r) {
        s.$('#ins-box').innerHTML = esc(r.insight);
      }).catch(function () { btn.disabled = false; btn.textContent = 'Попробовать ещё'; });
    }
    function statsHtml(st) {
      if (!st.answered) return '<div class="empty-hero" style="padding:40px 10px"><div class="empty-hero__icon">' + ic('analytics', 30) + '</div><h2>Ответов пока нет</h2><p>Аналитика появится, когда студенты пройдут тест.</p></div>';
      var html = '<div class="three"><div class="kpi glass glass--solid" style="box-shadow:none"><div class="kpi__l">Ответили</div><div class="kpi__v">' + st.answered + '</div></div>' +
        '<div class="kpi glass glass--solid" style="box-shadow:none"><div class="kpi__l">Средний балл</div><div class="kpi__v">' + esc(st.avg) + '<small>из ' + st.max + '</small></div></div>' +
        '<div class="kpi glass glass--solid" style="box-shadow:none"><div class="kpi__l">Полный балл</div><div class="kpi__v">' + st.full + ' %</div></div></div>';
      html += '<div class="summary mt" style="display:flex;gap:12px;align-items:flex-start"><span class="summary__icon" style="font-size:11px;font-weight:700">Ан</span><div class="grow"><b class="small">Аналитик</b>' +
        '<div class="small" id="ins-box" style="margin-top:4px;line-height:1.5">' + (st.insight ? esc(st.insight) + (st.insightFresh ? '' : '<div class="mt-s"><button type="button" class="linkbtn" id="ins-go">Обновить по новым ответам</button></div>') : '<button type="button" class="btn btn--xs" id="ins-go">' + ic('sparkle', 14) + 'Разобрать ответы студентов</button>') + '</div></div></div>';
      if (st.criteria.length) {
        html += '<h3 class="h3 mt-l" style="font-size:14px">Средний балл по критериям</h3><div class="qed mt-s" style="gap:8px">' + st.criteria.map(function (c) {
          var tone = c.share >= .75 ? 'green' : c.share >= .45 ? 'amber' : 'red';
          return '<div class="row small"><span style="width:42%">' + esc(c.label) + '</span><span class="bar bar--' + tone + ' grow"><i style="width:' + Math.round(c.share * 100) + '%"></i></span><b style="width:72px;text-align:right">' + esc(c.avg) + ' из ' + c.max + '</b></div>';
        }).join('') + '</div>';
      }
      if (st.choices.length) {
        html += '<h3 class="h3 mt-l" style="font-size:14px">Что выбирали</h3><div class="qed mt-s" style="gap:8px">' + st.choices.map(function (c) {
          return '<div class="row small"><span style="width:50%">' + (c.correct ? '<b style="color:var(--green-text)">✓</b> ' : '') + esc(c.text) + '</span><span class="bar ' + (c.correct ? 'bar--green' : 'bar--red') + ' grow"><i style="width:' + c.share + '%"></i></span><b style="width:48px;text-align:right">' + c.share + ' %</b></div>';
        }).join('') + '</div>';
      }
      if (st.answers.length) {
        html += '<h3 class="h3 mt-l" style="font-size:14px">Ответы студентов</h3><div class="qed mt-s" style="gap:8px">' + st.answers.map(function (a) {
          return '<div class="row" style="align-items:flex-start;padding:12px;border-radius:14px;border:1px solid var(--border);background:#fff"><span class="ava ava--lg">' + esc(a.initials) + '</span>' +
            '<div class="grow"><b class="small">' + esc(a.name) + '</b><div class="small muted" style="margin-top:2px;white-space:pre-wrap">«' + esc(a.text) + '»</div></div><span class="score score--' + a.tone + '">' + esc(a.score) + ' из ' + a.max + '</span></div>';
        }).join('') + '</div>';
      }
      return html;
    }
    show(tab || 'edit');
  }

  /* ---------- Добавить ---------- */
  function addChooser() {
    var s = A.sheet({
      title: 'Добавить вопросы', size: 'lg',
      body: '<div class="three">' +
        '<button type="button" class="bigpick bigpick--ai" data-c="gen" style="min-height:150px;padding:18px"><span class="bigpick__icon" style="left:18px;top:18px;width:40px;height:40px">' + ic('sparkle', 20) + '</span><b style="font-size:16px">Сгенерировать</b><span>По материалам</span></button>' +
        '<a class="bigpick" href="' + esc(T.urls.edit) + '" style="min-height:150px;padding:18px"><span class="bigpick__icon" style="left:18px;top:18px;width:40px;height:40px">' + ic('pencil', 18) + '</span><b style="font-size:16px">Вручную</b><span>Свой вопрос</span></a>' +
        '<button type="button" class="bigpick" data-c="imp" style="min-height:150px;padding:18px"><span class="bigpick__icon" style="left:18px;top:18px;width:40px;height:40px;background:#FFF1DC;color:#8A5300">' + ic('folder', 18) + '</span><b style="font-size:16px">Из других тестов</b><span>Ваши прошлые вопросы</span></button></div>',
      init: function (sh) {
        sh.el.addEventListener('click', function (e) {
          var b = e.target.closest('[data-c]');
          if (!b) return;
          sh.close();
          if (b.getAttribute('data-c') === 'gen') generate(); else importer();
        });
      }
    });
    return s;
  }

  function generate() {
    var st = { count: 5, types: A.recall('ai.types', ['single', 'multiple', 'match', 'open']), diff: [], mats: [], open: false };
    var KIND = { PDF: ['#FDE8E6', '#A3201A'], PPTX: ['#FFF1DC', '#8A5300'], DOCX: ['#E1F2FB', '#005A94'], URL: ['#E2F3EA', '#1F6B45'] };
    var uid = 0;
    var s = A.sheet({
      title: 'Сгенерировать ещё', size: 'lg',
      body: '<div id="gen"></div>',
      foot: '<button type="button" class="btn btn--ghost" data-x>Отмена</button><button type="button" class="btn btn--primary btn--lg" id="gen-go"></button>',
      init: function (sh) {
        sh.el.addEventListener('click', function (e) {
          var b;
          if ((b = e.target.closest('[data-gt]'))) { var t = b.getAttribute('data-gt'), i = st.types.indexOf(t); if (i >= 0) { if (st.types.length > 1) st.types.splice(i, 1); } else st.types.push(t); draw(); }
          else if ((b = e.target.closest('[data-gd]'))) { var d = b.getAttribute('data-gd'), k = st.diff.indexOf(d); if (k >= 0) st.diff.splice(k, 1); else st.diff.push(d); draw(); }
          else if ((b = e.target.closest('[data-gs]'))) { st.count = Math.max(1, Math.min(60, st.count + Number(b.getAttribute('data-gs')))); draw(); }
          else if ((b = e.target.closest('[data-grm]'))) { var key = +b.getAttribute('data-grm'); st.mats = st.mats.filter(function (m) { return m.key !== key; }); draw(); }
          else if ((b = e.target.closest('[data-gm]'))) { var id = +b.getAttribute('data-gm'), lib = (st.lib || []).filter(function (m) { return m.id === id; })[0]; if (lib && !st.mats.some(function (m) { return m.id === id; })) st.mats.push(Object.assign({ key: ++uid }, lib)); draw(); }
          else if (e.target.closest('#gen-more')) { st.open = !st.open; draw(); }
          else if (e.target.closest('#gen-go')) go();
        });
        sh.el.addEventListener('change', function (e) {
          if (e.target.id === 'gen-file') upload(e.target.files);
        });
        sh.el.addEventListener('input', function (e) { if (e.target.id === 'gen-notes') st.notes = e.target.value; });
        sh.el.addEventListener('dragover', function (e) { if (e.target.closest('#gen-drop')) e.preventDefault(); });
        sh.el.addEventListener('drop', function (e) { if (e.target.closest('#gen-drop')) { e.preventDefault(); upload(e.dataTransfer.files); } });
      }
    });
    A.api('GET', 'materials', null, true).then(function (list) { st.lib = list.filter(function (m) { return m.hasText; }).slice(0, 12); draw(); });
    function upload(files) {
      Array.prototype.forEach.call(files, function (file) {
        var m = { key: ++uid, title: file.name.replace(/\.[^.]+$/, ''), kind: (file.name.split('.').pop() || '').toUpperCase(), uploading: true };
        st.mats.push(m);
        var fd = new FormData(); fd.append('file', file);
        A.api('POST', 'materials', fd).then(function (r) { Object.assign(m, r, { uploading: false }); draw(); }).catch(function () { st.mats = st.mats.filter(function (x) { return x !== m; }); draw(); });
      });
      draw();
    }
    function draw() {
      var notes = s.$('#gen-notes');
      if (notes) st.notes = notes.value;
      var unused = (st.lib || []).filter(function (m) { return !st.mats.some(function (x) { return x.id === m.id; }); });
      s.$('#gen').innerHTML = '<textarea class="textarea" id="gen-notes" rows="3" placeholder="Что важно проверить. Например: больше практики на ЗНФ — дана таблица, найдите транзитивные зависимости">' + esc(st.notes || '') + '</textarea>' +
        '<div id="gen-drop" style="margin-top:12px;padding:12px;border-radius:16px;border:1.5px dashed rgba(0,114,188,.35);background:rgba(225,242,251,.3)"><div class="row" style="flex-wrap:wrap;gap:8px">' +
          st.mats.map(function (m) {
            var k = KIND[m.kind] || ['rgba(11,46,79,.07)', '#3D4250'];
            return '<span class="row" style="gap:8px;padding:8px 8px 8px 10px;border-radius:12px;background:#fff;box-shadow:var(--shadow);max-width:240px"><span class="mat__kind" style="background:' + k[0] + ';color:' + k[1] + '">' + esc(m.kind) + '</span>' +
              '<span class="grow" style="min-width:0"><b class="xsmall" style="display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + esc(m.title) + '</b><span class="xsmall muted">' + (m.uploading ? 'загружаем…' : esc(m.size || '')) + '</span></span>' +
              '<button type="button" class="mat__x" style="position:static" data-grm="' + m.key + '" aria-label="Убрать">' + ic('close', 12) + '</button></span>';
          }).join('') +
          '<label class="btn btn--soft btn--sm" style="cursor:pointer">' + ic('plus', 16) + 'Добавить файл<input type="file" id="gen-file" hidden multiple accept=".pdf,.docx,.doc,.rtf,.pptx,.ppt,.odt,.odp,.txt,.md"></label><span class="xsmall muted">или перетащите сюда</span></div>' +
          (unused.length ? '<div class="xsmall muted" style="margin-top:10px">Загруженные раньше: ' + unused.map(function (m) { return '<button type="button" class="pill" style="padding:3px 9px;margin:2px" data-gm="' + m.id + '">+ ' + esc(m.title) + '</button>'; }).join('') + '</div>' : '') + '</div>' +
        '<div class="row" style="gap:14px"><span class="small" style="font-weight:600">Сколько вопросов</span><span class="stepper"><button type="button" data-gs="-1" aria-label="Меньше">−</button><input type="number" value="' + st.count + '" readonly aria-label="Сколько вопросов"><button type="button" data-gs="1" aria-label="Больше">+</button></span></div>' +
        '<div style="padding:12px 14px;border-radius:16px;background:rgba(11,46,79,.04)"><button type="button" class="disclose" id="gen-more" aria-expanded="' + st.open + '" style="width:100%;justify-content:space-between;color:var(--text)">Детально' + ic('chev', 14, 2.4) + '</button>' +
          (st.open ? '<div class="row mt" style="align-items:flex-start"><span class="small muted" style="width:90px;padding-top:6px">Типы</span><div class="pills grow">' + A.TYPE_ORDER.map(function (t) {
            var on = st.types.indexOf(t) >= 0;
            return '<button type="button" class="pill' + (on ? ' is-on' : '') + '" data-gt="' + t + '" aria-pressed="' + on + '">' + esc(A.TYPES[t].label) + (on ? ' ×' : '') + '</button>';
          }).join('') + '</div></div><div class="row mt-s"><span class="small muted" style="width:90px">Сложность</span><div class="pills grow">' + ['easy', 'medium', 'hard'].map(function (d, i) {
            var on = st.diff.indexOf(d) >= 0;
            return '<button type="button" class="pill' + (on ? ' is-on' : '') + '" data-gd="' + d + '" aria-pressed="' + on + '">' + ['Лёгкие', 'Средние', 'Сложные'][i] + (on ? ' ×' : '') + '</button>';
          }).join('') + '</div></div>' : '') + '</div>';
      s.$('#gen-go').innerHTML = ic('sparkle') + 'Сгенерировать ' + st.count + ' ' + A.plural(st.count, 'вопрос', 'вопроса', 'вопросов');
    }
    function go() {
      if (st.mats.some(function (m) { return m.uploading; })) { A.toast('Подождите, файл ещё загружается'); return; }
      var ids = st.mats.filter(function (m) { return m.id; }).map(function (m) { return m.id; });
      if (!ids.length) { A.toast('Добавьте хотя бы один материал', true); return; }
      var b = s.$('#gen-go'); b.disabled = true;
      A.api('POST', 'tests/' + T.id + '/generate', { material_ids: ids, count: st.count, types: st.types, difficulty: st.diff, notes: (st.notes || '').trim() || null })
        .then(function (r) { run = r.run; s.close(); renderMain(); poll(); })
        .catch(function () { b.disabled = false; });
    }
    draw();
  }

  function importer() {
    var tests = [], cur = null, picked = {}, query = '';
    var s = A.sheet({
      title: 'Из других тестов', size: 'xl',
      body: '<label class="searchbox" style="margin-top:-6px">' + ic('search', 15) + '<input type="search" id="imp-q" placeholder="Поиск во всех тестах" style="box-shadow:none;background:rgba(11,46,79,.04)"></label><div class="finder" id="imp"><div class="row" style="padding:40px;justify-content:center;grid-column:span 2"><span class="spin spin--dark"></span></div></div>',
      foot: '<span class="grow" id="imp-n"></span><button type="button" class="btn btn--ghost" data-x>Отмена</button><button type="button" class="btn btn--primary btn--lg" id="imp-go">Готово</button>',
      init: function (sh) {
        sh.el.addEventListener('click', function (e) {
          var b;
          if ((b = e.target.closest('[data-it]'))) { cur = b.getAttribute('data-it'); draw(); }
          else if (e.target.closest('#imp-all')) {
            var qs = shown(), all = qs.filter(function (q) { return !q.inTest; }).every(function (q) { return picked[q.id]; });
            qs.forEach(function (q) { if (!q.inTest) { if (all) delete picked[q.id]; else picked[q.id] = true; } });
            draw();
          } else if (e.target.closest('#imp-go')) go();
        });
        sh.el.addEventListener('change', function (e) {
          var id = e.target.getAttribute('data-iq');
          if (id) { if (e.target.checked) picked[id] = true; else delete picked[id]; drawCount(); drawSide(); }
        });
        sh.el.addEventListener('input', function (e) { if (e.target.id === 'imp-q') { query = e.target.value.trim().toLowerCase(); draw(); } });
      }
    });
    A.api('GET', 'tests/' + T.id + '/bank/library').then(function (r) {
      tests = r.tests; cur = tests.length ? tests[0].id : null; draw();
    }).catch(function () { s.close(); });
    function shown() {
      if (query) return tests.reduce(function (acc, t) { return acc.concat(t.questions.filter(function (q) { return q.text.toLowerCase().indexOf(query) >= 0; })); }, []);
      var t = tests.filter(function (x) { return x.id === cur; })[0];
      return t ? t.questions : [];
    }
    function drawSide() {
      var side = s.$('#imp-side');
      if (side) side.innerHTML = '<div class="h3" style="padding:8px 10px;font-size:14px">Мои тесты</div>' + tests.map(function (t) {
        var n = t.questions.filter(function (q) { return picked[q.id]; }).length;
        return '<button type="button" data-it="' + esc(t.id) + '" class="' + (t.id === cur && !query ? 'is-on' : '') + '">' + ic('doc', 16) + '<span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + esc(t.title) + '</span>' + (n ? '<span class="chip chip--blue" style="margin-left:auto;background:var(--tsu-blue);color:#fff;height:20px">+' + n + '</span>' : '') + '</button>';
      }).join('');
    }
    function drawCount() {
      var n = Object.keys(picked).length;
      s.$('#imp-n').textContent = n ? '+' + n + ' ' + A.plural(n, 'вопрос', 'вопроса', 'вопросов') : '';
    }
    function draw() {
      var box = s.$('#imp');
      if (!tests.length) { box.innerHTML = '<div style="grid-column:span 2" class="empty-hero"><h2>Других тестов с вопросами пока нет</h2><p>Когда у вас появятся другие тесты, их вопросы можно будет копировать сюда.</p></div>'; return; }
      var t = tests.filter(function (x) { return x.id === cur; })[0];
      var qs = shown();
      box.innerHTML = '<div class="finder__side" id="imp-side"></div><div class="finder__main"><div class="row" style="padding:12px 14px;justify-content:space-between"><b class="small">' + (query ? 'Найдено: ' + qs.length : esc(t ? t.title : '')) + '</b><button type="button" class="linkbtn" id="imp-all">Выбрать все</button></div>' +
        qs.map(function (q) {
          return '<label class="frow' + (q.inTest ? ' is-dis' : '') + '"><input type="checkbox" data-iq="' + esc(q.id) + '"' + (picked[q.id] ? ' checked' : '') + (q.inTest ? ' disabled' : '') + '>' +
            '<span class="grow"><span class="small" style="font-weight:500;display:block">' + esc(q.text) + '</span><span class="xsmall muted">' + esc(q.meta) + '</span></span>' + (q.inTest ? '<span class="chip chip--gray">В тесте</span>' : '') + '</label>';
        }).join('') + '</div>';
      drawSide(); drawCount();
    }
    function go() {
      var ids = Object.keys(picked);
      if (!ids.length) { s.close(); return; }
      var b = s.$('#imp-go'); b.disabled = true;
      A.api('POST', 'tests/' + T.id + '/bank/import', { ids: ids }).then(function (r) {
        s.close(); Q = r.questions; A.$('#t-count').textContent = Q.length; render();
        A.toast('Добавлено ' + r.added + ' ' + A.plural(r.added, 'вопрос', 'вопроса', 'вопросов'));
      }).catch(function () { b.disabled = false; });
    }
  }

  /* ---------- События ---------- */
  document.addEventListener('click', function (e) {
    var b;
    if ((b = e.target.closest('[data-open]'))) openCard(b.getAttribute('data-open'));
    else if ((b = e.target.closest('[data-ft]'))) { var t = b.getAttribute('data-ft'), i = f.types.indexOf(t); if (i >= 0) f.types.splice(i, 1); else f.types.push(t); A.keepFocus(render); }
    else if ((b = e.target.closest('[data-fd]'))) { var d = b.getAttribute('data-fd'), k = f.diff.indexOf(d); if (k >= 0) f.diff.splice(k, 1); else f.diff.push(d); A.keepFocus(render); }
    else if (e.target.closest('[data-reset]')) { f = { q: '', types: [], diff: [] }; render(); }
    else if (e.target.closest('[data-add]')) addChooser();
    else if (e.target.closest('[data-gen]')) generate();
    else if (e.target.closest('[data-import]')) importer();
    else if (e.target.closest('[data-approve]')) A.api('POST', 'tests/' + T.id + '/bank/approve', {}).then(function (r) { Q = r.questions; render(); A.toast('Все вопросы одобрены'); });
    else if (e.target.closest('[data-hide-run]')) { run = null; renderMain(); }
    else if (e.target.closest('[data-cancel-run]')) A.api('POST', 'generation-runs/' + run.id + '/cancel', {}).then(function () { run.status = 'cancelled'; reload(); A.toast('Генерация остановлена'); });
  });
  document.addEventListener('input', function (e) {
    if (e.target.id !== 'fq') return;
    f.q = e.target.value.trim();
    renderMain();
    var r = A.$('[data-reset]'); if (r) r.hidden = !(f.q || f.types.length || f.diff.length);
  });

  document.addEventListener('test-settings-changed', function (e) {
    Object.assign(T, e.detail.test);
    render();
  });
  render();
  poll();
  if (A.param('add')) addChooser();
  else if (A.param('publish') && T.status === 'draft') A.publish(T);
  else if (A.param('q')) openCard(A.param('q'), A.param('tab'));
})();
