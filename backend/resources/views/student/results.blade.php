@extends('layouts.app')
@section('header') @include('partials.hdr-student') @endsection
@section('content')
<main class="wrap">
  <div class="head"><div><div class="eyebrow">{{ $appData['me']['group'] ? $appData['me']['group'].' · ' : '' }}{{ $appData['course'] }}</div><h1 class="h1">Результаты</h1></div></div>
  <div id="app"></div>
</main>
@endsection
