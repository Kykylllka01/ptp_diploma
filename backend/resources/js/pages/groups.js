/* Журнал → Группы: список групп, код и ссылка для входа, тесты группы, студенты.
   Студент, добавленный по почте, виден бледным, пока не перейдёт по ссылке-приглашению.
   Удаление группы не трогает аккаунты студентов и их баллы. */
(function () {
  var A = window.App, M = A.M, esc = A.esc, ic = A.ic;
  var G = M.groups, MY = M.myTests;
  var cur = Number(A.param('group')) || (G[0] && G[0].id) || null;

  function group() { return G.filter(function (g) { return g.id === cur; })[0]; }
  function replace(g) { G = G.map(function (x) { return x.id === g.id ? g : x; }); }

  function side() {
    return '<div class="qed" style="gap:10px">' + G.map(function (g, i) {
      var on = g.id === cur;
      return '<button type="button" class="glass row" data-g="' + g.id + '" style="padding:12px 14px;text-align:left;cursor:pointer;font:inherit;color:inherit;' + (on ? 'border:1.5px solid var(--tsu-blue)' : '') + '">' +
        '<span class="ticon ticon--lg" style="' + (on ? 'background:var(--tsu-blue);color:#fff' : 'background:var(--blue-bg);color:var(--tsu-blue-dark)') + ';font-weight:700">' + (i + 1) + '</span>' +
        '<span class="grow"><b class="small" style="display:block">' + esc(g.name) + '</b><span class="xsmall muted">' + g.studentsCount + ' ' + A.plural(g.studentsCount, 'студент', 'студента', 'студентов') + ' · ' + (g.tests.length ? g.tests.length + ' ' + A.plural(g.tests.length, 'тест', 'теста', 'тестов') : 'нет тестов') + '</span></span>' + ic('chev', 16) + '</button>';
    }).join('') +
      '<button type="button" class="glass" data-new style="padding:14px;border:1.5px dashed rgba(0,114,188,.4);background:rgba(255,255,255,.45);box-shadow:none;color:var(--tsu-blue-dark);font:600 14px var(--font);cursor:pointer">' + ic('plus', 16) + ' Новая группа</button></div>';
  }

  function main() {
    var g = group();
    if (!g) return '<div class="glass empty-hero"><div class="empty-hero__icon">' + ic('users', 30) + '</div><h2>Групп пока нет</h2><p>Создайте группу, добавьте студентов по почте или раздайте им код группы. Тест увидят только студенты выбранных групп.</p><div class="row"><button type="button" class="btn btn--primary" data-new>' + ic('plus', 16) + 'Новая группа</button></div></div>';
    var rest = MY.filter(function (t) { return !g.tests.some(function (x) { return x.id === t.id; }); });
    return '<div class="glass" style="padding:16px 18px;display:flex;gap:16px;align-items:center;flex-wrap:wrap">' +
        '<div class="grow"><div class="row"><h2 class="h2">' + esc(g.name) + '</h2>' +
          '<button type="button" class="iconbtn" data-rename aria-label="Переименовать группу" style="width:30px;height:30px">' + ic('pencil', 14) + '</button>' +
          '<button type="button" class="iconbtn" data-del aria-label="Удалить группу" style="width:30px;height:30px;color:var(--red-text);background:var(--red-bg);border-color:transparent">' + ic('trash', 14) + '</button></div>' +
          '<div class="small muted" style="margin-top:4px">' + g.studentsCount + ' ' + A.plural(g.studentsCount, 'студент', 'студента', 'студентов') + ' · вошли в систему ' + g.active + '</div></div>' +
        '<div class="row" style="gap:0;border-radius:16px;background:rgba(11,46,79,.04);padding:4px">' +
          '<div class="row" style="padding:6px 10px;gap:12px"><span><span class="xsmall muted" style="display:block">Код для входа</span><code style="font:700 17px var(--mono);letter-spacing:.06em">' + esc(g.code) + '</code></span>' +
            '<button type="button" class="iconbtn" style="background:var(--tsu-blue);color:#fff;border:none" data-copy-text="' + esc(g.code) + '" data-copy-done="Код скопирован" aria-label="Скопировать код">' + ic('copy', 15) + '</button></div>' +
          '<div class="row" style="padding:6px 10px;gap:12px;border-left:1px solid var(--border)"><span style="min-width:0"><span class="xsmall muted" style="display:block">Ссылка для входа</span><span class="small" style="font-weight:700;color:var(--tsu-blue-dark);word-break:break-all">' + esc(g.url.replace(/^https?:\/\//, '')) + '</span></span>' +
            '<button type="button" class="iconbtn" style="background:var(--tsu-blue);color:#fff;border:none" data-copy-text="' + esc(g.url) + '" data-copy-done="Ссылка скопирована" aria-label="Скопировать ссылку">' + ic('copy', 15) + '</button></div></div></div>' +

      '<div class="glass glass--pad mt"><div class="row" style="margin-bottom:12px"><h2 class="h3">Тесты группы</h2><span class="xsmall muted">' + g.tests.length + ' ' + A.plural(g.tests.length, 'тест', 'теста', 'тестов') + '</span></div>' +
        '<div class="tgrid" style="grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:10px">' + g.tests.map(function (t) {
          return '<div class="tcard" style="min-height:0;position:relative"><a href="' + esc(t.url) + '" style="text-decoration:none;color:inherit;display:flex;flex-direction:column;flex:1">' +
            '<div class="tcard__cover" style="height:46px;' + A.coverStyle(t.cover) + '"><span class="tcard__icon" style="top:8px;width:30px;height:30px;border-radius:9px;color:' + t.cover.ink + '">' + ic('doc', 15) + '</span><span style="position:absolute;left:52px;top:12px">' + A.stateChip(t.state, t.stateLabel) + '</span></div>' +
            '<div class="tcard__body" style="padding:10px 12px 12px"><b class="small">' + esc(t.title) + '</b><span class="xsmall muted" style="margin-top:4px">' + esc(t.meta) + '</span></div></a>' +
            '<button type="button" class="iconbtn" style="position:absolute;right:6px;top:8px;width:24px;height:24px" data-untest="' + esc(t.id) + '" aria-label="Убрать тест из группы">' + ic('close', 12) + '</button></div>';
        }).join('') +
        (rest.length ? '<div class="menu" style="display:flex"><button type="button" class="tcard tcard--new" data-menu aria-haspopup="menu" aria-expanded="false" style="min-height:120px;width:100%;cursor:pointer;font:inherit"><span class="plus" style="width:36px;height:36px">' + ic('plus', 18, 2.2) + '</span><b style="font-size:13px;margin-top:10px">Добавить тест</b></button><div class="menu__list" role="menu" hidden>' +
          rest.map(function (t) { return '<button type="button" role="menuitem" class="menu__item" data-addtest="' + esc(t.id) + '">' + esc(t.title) + '</button>'; }).join('') + '</div></div>'
          : (MY.length ? '' : '<a class="tcard tcard--new" href="/teacher/tests/new" style="min-height:120px"><b style="font-size:13px">Создать тест</b></a>')) +
        '</div></div>' +

      '<div class="glass mt" style="padding:6px 18px 10px"><div class="row" style="padding:10px 0;flex-wrap:wrap"><h2 class="h3 grow">Студенты</h2><span class="xsmall muted">' + g.studentsCount + ' ' + A.plural(g.studentsCount, 'студент', 'студента', 'студентов') + '</span>' +
        '<button type="button" class="btn btn--primary btn--sm" data-addst>' + ic('plus', 16) + 'Добавить студента</button></div>' +
        (g.students.length ? '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));column-gap:28px">' + g.students.map(function (s) {
          return '<div class="stud' + (s.pending ? ' is-pending' : '') + '"><span class="ava ava--lg stud__who">' + esc(s.initials) + '</span><span class="grow stud__who" style="min-width:0"><b class="small" style="display:block">' + esc(s.name) + '</b><span class="xsmall muted" style="word-break:break-all">' + esc(s.email) + '</span></span>' +
            (s.pending ? '<button type="button" class="linkbtn xsmall" style="color:#B86A00" data-copy-text="' + esc(s.inviteUrl) + '" data-copy-done="Ссылка-приглашение скопирована — отправьте её студенту">Ссылка-приглашение</button>' : '') +
            '<button type="button" class="iconbtn" style="width:28px;height:28px;color:var(--red-text);background:var(--red-soft);border-color:transparent" data-rmst="' + s.id + '" aria-label="Убрать ' + esc(s.name) + ' из группы">' + ic('close', 13) + '</button></div>';
        }).join('') + '</div>' : '<p class="small muted" style="padding:6px 0 12px;margin:0">Добавьте студентов по почте или отправьте им код группы — при регистрации с кодом они попадут сюда сами.</p>') + '</div>';
  }

  function render() {
    A.$('#app').innerHTML = '<div class="ggrid">' + side() + '<div>' + main() + '</div></div>';
  }

  document.addEventListener('click', function (e) {
    var b, g = group();
    if ((b = e.target.closest('[data-g]'))) { cur = +b.getAttribute('data-g'); history.replaceState(null, '', '?group=' + cur); A.keepFocus(render); }
    else if (e.target.closest('[data-new]')) {
      A.ask({ title: 'Новая группа', label: 'Название', placeholder: 'Например, ИБ-301', ok: 'Создать', maxlength: 100 }).then(function (name) {
        if (!name) return;
        A.api('POST', 'groups', { name: name }).then(function (r) { G.push(r.group); G.sort(function (a, c) { return a.name.localeCompare(c.name, 'ru', { numeric: true }); }); cur = r.group.id; render(); });
      });
    } else if (e.target.closest('[data-rename]')) {
      A.ask({ title: 'Переименовать группу', label: 'Название', value: g.name, ok: 'Сохранить', maxlength: 100 }).then(function (name) {
        if (name && name !== g.name) A.api('PATCH', 'groups/' + g.id, { name: name }).then(function (r) { replace(r.group); render(); });
      });
    } else if (e.target.closest('[data-del]')) {
      A.confirm({ title: 'Удалить группу «' + g.name + '»?', text: 'Аккаунты студентов и их баллы сохранятся — студенты просто останутся без группы. Тесты группы не удалятся.', ok: 'Удалить группу', danger: true }).then(function (yes) {
        if (yes) A.api('DELETE', 'groups/' + g.id).then(function () { G = G.filter(function (x) { return x.id !== g.id; }); cur = G[0] ? G[0].id : null; render(); A.toast('Группа удалена'); });
      });
    } else if ((b = e.target.closest('[data-addtest]'))) A.api('POST', 'groups/' + g.id + '/tests', { test: b.getAttribute('data-addtest'), attach: true }).then(function (r) { replace(r.group); render(); });
    else if ((b = e.target.closest('[data-untest]'))) A.api('POST', 'groups/' + g.id + '/tests', { test: b.getAttribute('data-untest'), attach: false }).then(function (r) { replace(r.group); render(); });
    else if (e.target.closest('[data-addst]')) addStudent(g);
    else if ((b = e.target.closest('[data-rmst]'))) {
      var sid = +b.getAttribute('data-rmst'), st = g.students.filter(function (x) { return x.id === sid; })[0];
      A.confirm({ title: 'Убрать ' + st.name + ' из группы?', text: st.pending ? 'Приглашение перестанет действовать.' : 'Аккаунт студента и его баллы сохранятся.', ok: 'Убрать', danger: true }).then(function (yes) {
        if (yes) A.api('DELETE', 'groups/' + g.id + '/students/' + sid).then(function (r) { replace(r.group); render(); });
      });
    }
  });

  function addStudent(g) {
    A.form({
      title: 'Добавить студента', ok: 'Добавить',
      html: '<div class="field"><label for="st-email">Почта студента</label><input class="input" id="st-email" type="email" placeholder="ivanov@study.utmn.ru" autocomplete="off"></div>' +
        '<div class="field"><label for="st-name">Фамилия и имя <span class="field__hint">— если студент ещё не зарегистрирован</span></label><input class="input" id="st-name" autocomplete="off" placeholder="Иванов Иван"></div>' +
        '<p class="hint" style="margin:0">Есть аккаунт — студент сразу попадёт в группу. Нет — появится бледным, пока не перейдёт по ссылке-приглашению и не задаст пароль.</p>',
      collect: function (d) {
        var email = d.querySelector('#st-email').value.trim();
        if (!/^\S+@\S+\.\S+$/.test(email)) return { error: 'Укажите почту' };
        return { value: { email: email, name: d.querySelector('#st-name').value.trim() } };
      }
    }).then(function (v) {
      if (!v) return;
      A.api('POST', 'groups/' + g.id + '/students', v).then(function (r) {
        replace(r.group); render();
        if (r.inviteUrl && !r.sent) {
          A.sheet({
            title: 'Отправьте ссылку студенту', size: 'md',
            body: '<p class="small" style="margin:0">Почта на сервере не настроена, поэтому письмо не ушло. Скопируйте ссылку-приглашение и отправьте студенту сами — по ней он задаст пароль и войдёт.</p>' +
              '<div class="codebox"><span class="grow" style="word-break:break-all">' + esc(r.inviteUrl) + '</span><button type="button" class="btn btn--primary btn--sm" data-copy-text="' + esc(r.inviteUrl) + '">' + ic('copy', 15) + 'Скопировать</button></div>',
            foot: '<button type="button" class="btn" data-x>Готово</button>'
          });
        } else A.toast(r.sent ? 'Приглашение отправлено на почту' : 'Студент добавлен в группу');
      });
    });
  }

  render();
})();
