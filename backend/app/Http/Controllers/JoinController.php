<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Регистрация студента по ссылке-приглашению группы: /join/{код}. Без кода зарегистрироваться нельзя —
 * так в систему попадают только студенты, которым преподаватель дал ссылку, и сразу в свою группу.
 * Перейти в другую группу сам студент не может (иначе по чужой ссылке он увидел бы чужие тесты) — это делает преподаватель.
 */
class JoinController extends Controller
{
    /** Ссылка группы: гостю — регистрация с кодом, вошедшему студенту без группы — вступить. */
    public function show(string $code)
    {
        $group = $this->openGroup($code);
        if (! Auth::check()) {
            return redirect()->route('register', ['code' => $code]);
        }

        return view('auth.join', [
            'title' => $group ? 'Группа '.$group->name : 'Ссылка недействительна',
            'group' => $group,
            'user' => Auth::user(),
            'code' => $code,
        ]);
    }

    /** Студент без группы (создан из консоли) вступает в группу по ссылке. Сменить группу так нельзя. */
    public function accept(Request $request, string $code)
    {
        $group = $this->openGroup($code);
        $user = $request->user();
        abort_unless($group && $user->role === User::ROLE_STUDENT && $user->group_id === null, 403);
        $user->update(['group_id' => $group->id]);

        return redirect()->route('student.tests')->with('status', 'Вы в группе «'.$group->name.'»');
    }

    private function openGroup(string $code): ?Group
    {
        $code = $this->normalize($code);

        return $code === '' ? null : Group::where('invite_code', $code)->where('invite_open', true)->first();
    }

    /** Код или вставленная целиком ссылка: берём последний фрагмент, только буквы и цифры. */
    private function normalize(string $code): string
    {
        $code = mb_strtolower(trim($code));
        $slash = strrpos($code, '/');
        $code = $slash === false ? $code : substr($code, $slash + 1);

        return preg_match('/^[a-z0-9]{6,32}$/', $code) ? $code : '';
    }

    /** «иВАНОВ» → «Иванов», «анна-мария» → «Анна-Мария». */
    private function word(string $s): string
    {
        $s = preg_replace('/\s+/u', ' ', trim($s));

        return mb_convert_case(mb_strtolower($s), MB_CASE_TITLE);
    }
}
