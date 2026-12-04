/* Ответы студента для преподавателя: ключи, баллы по критериям, ручная оценка развёрнутых ответов. */
(function () {
  var A = window.App, M = A.M, esc = A.esc;
  var a = M.attempt, filter = 'all';

  function proctor() {
    var p = a.proctor;
    if (!p || !p.count) return '';
    var min = Math.round(p.seconds / 60);
    return '<div class="note note--warn mt"><b>Строгий контроль:</b> студент уходил со страницы теста ' + p.count + ' ' + A.plural(p.count, 'раз', 'раза', 'раз') +
      (p.seconds ? ', всего ' + (min ? min + ' мин' : p.seconds + ' с') : '') + '.<ul style="margin:6px 0 0;padding-left:18px">' + p.events.map(function (ev) {
        return '<li>' + esc(ev.at) + (ev.minute != null ? ' (' + ev.minute + '-я минута)' : '') + ' — ' + esc(ev.label) + (ev.seconds != null ? ', ' + ev.seconds + ' с' : ', не вернулся') + '</li>';
      }).join('') + '</ul></div>';
  }
  function render() {
    A.$('#app').innerHTML = A.reviewTop(a, true) + proctor() +
      '<div class="row mt" style="justify-content:space-between">' + A.reviewTabs(a.items, filter) + '</div>' +
      '<div class="mt">' + A.reviewItems(a.items, filter, true) + '</div>';
  }
  document.addEventListener('click', function (e) {
    var b;
    if ((b = e.target.closest('[data-rf]'))) { filter = b.getAttribute('data-rf'); A.keepFocus(render); }
    else if ((b = e.target.closest('[data-rv-save]'))) {
      var id = b.getAttribute('data-rv-save');
      var scores = A.$$('[data-rv="' + id + '"]').map(function (i) { return Math.max(0, Math.round(Number(i.value) || 0)); });
      b.disabled = true;
      A.api('PATCH', 'reviews/' + id, { scores: scores }).then(function () { A.toast('Оценка сохранена — журнал обновлён'); setTimeout(function () { location.reload(); }, 600); })
        .catch(function () { b.disabled = false; });
    }
  });
  render();
})();
