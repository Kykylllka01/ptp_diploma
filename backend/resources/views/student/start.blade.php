@extends('layouts.app')
@section('header') @include('partials.hdr-student') @endsection
@section('content')
@php $t = $appData['test']; @endphp
<main class="wrap wrap--mid" style="max-width:720px">
  <a class="backlink" href="{{ route('student.tests') }}"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>Мои тесты</a>
  <div class="glass" style="margin-top:14px;padding:28px;border-radius:28px;text-align:center">
    <div class="small" style="color:var(--tsu-blue-dark);font-weight:600">{{ $t['subtitle'] }}</div>
    <h1 class="h1" style="margin-top:6px">{{ $t['title'] }}</h1>
    <div class="facts">
      <div class="fact glass glass--solid" style="box-shadow:none;border:1px solid var(--border)"><span class="ticon ticon--lg" style="margin:0 auto 10px;background:#E1F2FB;color:#0072BC"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/></svg></span><b>{{ $t['questions'] }}</b><span>{{ $t['questionsLabel'] }}</span></div>
      <div class="fact glass glass--solid" style="box-shadow:none;border:1px solid var(--border)"><span class="ticon ticon--lg" style="margin:0 auto 10px;background:#EFE8FB;color:#5B3BA8"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><path d="M12 21a8 8 0 1 0 0-16 8 8 0 0 0 0 16Z"/><path d="M12 9v4l2 2M9 2h6"/></svg></span><b>{{ $t['minutes'] ?: '∞' }}</b><span>{{ $t['minutes'] ? 'минут' : 'без лимита' }}</span></div>
      <div class="fact glass glass--solid" style="box-shadow:none;border:1px solid var(--border)"><span class="ticon ticon--lg" style="margin:0 auto 10px;background:#E2F3EA;color:#1F6B45"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 11a8 8 0 1 1 2.3 5.7"/><path d="M4 4v7h7"/></svg></span><b>{{ $t['attemptsLeft'] }}</b><span>{{ $t['attemptsLabel'] }}</span></div>
    </div>
    @if ($t['closing'])
      <div class="chip chip--amber" style="margin-top:18px;height:32px;padding:0 14px;font-size:13px">{{ $t['closing'] }}</div>
    @endif
    <div class="eyebrow" style="text-align:left;margin-top:24px">Как проходит тест</div>
    @if ($t['adaptive'])
      <p class="small" style="text-align:left">Вы начнёте с лёгкого уровня. Наберите не менее {{ $t['threshold'] }}%, чтобы открыть следующий. После успешного уровня можно завершить тест с заработанным баллом.</p>
    @endif
    <div class="choose2" style="gap:10px;margin-top:10px;text-align:left">
      <div class="crit2" style="margin:0"><span class="ticon" style="background:#E2F3EA;color:#1F6B45">✓</span><div><b>Автосохранение</b><p>Каждый ответ сохраняется сразу. Если закроете вкладку, продолжите с того же места.</p></div></div>
      <div class="crit2" style="margin:0"><span class="ticon" style="background:#E1F2FB;color:#0072BC"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 21V4M5 4h12l-2 4 2 4H5"/></svg></span><div><b>Можно пропускать</b><p>Отметьте трудный вопрос флажком и вернитесь к нему в конце.</p></div></div>
      @if ($t['review'])
      <div class="crit2" style="margin:0"><span class="ticon" style="background:rgba(11,46,79,.06);color:#0B2E4F"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg></span><div><b>Разбор после сдачи</b><p>Вы увидите баллы по каждому вопросу и советы, что повторить.</p></div></div>
      @endif
      @if ($t['strict'])
      <div class="crit2" style="margin:0"><span class="ticon" style="background:#FDE8E6;color:#A3201A"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6Z"/><path d="M12 8v4M12 16h.01"/></svg></span><div><b>Строгий контроль</b><p>Не уходите со вкладки: вопросы скроются, а преподаватель увидит уход.</p></div></div>
      @endif
    </div>
    @if ($t['canStart'])
      @if ($t['adaptive'])
        <form method="post" action="{{ $t['startUrl'] }}" style="margin-top:24px">
          @csrf
          <button type="submit" class="btn btn--primary btn--lg">Начать лёгкий уровень</button>
        </form>
      @else
      <a class="btn btn--primary btn--lg" href="{{ $t['startUrl'] }}" style="margin-top:24px;min-width:200px;min-height:52px;font-size:16px">Начать <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg></a>
      @endif
    @else
      <p class="muted" style="margin-top:24px">{{ $t['attemptsLeft'] < 1 ? 'Попытки закончились.' : ($t['questions'] < 1 ? 'В тесте пока нет вопросов.' : 'Тест сейчас закрыт.') }}</p>
    @endif
  </div>
</main>
@endsection
