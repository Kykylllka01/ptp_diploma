/* Студент → «Результаты»: итоги, сданные попытки, что повторить и тренировка по ошибкам. */
(function () {
  var A = window.App, M = A.M, esc = A.esc, ic = A.ic;
  var S = M.stats, kind = 'test';

  function render() {
    var list = M.attempts.filter(function (a) { return a.kind === kind; });
    var hasTraining = M.attempts.some(function (a) { return a.kind === 'training'; });
    A.$('#app').innerHTML = '<div class="kpis"><div class="glass kpi"><div class="kpi__l">Сдано тестов</div><div class="kpi__v">' + S.tests + '</div><div class="kpi__h">без тренировок</div></div>' +
      '<div class="glass kpi"><div class="kpi__l">Средний результат</div><div class="kpi__v">' + (S.avg != null ? S.avg + ' %' : '—') + '</div><div class="kpi__h">по лучшим попыткам</div></div>' +
      '<div class="glass kpi"><div class="kpi__l">Баллов в журнале</div><div class="kpi__v">' + esc(S.points) + '</div><div class="kpi__h">из ' + esc(S.maxPoints) + ' возможных</div></div></div>' +
      '<div class="acols" style="grid-template-columns:minmax(0,1.35fr) minmax(0,1fr)">' +
      '<div class="glass" style="overflow:hidden"><div class="row" style="padding:16px 16px 12px;justify-content:space-between"><h2 class="h3">Сданные попытки</h2>' +
        (hasTraining ? '<div class="seg" style="box-shadow:none;background:rgba(11,46,79,.05)"><button type="button" data-k="test" class="' + (kind === 'test' ? 'is-on' : '') + '">Тесты</button><button type="button" data-k="training" class="' + (kind === 'training' ? 'is-on' : '') + '">Тренировки</button></div>' : '') + '</div>' +
        (list.length ? list.map(function (a) {
          return '<a class="res-row" href="' + esc(a.url) + '"><span class="res-row__icon" style="background:' + a.cover.bg + ';color:' + a.cover.ink + '">' + ic('doc', 20) + '</span>' +
            '<span class="grow"><b style="display:block">' + esc(a.title) + '</b><span class="xsmall muted">' + esc(a.date) + '</span></span>' +
            (a.checking ? '<span style="text-align:right"><b>…</b><span class="xsmall" style="display:block;color:#B86A00;font-weight:600">' + (a.adaptiveLevel ? 'Уровень на проверке' : 'проверяется, 1–2 мин') + '</span></span>'
              : '<span style="text-align:right"><b>' + esc(a.score) + '</b><span class="xsmall muted" style="display:block">' + a.percent + ' %</span></span>') + ic('chev', 16) + '</a>';
        }).join('') : '<p class="muted small" style="padding:0 16px 18px;margin:0">Сданных попыток пока нет. Пройдите тест в разделе <a href="/student/tests">Мои тесты</a>.</p>') + '</div>' +
      '<div class="glass glass--pad"><h2 class="h3">Что повторить</h2><div class="xsmall muted" style="margin:4px 0 10px">Темы, где вы набрали меньше всего баллов</div>' +
        (M.weak.length ? M.weak.map(function (w) {
          var tone = w.percent >= 70 ? 'blue' : w.percent >= 50 ? 'amber' : 'red';
          return '<div class="weak"><div class="row" style="justify-content:space-between"><b class="small">' + esc(w.name) + '</b><b class="small">' + w.percent + ' %</b></div><span class="bar bar--' + tone + '"><i style="width:' + w.percent + '%"></i></span><span class="xsmall muted">' + esc(w.meta) + '</span></div>';
        }).join('') : '<p class="small muted">Пока нечего повторять — ошибок в сданных тестах нет.</p>') +
        (M.practiceUrl ? '<a class="btn btn--primary btn--lg btn--block mt" href="' + esc(M.practiceUrl) + '">' + ic('trend', 18) + 'Тренировка по ошибкам</a><p class="xsmall muted" style="margin:8px 0 0">' + M.practiceCount + ' ' + A.plural(M.practiceCount, 'вопрос', 'вопроса', 'вопросов') + ', на которые вы ответили неверно. Без баллов, с подсказкой после каждого ответа.</p>' : '') +
      '</div></div>';
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-k]');
    if (b) { kind = b.getAttribute('data-k'); A.keepFocus(render); }
  });
  render();
})();
