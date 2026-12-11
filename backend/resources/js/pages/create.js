/* «Новый тест»: выбор — генерация с ИИ или ручная сборка; для ручной — название и вид теста. */
(function () {
  var A = window.App, ic = A.ic;
  function open() {
    var format = 'classic';
    A.sheet({
      title: 'Параметры теста', size: 'md',
      body: '<div><label class="lbl2" for="t-title">Название</label><input class="input input--lg" id="t-title" maxlength="255" placeholder="Например, Контрольная: ключи и связи" autocomplete="off"></div>' +
        '<label class="row"><input type="checkbox" id="t-adaptive">Адаптивная сложность</label>' +
        '<p class="hint" id="t-adaptive-hint" hidden>Три уровня по 15 вопросов. Порог перехода — 85%. Изменить правила можно в параметрах теста.</p>' +
        '<div id="t-formats"><span class="lbl2">Вид теста</span><div class="choose2" style="gap:10px">' +
          '<button type="button" class="addtile" data-format="classic" aria-pressed="true" style="border-color:var(--tsu-blue);box-shadow:0 0 0 3px rgba(0,114,188,.1)"><span class="ticon ticon--lg" style="background:#0072BC;color:#fff">' + ic('list', 20) + '</span><b>Классический</b><span>Одни вопросы по порядку для всех</span></button>' +
          '<button type="button" class="addtile" data-format="bank" aria-pressed="false"><span class="ticon ticon--lg" style="background:rgba(11,46,79,.06);color:var(--navy)">' + ic('grid', 20) + '</span><b>С банком вопросов</b><span>Каждому свой набор из банка</span></button>' +
        '</div></div><div class="field__error" id="t-err" role="alert"></div>',
      foot: '<button type="button" class="btn btn--primary btn--lg" id="t-next" style="min-width:160px">Далее</button>',
      init: function (s) {
        var input = s.$('#t-title');
        var adaptive = s.$('#t-adaptive');
        input.focus();
        adaptive.addEventListener('change', function () {
          s.$('#t-formats').hidden = adaptive.checked;
          s.$('#t-adaptive-hint').hidden = !adaptive.checked;
        });
        s.el.addEventListener('click', function (e) {
          var f = e.target.closest('[data-format]');
          if (f) {
            format = f.getAttribute('data-format');
            s.$$('[data-format]').forEach(function (b) {
              var on = b === f;
              b.setAttribute('aria-pressed', on);
              b.style.borderColor = on ? 'var(--tsu-blue)' : '';
              b.style.boxShadow = on ? '0 0 0 3px rgba(0,114,188,.1)' : '';
            });
          }
          if (e.target.closest('#t-next')) submit();
        });
        input.addEventListener('keydown', function (e) { if (e.key === 'Enter') submit(); });
        function submit() {
          var title = input.value.trim();
          if (!title) { s.$('#t-err').textContent = 'Назовите тест'; input.focus(); return; }
          var btn = s.$('#t-next');
          btn.disabled = true;
          A.api('POST', 'tests', { title: title, format: adaptive.checked ? 'classic' : format, adaptive: adaptive.checked }).then(function (r) { location.href = r.editUrl; })
            .catch(function () { btn.disabled = false; });
        }
      }
    });
  }
  A.$('#manual').addEventListener('click', open);
  if (A.param('manual')) open();
})();
