@extends('layouts.app')
@php($title = $heading)

{{-- Страница ошибки в стиле сайта: понятный текст по-русски и дорога назад вместо английской заглушки Laravel --}}
@section('header') @include('partials.hdr-auth') @endsection
@section('content')
<main class="auth2 auth2--single">
  <div class="glass auth2__card" style="text-align: center; align-items: center; min-height: 0; gap: 14px">
    <div class="error-code" aria-hidden="true">{{ $code }}</div>
    <div>
      <h1 class="page-title auth-card__title">{{ $heading }}</h1>
      <p class="page-sub" style="margin-top: 8px">{{ $text }}</p>
    </div>
    <div class="row-wrap" style="justify-content: center; gap: 10px">
      @if ($code == 419)
        <a href="{{ url()->previous() }}" class="btn btn--primary">Вернуться и обновить</a>
      @else
        <a href="{{ url('/') }}" class="btn btn--primary">На главную</a>
        @if (url()->previous() !== url()->current())
          <a href="{{ url()->previous() }}" class="btn">Назад</a>
        @endif
      @endif
    </div>
  </div>
</main>
@endsection
