/* Главная преподавателя: мои тесты карточками, фильтр и поиск. */
(function () {
  var A = window.App, M = A.M, esc = A.esc, ic = A.ic;
  var filter = A.recall('home.filter', 'all'), query = '';
  var FILTERS = [['all', 'Все'], ['open', 'Открытые'], ['draft', 'Черновики'], ['done', 'Завершённые']];
  function match(t) {
    var f = filter === 'all' || (filter === 'open' ? ['open', 'soon', 'training'].indexOf(t.state) >= 0 : t.state === filter);
    return f && (!query || t.title.toLowerCase().indexOf(query) >= 0);
  }

  function tools() {
    if (!M.tests.length) { A.$('#tools').innerHTML = ''; return; }
    A.$('#tools').innerHTML = '<div class="seg" role="group" aria-label="Показать">' + FILTERS.map(function (f) {
      return '<button type="button" data-f="' + f[0] + '" class="' + (f[0] === filter ? 'is-on' : '') + '" aria-pressed="' + (f[0] === filter) + '">' + f[1] + '</button>';
    }).join('') + '</div>' +
      '<label class="searchbox" style="width:220px">' + ic('search', 16) + '<input type="search" id="q" placeholder="Найти тест" aria-label="Найти тест" value="' + esc(query) + '"></label>';
  }

  function card(t) {
    return '<a class="tcard" href="' + esc(t.url) + '">' +
      '<div class="tcard__cover" style="' + A.coverStyle(t.cover) + '">' +
        (t.cover.image ? '' : '<span class="tcard__icon" style="color:' + t.cover.ink + '">' + ic('doc', 26) + '</span>') +
        '<span class="tcard__chip">' + A.stateChip(t.state, t.stateLabel) + '</span></div>' +
      '<div class="tcard__body"><div class="tcard__sub">' + esc(t.subtitle) + '</div><div class="tcard__title">' + esc(t.title) + '</div>' +
      '<div class="tcard__foot"><span>' + esc(t.questions) + '</span><span>' + esc(t.meta) + '</span></div></div></a>';
  }

  function render() {
    tools();
    var box = A.$('#list');
    if (!M.tests.length) {
      box.innerHTML = '<div class="glass empty-hero"><div class="empty-hero__icon">' + ic('doc', 32) + '</div>' +
        '<h2>Здесь появятся ваши тесты</h2><p>Загрузите материалы занятия — агенты составят вопросы за пару минут. Или соберите тест вручную.</p>' +
        '<div class="row"><a class="btn btn--ai btn--lg" href="/teacher/tests/new/ai">' + ic('sparkle') + 'Сгенерировать с ИИ</a>' +
        '<a class="btn btn--lg" href="/teacher/tests/new">' + ic('pencil') + 'Собрать вручную</a></div>' +
        (M.hasGroups ? '' : '<p class="hint" style="margin-top:18px">Чтобы студенты увидели тест, создайте группу в разделе <a href="/teacher/journal/groups">Журнал → Группы</a>.</p>') + '</div>';
      return;
    }
    var list = M.tests.filter(match);
    box.innerHTML = '<div class="tgrid">' +
      (filter === 'all' && !query ? '<a class="tcard tcard--new" href="/teacher/tests/new"><span class="plus">' + ic('plus', 28, 2.2) + '</span><b>Создать тест</b><span>Сгенерировать вопросы по материалам или собрать вручную</span></a>' : '') +
      list.map(card).join('') + '</div>' +
      (list.length ? '' : '<p class="muted" style="margin-top:16px">Ничего не найдено' + (query ? ' по запросу «' + esc(query) + '»' : '') + '.</p>');
  }

  document.addEventListener('click', function (e) {
    var f = e.target.closest('[data-f]');
    if (f) { filter = f.getAttribute('data-f'); A.remember('home.filter', filter); A.keepFocus(render); }
  });
  document.addEventListener('input', function (e) {
    if (e.target.id !== 'q') return;
    query = e.target.value.trim().toLowerCase();
    var pos = e.target.selectionStart;
    render();
    var q = A.$('#q'); q.focus(); q.setSelectionRange(pos, pos);
  });
  render();
})();
