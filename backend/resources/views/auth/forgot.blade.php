@extends('layouts.app')
@section('header') @include('partials.hdr-auth') @endsection
@section('content')
<main class="auth2 auth2--single">
  <section class="glass auth2__card" style="min-height:0">
    <h2>Забыли пароль?</h2>
    <p class="small" style="margin:-6px 0 12px;line-height:1.55;color:var(--text-2)">Письма для восстановления сайт не отправляет. Поступите так:</p>
    <ul class="rules" style="margin-top:0">
      <li><span class="ticon" style="background:#E1F2FB;color:#0072BC;font-weight:700;font-size:12px">1</span><span><b>Студент</b> — напишите преподавателю: он выдаст временный пароль в разделе «Журнал → Группы».</span></li>
      <li><span class="ticon" style="background:#EFE8FB;color:#5B3BA8;font-weight:700;font-size:12px">2</span><span><b>Преподаватель</b> — обратитесь к администратору сайта: он задаст новый пароль.</span></li>
      <li><span class="ticon" style="background:#E2F3EA;color:#1F6B45;font-weight:700;font-size:12px">3</span><span>После входа смените пароль в профиле.</span></li>
    </ul>
    <a class="btn btn--primary btn--lg btn--block mt-l" href="{{ route('login') }}">Ко входу</a>
  </section>
</main>
@endsection
