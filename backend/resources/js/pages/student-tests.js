/* Студент → «Мои тесты»: что нужно пройти, сданные, тренировки. */
(function () {
  var A = window.App, M = A.M, esc = A.esc, ic = A.ic;
  var T = M.tests;
  var count = function (b) { return T.filter(function (t) { return t.bucket === b; }).length; };
  var filter = count('todo') ? 'todo' : 'all';
  var F = [['todo', 'Нужно пройти'], ['done', 'Сданные'], ['training', 'Тренировки'], ['all', 'Все']];

  function card(t) {
    return '<div class="tcard" style="min-height:0"><div class="tcard__cover" style="height:76px;' + A.coverStyle(t.cover) + '">' +
      (t.cover.image ? '' : '<span class="tcard__icon" style="top:20px;color:' + t.cover.ink + '">' + ic('doc', 20) + '</span>') +
      '<span class="tcard__chip"><span class="chip chip--' + t.chip[1] + '">' + esc(t.chip[0]) + '</span></span></div>' +
      '<div class="tcard__body"><div class="tcard__sub">' + esc(t.subtitle) + '</div><div class="tcard__title">' + esc(t.title) + '</div>' +
      '<div class="xsmall muted" style="margin-top:6px">' + esc(t.facts) + '</div>' +
      '<div class="row" style="margin-top:16px;justify-content:space-between"><span class="small" style="font-weight:600">' + esc(t.status) + '</span>' +
      (t.action ? '<a class="btn btn--sm ' + (t.bucket === 'done' ? '' : 'btn--primary') + '" href="' + esc(t.action[1]) + '">' + esc(t.action[0]) + '</a>' : '') + '</div></div></div>';
  }

  function render() {
    A.$('#tools').innerHTML = T.length ? '<div class="seg" role="group" aria-label="Показать">' + F.map(function (f) {
      var n = f[0] === 'all' ? '' : ' ' + count(f[0]);
      return '<button type="button" data-f="' + f[0] + '" class="' + (filter === f[0] ? 'is-on' : '') + '" aria-pressed="' + (filter === f[0]) + '">' + f[1] + n + '</button>';
    }).join('') + '</div>' : '';
    var urgent = T.filter(function (t) { return t.urgent; })[0];
    var list = T.filter(function (t) { return filter === 'all' || t.bucket === filter; });
    A.$('#app').innerHTML = (urgent && filter !== 'done' ? '<div class="urgent"><span class="urgent__icon">' + ic('clock', 18) + '</span><div class="grow"><b class="small">' + esc(urgent.urgent) + '</b><div class="xsmall muted">' + esc(urgent.facts) + '</div></div>' +
        (urgent.action ? '<a class="btn btn--primary" href="' + esc(urgent.action[1]) + '">' + esc(urgent.action[0]) + '</a>' : '') + '</div>' : '') +
      (!T.length ? '<div class="glass empty-hero"><div class="empty-hero__icon">' + ic('doc', 30) + '</div><h2>Тестов пока нет</h2><p>' + (M.me.group ? 'Когда преподаватель откроет тест для вашей группы, он появится здесь.' : 'Вы ещё не в группе. Попросите у преподавателя ссылку или код группы.') + '</p></div>'
        : list.length ? '<div class="tgrid">' + list.map(card).join('') + '</div>'
        : '<div class="glass empty-hero" style="padding:36px"><h2>' + (filter === 'todo' ? 'Всё сдано' : 'Здесь пока пусто') + '</h2><p>' + (filter === 'todo' ? 'Новых тестов нет — загляните в «Результаты».' : '') + '</p></div>');
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-f]');
    if (b) { filter = b.getAttribute('data-f'); A.keepFocus(render); }
  });
  render();
})();
