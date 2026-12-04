@extends('layouts.app')

@section('header')
  @include('partials.hdr-user', ['active' => ''])
@endsection

@section('content')
<main class="wrap wrap--mid">
  <div class="head"><div><div class="eyebrow">{{ $user->isAdmin() ? 'Администратор' : (($user->isTeacher() ? 'Преподаватель' : 'Студент').' · '.$course->title) }}</div><h1 class="h1">Профиль</h1></div></div>

  @if (session('status'))<div class="okbox" role="status" style="margin-bottom:14px">{{ session('status') }}</div>@endif
  @if ($errors->any())<div class="errbox" role="alert" style="margin-bottom:14px">{{ $errors->first() }}</div>@endif

  <div class="acols" style="margin-top:0">
    <div class="qed" style="gap:12px">
      <section class="glass glass--pad">
        <h2 class="h3">Данные</h2>
        <div class="row" style="gap:16px;margin-top:14px;padding-bottom:16px;border-bottom:1px solid var(--divider)">
          @if ($user->avatarUrl())
            <img class="avatar avatar--xl avatar--img" src="{{ $user->avatarUrl() }}" alt="Ваш аватар">
          @else
            <span class="avatar avatar--xl" style="background:var(--navy);color:#fff">{{ $user->initials }}</span>
          @endif
          <div class="qed" style="gap:8px">
            <div class="row">
              <form method="POST" action="{{ route('profile.avatar') }}" enctype="multipart/form-data">
                @csrf
                <label class="btn btn--sm btn--file">{{ $user->avatar_path ? 'Заменить фото' : 'Загрузить фото' }}<input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" class="sr-only" onchange="this.form.submit()"></label>
              </form>
              @if ($user->avatar_path)
                <form method="POST" action="{{ route('profile.avatar.delete') }}">@csrf @method('DELETE')<button type="submit" class="btn btn--sm">Удалить</button></form>
              @endif
            </div>
            <div class="muted xsmall">JPG, PNG или WebP до 5 МБ</div>
          </div>
        </div>
        <form method="POST" action="{{ route('profile.update') }}" class="qed" style="margin-top:16px">
          @csrf
          <label><span class="lbl2">Фамилия и имя</span><input class="input" name="name" value="{{ old('name', $user->name) }}" required maxlength="100"></label>
          <label><span class="lbl2">Как к вам обращаться</span><input class="input" name="full_name" value="{{ old('full_name', $user->full_name) }}" maxlength="150"></label>
          <label><span class="lbl2">Почта для входа</span><input class="input" value="{{ $user->email }}" disabled></label>
          @if ($user->role === 'student')
            <label><span class="lbl2">Группа</span><input class="input" value="{{ $user->group?->name ?: 'не в группе' }}" disabled></label>
          @endif
          <button type="submit" class="btn btn--primary" style="align-self:flex-start">Сохранить</button>
        </form>
      </section>
    </div>
    <div class="qed" style="gap:12px">
      <section class="glass glass--pad">
        <h2 class="h3">Смена пароля</h2>
        <form method="POST" action="{{ route('profile.password') }}" class="qed" style="margin-top:14px">
          @csrf
          <label><span class="lbl2">Текущий пароль</span><input class="input" type="password" name="current_password" autocomplete="current-password" required></label>
          <label><span class="lbl2">Новый пароль <span class="muted" style="font-weight:400">— от 8 символов</span></span><input class="input" type="password" name="password" autocomplete="new-password" required minlength="8"></label>
          <label><span class="lbl2">Повтор</span><input class="input" type="password" name="password_confirmation" autocomplete="new-password" required minlength="8"></label>
          <button type="submit" class="btn" style="align-self:flex-start">Изменить пароль</button>
        </form>
      </section>
      @if ($user->isTeacher())
        <section class="glass glass--pad">
          <h2 class="h3">Курс «{{ $course->title }}»</h2>
          <div class="qed" style="gap:8px;margin-top:12px">
            @foreach ($stats as [$label, $value])
              <div class="row small" style="justify-content:space-between"><span class="muted">{{ $label }}</span><b>{{ $value }}</b></div>
            @endforeach
          </div>
        </section>
      @elseif ($user->isAdmin())
        <section class="glass glass--pad">
          <h2 class="h3">Администрирование</h2>
          <p class="muted small">Преподаватели, их доступ и пароли.</p>
          <a href="{{ route('admin.index') }}" class="btn btn--sm">К преподавателям</a>
        </section>
      @endif
    </div>
  </div>
</main>
@endsection
