@extends('layouts.app')
@section('header') @include('partials.hdr-teacher') @endsection
@section('content')
<main class="wrap">
  <div class="head">
    <div><div class="eyebrow">Курс · {{ $appData['course'] }}</div><h1 class="h1">Журнал</h1></div>
    <div class="seg" role="tablist" aria-label="Журнал">
      <a href="{{ route('teacher.journal') }}" @class(['is-on' => $active === 'journal' && request()->routeIs('teacher.journal')]) style="padding:9px 14px"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 5h18v14H3Z"/><path d="M3 10h18M9 10v9"/></svg>Оценки</a>
      <a href="{{ route('teacher.groups') }}" @class(['is-on' => request()->routeIs('teacher.groups')]) style="padding:9px 14px"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z"/><path d="M2 21a7 7 0 0 1 14 0"/><path d="M17 3.5a4 4 0 0 1 0 7.5"/><path d="M22 21a7 7 0 0 0-4-6.3"/></svg>Группы</a>
    </div>
  </div>
  <div id="app"></div>
</main>
@endsection
