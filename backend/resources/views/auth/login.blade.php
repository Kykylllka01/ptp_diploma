@extends('layouts.app')
@section('header') @include('partials.hdr-auth') @endsection
@section('content')
<main class="auth2">
  <section class="auth2__hero">
    <span class="logo"><span class="logo__pill">ТюмГУ</span><span class="logo__name">Банк вопросов</span></span>
    <h1>Тесты по материалам за пару минут</h1>
    <ul>
      <li><span>✦</span>Загрузите лекцию или практикум — ИИ-агенты составят и проверят вопросы</li>
      <li><span>✦</span>Развёрнутые ответы оценивает ИИ строго по критериям</li>
      <li><span>✦</span>Баллы сразу в журнале и переносятся в Модеус в два шага</li>
    </ul>
  </section>
  <section class="glass auth2__card">
    <h2>Вход</h2>
    <form method="POST" action="{{ route('login') }}" novalidate>
      @csrf
      @if ($errors->any())<div class="errbox" role="alert">{{ $errors->first() }}</div>@endif
      @if (session('status'))<div class="okbox" role="status">{{ session('status') }}</div>@endif
      <input class="input" type="email" name="email" value="{{ old('email') }}" autocomplete="username" placeholder="Почта" aria-label="Почта" required autofocus>
      <input class="input" type="password" name="password" autocomplete="current-password" placeholder="Пароль" aria-label="Пароль" required>
      <div class="row" style="justify-content:space-between">
        <label class="small row gap-s" style="color:var(--text-2)"><input type="checkbox" name="remember" value="1" checked style="accent-color:var(--tsu-blue)"> Запомнить меня</label>
        <a class="linkbtn" href="{{ route('forgot') }}" style="text-decoration:none">Забыли пароль?</a>
      </div>
      <button type="submit" class="btn btn--primary btn--lg btn--block" style="min-height:50px">Войти</button>
      @if (! empty($ssoUrl))
        <a class="sso" href="{{ $ssoUrl }}"><span class="logo__pill">ТюмГУ</span>Войти с учётной записью ТюмГУ</a>
      @else
        <button type="button" class="sso" data-sso><span class="logo__pill">ТюмГУ</span>Войти с учётной записью ТюмГУ</button>
        <p class="hint" id="sso-note" hidden>Вход через единую учётную запись ТюмГУ пока не подключён к этому сайту. Войдите по почте и паролю или зарегистрируйтесь — это займёт минуту.</p>
      @endif
      <div class="or">нет аккаунта?</div>
      <a class="btn btn--soft btn--lg btn--block" href="{{ route('register') }}" style="min-height:48px">Зарегистрироваться</a>
      @if (app()->isLocal())
        <p class="hint" style="margin-top:4px">Демо (видно только при APP_ENV=local): преподаватель <span class="mono">teacher@utmn.local</span> / <span class="mono">teacher123</span>, студент <span class="mono">student@utmn.local</span> / <span class="mono">student123</span></p>
      @endif
    </form>
  </section>
</main>
@endsection
