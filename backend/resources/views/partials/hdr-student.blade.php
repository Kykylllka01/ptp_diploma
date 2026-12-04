<header class="hdr">
  <div class="hdr__in">
    @include('partials.logo', ['href' => route('student.tests')])
    <nav class="hnav" aria-label="Разделы">
      <a href="{{ route('student.tests') }}" @class(['on' => ($active ?? '') === 'tests']) @if (($active ?? '') === 'tests') aria-current="page" @endif>Мои тесты</a>
      <a href="{{ route('student.results') }}" @class(['on' => ($active ?? '') === 'results']) @if (($active ?? '') === 'results') aria-current="page" @endif>Результаты</a>
    </nav>
    <div class="hdr__end">@include('partials.avatar-menu', ['student' => true])</div>
  </div>
</header>
