@php
    $unread = (int) ($appData['unread'] ?? 0);
    $showCreate = request()->routeIs('teacher.home', 'teacher.create');
@endphp
<header class="hdr">
  <div class="hdr__in">
    @include('partials.logo', ['href' => route('teacher.home')])
    <nav class="hnav" aria-label="Разделы">
      <a href="{{ route('teacher.home') }}" @class(['on' => ($active ?? '') === 'home']) @if (($active ?? '') === 'home') aria-current="page" @endif>Главная</a>
      <a href="{{ route('teacher.journal') }}" @class(['on' => ($active ?? '') === 'journal']) @if (($active ?? '') === 'journal') aria-current="page" @endif>Журнал</a>
    </nav>
    <div class="hdr__end">
      @if ($showCreate)
        <a href="{{ route('teacher.create') }}" class="btn btn--primary btn--sm btn--create"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg><span>Создать тест</span></a>
      @endif
      <div class="anchor">
        <button type="button" class="bell" data-pop="notif" aria-haspopup="true" aria-expanded="false" aria-label="Уведомления">
          <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
          <span class="bell__n" @if (! $unread) hidden @endif>{{ $unread > 9 ? '9+' : $unread }}</span>
        </button>
        <div class="pop notif" id="notif" hidden role="dialog" aria-label="Уведомления">
          <div class="notif__head"><b>Уведомления</b><div class="row"><button type="button" class="linkbtn" data-read-all>Прочитать все</button>
            <button type="button" class="iconbtn iconbtn--plain" data-pop-close aria-label="Закрыть" style="width:28px;height:28px"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button></div></div>
          <div class="notif__list" id="notif-list"></div>
        </div>
      </div>
      @include('partials.avatar-menu')
    </div>
  </div>
</header>
