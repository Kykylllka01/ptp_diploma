/* Страница теста → «Аналитика»: сколько сдали, средний балл и время, студенты, распределение, трудные вопросы. */
(function () {
  var A = window.App, M = A.M, esc = A.esc, ic = A.ic;
  var T = M.test, S = M.analytics;
  var filter = 'all', openHard = 0;

  function students() {
    var list = S.students.filter(function (s) { return filter === 'all' || (filter === 'done' ? s.state === 'done' : s.state !== 'done'); });
    var done = S.students.filter(function (s) { return s.state === 'done'; }).length;
    return '<div class="glass" style="overflow:hidden"><div class="row" style="padding:14px 14px 12px;justify-content:space-between;flex-wrap:wrap"><h2 class="h3">Студенты</h2>' +
      '<div class="tabs2">' + [['all', 'Все ' + S.students.length], ['done', 'Сдали ' + done], ['none', 'Не сдали ' + (S.students.length - done)]].map(function (o) {
        return '<button type="button" data-sf="' + o[0] + '" class="' + (filter === o[0] ? 'is-on' : '') + '">' + o[1] + '</button>';
      }).join('') + '</div></div>' +
      (list.length ? list.map(function (s) {
        var tone = s.percent >= 85 ? 'green' : s.percent >= 70 ? 'blue' : s.percent >= 50 ? 'amber' : 'red';
        var inner = '<span class="ava">' + esc(s.initials) + '</span><span class="grow" style="font-weight:500">' + esc(s.name) + '</span>' +
          (s.adaptive
            ? '<span>' + (s.adaptiveScore != null ? '<b>' + esc(s.adaptiveScore) + ' из 100</b> · ' + esc(s.points) + ' б. в курс' : '') +
              (s.adaptiveLabel ? ' <span class="chip chip--gray">' + esc(s.adaptiveLabel) + '</span>' : '') + '</span>'
            : s.state === 'done'
            ? '<b style="width:44px;text-align:right">' + s.percent + ' %</b><span class="bar bar--' + tone + '" style="width:80px"><i style="width:' + s.percent + '%"></i></span><span style="width:64px;text-align:right">' + esc(s.points) + ' б.</span>' +
              (s.final ? '' : '<span class="chip chip--gray" title="Развёрнутые ответы ещё проверяются">проверка</span>')
            : '<span class="bar" style="width:80px"></span><span class="chip ' + (s.state === 'progress' ? 'chip--blue' : 'chip--gray') + '" style="width:120px;justify-content:center">' + (s.state === 'progress' ? 'Проходит сейчас' : 'Не начал') + '</span>');
        if (s.adaptive) {
          var links = s.levels.map(function (level) {
            return '<a class="linkbtn" href="' + esc(level.url) + '">' + esc(level.name) + '</a>';
          }).join(' · ');
          return '<div class="srow">' + inner + '<span class="xsmall">' + links + '</span></div>';
        }
        return s.attemptUrl ? '<a class="srow" href="' + esc(s.attemptUrl) + '">' + inner + '</a>' : '<div class="srow">' + inner + '</div>';
      }).join('') : '<p class="muted small" style="padding:0 14px 16px">' + (S.students.length ? 'Таких студентов нет.' : 'Тест пока никому не назначен — выберите группу в параметрах.') + '</p>') + '</div>';
  }

  function hist() {
    var max = Math.max.apply(null, S.bins.map(function (b) { return b.count; }).concat([1]));
    return '<div class="glass glass--pad"><div class="row" style="justify-content:space-between"><h2 class="h3">Распределение баллов</h2><span class="chip" style="background:var(--navy);color:#fff">' + (T.adaptive ? 'Шкала до 100 б.' : 'Тест стоит ' + esc(S.maxPoints) + ' б.') + '</span></div>' +
      '<div class="hist mt">' + S.bins.map(function (b) {
        return '<div class="hist__col"><span>' + b.count + '</span><i class="tone-' + b.tone + '" style="height:' + Math.round(b.count / max * 100) + '%"></i></div>';
      }).join('') + '</div><div class="hist__axis">' + S.bins.map(function (b) { return '<span>' + esc(b.label) + '</span>'; }).join('') + '</div></div>';
  }

  function hard() {
    if (!S.hard.length) return '';
    return '<div class="glass glass--pad"><h2 class="h3" style="margin-bottom:12px">Трудные вопросы</h2>' + S.hard.map(function (h, i) {
      var open = i === openHard;
      return '<div class="hard"' + (open ? '' : ' style="border-color:transparent;background:none;padding:8px 12px"') + '><div class="row" style="align-items:flex-start">' + A.typeIcon(h.type) +
        '<button type="button" class="grow" data-hard="' + i + '" style="border:none;background:none;text-align:left;padding:0;cursor:pointer;font:600 13px var(--font);color:var(--text)">' + esc(h.text) +
          '<span class="bar bar--red" style="display:block;margin-top:6px;width:85%"><i style="width:' + h.percent + '%"></i></span></button>' +
        '<span class="pct">' + h.percent + ' %</span><a class="iconbtn" href="' + esc(T.urls.questions) + '?q=' + encodeURIComponent(h.id) + '&tab=stats" aria-label="Открыть вопрос">' + ic('link', 15) + '</a></div>' +
        (open ? '<div class="qed mt" style="gap:6px;padding-left:44px">' + h.breakdown.map(function (b) {
          return '<div class="row xsmall"><span style="width:45%">' + esc(b[0]) + '</span><span class="bar bar--' + b[2] + ' grow"><i style="width:' + b[1] + '%"></i></span><b style="width:40px;text-align:right">' + b[1] + ' %</b></div>';
        }).join('') + (h.note ? '<p class="xsmall muted" style="margin:6px 0 0">' + esc(h.note) + '</p>' : '') + '</div>' : '') + '</div>';
    }).join('') + '</div>';
  }

  function render() {
    A.$('#main').innerHTML =
      (S.pendingReviews ? '<div class="banner" style="background:var(--amber-soft);border:1px solid var(--amber-border)"><span class="banner__icon" style="background:#8A5300">' + ic('pencil', 16) + '</span><div class="grow small"><b>' + S.pendingReviews + ' ' + A.plural(S.pendingReviews, 'развёрнутый ответ ждёт', 'развёрнутых ответа ждут', 'развёрнутых ответов ждут') + ' вашей оценки</b><div class="xsmall muted">Автооценка в этом тесте выключена. Откройте ответы студента из списка ниже.</div></div></div>' : '') +
      '<div class="kpis"><div class="glass kpi"><div class="kpi__l">Сдали</div><div class="kpi__v">' + S.submitted + '<small>из ' + S.total + '</small></div><div class="bar mt-s"><i style="width:' + (S.total ? Math.round(S.submitted / S.total * 100) : 0) + '%"></i></div></div>' +
        '<div class="glass kpi"><div class="kpi__l">Средний балл</div><div class="kpi__v">' + (S.avg != null ? esc(S.avg) + '<small>из ' + esc(S.maxPoints) + ' баллов</small>' : '—') + '</div></div>' +
        '<div class="glass kpi"><div class="kpi__l">Среднее время</div><div class="kpi__v">' + (S.avgMinutes != null ? S.avgMinutes + '<small>мин</small>' : '—') + '</div>' + (S.limitMinutes ? '<div class="kpi__h">лимит — ' + S.limitMinutes + ' минут</div>' : '') + '</div></div>' +
      '<div class="acols">' + students() + '<div class="qed" style="gap:12px">' + hist() + hard() + '</div></div>';
  }

  document.addEventListener('click', function (e) {
    var b;
    if ((b = e.target.closest('[data-sf]'))) { filter = b.getAttribute('data-sf'); A.keepFocus(render); }
    else if ((b = e.target.closest('[data-hard]'))) { openHard = +b.getAttribute('data-hard'); A.keepFocus(render); }
  });
  render();
})();
