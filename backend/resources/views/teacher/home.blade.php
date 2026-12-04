@extends('layouts.app')
@section('header') @include('partials.hdr-teacher') @endsection
@section('content')
<main class="wrap" id="app">
  <div class="head">
    <div><div class="eyebrow">Курс · {{ $appData['course'] }}</div><h1 class="h1">Мои тесты</h1></div>
    <div class="head__end" id="tools"></div>
  </div>
  <div id="list"></div>
</main>
@endsection
