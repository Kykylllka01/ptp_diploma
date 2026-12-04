@extends('layouts.app')
@section('header') @include('partials.hdr-auth') @endsection
@section('content')
<main class="auth2 auth2--single">
  <section class="glass auth2__card" style="min-height:0">
    <h2>Регистрация</h2>
    <form method="POST" action="{{ route('register') }}" novalidate>
      @csrf
      @if ($errors->any())<div class="errbox" role="alert">{{ $errors->first() }}</div>@endif
      <input class="input" name="name" value="{{ old('name') }}" autocomplete="name" placeholder="Фамилия и имя" aria-label="Фамилия и имя" required autofocus>
      <input class="input" type="email" name="email" value="{{ old('email') }}" autocomplete="email" placeholder="Почта" aria-label="Почта" required>
      <input class="input" type="password" name="password" autocomplete="new-password" placeholder="Пароль — не короче 8 символов" aria-label="Пароль" required minlength="8">
      @php $hasCode = old('code', $code) !== ''; @endphp
      <button type="button" class="linkbtn" data-code-toggle @if ($hasCode) hidden @endif style="align-self:flex-start">+ У меня есть код группы</button>
      <input class="input" name="code" id="code" value="{{ old('code', $code) }}" placeholder="Код группы от преподавателя" aria-label="Код группы" autocomplete="off" @unless ($hasCode) hidden @endunless style="text-transform:uppercase;letter-spacing:.06em">
      <p class="hint" style="margin:0">Студенческая почта (@study.utmn.ru) или код группы — аккаунт студента. Другая почта — аккаунт преподавателя.</p>
      <button type="submit" class="btn btn--primary btn--lg btn--block" style="min-height:50px">Создать аккаунт</button>
      @if (! empty($ssoUrl))
        <a class="sso" href="{{ $ssoUrl }}"><span class="logo__pill">ТюмГУ</span>Войти с учётной записью ТюмГУ</a>
      @else
        <button type="button" class="sso" data-sso><span class="logo__pill">ТюмГУ</span>Войти с учётной записью ТюмГУ</button>
        <p class="hint" id="sso-note" hidden>Вход через единую учётную запись ТюмГУ пока не подключён к этому сайту. Войдите по почте и паролю или зарегистрируйтесь — это займёт минуту.</p>
      @endif
      <a class="linkbtn" href="{{ route('login') }}" style="text-align:center;text-decoration:none;margin-top:4px">Уже есть аккаунт? Войти</a>
    </form>
  </section>
</main>
@endsection
