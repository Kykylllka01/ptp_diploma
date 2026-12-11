/* Страница теста → «Параметры»: каждое изменение сохраняется сразу (PATCH /api/tests/{код}). */
(function () {
  var A = window.App, M = A.M, esc = A.esc, ic = A.ic;
  var T = M.test, S = M.settings;
  var started = T.started;
  var adaptiveExpanded = false;

  var RULES = [
    ['shuffle', 'Перемешать вопросы', 'shuffle', '#E1F2FB', '#0072BC', 'Меняет порядок вопросов и вариантов ответов. В режиме «Свой вариант каждому» уменьшает совпадения между наборами из банка.', true],
    ['individual', 'Свой вариант каждому', 'grid', '#EFE8FB', '#5B3BA8', 'Каждый получает набор вопросов из банка теста. Система распределяет задания по сложности настолько равномерно, насколько хватает вопросов.', true],
    ['review', 'Разбор после сдачи', 'eye', '#E2F3EA', '#1F6B45', 'После сдачи студент видит свои ответы: верно или нет, баллы и рекомендации ИИ. Правильные ответы не показываются никогда.'],
    ['autoGrade', 'Автооценка развёрнутых ответов', 'sparkle', '#FFF1DC', '#8A5300', 'ИИ оценивает развёрнутые ответы строго по критериям: два независимых прогона, при расхождении третий, итог — медиана. Балл сразу идёт в журнал. Выключите, чтобы оценивать вручную.'],
    ['proctoring', 'Строгий контроль', 'shield', '#FDE8E6', '#A3201A', 'Уход со страницы теста скрывает вопросы и записывается — вы увидите, когда и на сколько студент уходил.'],
    ['adaptive', 'Адаптивная сложность', 'trend', '#E1F2FB', '#0072BC', 'Студент начинает с лёгкого уровня. После зачёта можно закончить тест или перейти дальше. В журнале сохраняется лучший балл.', true],
    ['training', 'Тренировка', 'trend', 'rgba(11,46,79,.06)', '#0B2E4F', 'Без оценки и без журнала: студент проверяет себя после каждого ответа и может проходить сколько угодно раз.']
  ];
  var KEY = { autoGrade: 'auto_grade', bankSize: 'bank_size' };

  function sw(key, on, disabled) {
    return '<span class="switch"><input type="checkbox" data-sw="' + key + '"' + (on ? ' checked' : '') + (disabled ? ' disabled' : '') + ' aria-label="' + esc(RULES.filter(function (r) { return r[0] === key; })[0][1]) + '"><i></i></span>';
  }

  function coverBox() {
    var c = T.cover;
    return '<div class="cover-ed"><div class="cover-ed__img" style="' + (c.image ? "background-image:url('" + esc(c.image) + "')" : '') + '">' + (c.image ? '<button type="button" class="iconbtn" data-cover-rm aria-label="Убрать обложку">' + ic('close', 14) + '</button>' : ic('image', 26)) + '</div>' +
      '<div class="qed" style="gap:8px"><button type="button" class="btn btn--ai" data-cover-gen>' + ic('sparkle', 16) + 'Создать узор</button>' +
      '<label class="btn" style="cursor:pointer">' + ic('upload', 16) + 'Загрузить<input type="file" id="cover-file" accept="image/png,image/jpeg,image/webp" hidden></label></div></div>';
  }

  function adaptiveBox() {
    var count = S.adaptiveCount, threshold = S.adaptiveThreshold;
    var locked = started ? ' disabled' : '';
    return '<details class="setcard" id="adaptive-rules"' + (adaptiveExpanded ? ' open' : '') + '><summary>Параметры уровней</summary>' +
      '<p class="hint">По ' + count + ' на уровень, до ' + (3 * count) + ' вопросов за тест. Порог ' + threshold + '%. Одна попытка на каждый уровень.</p>' +
      '<p class="hint">Если в банке есть запас, система подбирает наборы с меньшим числом общих вопросов у студентов.</p>' +
      '<div class="three"><label><span class="lbl2">Вопросов на уровень</span><input class="input" type="number" id="s-acount" min="1" max="500" value="' + count + '"' + locked + '></label>' +
      '<label><span class="lbl2">Порог прохождения, %</span><input class="input" type="number" id="s-athreshold" min="1" max="99" value="' + threshold + '"' + locked + '></label>' +
      '<label><span class="lbl2">Минут на уровень</span><input class="input" type="number" id="s-min" min="0" max="600" value="' + S.minutes + '"' + locked + '></label></div>' +
      '<p class="hint">Каждый уровень получает свой таймер. 0 минут снимает ограничение по времени уровня. Срок закрытия теста задаётся отдельно.</p>' +
      '<p class="hint">За лёгкий уровень начисляется 61–75 баллов, за средний 76–90, за сложный 91–100. Например, при пороге ' + threshold + '% результат ровно на пороге принесёт 61 балл на лёгком уровне. Провал завершает тест.</p></details>';
  }

  function groupsBox() {
    var chosen = S.allGroups.filter(function (g) { return S.groups.indexOf(g.id) >= 0; });
    var rest = S.allGroups.filter(function (g) { return S.groups.indexOf(g.id) < 0; });
    return '<div class="glass setcard" id="groups"><div class="row" style="margin-bottom:12px"><span class="rule__icon" style="background:#EFE8FB;color:#5B3BA8">' + ic('users', 16) + '</span><h3 style="margin:0">Кто проходит</h3></div>' +
      '<div class="gchips">' + chosen.map(function (g) {
        return '<span class="gchip">' + esc(g.name) + ' <small>' + g.students + ' чел.</small><button type="button" data-g-rm="' + g.id + '" aria-label="Убрать группу ' + esc(g.name) + '">' + ic('close', 12) + '</button></span>';
      }).join('') +
      (rest.length ? '<div class="menu"><button type="button" class="addchip" data-menu aria-haspopup="menu" aria-expanded="false">' + ic('plus', 14) + 'Добавить</button><div class="menu__list" role="menu" hidden>' +
        rest.map(function (g) { return '<button type="button" role="menuitem" class="menu__item" data-g-add="' + g.id + '">' + esc(g.name) + ' <span class="muted xsmall">' + g.students + ' чел.</span></button>'; }).join('') +
        '<div class="menu__sep"></div><a role="menuitem" class="menu__item" href="/teacher/journal/groups">Создать группу…</a></div></div>'
        : '<a class="addchip" href="/teacher/journal/groups" style="text-decoration:none">' + ic('plus', 14) + 'Создать группу</a>') + '</div>' +
      (chosen.length ? '' : (S.audienceAll ? '<p class="hint mt-s">Тест открыт для всех студентов курса.</p>'
        : '<p class="hint mt-s" style="color:var(--red-text)">Пока группа не выбрана, тест никто не увидит.</p>')) + '</div>';
  }

  function render() {
    var status = T.status;
    A.$('#main').innerHTML = '<div class="head" style="margin-bottom:12px;align-items:center"><h2 class="h2">Параметры теста</h2><span class="saved-hint" id="saved">' + ic('check', 14, 2.4) + 'Изменения сохраняются сразу</span></div>' +
      '<div class="setcols"><div>' +
        '<div class="glass setcard"><h3>Название и обложка</h3><input class="input" id="s-title" maxlength="255" value="' + esc(S.title) + '" aria-label="Название теста">' + coverBox() + '</div>' +
        '<div class="glass setcard" id="dates"><h3>Сроки</h3>' +
          '<div class="dt"><span>Открыт с</span><input class="input" type="date" id="s-od" value="' + esc(S.opensDate || '') + '" aria-label="Дата открытия"><input class="input" type="time" id="s-ot" value="' + esc(S.opensTime || '') + '" aria-label="Время открытия"></div>' +
          '<div class="dt"><span>до</span><input class="input" type="date" id="s-dd" value="' + esc(S.deadlineDate || '') + '" aria-label="Дата закрытия"><input class="input" type="time" id="s-dt" value="' + esc(S.deadlineTime || '') + '" aria-label="Время закрытия"></div>' +
          '<p class="hint mt-s">Без даты открытия тест откроется сразу после публикации, без даты закрытия — будет открыт, пока вы его не завершите.</p></div>' +
        '<div class="glass setcard"><h3>Длительность и баллы</h3><div class="three">' +
          (S.adaptive ? '<p class="small">Одна попытка на каждый уровень. Максимум за три уровня — 100 баллов.</p>' :
          '<label><span class="lbl2">Время на тест</span><span class="unit"><input class="input" type="number" min="0" max="600" id="s-min" value="' + S.minutes + '"><span>мин</span></span></label>' +
          '<label><span class="lbl2">Попытки</span><span class="unit"><input class="input" type="number" min="1" max="99" id="s-att" value="' + S.attempts + '"><span>раз</span></span></label>') +
          '<label><span class="lbl2">Баллы за тест <span class="info" tabindex="0" data-tip="Сколько баллов тест даёт в журнал. ' + (S.adaptive ? 'Пусто — лучший балл из 100.' : 'Пусто — сумма баллов вопросов (сейчас ' + esc(S.maxPoints) + ').') + '">i</span></span><span class="unit"><input class="input" type="number" min="0" max="1000" step="0.5" id="s-w" value="' + (S.weight != null ? S.weight : '') + '" placeholder="' + (S.adaptive ? 100 : esc(S.maxPoints)) + '"><span>баллов</span></span></label>' +
        '</div>' + (S.minutes === 0 ? '<p class="hint mt-s">0 минут — без ограничения времени.</p>' : '') + '</div>' +
      '</div><div>' +
        '<div class="eyebrow" style="margin:0 0 8px 4px">Правила прохождения</div>' +
        '<div class="glass" style="padding:6px 4px">' + RULES.map(function (r) {
          if ((S.training && r[0] === 'adaptive') || (S.adaptive && ['individual', 'training'].indexOf(r[0]) >= 0)) return '';
          var on = !!S[r[0]], lockedRule = started && r[6];
          return '<div class="rule"><span class="rule__icon" style="background:' + r[3] + ';color:' + r[4] + '">' + ic(r[2], 16) + '</span><span class="rule__t">' + esc(r[1]) + ' <span class="info" tabindex="0" data-tip="' + esc(r[5] + (lockedRule ? ' Тест уже проходили — менять нельзя.' : '')) + '">i</span></span>' + sw(r[0], on, lockedRule) + '</div>' +
            (r[0] === 'adaptive' && on ? adaptiveBox() : '') +
            (r[0] === 'individual' && on ? '<div class="rule" style="padding-left:56px;border-top:none"><span class="small grow">Вопросов каждому</span><span class="stepper"><button type="button" data-bank="-1" aria-label="Меньше"' + (started ? ' disabled' : '') + '>−</button><input type="number" id="s-bank" value="' + (S.bankSize || '') + '" min="1" max="500" aria-label="Вопросов каждому"' + (started ? ' readonly' : '') + '><button type="button" data-bank="1" aria-label="Больше"' + (started ? ' disabled' : '') + '>+</button></span><span class="xsmall muted">из ' + T.count + '</span></div>' : '');
        }).join('') + '</div>' +
        '<div style="margin-top:12px">' + groupsBox() + '</div>' +
        '<div class="glass setcard" style="margin-top:12px"><p class="small muted" style="margin:0 0 10px">' + (status === 'draft' ? 'Удалить черновик' : 'Закрыть тест раньше срока или удалить') + '</p><div class="row" style="gap:10px">' +
          (status === 'running' ? '<button type="button" class="btn grow" data-status="closed">Завершить сейчас</button>' : '') +
          (status === 'closed' ? '<button type="button" class="btn grow" data-status="running">Открыть снова</button>' : '') +
          (status !== 'draft' && !started ? '<button type="button" class="btn grow" data-status="draft">Вернуть в черновики</button>' : '') +
          '<button type="button" class="btn btn--danger-soft grow" data-delete>Удалить тест</button></div></div>' +
      '</div></div>';
  }

  var savedTimer;
  function patch(data) {
    var s = A.$('#saved');
    s.innerHTML = '<span class="spin spin--dark" style="width:12px;height:12px;border-width:2px"></span>Сохраняем…';
    s.style.color = 'var(--muted)';
    return A.api('PATCH', 'tests/' + T.id, data).then(function (r) {
      S = r.settings; Object.assign(T, r.test);
      A.$('#t-title').textContent = T.title;
      A.$('#t-state').textContent = T.stateLabel;
      A.$('#t-state').className = 'chip chip-state--' + T.state;
      s.innerHTML = ic('check', 14, 2.4) + 'Сохранено';
      s.style.color = '';
      clearTimeout(savedTimer);
      savedTimer = setTimeout(function () { s.innerHTML = ic('check', 14, 2.4) + 'Изменения сохраняются сразу'; }, 2500);
      return r;
    }, function (err) {
      s.innerHTML = ''; A.keepFocus(render); throw err;
    });
  }
  function dt(d, t, end) { return d ? d + ' ' + (t || (end ? '23:59' : '00:00')) + ':00' : null; }

  var main = A.$('#main');
  document.addEventListener('test-settings-changed', function (e) {
    S = e.detail.settings;
    Object.assign(T, e.detail.test);
    render();
  });
  main.addEventListener('toggle', function (e) {
    if (e.target.id === 'adaptive-rules') adaptiveExpanded = e.target.open;
  }, true);
  main.addEventListener('change', function (e) {
    var el = e.target, id = el.id, k;
    if (id === 's-title') { if (!el.value.trim()) { A.toast('Название не может быть пустым', true); el.value = S.title; return; } patch({ title: el.value.trim() }); }
    else if (id === 's-od' || id === 's-ot') patch({ opens_at: dt(A.$('#s-od').value, A.$('#s-ot').value) });
    else if (id === 's-dd' || id === 's-dt') patch({ deadline_at: dt(A.$('#s-dd').value, A.$('#s-dt').value, true) });
    else if (id === 's-min' || id === 's-acount' || id === 's-athreshold') {
      if (!el.value || !el.reportValidity()) { A.keepFocus(render); return; }
      var value = {};
      value[{'s-min': 'minutes', 's-acount': 'adaptive_count', 's-athreshold': 'adaptive_threshold'}[id]] = Number(el.value);
      patch(value).then(function () { A.keepFocus(render); });
    }
    else if (id === 's-att') patch({ attempts: Math.max(1, parseInt(el.value, 10) || 1) });
    else if (id === 's-w') patch({ weight: el.value === '' ? null : Number(el.value) });
    else if (id === 's-bank') patch({ bank_size: Math.max(1, parseInt(el.value, 10) || 1) });
    else if ((k = el.getAttribute('data-sw'))) {
      var data = {}; data[KEY[k] || k] = el.checked;
      patch(data).then(function () { A.keepFocus(render); });
    } else if (id === 'cover-file' && el.files[0]) {
      var fd = new FormData(); fd.append('image', el.files[0]);
      A.api('POST', 'tests/' + T.id + '/cover', fd).then(function (r) { T.cover = r.cover; render(); A.toast('Обложка загружена'); });
    }
  });
  main.addEventListener('click', function (e) {
    var b;
    if ((b = e.target.closest('[data-bank]'))) { var inp = A.$('#s-bank'); inp.value = Math.max(1, (parseInt(inp.value, 10) || 1) + Number(b.getAttribute('data-bank'))); inp.dispatchEvent(new Event('change', { bubbles: true })); }
    else if ((b = e.target.closest('[data-g-add]'))) patch({ groups: S.groups.concat([+b.getAttribute('data-g-add')]) }).then(function () { A.keepFocus(render); });
    else if ((b = e.target.closest('[data-g-rm]'))) { var id = +b.getAttribute('data-g-rm'); patch({ groups: S.groups.filter(function (g) { return g !== id; }) }).then(function () { A.keepFocus(render); }); }
    else if ((b = e.target.closest('[data-cover-gen]'))) {
      b.disabled = true; b.innerHTML = '<span class="spin"></span>Рисуем…';
      A.api('POST', 'tests/' + T.id + '/cover', { generate: true }).then(function (r) { T.cover = r.cover; render(); }).catch(function () { render(); });
    } else if (e.target.closest('[data-cover-rm]')) A.api('DELETE', 'tests/' + T.id + '/cover').then(function (r) { T.cover = r.cover; render(); });
    else if ((b = e.target.closest('[data-status]'))) {
      var st = b.getAttribute('data-status');
      var text = { closed: ['Завершить тест сейчас?', 'Студенты больше не смогут начать попытку. Уже начатые попытки сдадутся с сохранёнными ответами.', 'Завершить'], running: ['Открыть тест снова?', 'Студенты снова смогут проходить тест.', 'Открыть'], draft: ['Вернуть в черновики?', 'Студенты перестанут видеть тест, пока вы его снова не опубликуете.', 'Вернуть'] }[st];
      A.confirm({ title: text[0], text: text[1], ok: text[2] }).then(function (yes) {
        if (yes) A.api('POST', 'tests/' + T.id + '/status', { status: st }).then(function () { location.reload(); });
      });
    } else if (e.target.closest('[data-delete]')) {
      A.confirm({ title: 'Удалить тест «' + T.title + '»?', text: started ? 'Тест уже проходили: попытки студентов и баллы в журнале по нему тоже удалятся. Это нельзя отменить.' : 'Тест и его вопросы удалятся. Это нельзя отменить.', ok: 'Удалить', danger: true }).then(function (yes) {
        if (yes) A.api('DELETE', 'tests/' + T.id).then(function () { location.href = '/teacher'; });
      });
    }
  });

  render();
  if (location.hash) { var el = A.$(location.hash); if (el) el.scrollIntoView({ block: 'center' }); }
})();
