/* Журнал: баллы групп по тестам, фильтры, копирование балла и перенос в Модеус в два шага.
   API Модеуса нет: баллы копируются столбцом или выгружаются файлом Excel / CSV. */
(function () {
  var A = window.App, M = A.M, esc = A.esc, ic = A.ic;
  var G = M.groups, TS = M.tests;
  var sel = {
    groups: A.recall('j.groups', null) || G.map(function (g) { return g.id; }),
    tests: A.recall('j.tests', null) || TS.map(function (t) { return t.id; }),
    closed: A.recall('j.closed', []), gq: ''
  };
  // Новые группы и тесты, появившиеся после прошлого визита, показываем сразу
  var known = A.recall('j.known', { g: [], t: [] });
  G.forEach(function (g) { if (known.g.indexOf(g.id) < 0 && sel.groups.indexOf(g.id) < 0) sel.groups.push(g.id); });
  TS.forEach(function (t) { if (known.t.indexOf(t.id) < 0 && sel.tests.indexOf(t.id) < 0) sel.tests.push(t.id); });
  A.remember('j.known', { g: G.map(function (g) { return g.id; }), t: TS.map(function (t) { return t.id; }) });

  function n(v) { return Number(String(v).replace(',', '.')) || 0; }
  function fmt(v) { v = Math.round(v * 10) / 10; return String(v).replace('.', ','); }
  function tone(p) { return p >= 85 ? 'green' : p >= 70 ? 'blue' : p >= 50 ? 'amber' : 'red'; }
  function save() { A.remember('j.groups', sel.groups); A.remember('j.tests', sel.tests); A.remember('j.closed', sel.closed); }
  function tests() { return TS.filter(function (t) { return sel.tests.indexOf(t.id) >= 0; }); }
  function groups() { return G.filter(function (g) { return sel.groups.indexOf(g.id) >= 0; }); }

  function cell(c, extra) {
    if (!c) return '<span class="cell"><span class="score score--none">—</span><span style="width:22px"></span></span>';
    if (c.adaptive) {
      var label = c.score != null ? c.score + ' из 100' : '';
      if (c.label) label += (label ? ' · ' : '') + c.label;
      return '<span class="cell"><a class="score score--' + c.tone + '" href="' + esc(c.url) + '">' + esc(label) + '</a>' +
        (c.points != null ? '<small>' + esc(c.points) + ' б. в курс</small>' : '') +
        (c.final && c.points != null ? '<button type="button" class="copyb" data-copy-text="' + esc(c.points) + '" data-copy-done="Балл скопирован" aria-label="Скопировать вклад в курс">' + ic('copy', 13) + '</button>' : '') + '</span>';
    }
    var cls = 'score score--' + c.tone + (extra ? ' score--final' : '');
    return '<span class="cell">' + (c.url ? '<a class="' + cls + '" href="' + esc(c.url) + '" title="' + (c.final ? 'Открыть ответы' : 'Развёрнутые ответы ещё проверяются') + '">' + esc(c.points) + '</a>' : '<span class="' + cls + '">' + esc(c.points) + '</span>') +
      (c.final ? '<button type="button" class="copyb" data-copy-text="' + esc(c.points) + '" data-copy-done="Балл скопирован" aria-label="Скопировать балл">' + ic('copy', 13) + '</button>' : '<span style="width:22px" title="Балл предварительный"></span>') + '</span>';
  }

  function filters() {
    var q = sel.gq.toLowerCase();
    var gl = G.filter(function (g) { return !q || g.name.toLowerCase().indexOf(q) >= 0; });
    var allG = G.length && sel.groups.length === G.length, allT = TS.length && sel.tests.length === TS.length;
    return '<aside class="glass jfilter"><div class="row" style="justify-content:space-between"><b class="small row gap-s">' + ic('filter', 15) + 'Фильтры</b><button type="button" class="linkbtn" data-jreset>Сбросить</button></div>' +
      '<div class="sect">Группы <a class="btn btn--xs" href="/teacher/journal/groups" style="min-height:28px;font-size:12px;text-transform:none;letter-spacing:0">' + ic('pencil', 12) + 'Изменить</a></div>' +
      (G.length > 6 ? '<label class="searchbox">' + ic('search', 14) + '<input type="search" id="gq" placeholder="Найти группу" value="' + esc(sel.gq) + '" style="box-shadow:none;min-height:34px"></label>' : '') +
      (G.length ? '<label class="cbrow muted">Выбрать все<input type="checkbox" data-jall="g"' + (allG ? ' checked' : '') + '></label>' : '<p class="hint">Групп пока нет.</p>') +
      gl.map(function (g) { var on = sel.groups.indexOf(g.id) >= 0; return '<label class="cbrow' + (on ? ' is-on' : '') + '">' + esc(g.name) + '<span class="n">' + g.students.length + '</span><input type="checkbox" data-jg="' + g.id + '"' + (on ? ' checked' : '') + '></label>'; }).join('') +
      '<div class="sect" style="border-top:1px solid var(--divider);padding-top:12px">Тесты</div>' +
      (TS.length ? '<label class="cbrow muted">Выбрать все<input type="checkbox" data-jall="t"' + (allT ? ' checked' : '') + '></label>' : '<p class="hint">Опубликованных тестов с оценкой пока нет.</p>') +
      TS.map(function (t) { var on = sel.tests.indexOf(t.id) >= 0; return '<label class="cbrow' + (on ? ' is-on' : '') + '">' + esc(t.title) + '<span class="n">' + esc(t.max) + ' б.</span><input type="checkbox" data-jt="' + esc(t.id) + '"' + (on ? ' checked' : '') + '></label>'; }).join('') +
      '</aside>';
  }

  function table() {
    var ts = tests(), gs = groups();
    if (!G.length) return '<div class="glass empty-hero"><div class="empty-hero__icon">' + ic('users', 30) + '</div><h2>Создайте первую группу</h2><p>Добавьте студентов по почте или раздайте код группы — их баллы появятся здесь.</p><div class="row"><a class="btn btn--primary" href="/teacher/journal/groups">' + ic('plus', 16) + 'Создать группу</a></div></div>';
    if (!gs.length || !ts.length) return '<div class="glass empty-hero"><h2>Выберите группы и тесты</h2><p>Отметьте слева, что показать в журнале.</p></div>';
    var maxTotal = ts.reduce(function (s, t) { return s + n(t.max); }, 0);
    var head = '<tr><th>Студент</th>' + ts.map(function (t) { return '<th>' + esc(t.title) + '<small>макс. ' + esc(t.max) + ' б.</small></th>'; }).join('') +
      (ts.length > 1 ? '<th>Итого за курс<small>макс. ' + fmt(maxTotal) + ' б.</small></th>' : '') + '</tr>';
    var body = gs.map(function (g) {
      var open = sel.closed.indexOf(g.id) < 0;
      var gtests = ts.filter(function (t) { return t.groups.indexOf(g.id) >= 0; });
      return '<tr class="jgroup"><td colspan="' + (ts.length + (ts.length > 1 ? 2 : 1)) + '"><div class="row" style="justify-content:space-between">' +
        '<button type="button" class="tog" data-jtog="' + g.id + '" aria-expanded="' + open + '">' + ic('chev', 14, 2.4) + esc(g.name) + ' · ' + g.students.length + ' ' + A.plural(g.students.length, 'студент', 'студента', 'студентов') + '</button>' +
        '<button type="button" class="linkbtn" data-jtog="' + g.id + '">' + (open ? 'Свернуть' : 'Развернуть') + '</button></div></td></tr>' +
        (open ? (g.students.length ? g.students.map(function (s) {
          var sum = 0, any = false, final = true;
          var cells = ts.map(function (t) {
            var c = s.cells[t.id];
            if (c) { if (c.points != null) { sum += n(c.points); any = true; } final = final && c.final; }
            return '<td>' + (gtests.indexOf(t) < 0 && !c ? '<span class="xsmall muted">не назначен</span>' : cell(c)) + '</td>';
          }).join('');
          var total = ts.length > 1 ? '<td>' + (any ? cell({ points: fmt(sum), tone: tone(maxTotal ? sum / maxTotal * 100 : 0), final: final }, final) : cell(null)) + '</td>' : '';
          return '<tr><td><span class="jname' + (s.pending ? ' is-pending' : '') + '" title="' + (s.pending ? 'Ещё не активировал приглашение' : '') + '"><span class="ava">' + esc(s.initials) + '</span>' + esc(s.name) + '</span></td>' + cells + total + '</tr>';
        }).join('') : '<tr><td colspan="' + (ts.length + 2) + '" class="muted small" style="padding:14px 16px">В группе пока нет студентов. <a href="/teacher/journal/groups">Добавить</a></td></tr>') : '');
    }).join('');
    return '<div class="glass jtable-wrap"><table class="jtable"><thead>' + head + '</thead><tbody>' + body + '</tbody></table></div>';
  }

  function render() {
    A.$('#app').innerHTML = '<div class="row" style="justify-content:space-between;margin:-8px 0 16px;flex-wrap:wrap;gap:12px">' +
      '<button type="button" class="btn btn--primary btn--lg" data-modeus' + (G.length && TS.length ? '' : ' disabled') + '>' + ic('exportIn', 18) + 'Перенос в Модеус</button>' +
      '<span class="jlegend2"><span class="row gap-s">' + ic('copy', 13) + 'скопировать балл</span><span class="row gap-s"><span class="score score--none" style="min-width:18px;height:14px;padding:0"></span>не сдавал</span><span class="row gap-s"><span class="ava" style="width:16px;height:16px;opacity:.5"></span>не вошёл по приглашению</span></span></div>' +
      '<div class="jlayout">' + filters() + table() + '</div>';
  }

  var app = A.$('#app');
  app.addEventListener('change', function (e) {
    var el = e.target, v;
    if ((v = el.getAttribute('data-jg'))) toggle(sel.groups, +v, el.checked);
    else if ((v = el.getAttribute('data-jt'))) toggle(sel.tests, v, el.checked);
    else if ((v = el.getAttribute('data-jall'))) {
      if (v === 'g') sel.groups = el.checked ? G.map(function (g) { return g.id; }) : [];
      else sel.tests = el.checked ? TS.map(function (t) { return t.id; }) : [];
    } else return;
    save(); A.keepFocus(render);
  });
  function toggle(list, v, on) { var i = list.indexOf(v); if (on && i < 0) list.push(v); if (!on && i >= 0) list.splice(i, 1); }
  app.addEventListener('input', function (e) { if (e.target.id === 'gq') { sel.gq = e.target.value; render(); var q = A.$('#gq'); q.focus(); q.setSelectionRange(q.value.length, q.value.length); } });
  app.addEventListener('click', function (e) {
    var b;
    if ((b = e.target.closest('[data-jtog]'))) { var id = +b.getAttribute('data-jtog'); toggle(sel.closed, id, sel.closed.indexOf(id) < 0); save(); A.keepFocus(render); }
    else if (e.target.closest('[data-jreset]')) { sel.groups = G.map(function (g) { return g.id; }); sel.tests = TS.map(function (t) { return t.id; }); sel.closed = []; sel.gq = ''; save(); render(); }
    else if (e.target.closest('[data-modeus]')) modeus();
  });

  /* ---------- Перенос в Модеус: шаг 1 — что переносим ---------- */
  function modeus(preTests) {
    var pick = {
      groups: preTests ? G.filter(function (g) { return TS.some(function (t) { return preTests.indexOf(t.id) >= 0 && t.groups.indexOf(g.id) >= 0; }); }).map(function (g) { return g.id; }) : groups().map(function (g) { return g.id; }),
      tests: preTests || tests().map(function (t) { return t.id; })
    };
    var s = A.sheet({
      title: 'Перенос в Модеус', size: 'md', body: '<div id="m1"></div>',
      foot: '<span class="grow" id="m1-sum"></span><button type="button" class="btn btn--ghost" data-x>Отмена</button><button type="button" class="btn btn--primary btn--lg" id="m1-go">Показать баллы →</button>',
      init: function (sh) {
        sh.el.addEventListener('click', function (e) {
          var b;
          if ((b = e.target.closest('[data-mg-rm]'))) toggle(pick.groups, +b.getAttribute('data-mg-rm'), false);
          else if ((b = e.target.closest('[data-mg-add]'))) toggle(pick.groups, +b.getAttribute('data-mg-add'), true);
          else if ((b = e.target.closest('[data-mt-rm]'))) toggle(pick.tests, b.getAttribute('data-mt-rm'), false);
          else if ((b = e.target.closest('[data-mt-add]'))) toggle(pick.tests, b.getAttribute('data-mt-add'), true);
          else if (e.target.closest('#m1-go')) { if (pick.groups.length && pick.tests.length) { sh.close(); result(pick); } return; }
          else return;
          draw();
        });
      }
    });
    function chips(list, all, label, rm, add, meta) {
      var rest = all.filter(function (x) { return list.indexOf(x.id) < 0; });
      return '<div><span class="lbl2">' + label + '</span><div class="gchips">' + all.filter(function (x) { return list.indexOf(x.id) >= 0; }).map(function (x) {
        return '<span class="gchip">' + esc(x.name || x.title) + ' <small>' + meta(x) + '</small><button type="button" ' + rm + '="' + esc(x.id) + '" aria-label="Убрать">' + ic('close', 12) + '</button></span>';
      }).join('') + (rest.length ? '<div class="menu"><button type="button" class="addchip" data-menu aria-haspopup="menu" aria-expanded="false">' + ic('plus', 14) + 'Добавить</button><div class="menu__list" role="menu" hidden>' +
        rest.map(function (x) { return '<button type="button" role="menuitem" class="menu__item" ' + add + '="' + esc(x.id) + '">' + esc(x.name || x.title) + '</button>'; }).join('') + '</div></div>' : '') + '</div></div>';
    }
    function draw() {
      var studs = G.filter(function (g) { return pick.groups.indexOf(g.id) >= 0; }).reduce(function (s, g) { return s + g.students.length; }, 0);
      s.$('#m1').innerHTML = chips(pick.groups, G, 'Группы', 'data-mg-rm', 'data-mg-add', function (g) { return g.students.length + ' ' + A.plural(g.students.length, 'студент', 'студента', 'студентов'); }) +
        '<div style="height:14px"></div>' + chips(pick.tests, TS, 'Тесты', 'data-mt-rm', 'data-mt-add', function (t) { return t.max + ' б.'; });
      s.$('#m1-sum').textContent = pick.groups.length + ' ' + A.plural(pick.groups.length, 'группа', 'группы', 'групп') + ' · ' + pick.tests.length + ' ' + A.plural(pick.tests.length, 'тест', 'теста', 'тестов') + ' · ' + studs + ' ' + A.plural(studs, 'студент', 'студента', 'студентов');
      s.$('#m1-go').disabled = !pick.groups.length || !pick.tests.length;
    }
    draw();
  }

  /* ---------- Шаг 2 — баллы для Модеуса ---------- */
  function result(pick) {
    var gs = G.filter(function (g) { return pick.groups.indexOf(g.id) >= 0; });
    var ts = TS.filter(function (t) { return pick.tests.indexOf(t.id) >= 0; });
    var cur = gs[0].id;
    var pending = gs.some(function (g) {
      return g.students.some(function (st) {
        return ts.some(function (t) { var c = st.cells[t.id]; return c && !c.final; });
      });
    });
    var disabled = pending ? ' disabled' : '';
    var s = A.sheet({
      size: 'xl', title: null, body: '<div id="m2"></div>',
      foot: '<span class="grow">' + (pending ? 'По выбранным группам и тестам ещё есть предварительные баллы. Дождитесь завершения проверки.' : 'Вставьте баллы в ведомость Модеуса столбцом или загрузите файл. «Готово» отметит тесты как перенесённые.') + '</span><button type="button" class="btn btn--dark btn--lg" id="m2-done"' + disabled + '>Готово</button>',
      init: function (sh) {
        sh.el.addEventListener('click', function (e) {
          var b;
          if ((b = e.target.closest('[data-mtab]'))) { cur = +b.getAttribute('data-mtab'); draw(); }
          else if (e.target.closest('#m2-back')) { sh.close(); modeus(pick.tests); }
          else if ((b = e.target.closest('[data-col]'))) copy(column(b.getAttribute('data-col')), 'Столбец скопирован — вставьте его в Модеус');
          else if (e.target.closest('#m2-all')) copy(all(), 'Таблица скопирована');
          else if ((b = e.target.closest('[data-file]'))) {
            var q = 'format=' + b.getAttribute('data-file') + pick.groups.map(function (g) { return '&groups[]=' + g; }).join('') + pick.tests.map(function (t) { return '&tests[]=' + encodeURIComponent(t); }).join('');
            location.href = '/api/journal/export?' + q;
          } else if (e.target.closest('#m2-done')) {
            var snapshots = {};
            ts.filter(function (t) { return t.adaptive; }).forEach(function (t) { snapshots[t.id] = t.transferSnapshots; });
            A.api('POST', 'journal/transferred', { groups: pick.groups, tests: pick.tests, snapshots: snapshots }).then(function (r) {
              ts.forEach(function (t) { if (r.transferred[t.id]) t.transferred = r.transferred[t.id]; });
              sh.close();
              A.toast('Отмечено: баллы перенесены в Модеус');
            });
          }
        });
      }
    });
    s.el.querySelector('.mx__body').style.padding = '0';
    function group() { return gs.filter(function (g) { return g.id === cur; })[0]; }
    function column(tid) { return group().students.map(function (st) { var c = st.cells[tid]; return c ? c.points : ''; }).join('\n'); }
    function spreadsheetLabel(value) {
      var label = String(value).replace(/[\t\r\n]/g, ' ');
      return /^\s*[=+@\-＝＋＠－]/u.test(label) ? "'" + label : label;
    }
    function all() {
      return ['ФИО'].concat(ts.map(function (t) { return spreadsheetLabel(t.title); })).join('\t') + '\n' +
        group().students.map(function (st) { return [spreadsheetLabel(st.name)].concat(ts.map(function (t) { var c = st.cells[t.id]; return c ? c.points : ''; })).join('\t'); }).join('\n');
    }
    function copy(text, done) { A.copyText(text).then(function () { A.toast(done); }, function () { A.toast('Не удалось скопировать', true); }); }
    function draw() {
      var g = group();
      s.$('#m2').innerHTML = '<div class="row" style="padding:18px 22px 14px;border-bottom:1px solid var(--divider);flex-wrap:wrap">' +
          '<button type="button" class="iconbtn" id="m2-back" aria-label="Назад">' + ic('back', 16) + '</button><h2 class="h2 grow" style="font-size:20px">Баллы для Модеус</h2>' +
          '<button type="button" class="btn btn--primary" id="m2-all"' + disabled + '>' + ic('copy', 16) + 'Скопировать всё</button>' +
          '<button type="button" class="btn" data-file="xlsx"' + disabled + '>' + ic('download', 16) + 'Excel</button><button type="button" class="btn" data-file="csv"' + disabled + '>' + ic('download', 16) + 'CSV</button></div>' +
        '<div class="row" style="padding:12px 22px;gap:6px;flex-wrap:wrap">' + gs.map(function (x) {
          return '<button type="button" class="pill' + (x.id === cur ? ' is-on' : '') + '" data-mtab="' + x.id + '" style="padding:8px 12px">' + esc(x.name) + ' · ' + x.students.length + '</button>';
        }).join('') + '</div>' +
        '<div style="overflow:auto;max-height:56vh"><table class="jtable"><thead><tr><th style="vertical-align:bottom">ФИО</th>' + ts.map(function (t) {
          return '<th>' + esc(t.title) + ' · ' + esc(t.max) + ' б.' + (t.transferred && t.transferred[String(cur)] ? '<small style="color:var(--green-text)">перенесено ' + esc(t.transferred[String(cur)]) + '</small>' : '') +
            '<div style="margin-top:6px"><button type="button" class="btn btn--xs btn--soft" style="min-height:26px;font-size:11px" data-col="' + esc(t.id) + '"' + disabled + '>' + ic('copy', 12) + 'Столбец</button></div></th>';
        }).join('') + '</tr></thead><tbody>' +
        g.students.map(function (st) { return '<tr><td style="font-weight:600">' + esc(st.name) + '</td>' + ts.map(function (t) { return '<td>' + cell(st.cells[t.id]) + '</td>'; }).join('') + '</tr>'; }).join('') +
        (g.students.length ? '' : '<tr><td colspan="9" class="muted small">В группе нет студентов</td></tr>') + '</tbody></table></div>';
    }
    draw();
  }

  render();
  var pre = A.param('export');
  if (pre && TS.some(function (t) { return t.id === pre; })) modeus([pre]);
})();
