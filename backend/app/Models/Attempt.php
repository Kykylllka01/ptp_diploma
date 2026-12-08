<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Attempt extends Model
{
    protected $fillable = [
        'test_id', 'user_id', 'group_id', 'status', 'flags', 'question_ids', 'current_index', 'score', 'max_score', 'percent', 'summary',
        'started_at', 'submitted_at',
    ];

    protected $casts = [
        'flags' => 'array',
        'question_ids' => 'array',
        'summary' => 'array',
        'score' => 'float',
        'max_score' => 'float',
        'started_at' => 'datetime',
        'submitted_at' => 'datetime',
    ];

    public function test(): BelongsTo
    {
        return $this->belongsTo(Test::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Группа студента на момент старта: перевод в другую группу не переносит старые результаты. */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class);
    }

    public function cachedMentorSummary(): ?array
    {
        $summary = $this->summary;
        if (! isset($summary['driver']) || $summary['driver'] !== config('agents.driver')) {
            return null;
        }

        unset($summary['driver']);

        return $summary;
    }

    /** Журнал прокторинга: уходы со страницы теста и повторные открытия. */
    public function proctorEvents(): HasMany
    {
        return $this->hasMany(ProctorEvent::class)->orderBy('id');
    }

    /**
     * Когда попытка закончится: время на попытку или срок сдачи — что наступит раньше.
     * null — ни времени, ни срока. Таймер студента идёт до этого момента.
     */
    public function endsAt(): ?\Illuminate\Support\Carbon
    {
        $test = $this->test;
        $byTime = (int) $test->minutes > 0 && $this->started_at ? $this->started_at->copy()->addMinutes((int) $test->minutes) : null;
        $deadline = $test->deadline_at?->copy();

        return $byTime && $deadline ? ($deadline->lt($byTime) ? $deadline : $byTime) : ($byTime ?? $deadline);
    }

    /**
     * Ответы больше не принимаются: вышло время попытки или срок сдачи (с минутой запаса на сеть),
     * либо преподаватель закрыл приём. Такую попытку можно только сдать с тем, что уже сохранено.
     */
    public function isOverdue(): bool
    {
        $test = $this->test;
        $minutes = (int) $test->minutes;

        return $test->status !== 'running'
            || ($minutes > 0 && $this->started_at && $this->started_at->copy()->addMinutes($minutes + 1)->isPast())
            || ($test->deadline_at && $test->deadline_at->copy()->addMinute()->isPast());
    }

    /**
     * Вопросы этой попытки в порядке показа: свой вариант из пула теста (индивидуальный тест)
     * или все вопросы теста. Пул загружается один раз — набор берётся из него, без лишних запросов.
     */
    public function questionList(): \Illuminate\Support\Collection
    {
        $pool = $this->test->questions;
        if (empty($this->question_ids)) {
            return $pool;
        }
        $byId = $pool->keyBy('id');

        return collect($this->question_ids)->map(fn ($id) => $byId->get($id))->filter()->values();
    }

    /** Точный процент по баллам (percent в базе округлён до целого — для баллов БРС его мало). */
    public function exactPercent(): float
    {
        return $this->max_score > 0 ? (float) $this->score / (float) $this->max_score * 100 : (float) $this->percent;
    }

    public function mistakePracticeQuestions(User $student, array $protectedIds): Collection
    {
        if ($this->status !== 'confirmed' || $this->test->reviewMode() !== 'full' || ! $this->test->reviewOpenFor($student)) {
            return collect();
        }

        $wrong = $this->answers->filter(fn (Answer $answer) => $answer->score < $answer->max_score)
            ->pluck('question_id')->diff($protectedIds);

        return $this->questionList()->where('type', '!=', 'open')->whereIn('id', $wrong)->values();
    }

    public function isSubmitted(): bool
    {
        return $this->status !== 'in_progress';
    }

    public function minutesSpent(): int
    {
        $end = $this->submitted_at ?? now();

        return max(1, (int) round($this->started_at->diffInSeconds($end) / 60));
    }
}
