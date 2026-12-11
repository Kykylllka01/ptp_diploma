<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class Test extends Model
{
    use Concerns\HasAuthor;

    protected $fillable = [
        'code', 'course_id', 'user_id', 'title', 'status', 'mode', 'audience', 'minutes', 'attempts_allowed',
        'graded', 'opens_at', 'deadline_at', 'about', 'cover_path', 'settings',
    ];

    protected $casts = [
        'graded' => 'boolean',
        'opens_at' => 'datetime',
        'deadline_at' => 'datetime',
        'settings' => 'array',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** Тест идёт и сейчас внутри окна «открыт с — закрывается». */
    public function isOpenNow(): bool
    {
        return $this->status === 'running'
            && ($this->opens_at === null || $this->opens_at->isPast())
            && ($this->deadline_at === null || $this->deadline_at->isFuture());
    }

    public function isAdaptive(): bool
    {
        return $this->status !== 'training' && $this->graded && $this->setting('adaptive');
    }

    public function adaptiveCount(): int
    {
        return max(1, (int) ($this->settings['adaptive_count'] ?? 15));
    }

    public function adaptiveThreshold(): int
    {
        return max(1, min(99, (int) ($this->settings['adaptive_threshold'] ?? 85)));
    }

    private function levelsFor(User $student): Collection
    {
        return $this->attempts()->where('user_id', $student->id)->whereNotNull('adaptive_level')->orderBy('id')->get();
    }

    public function personalDeadline(User $student, ?Collection $levels = null): ?Carbon
    {
        $deadline = $this->deadline_at?->copy();
        if (! $deadline || ! $this->isAdaptive()) {
            return $deadline;
        }
        foreach ($levels ?? $this->levelsFor($student) as $level) {
            if ($level->submitted_at && $level->adaptive_confirmed_at) {
                $deadline->addSeconds(max(0, $level->adaptive_confirmed_at->timestamp - $level->submitted_at->timestamp));
            }
        }

        return $deadline;
    }

    public function isOpenFor(User $student): bool
    {
        $deadline = $this->personalDeadline($student);

        return $this->status === 'running' && ! $this->opens_at?->isFuture() && (! $deadline || $deadline->isFuture());
    }

    public function adaptiveState(User $student, ?Collection $levels = null): array
    {
        $levels ??= $this->levelsFor($student);
        $last = $levels->sortBy('id')->last();
        $deadline = $this->personalDeadline($student, $levels);
        $open = $this->status === 'running' && ! $this->opens_at?->isFuture() && (! $deadline || $deadline->isFuture());
        $state = match (true) {
            $last?->status === 'in_progress' => 'active',
            in_array($last?->status, ['submitted', 'grading'], true) => 'review',
            $last && ($last->adaptive_finished_at || $last->adaptive_level === 'hard' || $last->adaptive_score === null || ! $open) => 'finished',
            ! $open => 'unavailable',
            ! $last => 'ready',
            default => 'continue',
        };
        $next = match ($state) {
            'ready' => 'easy',
            'active' => $last->adaptive_level,
            'continue' => $last->adaptive_level === 'easy' ? 'medium' : 'hard',
            default => null,
        };

        return ['state' => $state, 'nextLevel' => $next, 'bestScore' => $levels->max('adaptive_score'),
            'lastAttemptId' => $last?->id, 'deadline' => $deadline];
    }

    /** Группы-участники; используется, когда audience = groups. */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'group_test');
    }

    /** Для всех студентов курса или только для отмеченных групп (пустой список групп не значит «всем»). */
    public function forAll(): bool
    {
        return $this->audience !== 'groups';
    }

    /** Тесты, которые студент видит: не черновики, для всех или для его группы. */
    public function scopeVisibleTo(Builder $query, User $student): Builder
    {
        return $query->where('status', '!=', 'draft')
            ->where(fn ($q) => $q->where('audience', 'all')
                ->orWhereHas('groups', fn ($g) => $g->where('student_groups.id', $student->group_id ?? 0)));
    }

    /** Студенты, которым тест назначен. */
    public function participants(): Builder
    {
        return User::where('role', User::ROLE_STUDENT)
            ->when(! $this->forAll(), fn ($q) => $q->whereIn('group_id', $this->groups->pluck('id')));
    }

    /** Подпись участников: «Группа 1, Группа 2» или null — все студенты курса. */
    public function groupLabel(): ?string
    {
        if ($this->forAll()) {
            return null;
        }

        return $this->groups->pluck('name')->sort()->implode(', ') ?: ($this->status === 'draft' ? 'Группы не выбраны' : 'Группы удалены');
    }

    /** Загружает счётчики попыток студента для проверки доступа к разбору сразу по списку тестов. */
    public function scopeWithReviewAttemptsFor(Builder $query, User $student): Builder
    {
        return $query->withCount(['attempts as review_attempt_count' => fn (Builder $attempts) => $attempts->where('user_id', $student->id)])
            ->withExists(['attempts as review_in_progress' => fn (Builder $attempts) => $attempts
                ->where('user_id', $student->id)->where('status', 'in_progress')])
            ->selectRaw('? as review_student_id', [$student->id]);
    }

    /**
     * Можно ли студенту видеть правильные ответы этого теста: в тренировке всегда, в контрольном —
     * когда попытки кончились или приём закрыт, и у студента нет незаконченной попытки
     * (иначе разбор первой попытки подсказывает ответы для следующей).
     */
    public function reviewOpenFor(User $student): bool
    {
        if ($this->status === 'training') {
            return true;
        }
        if ($this->isAdaptive()) {
            $state = $this->adaptiveState($student);

            return $state['state'] === 'finished'
                || ($state['state'] === 'unavailable' && ($this->status === 'closed' || $this->deadline_at?->isPast()));
        }
        $mine = $this->attempts()->where('user_id', $student->id);
        $hasCounts = (int) $this->getAttribute('review_student_id') === (int) $student->id;
        if ($hasCounts ? $this->getAttribute('review_in_progress') : (clone $mine)->where('status', 'in_progress')->exists()) {
            return false;
        }
        // Срок — с той же минутой запаса, что и приём ответов (Attempt::isOverdue)
        if ($this->status === 'closed' || $this->deadline_at?->copy()->addMinute()->isPast()) {
            return true;
        }

        $count = $hasCounts ? $this->getAttribute('review_attempt_count') : $mine->count();

        return $count >= max(1, (int) $this->attempts_allowed);
    }

    /**
     * Ответы на вопросы этого теста пока нельзя раскрывать студенту ни здесь, ни через другие тесты
     * с теми же вопросами: черновик (ещё не опубликован) или идущий тест, по которому разбор
     * для студента закрыт — в том числе до opens_at и для тестов чужих групп.
     */
    public function keepsAnswersFrom(User $student): bool
    {
        return $this->status === 'draft' || ($this->status === 'running' && ! $this->reviewOpenFor($student));
    }

    /**
     * id вопросов, ответы на которые студенту пока нельзя показывать (см. keepsAnswersFrom).
     * Один вопрос банка часто входит в несколько тестов, поэтому проверяется каждый.
     *
     * @return int[]
     */
    public static function secretQuestionIdsFor(User $student, ?self $except = null): array
    {
        return self::whereIn('status', ['draft', 'running'])
            ->when($except, fn ($q) => $q->whereKeyNot($except->id))
            ->withReviewAttemptsFor($student)
            ->with('questions:id')->get()
            ->filter(fn (self $t) => $t->keepsAnswersFrom($student))
            ->flatMap(fn (self $t) => $t->questions->pluck('id'))
            ->unique()->values()->all();
    }

    /**
     * Развёрнутые ответы оценивает ИИ без утверждения преподавателем (Оценщик: два прогона, третий при
     * расхождении, медиана). Выключенная настройка — преподаватель проверяет развёрнутые ответы сам.
     */
    public function autoGrade(): bool
    {
        return $this->setting('auto_grade', true);
    }

    /** Тест «с банком вопросов»: каждому студенту N вопросов из банка теста. */
    public function bankSize(): ?int
    {
        $n = $this->settings['bank_size'] ?? null;

        return $n === null ? null : max(1, (int) $n);
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? route('test.cover', ['test' => $this->code, 'v' => substr(md5($this->cover_path), 0, 8)]) : null;
    }

    /** Каждому студенту свой набор вопросов из прикреплённого пула по матрице «тип × сложность». */
    public function isIndividual(): bool
    {
        return $this->setting('individual');
    }

    /**
     * Жёсткий прокторинг: уход со страницы теста прячет вопросы и записывается в журнал попытки.
     * В тренировке попыток нет — там прокторинг не действует.
     */
    public function isProctored(): bool
    {
        return $this->status !== 'training' && $this->setting('proctoring');
    }

    /** Сколько вопросов в одном варианте: сколько набралось по матрице при сборке теста, иначе сумма матрицы. */
    public function variantSize(): int
    {
        if ($this->isAdaptive()) {
            return $this->adaptiveCount();
        }
        // Сколько вопросов Экзаменатор набрал по матрице при сборке: в банке могло не хватить на какие-то клетки
        if ($this->bankSize() !== null) {
            return $this->bankSize();
        }
        if (isset($this->settings['variant'])) {
            return (int) $this->settings['variant'];
        }

        return (int) array_sum(array_map(fn ($r) => (int) ($r[2] ?? 0) + (int) ($r[3] ?? 0) + (int) ($r[4] ?? 0), $this->settings['matrix'] ?? []));
    }

    public function questions(): BelongsToMany
    {
        return $this->belongsToMany(Question::class)->withPivot('position')->orderByPivot('position');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(Attempt::class);
    }

    /** Настройки проведения: shuffle — перемешивать, show_review — разбор после сдачи, auto_grade — автооценка открытых. */
    /** Вес теста в баллах БРС (сколько баллов за 100 %); null — вес не задан, в журнале проценты. */
    public function weight(): ?float
    {
        $w = $this->settings['weight'] ?? null;

        return $w === null || $w === '' ? null : (float) $w;
    }

    /** Баллы для Модеуса за процент выполнения: линейно от веса, до десятых. */
    public function points(float $percent): ?float
    {
        $w = $this->weight();

        return $w === null ? null : round($percent * $w / 100, 1);
    }

    /** Сколько баллов стоит тест: «Баллы за тест» из параметров, иначе сумма баллов вопросов одного варианта. */
    public function maxPoints(): float
    {
        if (($w = $this->weight()) !== null) {
            return $w;
        }
        if ($this->isAdaptive()) {
            return 100;
        }
        $questions = $this->questions;
        if ($this->isIndividual() && $this->bankSize() && $questions->count() > $this->bankSize()) {
            return round((float) $questions->avg('points') * $this->bankSize(), 1);
        }

        return (float) $questions->sum('points');
    }

    /** Баллы за попытку в шкале теста: процент × «Баллы за тест» или набранные баллы вопросов. */
    public function pointsFor(Attempt $attempt): float
    {
        if ($attempt->adaptive_level !== null) {
            return round(($attempt->adaptive_score ?? 0) * ($this->weight() ?? 100) / 100, 1);
        }

        return $this->weight() !== null ? (float) $this->points($attempt->exactPercent()) : round((float) $attempt->score, 1);
    }

    public function setting(string $key, bool $default = false): bool
    {
        return (bool) ($this->settings[$key] ?? $default);
    }

    /** Варианты разбора после сдачи: с правильными ответами, только свои ответы и баллы, без разбора. */
    public const REVIEW_MODES = ['full', 'answers', 'none'];

    /** Разбор после сдачи; у тестов, собранных до выбора из трёх, — по старому переключателю show_review. */
    public function reviewMode(): string
    {
        $mode = $this->settings['review'] ?? null;

        return in_array($mode, self::REVIEW_MODES, true) ? $mode : ($this->setting('show_review', true) ? 'full' : 'none');
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }
}
