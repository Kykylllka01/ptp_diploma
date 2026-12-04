<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLE_TEACHER = 'teacher';
    public const ROLE_STUDENT = 'student';
    /** Администратор: выдаёт преподавателям ссылки-приглашения, управляет их доступом. Заводится из консоли. */
    public const ROLE_ADMIN = 'admin';

    protected $fillable = [
        'name', 'full_name', 'initials', 'avatar_path', 'role', 'group_id', 'email', 'password', 'teacher_invite_id',
        'notifications_read_at', 'invite_token',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'session_key',
        'invite_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'disabled_at' => 'datetime',
        'notifications_read_at' => 'datetime',
        'password' => 'hashed',
    ];

    public function isTeacher(): bool
    {
        return $this->role === self::ROLE_TEACHER;
    }

    /** Студент добавлен преподавателем по почте и ещё не перешёл по ссылке-приглашению. */
    public function isPending(): bool
    {
        return $this->invite_token !== null;
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    /** По какой ссылке-приглашению зарегистрирован преподаватель. */
    public function teacherInvite(): BelongsTo
    {
        return $this->belongsTo(TeacherInvite::class);
    }

    /** Адрес аватара или null; версия в адресе меняется при замене картинки (кэш браузера). */
    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? route('avatar', ['user' => $this->id, 'v' => pathinfo($this->avatar_path, PATHINFO_FILENAME)]) : null;
    }

    /** Учебная группа студента (у преподавателя — нет). */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(Attempt::class);
    }
}
