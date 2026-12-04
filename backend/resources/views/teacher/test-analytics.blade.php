@extends('layouts.app')
@section('header') @include('partials.hdr-teacher') @endsection
@section('content')
<main class="wrap">
  @include('partials.test-head', ['tab' => 'analytics'])
  <div class="tlayout">
    <aside class="side">@stack('side')</aside>
    <section id="main"></section>
  </div>
</main>
@endsection
