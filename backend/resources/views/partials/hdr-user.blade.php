{{-- Шапка общих страниц (профиль, ошибки): по роли вошедшего --}}
@auth
  @php
    $u = auth()->user();
    $appData = ($appData ?? []) + ['me' => app(\App\Services\UiData::class)->me($u)];
    if ($u->role === 'teacher' && ! isset($appData['unread'])) { $appData['unread'] = app(\App\Services\Notifications::class)->unreadCount($u); }
  @endphp
  @if ($u->role === 'teacher') @include('partials.hdr-teacher', ['active' => $active ?? ''])
  @elseif ($u->role === 'student') @include('partials.hdr-student', ['active' => $active ?? ''])
  @else
    <header class="hdr"><div class="hdr__in">@include('partials.logo', ['href' => route('home')])
      <nav class="hnav"><a href="{{ route('admin.index') }}" class="on">Администрирование</a></nav>
      <div class="hdr__end">@include('partials.avatar-menu')</div></div></header>
  @endif
@else
  @include('partials.hdr-auth')
@endauth
