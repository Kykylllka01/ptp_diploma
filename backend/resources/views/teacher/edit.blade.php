@extends('layouts.app')
@section('header') @include('partials.hdr-teacher') @endsection
@section('content')
<main class="wrap">
  <a class="backlink" href="{{ $appData['test']['urls']['questions'] }}"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>Назад</a>
  <h1 class="h1" style="margin:8px 0 20px">{{ $appData['test']['title'] }}</h1>
  <div class="tlayout tlayout--wide">
    <aside class="side"><div class="glass" style="padding:14px" id="types"></div></aside>
    <section id="list"></section>
  </div>
  <div class="glass stickybar" id="bar"></div>
</main>
@endsection
