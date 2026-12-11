<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AttemptController;
use App\Http\Controllers\Api\GroupController;
use App\Http\Controllers\Api\MaterialController;
use App\Http\Controllers\Api\QuestionController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\TestBankController;
use App\Http\Controllers\Api\UiController;
use Illuminate\Support\Facades\Route;

/*
| API для экранов. Экраны и API живут на одном домене, поэтому API работает
| на той же сессии, что и страницы (middleware web: сессия + CSRF-токен
| из <meta name="csrf-token">), и закрыт по ролям.
*/

Route::middleware(['web', 'auth'])->group(function () {
    // Преподаватель
    Route::middleware('role:teacher')->group(function () {
        // Вопрос: правка, удаление, проверка ответа «глазами студента»
        Route::get('questions/{question}', [QuestionController::class, 'show']);
        Route::patch('questions/{question}', [QuestionController::class, 'update']);
        Route::post('questions/{question}/regenerate', [QuestionController::class, 'regenerate']);
        Route::post('questions/{question}/preview-check', [QuestionController::class, 'previewCheck']);
        Route::get('questions/{question}/stats', [UiController::class, 'questionStats']);
        Route::post('questions/{question}/insight', [UiController::class, 'questionInsight'])->middleware('throttle:30,1,insight');
        Route::get('questions-export', [QuestionController::class, 'export']);

        Route::get('materials', [MaterialController::class, 'index']);
        Route::post('materials', [MaterialController::class, 'store']);
        Route::delete('materials/{material}', [MaterialController::class, 'destroy']);

        // Тест и его банк вопросов
        Route::post('tests', [TestBankController::class, 'create']);
        Route::post('tests/ai', [TestBankController::class, 'createWithAi']);
        Route::get('tests/{test}/bank', [TestBankController::class, 'questions']);
        Route::post('tests/{test}/bank', [TestBankController::class, 'addQuestion']);
        Route::delete('tests/{test}/bank', [TestBankController::class, 'remove']);
        Route::put('tests/{test}/bank/order', [TestBankController::class, 'reorder']);
        Route::post('tests/{test}/bank/import', [TestBankController::class, 'import']);
        Route::get('tests/{test}/bank/library', [TestBankController::class, 'library']);
        Route::post('tests/{test}/bank/approve', [TestBankController::class, 'approveAll']);
        Route::post('tests/{test}/generate', [TestBankController::class, 'generate']);
        Route::patch('tests/{test}', [TestBankController::class, 'settings']);
        Route::post('tests/{test}/publish', [TestBankController::class, 'publish']);
        Route::post('tests/{test}/status', [TestBankController::class, 'status']);
        Route::post('tests/{test}/cover', [TestBankController::class, 'cover']);
        Route::delete('tests/{test}/cover', [TestBankController::class, 'removeCover']);
        Route::delete('tests/{test}', [TestBankController::class, 'destroy']);
        Route::get('generation-runs/{run}', [TestBankController::class, 'run']);
        Route::post('generation-runs/{run}/cancel', [\App\Http\Controllers\Api\GenerationRunController::class, 'cancel']);

        // Ручная проверка развёрнутого ответа (если в тесте выключена автооценка)
        Route::patch('reviews/{review}', [ReviewController::class, 'update']);

        // Уведомления
        Route::get('notifications', [UiController::class, 'notifications']);
        Route::post('notifications/read', [UiController::class, 'readNotifications']);

        // Журнал, Модеус, группы
        Route::get('journal/export', [UiController::class, 'export']);
        Route::post('journal/transferred', [UiController::class, 'transferred']);
        Route::post('groups', [UiController::class, 'createGroup']);
        Route::patch('groups/{group}', [UiController::class, 'renameGroup']);
        Route::delete('groups/{group}', [UiController::class, 'deleteGroup']);
        Route::post('groups/{group}/invite', [GroupController::class, 'invite']);
        Route::post('groups/{group}/tests', [UiController::class, 'groupTests']);
        Route::post('groups/{group}/students', [UiController::class, 'addStudent']);
        Route::delete('groups/{group}/students/{user}', [UiController::class, 'removeStudent']);
        Route::post('students/{user}/password', [GroupController::class, 'resetPassword'])->middleware('throttle:20,1,student-password');
    });

    // Администратор
    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::post('teachers/{user}/password', [AdminController::class, 'teacherPassword'])->middleware('throttle:20,1,admin-password');
        Route::patch('teachers/{user}', [AdminController::class, 'teacherAccess']);
    });

    // Студент
    Route::middleware('role:student')->group(function () {
        Route::put('attempts/{attempt}', [AttemptController::class, 'update']);
        Route::post('attempts/{attempt}/submit', [AttemptController::class, 'submit']);
        Route::post('attempts/{attempt}/finish', [AttemptController::class, 'finish'])->name('api.attempt.finish');
        Route::get('attempts/{attempt}/state', [AttemptController::class, 'state']);
        Route::post('attempts/{attempt}/summary', [UiController::class, 'attemptSummary'])->name('api.attempt.summary')->middleware('throttle:20,1,summary');
        // Прокторинг: уход со страницы теста и возвращение
        Route::post('attempts/{attempt}/proctor', [AttemptController::class, 'proctor'])->middleware('throttle:120,1,proctor');
        Route::post('attempts/{attempt}/proctor/back', [AttemptController::class, 'proctorBack'])->middleware('throttle:120,1,proctor-back');
        Route::post('questions/{question}/check', [QuestionController::class, 'check'])->middleware('throttle:60,1,question-check');
    });

    // Учебная база SQL нужна обоим
    Route::post('sql/run', [AttemptController::class, 'runSql'])->middleware(['role:teacher,student', 'throttle:30,1,sql-run']);
});
