@extends('layouts.app')
@section('header') @include('partials.hdr-user') @endsection
@section('content')
<main class="auth2 auth2--single">
  <section class="glass auth2__card" style="min-height:0">
    @if (! $group)
      <h2>Ссылка недействительна</h2>
      <p class="muted">Код группы не найден или вход по нему закрыт. Проверьте ссылку у преподавателя.</p>
      <a class="btn btn--primary btn--lg btn--block" href="{{ route('home') }}">На главную</a>
    @elseif ($user->role !== 'student')
      <h2>Это ссылка для студентов</h2>
      <p class="muted">Вы вошли как преподаватель. Чтобы зарегистрироваться студентом, выйдите и откройте ссылку снова.</p>
      <a class="btn btn--primary btn--lg btn--block" href="{{ route('home') }}">На главную</a>
    @elseif ($user->group_id === $group->id)
      <h2>Вы уже в группе «{{ $group->name }}»</h2>
      <a class="btn btn--primary btn--lg btn--block" href="{{ route('student.tests') }}">Мои тесты</a>
    @elseif ($user->group_id)
      <h2>Вы уже в другой группе</h2>
      <p class="muted">Перейти в группу «{{ $group->name }}» может помочь преподаватель: он добавит вас по почте {{ $user->email }}.</p>
      <a class="btn btn--primary btn--lg btn--block" href="{{ route('student.tests') }}">Мои тесты</a>
    @else
      <h2>Вступить в группу «{{ $group->name }}»?</h2>
      <p class="muted">Вы увидите тесты, которые преподаватель открыл для этой группы.</p>
      <form method="POST" action="{{ route('join.accept', $code) }}">@csrf<button type="submit" class="btn btn--primary btn--lg btn--block">Вступить</button></form>
    @endif
  </section>
</main>
@endsection
