<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\User;
use App\Support\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

/**
 * Открытая регистрация (2.0): зарегистрироваться может любой — без приглашения администратора.
 * Роль определяется по почте: студенческие домены (config ui.student_domains, по умолчанию study.utmn.ru)
 * и все, кто ввёл код группы, — студенты; остальные — преподаватели.
 * Студент, которого преподаватель добавил по почте, входит по ссылке-приглашению /invite/{token}.
 */
class RegisterController extends Controller
{
    public function show(Request $request)
    {
        return view('auth.register', [
            'title' => 'Регистрация',
            'ssoUrl' => config('ui.sso_url'),
            'code' => $this->normalize((string) $request->query('code', '')),
        ]);
    }

    public function store(Request $request)
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email:rfc|max:150|unique:users,email',
            'password' => ['required', Password::min(8)],
            'code' => 'nullable|string|max:200',
        ], [
            'name.required' => 'Укажите фамилию и имя',
            'email.required' => 'Укажите почту',
            'email.email' => 'Почта указана с ошибкой',
            'email.unique' => 'Эта почта уже зарегистрирована — войдите с ней',
            'password.required' => 'Придумайте пароль',
            'password.min' => 'Пароль — не короче 8 символов',
        ]);

        $group = null;
        if (filled($data['code'] ?? null)) {
            $group = Group::where('invite_code', $this->normalize($data['code']))->where('invite_open', true)->first();
            if (! $group) {
                return back()->withInput($request->except('password'))->withErrors(['code' => 'Такого кода группы нет — проверьте его у преподавателя']);
            }
        }

        $role = $group || self::isStudentEmail($data['email']) ? User::ROLE_STUDENT : User::ROLE_TEACHER;
        [$name, $full, $initials] = self::names($data['name']);
        $user = User::create([
            'name' => $name,
            'full_name' => $full,
            'initials' => $initials,
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => $role,
            'group_id' => $group?->id,
        ]);
        // Курс один на всех: создаётся при первой регистрации, если сидер ещё не запускали
        CurrentUser::course();

        Auth::login($user);
        $request->session()->regenerate();

        if ($role === User::ROLE_TEACHER) {
            return redirect()->route('teacher.home');
        }

        return view('auth.register-done', ['title' => 'Готово', 'group' => $group?->name]);
    }

    /** Студент, добавленный преподавателем по почте: задаёт пароль и входит. */
    public function invite(string $token)
    {
        $user = User::where('invite_token', $token)->first();

        return view('auth.invite', ['title' => 'Приглашение', 'invited' => $user, 'token' => $token]);
    }

    public function acceptInvite(Request $request, string $token)
    {
        $user = User::where('invite_token', $token)->firstOrFail();
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'password' => ['required', Password::min(8)],
        ], ['password.min' => 'Пароль — не короче 8 символов', 'name.required' => 'Укажите фамилию и имя']);
        [$name, $full, $initials] = self::names($data['name']);
        $user->forceFill(['name' => $name, 'full_name' => $full, 'initials' => $initials, 'password' => $data['password'], 'invite_token' => null])->save();
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('student.tests');
    }

    public static function isStudentEmail(string $email): bool
    {
        $domain = mb_strtolower((string) substr(strrchr($email, '@') ?: '', 1));
        foreach (config('ui.student_domains', []) as $d) {
            $d = mb_strtolower(trim($d));
            if ($d !== '' && ($domain === $d || str_ends_with($domain, '.'.$d))) {
                return true;
            }
        }

        return false;
    }

    /** «абрамова дарья» → [«Абрамова Дарья», «Дарья», «ДА»]. */
    public static function names(string $raw): array
    {
        $raw = trim((string) preg_replace('/\s+/u', ' ', $raw));
        $words = array_map(fn ($w) => mb_convert_case(mb_strtolower($w), MB_CASE_TITLE), explode(' ', $raw));
        $name = implode(' ', $words);
        $initials = mb_strtoupper(mb_substr($words[0] ?? '', 0, 1).mb_substr($words[1] ?? '', 0, 1));

        return [$name, implode(' ', array_slice($words, 1)) ?: null, $initials];
    }

    /** Код или вставленная целиком ссылка: последний фрагмент, только буквы и цифры. */
    private function normalize(string $code): string
    {
        $code = mb_strtolower(trim($code));
        $slash = strrpos($code, '/');
        $code = $slash === false ? $code : substr($code, $slash + 1);
        $code = preg_replace('/[^a-z0-9]/', '', $code);

        return preg_match('/^[a-z0-9]{6,32}$/', (string) $code) ? $code : '';
    }
}
