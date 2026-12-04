@extends('layouts.app')
@section('header') @include('partials.hdr-auth') @endsection
@section('content')
<main class="auth2 auth2--single">
  <section class="glass auth2__card" style="min-height:0">
    @if ($invited)
      <h2>Приглашение в группу</h2>
      <p class="muted small" style="margin:-8px 0 16px">Преподаватель добавил вас{{ $invited->group ? ' в группу «'.$invited->group->name.'»' : '' }}. Проверьте имя и придумайте пароль — с ним вы будете входить по почте <b>{{ $invited->email }}</b>.</p>
      <form method="POST" action="{{ url('invite/'.$token) }}" novalidate>
        @csrf
        @if ($errors->any())<div class="errbox" role="alert">{{ $errors->first() }}</div>@endif
        <input class="input" name="name" value="{{ old('name', $invited->name) }}" placeholder="Фамилия и имя" aria-label="Фамилия и имя" required>
        <input class="input" type="password" name="password" autocomplete="new-password" placeholder="Пароль — не короче 8 символов" aria-label="Пароль" required minlength="8" autofocus>
        <button type="submit" class="btn btn--primary btn--lg btn--block" style="min-height:50px">Войти в группу</button>
      </form>
    @else
      <h2>Ссылка недействительна</h2>
      <p class="muted">Приглашение уже использовано или отозвано. Если у вас есть аккаунт — просто войдите.</p>
      <a class="btn btn--primary btn--lg btn--block" href="{{ route('login') }}">Войти</a>
    @endif
  </section>
</main>
@endsection
