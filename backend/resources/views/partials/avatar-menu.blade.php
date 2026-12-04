@php $me = $me ?? ($appData['me'] ?? null); @endphp
@if ($me)
<div class="anchor">
  <button type="button" class="me {{ ($student ?? false) ? 'me--student' : '' }}" data-pop="me-pop" aria-haspopup="true" aria-expanded="false" aria-label="Профиль: {{ $me['name'] }}">
    @if (! empty($me['avatar']))<img src="{{ $me['avatar'] }}" alt="">@else{{ $me['initials'] }}@endif
  </button>
  <div class="pop pop--menu" id="me-pop" hidden>
    <div class="pop__who"><b>{{ $me['name'] }}</b><span>{{ $me['email'] }}</span></div>
    <a class="pop__item" href="{{ route('profile') }}"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>Профиль</a>
    <form method="POST" action="{{ route('logout') }}" style="margin:0">@csrf
      <button type="submit" class="pop__item"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 4h4v16h-4"/><path d="M10 8l-4 4 4 4"/><path d="M6 12h10"/></svg>Выйти</button>
    </form>
  </div>
</div>
@endif
