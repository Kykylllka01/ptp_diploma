@php $t = $appData['test']; $tab = $tab ?? 'questions'; @endphp
<div class="thead">
  <span class="thead__icon" style="{{ $t['cover']['image'] ? "background-image:url('".e($t['cover']['image'])."')" : 'color:'.$t['cover']['ink'] }}">
    @unless ($t['cover']['image'])<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 3h7l5 5v11a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z"/><path d="M9 9h6M9 13h6M9 17h3"/></svg>@endunless
  </span>
  <div class="grow">
    <a class="backlink" href="{{ route('teacher.home') }}"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>Мои тесты</a>
    <div class="thead__title"><h1 id="t-title">{{ $t['title'] }}</h1><span class="chip chip-state--{{ $t['state'] }}" id="t-state">{{ $t['stateLabel'] }}</span></div>
  </div>
  <div class="head__end" id="t-actions">
    <a class="btn" href="{{ $t['previewUrl'] }}"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><path d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>Глазами студента</a>
    @if ($t['status'] === 'draft')
      <button type="button" class="btn btn--primary" data-publish><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 3L10 14"/><path d="M21 3l-7 18-4-7-7-4Z"/></svg>Опубликовать</button>
    @else
      <button type="button" class="btn" data-copy-text="{{ $t['studentUrl'] }}" data-copy-done="Ссылка для студентов скопирована"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 14a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-1 1"/><path d="M14 10a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l1-1"/></svg>Ссылка для студентов</button>
    @endif
  </div>
</div>
@php $nav = [['analytics', 'Аналитика', 'M4 20V10M10 20V4M16 20v-7M22 20H2'], ['questions', 'Вопросы', 'M9 6h11M9 12h11M9 18h11|M4 6h.01M4 12h.01M4 18h.01'], ['settings', 'Параметры', 'M4 7h10M18 7h2M4 17h4M12 17h8|M16 5v4M10 15v4']]; @endphp
@push('side')
<nav class="glass snav" aria-label="Разделы теста">
  @foreach ($nav as [$key, $label, $d])
    <a href="{{ $t['urls'][$key] }}" @class(['on' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">@foreach (explode('|', $d) as $p)<path d="{{ $p }}"/>@endforeach</svg>
      {{ $label }}@if ($key === 'questions')<span class="n" id="t-count">{{ $t['count'] }}</span>@endif
    </a>
  @endforeach
</nav>
@endpush
