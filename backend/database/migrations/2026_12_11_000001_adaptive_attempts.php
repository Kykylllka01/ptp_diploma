<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('attempts', function (Blueprint $table) {
            $table->string('adaptive_level', 6)->nullable();
            $table->json('adaptive_rules')->nullable();
            $table->unsignedTinyInteger('adaptive_score')->nullable();
            $table->timestamp('adaptive_confirmed_at')->nullable();
            $table->timestamp('adaptive_finished_at')->nullable();
            $table->unique(['test_id', 'user_id', 'adaptive_level'], 'attempts_adaptive_level_unique');
        });
    }

    public function down(): void
    {
        Schema::table('attempts', function (Blueprint $table) {
            $table->dropUnique('attempts_adaptive_level_unique');
            $table->dropColumn(['adaptive_level', 'adaptive_rules', 'adaptive_score', 'adaptive_confirmed_at', 'adaptive_finished_at']);
        });
    }
};
