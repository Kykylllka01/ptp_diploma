@extends('layouts.app')
@section('header') @include('partials.hdr-teacher') @endsection
@section('content')
<main class="wrap wrap--narrow">
  <a class="backlink" href="{{ $appData['backUrl'] }}"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>Аналитика теста</a>
  <div id="app" style="margin-top:12px"></div>
</main>
@endsection
