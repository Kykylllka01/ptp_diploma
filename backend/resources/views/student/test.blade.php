@extends('layouts.app')

@section('header')
@php $preview = ($appData['mode'] ?? '') === 'preview'; @endphp
<header class="hdr phdr">
  <div class="phdr__in">
    <span class="logo"><span class="logo__pill">ТюмГУ</span></span>
    <div class="grow" style="min-width:0">
      <div class="xsmall muted">{{ $appData['course'] }}{{ ! empty($appData['me']['group']) && ! $preview ? ' · '.$appData['me']['group'] : '' }}</div>
      <div class="phdr__title test-header__title">{{ $testTitle }}</div>
    </div>
    <span class="small row gap-s" id="top-save" style="font-weight:600" aria-live="polite"></span>
    <div class="timer" id="timer" role="timer" aria-label="Осталось времени" style="background:var(--navy);color:#fff;font-weight:700"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2M9 2h6"/></svg><span>--:--</span></div>
    <span class="me me--student" aria-hidden="true" style="cursor:default">{{ $appData['me']['initials'] }}</span>
  </div>
</header>
@if ($preview)
  <div class="preview-bar"><div class="preview-bar__in"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>Так тест видит студент. Это предпросмотр: ответы не сохраняются в журнал.<a href="{{ $appData['exitUrl'] }}">Выйти из предпросмотра</a></div></div>
@endif
<div class="test-progress" style="max-width:1100px;margin:16px auto 0;border-radius:99px;overflow:hidden;background:rgba(11,46,79,.08);height:6px"><div id="test-progress" style="width:0;height:6px;background:var(--tsu-blue)"></div></div>
@endsection

@section('content')
<main class="page player-wrap">
  <div>
    <section class="card player">
      <div class="row" style="flex-wrap:wrap">
        <span class="row small" id="q-label" style="gap:10px"></span><span class="grow"></span>
        <button type="button" class="btn btn--sm btn--flag" id="flag" aria-pressed="false"></button>
      </div>
      <div id="q-context" style="margin-top:12px"></div>
      <h1 class="player__q" id="q-text" tabindex="-1"></h1>
      <div class="small muted" id="q-hint" style="margin-top:10px"></div>
      <div id="q-body" style="margin-top:16px"></div>
      <div id="feedback" style="margin-top:16px" aria-live="polite" hidden></div>
    </section>
    <div class="row" style="justify-content:space-between;margin-top:16px">
      <button type="button" class="btn btn--lg" id="prev"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>Назад</button>
      <button type="button" class="btn btn--primary btn--lg" id="next">Далее</button>
    </div>
  </div>

  <aside class="card">
    <div class="row" style="justify-content:space-between"><b>Вопросы</b><span class="xsmall muted" id="answered"></span></div>
    <div class="qnav" id="qnav"></div>
    <div class="legend" id="legend"></div>
    <button type="button" class="btn btn--dark btn--lg btn--block" id="finish" style="margin-top:16px">{{ empty($appData['attempt']['level']) ? 'Завершить тест' : 'Сдать уровень' }}</button>
    <div class="xsmall muted save-status" style="margin-top:12px;text-align:center" id="autosave" role="status">Если время выйдет, {{ empty($appData['attempt']['level']) ? 'тест' : 'уровень' }} сдастся сам с сохранёнными ответами</div>
  </aside>
</main>
@endsection
