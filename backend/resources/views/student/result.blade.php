@extends('layouts.app')
@section('header') @include('partials.hdr-student') @endsection
@section('content')
<main class="wrap wrap--narrow">
  <a class="backlink" href="{{ route('student.results') }}"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>Результаты</a>
  @isset($appData['adaptive'])
    @php $progress = $appData['adaptive']; @endphp
    <section class="glass glass--pad mt" aria-labelledby="level-summary">
      <div class="small muted">{{ $appData['attempt']['title'] }}</div>
      <h1 class="h2" id="level-summary">{{ $progress['level'] }} уровень</h1>
      @if (! $appData['attempt']['final'])
        <p><strong>Уровень на проверке</strong></p>
        <p class="small muted">Можно закрыть страницу и вернуться позже. Решение о переходе появится после оценки всех ответов.</p>
      @else
        <p><strong>{{ $progress['levelScore'] !== null ? 'Уровень пройден' : 'Уровень не пройден' }}</strong> · {{ str_replace('.', ',', (string) $progress['percent']) }}% при пороге {{ $progress['threshold'] }}%</p>
      @endif
      @if ($progress['bestScore'] !== null)
        <p>Лучший результат за тест — <strong>{{ $progress['bestScore'] }} из 100</strong></p>
      @elseif ($appData['attempt']['final'])
        <p><strong>Не зачтено</strong></p>
      @endif
      @if ($progress['latest'] && $progress['nextUrl'])
        @if ($progress['deadline'])
          <p class="small muted">Ваш срок сдачи — {{ $progress['deadline'] }}</p>
        @endif
        <div class="row" style="flex-wrap:wrap;gap:8px">
          <form method="post" action="{{ $progress['nextUrl'] }}">
            @csrf
            <button type="submit" class="btn btn--primary">Начать {{ mb_strtolower($progress['nextLevel']) }} уровень</button>
          </form>
          <button type="button" class="btn" id="finish-adaptive">Завершить тест</button>
        </div>
      @elseif ($progress['state'] === 'active')
        <a class="btn btn--primary" href="{{ $progress['resumeUrl'] }}">Продолжить текущий уровень</a>
      @elseif ($progress['latest'] && in_array($progress['state'], ['finished', 'unavailable'], true))
        <p class="small muted">Тест завершён.</p>
      @elseif (! $progress['latest'] && $appData['attempt']['final'])
        <a class="btn" href="{{ route('student.start', $progress['testCode']) }}">Открыть текущий результат</a>
      @endif
    </section>
  @endisset
  <div id="app" style="margin-top:12px"></div>
</main>
@endsection
