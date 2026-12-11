<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\AvatarController;
use App\Http\Controllers\JoinController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\TeacherController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthController::class, 'show'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
    // Самостоятельная регистрация студента по коду группы
    Route::get('register', [RegisterController::class, 'show'])->name('register')->middleware('throttle:300,1,register');
    Route::post('register', [RegisterController::class, 'store'])->middleware('throttle:join');
    Route::get('forgot', [AuthController::class, 'forgot'])->name('forgot');
});

// Ссылка группы: гостя ведёт на регистрацию с кодом, вошедшему студенту без группы предлагает вступить
Route::get('join/{code}', [JoinController::class, 'show'])->name('join')->middleware('throttle:600,1,join-show');
Route::post('join/{code}/accept', [JoinController::class, 'accept'])->name('join.accept')->middleware(['auth', 'role:student', 'throttle:10,1,join-accept']);
// Студент, которого преподаватель добавил по почте: задаёт пароль и входит
Route::get('invite/{token}', [RegisterController::class, 'invite'])->name('invite.show')->middleware('throttle:600,1,invite');
Route::post('invite/{token}', [RegisterController::class, 'acceptInvite'])->middleware('throttle:join');

Route::middleware('auth')->group(function () {
    Route::get('/', [AuthController::class, 'home'])->name('home');
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');

    // Администратор: доступ преподавателей и расход на нейросеть
    Route::get('admin', [\App\Http\Controllers\AdminController::class, 'index'])->name('admin.index')->middleware('role:admin');

    Route::prefix('teacher')->name('teacher.')->middleware('role:teacher')->controller(TeacherController::class)->group(function () {
        Route::get('/', 'home')->name('home');
        Route::get('tests/new', 'create')->name('create');
        Route::get('tests/new/ai', 'createAi')->name('create.ai');
        Route::get('tests/{test}', 'test')->name('test');
        Route::get('tests/{test}/edit', 'edit')->name('test.edit');
        Route::get('tests/{test}/analytics', 'analytics')->name('test.analytics');
        Route::get('tests/{test}/settings', 'settings')->name('test.settings');
        Route::get('preview', 'preview')->name('preview');
        Route::get('journal', 'journal')->name('journal');
        Route::get('journal/groups', 'groups')->name('groups');
        Route::get('attempts/{attempt}', 'attempt')->name('attempt');
        Route::get('materials/{material}/file', 'materialFile')->name('material.file');
        // Адреса версии 1.x (закладки) ведут на новую главную
        foreach (['dashboard', 'upload', 'pipeline', 'bank', 'question', 'test-builder', 'tests', 'analytics', 'review', 'gradebook', 'groups-old'] as $old) {
            Route::get($old, 'legacy');
        }
    });

    Route::prefix('student')->name('student.')->middleware('role:student')->controller(StudentController::class)->group(function () {
        Route::get('/', fn () => redirect()->route('student.tests'));
        Route::get('tests', 'tests')->name('tests');
        Route::get('tests/{test}', 'start')->name('start');
        Route::post('tests/{test}/levels/{level}', 'startLevel')->name('level.start')->whereIn('level', ['easy', 'medium', 'hard']);
        Route::get('test', 'test')->name('test');
        Route::get('result', 'result')->name('result');
        Route::get('results', 'results')->name('results');
    });

    Route::get('covers/{test}', [\App\Http\Controllers\Api\UiController::class, 'cover'])->name('test.cover');

    // Личный кабинет — для обеих ролей
    Route::get('profile', [\App\Http\Controllers\ProfileController::class, 'show'])->name('profile');
    Route::post('profile/password', [\App\Http\Controllers\ProfileController::class, 'password'])->name('profile.password');
    Route::post('profile', [\App\Http\Controllers\ProfileController::class, 'update'])->name('profile.update');
    Route::post('profile/avatar', [AvatarController::class, 'store'])->name('profile.avatar')->middleware('throttle:20,1,avatar');
    Route::delete('profile/avatar', [AvatarController::class, 'destroy'])->name('profile.avatar.delete');
    Route::get('avatars/{user}', [AvatarController::class, 'show'])->name('avatar');
});
