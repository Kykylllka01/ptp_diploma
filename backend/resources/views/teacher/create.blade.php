@extends('layouts.app')
@section('header') @include('partials.hdr-teacher') @endsection
@section('content')
<main class="wrap wrap--mid">
  <a class="backpill" href="{{ route('teacher.home') }}"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>Назад</a>
  <h1 class="h1" style="text-align:center;margin:20px 0 22px">Новый тест</h1>
  <div class="choose2">
    <a class="bigpick bigpick--ai" href="{{ route('teacher.create.ai') }}">
      <span class="bigpick__icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.8 4.7L18.5 9.5l-4.7 1.8L12 16l-1.8-4.7L5.5 9.5l4.7-1.8Z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8Z"/></svg></span>
      <b>Сгенерировать с ИИ</b><span>По материалам, за пару минут</span>
    </a>
    <button type="button" class="bigpick" id="manual">
      <span class="bigpick__icon"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20l1-4L16 5l3 3L8 19Z"/><path d="M14 7l3 3"/></svg></span>
      <b>Вручную</b><span>Свои вопросы с нуля</span>
    </button>
  </div>
</main>
@endsection
