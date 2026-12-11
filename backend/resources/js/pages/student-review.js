/* Студент → разбор попытки: баллы, сводка ИИ (что получилось и над чем поработать), ответы по вопросам.
   Правильные ответы не показываются — только верно/неверно, баллы по критериям и что повторить. */
(function () {
  var A = window.App, M = A.M, esc = A.esc, ic = A.ic;
  var a = M.attempt, filter = 'all', summary = a.summary, summaryState = summary ? 'ok' : 'idle';

  function summaryHtml() {
    if (!a.open || a.training) return '';
    if (!a.final && !a.autoGrade) return '<div class="summary mt"><b>Развёрнутые ответы ждут проверки преподавателя</b><p class="small muted" style="margin:8px 0 0">Итоговые баллы появятся после проверки.</p></div>';
    if (!a.final) return '<div class="summary mt"><div class="row"><span class="summary__icon"><span class="spin" style="width:14px;height:14px;border-width:2px"></span></span><b>ИИ проверяет развёрнутые ответы</b></div><p class="small muted" style="margin:8px 0 0">Обычно это 1–2 минуты. Страница обновится сама.</p></div>';
    if (summaryState === 'idle' || summaryState === 'loading') return '<div class="summary mt"><div class="row"><span class="summary__icon">' + ic('sparkle', 14) + '</span><b>Сводка</b></div><p class="small muted" style="margin:8px 0 0"><span class="spin spin--dark" style="display:inline-block;width:12px;height:12px;border-width:2px;vertical-align:-2px"></span> Готовим рекомендации по вашим ответам…</p></div>';
    if (summaryState === 'error') return '';
    return '<div class="summary mt"><div class="row" style="align-items:flex-start"><span class="summary__icon">' + ic('sparkle', 14) + '</span><div class="grow"><b>Сводка</b><p class="small" style="margin:4px 0 0;line-height:1.55">' + esc(summary.summary) + '</p></div></div>' +
      boxes() + '</div>';
  }

  // Пустую колонку не показываем: если хвалить пока не за что или работать не над чем, остаётся одна
  function boxes() {
    var good = summary.good || [], work = summary.work || [];
    var g = good.length ? '<div class="summary__box"><h4 style="color:var(--green-text)">' + ic('check', 14, 2.4) + 'Получилось</h4><ul>' + good.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul></div>' : '';
    var w = work.length ? '<div class="summary__box"><h4 style="color:#8A5300">' + ic('info', 14) + 'Над чем поработать</h4><ul>' + work.map(function (x) { return '<li><b style="color:var(--text)">' + esc(x.title) + '</b><br>' + esc(x.text) + '</li>'; }).join('') + '</ul></div>' : '';
    if (!g && !w) return '';
    return '<div class="summary__cols"' + (g && w ? '' : ' style="grid-template-columns:1fr"') + '>' + g + w + '</div>';
  }

  function render() {
    A.$('#app').innerHTML = (M.adaptive ? '' : A.reviewTop(a, false)) + summaryHtml() +
      (a.open ? '<div class="row mt-l">' + A.reviewTabs(a.items, filter) + '</div><div class="mt">' + A.reviewItems(a.items, filter, false) + '</div>'
        : (M.adaptive && !a.final ? '' : '<div class="glass glass--pad mt"><p class="small" style="margin:0">' + esc(a.note) + '</p></div>'));
  }

  function loadSummary() {
    if (!a.open || a.training || !a.final || summary || !a.summaryUrl) return;
    summaryState = 'loading'; render();
    fetch(a.summaryUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': A.csrf(), 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.ok ? r.json() : Promise.reject(r); })
      .then(function (r) { summary = r.summary; summaryState = 'ok'; A.keepFocus(render); })
      .catch(function () { summaryState = 'error'; A.keepFocus(render); });
  }

  // Развёрнутые ответы ещё проверяются — спрашиваем сервер, пока не будет итог
  var tries = 0;
  function waitFinal() {
    if (a.final || a.training || tries++ > 60) return;
    setTimeout(function () {
      A.api('GET', 'attempts/' + a.id + '/state', null, true).then(function (r) {
        if (r.final) location.reload(); else waitFinal();
      }).catch(waitFinal);
    }, tries < 10 ? 4000 : 10000);
  }

  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-rf]');
    if (b) { filter = b.getAttribute('data-rf'); A.keepFocus(render); }
  });
  var finish = A.$('#finish-adaptive');
  if (finish) {
    finish.addEventListener('click', async function () {
      var confirmed = await A.confirm({
        title: 'Завершить тест?',
        text: 'В журнале останется заработанный балл. Продолжить со следующего уровня уже не получится.',
        ok: 'Завершить тест',
        cancel: 'Вернуться',
      });
      if (!confirmed) return;
      finish.disabled = true;
      try {
        var result = await A.api('POST', 'attempts/' + a.id + '/finish', {});
        location.assign(result.redirect);
      } catch {
        finish.disabled = false;
      }
    });
  }
  render();
  loadSummary();
  waitFinal();
})();
