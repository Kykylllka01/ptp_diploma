@extends('layouts.app')
@section('header') @include('partials.hdr-auth') @endsection
@section('content')
<main class="auth2 auth2--single">
  <section class="glass auth2__card" style="min-height:0;text-align:center">
    <div class="okhero__icon"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></div>
    <h2 style="margin-top:16px">Аккаунт создан</h2>
    <p class="muted" style="margin:0 0 20px">@if ($group)Вы в группе «{{ $group }}». Тесты группы появятся в разделе «Мои тесты».@elseВы ещё не в группе — попросите у преподавателя ссылку или код группы, либо он добавит вас по почте.@endif</p>
    <a class="btn btn--primary btn--lg btn--block" href="{{ route('student.tests') }}">Перейти к тестам</a>
  </section>
</main>
@endsection
