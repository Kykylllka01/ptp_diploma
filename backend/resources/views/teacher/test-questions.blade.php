@extends('layouts.app')
@section('header') @include('partials.hdr-teacher') @endsection
@section('content')
<main class="wrap">
  @include('partials.test-head', ['tab' => 'questions'])
  <div class="tlayout tlayout--wide">
    <aside class="side">@stack('side')<div class="glass filters" id="filters"></div></aside>
    <section id="main"></section>
  </div>
</main>
@endsection
