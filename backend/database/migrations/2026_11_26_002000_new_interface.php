<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Новый интерфейс (2.0): у групп появляется владелец-преподаватель, у теста — обложка,
 * у попытки — сводка ИИ для студента, у вопроса — заметка Аналитика по ответам,
 * у пользователя — отметка прочитанных уведомлений и приглашение по почте.
 * Только новые столбцы: данные пилота не меняются.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_groups', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('course_id')->constrained()->nullOnDelete();
        });
        $first = DB::table('users')->where('role', 'teacher')->orderBy('id')->value('id');
        if ($first) {
            DB::table('student_groups')->whereNull('user_id')->update(['user_id' => $first]);
            // Новые экраны показывают преподавателю его тесты: тест без автора достаётся первому преподавателю
            DB::table('tests')->whereNull('user_id')->update(['user_id' => $first]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('notifications_read_at')->nullable()->after('session_key');
            // Студент, добавленный преподавателем по почте: пока не перешёл по ссылке, войти не может
            $table->string('invite_token', 64)->nullable()->unique()->after('notifications_read_at');
        });

        Schema::table('tests', function (Blueprint $table) {
            $table->string('cover_path')->nullable()->after('about');
        });

        Schema::table('attempts', function (Blueprint $table) {
            $table->json('summary')->nullable()->after('percent');
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->json('insight')->nullable()->after('critic');
        });
    }

    public function down(): void
    {
        Schema::table('questions', fn (Blueprint $t) => $t->dropColumn('insight'));
        Schema::table('attempts', fn (Blueprint $t) => $t->dropColumn('summary'));
        Schema::table('tests', fn (Blueprint $t) => $t->dropColumn('cover_path'));
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['invite_token']);
            $table->dropColumn(['notifications_read_at', 'invite_token']);
        });
        Schema::table('student_groups', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
