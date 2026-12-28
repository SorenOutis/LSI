<?php

namespace App\Http\Controllers;

use App\Enums\LessonItemType;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\Lesson;
use App\Models\LessonItem;
use App\Models\LessonItemNote;
use App\Models\LessonItemProgress;
use App\Models\LessonUserProgress;
use App\Models\StudyDeck;
use App\Services\AiQuestionGeneratorService;
use App\Services\CourseProgressService;
use App\Services\PolarCheckoutService;
use App\Study\StudyDeckPath;
use App\Study\StudyPracticeService;
use App\Support\PaymentPricing;
use App\Support\StudentPageRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Throwable;

class CourseController extends Controller
{
    /**
     * Show a single course with its modules and lessons.
     */
    public function show(Course $course, CourseProgressService $progress, StudyDeckPath $path)
    {
        $user = auth()->user();

        // Check enrollment (direct or via section-shared study decks)
        if (! $course->isVisibleTo($user)) {
            abort(403, 'You are not enrolled in this course.');
        }

        $course->load(['modules' => function ($query) use ($user) {
            $query->orderBy('sort_order')->with(['lessons' => function ($query) use ($user) {
                $query
                    ->when(! $user->is_admin, fn ($q) => $q->published())
                    ->orderBy('sort_order')
                    ->with('quiz');
            }]);
        }]);

        $totalLessons = $progress->totalLessons($course);

        // Pre-load all user progress for this course's lessons (N+1 prevention)
        $lessonIds = $course->modules->pluck('lessons.*.id')->flatten();

        // Route-model binding never hydrates the pivot row, so completed
        // lessons come from lesson_user_progress — the source of truth this
        // service keeps in sync — instead of the stale pivot counter.
        $completedLessons = LessonUserProgress::where('user_id', $user->id)
            ->whereIn('lesson_id', $lessonIds)
            ->where('completed', true)
            ->count();

        $allProgress = LessonUserProgress::where('user_id', $user->id)
            ->whereIn('lesson_id', $lessonIds)
            ->get()
            ->keyBy('lesson_id');

        $lockedLessonIds = $this->lockedLessonIds($course, $user, $allProgress);
        $paywalledLessonIds = $this->paywalledLessonIds($course, $user);

        // Real, ordered lesson list for the course page: next lesson and
        // total minutes are derived from it (no invented data).
        $allLessons = $course->modules->flatMap(fn ($module) => $module->lessons)->values();
        $totalMinutes = (int) $allLessons->sum(fn ($lesson) => (int) ($lesson->estimated_minutes ?? 0));
        $nextLessonModel = $allLessons->first(fn ($lesson) => ! (bool) ($allProgress->get($lesson->id)?->completed ?? false));

        // Build progress for each lesson
        $modules = $course->modules->map(function ($module) use ($allProgress, $lockedLessonIds, $paywalledLessonIds) {
            return [
                'id' => $module->id,
                'title' => $module->title,
                'description' => $module->description,
                'sortOrder' => $module->sort_order,
                'lessons' => $module->lessons->map(function ($lesson) use ($allProgress, $lockedLessonIds, $paywalledLessonIds) {
                    $progress = $allProgress->get($lesson->id);
                    $paywallLocked = isset($paywalledLessonIds[$lesson->id]);

                    return [
                        'id' => $lesson->id,
                        'uuid' => $lesson->uuid,
                        'title' => $lesson->title,
                        'sortOrder' => $lesson->sort_order,
                        'completed' => $progress?->completed ?? false,
                        'locked' => isset($lockedLessonIds[$lesson->id]) || $paywallLocked,
                        'paywallLocked' => $paywallLocked,
                        'quizScore' => $progress?->quiz_score,
                        'hasQuiz' => $lesson->relationLoaded('quiz') && $lesson->quiz !== null,
                        'estimatedMinutes' => $lesson->estimated_minutes,
                    ];
                })->values(),
            ];
        })->values();

        // Decks attached to this course's lessons drive the Practice section.
        // When sequential locking is enabled, only reveal decks whose topic the
        // student has already completed (admins always see every deck).
        $deckLessonIds = $course->enforcesSequence() && ! $user->is_admin
            ? $allProgress
                ->filter(fn (LessonUserProgress $item): bool => (bool) $item->completed)
                ->keys()
                ->values()
            : $lessonIds;

        $decks = $deckLessonIds->isEmpty()
            ? collect()
            : StudyDeck::query()
                ->whereIn('id', LessonItem::query()
                    ->whereIn('lesson_id', $deckLessonIds)
                    ->whereNotNull('study_deck_id')
                    ->distinct()
                    ->pluck('study_deck_id'))
                ->published()
                ->visibleToSections($user->sections()->pluck('sections.id')->all())
                ->with([
                    'sourceLesson:id,title',
                    'cards:id,study_deck_id,type,front,back,options,answer_text,position',
                ])
                ->withCount('cards')
                ->orderBy('title')
                ->get()
                ->map(fn (StudyDeck $deck): array => [
                    'id' => $deck->id,
                    'title' => $deck->title,
                    'lesson_title' => $deck->sourceLesson?->title,
                    'cards_count' => (int) $deck->cards_count,
                    'practice_count' => $path->practiceCount($deck),
                ])
                ->values();

        $certificateStatus = $course->certificateStatus();
        $certificateId = $course->certificatesEnabled()
            ? CourseCertificate::query()
                ->where('user_id', $user->id)
                ->where('course_id', $course->id)
                ->value('id')
            : null;

        return Inertia::render('Courses/Show', [
            'course' => [
                'id' => $course->id,
                'uuid' => $course->uuid,
                'name' => $course->name,
                'description' => $course->description,
                'cover_photo' => $course->cover_photo_url,
                'totalLessons' => $totalLessons,
                'completedLessons' => $completedLessons,
                'progress' => $totalLessons > 0
                    ? round(($completedLessons / $totalLessons) * 100)
                    : 0,
                'certificateStatus' => $certificateStatus,
                'certificateId' => $certificateId !== null ? (int) $certificateId : null,
                'enforceSequence' => $course->enforcesSequence(),
                'totalMinutes' => $totalMinutes,
                'lessonCount' => $totalLessons,
                'nextLesson' => $nextLessonModel !== null ? [
                    'id' => (int) $nextLessonModel->id,
                    'uuid' => (string) $nextLessonModel->uuid,
                    'title' => (string) $nextLessonModel->title,
                    'paywalled' => isset($paywalledLessonIds[$nextLessonModel->id]),
                    'url' => route('courses.lesson', [
                        'course' => $course,
                        'lesson' => $nextLessonModel,
                    ]),
                ] : null,
            ],
            'modules' => $modules,
            'decks' => $decks,
            'paywall' => $this->paywallPayload($course, $user),
            'openPaywall' => (bool) session('openPaywall', false) || request()->boolean('unlock'),
            'paymentNotice' => session('paymentNotice'),
        ]);
    }

    /**
     * Show a single lesson with content and quiz.
     */
    public function lesson(Course $course, Lesson $lesson, CourseProgressService $progressService)
    {
        $user = auth()->user();

        // Verify lesson belongs to this course
        if ($lesson->module->course_id !== $course->id) {
            abort(404);
        }

        // Check enrollment (direct or via section-shared study decks)
        if (! $course->isVisibleTo($user)) {
            abort(403, 'You are not enrolled in this course.');
        }

        if (! $user->is_admin && $lesson->is_published === false) {
            abort(404);
        }

        $course->load(['modules' => function ($query) use ($user) {
            $query->orderBy('sort_order')->with(['lessons' => function ($query) use ($user) {
                $query
                    ->when(! $user->is_admin, fn ($q) => $q->published())
                    ->orderBy('sort_order')
                    ->with('quiz');
            }]);
        }]);

        $lesson->load('quiz');
        $lesson->load(['items.deck', 'items.material', 'items.notes' => fn ($notes) => $notes->where('user_id', $user->id)]);

        $totalLessons = $progressService->totalLessons($course);

        // Pre-load all user progress for this course's lessons (N+1 prevention)
        $lessonIds = $course->modules->pluck('lessons.*.id')->flatten();
        $allProgress = LessonUserProgress::where('user_id', $user->id)
            ->whereIn('lesson_id', $lessonIds)
            ->get()
            ->keyBy('lesson_id');

        $completedLessons = $allProgress->where('completed', true)->count();
        $paywalledLessonIds = $this->paywalledLessonIds($course, $user);

        if (isset($paywalledLessonIds[$lesson->id])) {
            return redirect()
                ->route('courses.show', $course)
                ->with('warning', 'Unlock full course access or join a class section to continue to Module 2 and beyond.')
                ->with('openPaywall', true);
        }

        $lockedLessonIds = $this->lockedLessonIds($course, $user, $allProgress);

        if (isset($lockedLessonIds[$lesson->id])) {
            return redirect()
                ->route('courses.show', $course)
                ->with('warning', 'Complete the previous lesson to unlock this topic.');
        }

        // Build modules for sidebar
        $modules = $course->modules->map(function ($module) use ($allProgress, $lockedLessonIds, $paywalledLessonIds) {
            return [
                'id' => $module->id,
                'title' => $module->title,
                'description' => $module->description,
                'sortOrder' => $module->sort_order,
                'lessons' => $module->lessons->map(function ($l) use ($allProgress, $lockedLessonIds, $paywalledLessonIds) {
                    $progress = $allProgress->get($l->id);
                    $paywallLocked = isset($paywalledLessonIds[$l->id]);

                    return [
                        'id' => $l->id,
                        'uuid' => $l->uuid,
                        'title' => $l->title,
                        'sortOrder' => $l->sort_order,
                        'completed' => $progress?->completed ?? false,
                        'locked' => isset($lockedLessonIds[$l->id]) || $paywallLocked,
                        'paywallLocked' => $paywallLocked,
                        'quizScore' => $progress?->quiz_score,
                        'hasQuiz' => $l->relationLoaded('quiz') && $l->quiz !== null,
                        'estimatedMinutes' => $l->estimated_minutes,
                    ];
                })->values(),
            ];
        })->values();

        // Get user's progress for this specific lesson
        $userProgress = LessonUserProgress::where('user_id', $user->id)
            ->where('lesson_id', $lesson->id)
            ->first();

        // The typed item sequence. Reading bodies ride along (they are the
        // lesson content the page already shipped); quiz questions stay in
        // their own prop with the answer-key gating below.
        $itemProgress = LessonItemProgress::query()
            ->where('user_id', $user->id)
            ->whereIn('lesson_item_id', $lesson->items->pluck('id'))
            ->get()
            ->keyBy('lesson_item_id');

        $items = $lesson->items
            ->map(fn (LessonItem $item): array => [
                'id' => $item->id,
                'type' => $item->type->value,
                'type_label' => $item->type->label(),
                'title' => $item->title,
                'estimated_minutes' => $item->estimated_minutes,
                'is_required' => $item->is_required,
                'completed' => $itemProgress->get($item->id)?->isCompleted() ?? false,
                'body' => $item->type === LessonItemType::Reading ? $item->body : null,
                'video_url' => $item->type === LessonItemType::Video ? $item->video_url : null,
                'transcript' => $item->type === LessonItemType::Video ? $item->transcript : null,
                'note' => $item->notes->firstWhere('user_id', $user->id)?->body,
                'deck' => in_array($item->type, [LessonItemType::StudyDeck, LessonItemType::Practice], true)
                    ? $this->serializeDeckItem($item, $user)
                    : null,
                'material_url' => $item->learning_material_id !== null && $item->material !== null && $item->material->isVisibleTo($user)
                    ? route('library.file', $item->material)
                    : null,
            ])
            ->values()
            ->all();

        // Get quiz result from flash session (set by submitQuiz)
        $quizResult = session()->pull('quizResult');

        // Get lesson-completed flash session (set by completeLesson and by
        // the item-complete path when the last required item is finished).
        $lessonCompleted = session()->pull('lessonCompleted');

        // Per-item completion feedback (set by the item-complete endpoint).
        $itemCompleted = session()->pull('itemCompleted');

        // Get previous and next lesson IDs/UUIDs for navigation
        $allLessons = $course->modules->flatMap(fn ($module) => $module->lessons)->values();
        $allLessonIds = $allLessons->pluck('id')->values();
        $currentIndex = $allLessonIds->search($lesson->id);
        $prevLesson = $currentIndex > 0 ? $allLessons[$currentIndex - 1] : null;
        $nextLesson = $currentIndex !== false && $currentIndex < $allLessons->count() - 1 ? $allLessons[$currentIndex + 1] : null;
        $prevLessonId = $prevLesson?->id;
        $nextLessonId = $nextLesson?->id;

        return Inertia::render('Courses/Lesson', [
            'course' => [
                'id' => $course->id,
                'uuid' => $course->uuid,
                'name' => $course->name,
                'enforceSequence' => $course->enforcesSequence(),
            ],
            'lesson' => [
                'id' => $lesson->id,
                'uuid' => $lesson->uuid,
                'title' => $lesson->title,
                'content' => $lesson->content,
                'videoUrl' => $lesson->video_url,
                'mediaAttachments' => $lesson->media_attachments,
                'objectives' => collect($lesson->objectives ?? [])
                    ->filter(fn ($objective) => is_string($objective) && trim($objective) !== '')
                    ->values()
                    ->all(),
                'keyTakeaways' => collect($lesson->key_takeaways ?? [])
                    ->filter(fn ($takeaway) => is_string($takeaway) && trim($takeaway) !== '')
                    ->values()
                    ->all(),
                'estimatedMinutes' => $lesson->estimated_minutes,
            ],
            // ⚠️ Quiz questions hold the answer key (options[].is_correct).
            // Only reveal it once the student has completed the lesson.
            'quiz' => $lesson->quiz ? [
                'id' => $lesson->quiz->id,
                'questions' => $this->serializeQuizQuestions(
                    $lesson->quiz->questions,
                    (bool) ($userProgress?->completed ?? false),
                ),
                'passScore' => $lesson->quiz->pass_score,
                'allowedAttempts' => $lesson->quiz->allowed_attempts,
            ] : null,
            'userProgress' => $userProgress ? [
                'completed' => $userProgress->completed,
                'quizScore' => $userProgress->quiz_score,
                'attempts' => $userProgress->attempts,
                'quizAnswers' => $userProgress->quiz_answers,
                'completedAt' => $userProgress->completed_at?->toIso8601String(),
            ] : [
                'completed' => false,
                'quizScore' => null,
                'attempts' => 0,
                'quizAnswers' => null,
                'completedAt' => null,
            ],
            'quizResult' => $quizResult,
            'lessonCompleted' => $lessonCompleted,
            'itemCompleted' => $itemCompleted,
            'items' => $items,
            'prevLessonId' => $prevLessonId,
            'nextLessonId' => $nextLessonId,
            'prevLessonUuid' => $prevLesson?->uuid,
            'nextLessonUuid' => $nextLesson?->uuid,
            'nextLessonPaywalled' => $nextLesson !== null && isset($paywalledLessonIds[$nextLesson->id]),
            'nextLessonLocked' => $nextLesson !== null && (isset($lockedLessonIds[$nextLesson->id]) || isset($paywalledLessonIds[$nextLesson->id])),
            'modules' => $modules,
            'paywall' => $this->paywallPayload($course, $user),
            'courseProgress' => [
                'totalLessons' => $totalLessons,
                'completedLessons' => $completedLessons,
                'progress' => $totalLessons > 0 ? round(($completedLessons / $totalLessons) * 100) : 0,
            ],
        ]);
    }

    /**
     * Flashcard/practice items link to a published deck the student can see.
     *
     * @return array{id: int, title: string, slug: string, url: string}|null
     */
    private function serializeDeckItem(LessonItem $item, $user): ?array
    {
        $deck = $item->deck;

        if ($deck === null || ! $deck->isVisibleTo($user)) {
            return null;
        }

        // "Learnable" = the student still has unseen cards, so finishing a
        // Learn session completes this item. A deck they have fully seen can
        // be marked done straight from the lesson.
        $unseen = $deck->cards()
            ->whereDoesntHave('states', fn ($states) => $states->where('user_id', $user->id))
            ->count();

        $reviewed = $item->progress()
            ->where('user_id', $user->id)
            ->whereNotNull('reviewed_at')
            ->exists();

        $cards = $item->type === LessonItemType::StudyDeck
            ? $deck->cards()
                ->orderBy('position')
                ->orderBy('id')
                ->get(['id', 'type', 'front', 'image_path', 'image_alt', 'back', 'options', 'answer_text'])
                ->map(fn ($card): array => [
                    'id' => (int) $card->id,
                    'front' => $card->promptText(),
                    'image_url' => $card->imageUrl(),
                    'image_alt' => $card->image_alt,
                    'back' => $card->answerText(),
                    'options' => $card->reviewOptions(),
                ])
                ->all()
            : [];

        return [
            'id' => (int) $deck->id,
            'title' => (string) $deck->title,
            'slug' => (string) $deck->slug,
            'unseen' => $unseen,
            'learnable' => $unseen > 0,
            'reviewed' => $reviewed,
            'practice_count' => app(StudyPracticeService::class)->answerableCount($deck),
            'cards' => $cards,
        ];
    }

    private function ensureLessonInCourse(Lesson $lesson, Course $course): void
    {
        if ($lesson->module->course_id !== $course->id) {
            abort(404);
        }
    }

    private function ensureEnrolled($user, Course $course): void
    {
        abort_unless(
            $course->isVisibleTo($user),
            403,
            'You are not enrolled in this course.',
        );
    }

    /**
     * Strip the answer key from quiz questions unless the student has finished
     * the lesson (review mode).
     *
     * @param  mixed  $questions
     * @return array<int, array<string, mixed>>
     */
    private function serializeQuizQuestions($questions, bool $revealAnswers): array
    {
        if (! is_array($questions)) {
            return [];
        }

        return collect($questions)->map(function ($question) use ($revealAnswers) {
            $prompt = (string) ($question['text'] ?? $question['question'] ?? '');
            $safe = [
                'text' => $prompt,
                'question' => $prompt,
                'type' => $question['type'] ?? 'multiple_choice',
                'points' => $question['points'] ?? null,
            ];

            if (isset($question['options']) && is_array($question['options'])) {
                $safe['options'] = collect($question['options'])->map(function ($option) use ($revealAnswers) {
                    $opt = ['text' => $option['text'] ?? ''];

                    if ($revealAnswers) {
                        $opt['is_correct'] = (bool) ($option['is_correct'] ?? false);
                    }

                    return $opt;
                })->values()->all();
            }

            if ($revealAnswers && array_key_exists('correct_answer', $question)) {
                $safe['correct_answer'] = $question['correct_answer'];
            }

            return $safe;
        })->values()->all();
    }

    /**
     * Mark one lesson item complete (video, reading, flashcards, …).
     * The lesson completes automatically when every required item is done.
     */
    public function completeItem(Request $request, Course $course, Lesson $lesson, LessonItem $item, CourseProgressService $progress)
    {
        $user = auth()->user();
        $this->ensureLessonInCourse($lesson, $course);
        $this->ensureEnrolled($user, $course);

        if ($this->isLessonPaywalledFor($user, $course, $lesson)) {
            abort(403, 'Unlock full course access or join a class section to continue to Module 2 and beyond.');
        }

        if ($this->isLessonLockedFor($user, $course, $lesson)) {
            abort(403, 'Complete the previous lesson to unlock this topic.');
        }

        if ($item->lesson_id !== $lesson->id) {
            abort(404);
        }

        if (($requirement = $item->type->manualCompletionRequirement()) !== null) {
            return redirect()->back()->withErrors([
                'lesson' => $requirement,
            ]);
        }

        $result = $progress->completeItem($user, $lesson, $item, CarbonImmutable::now());

        // When this item completes the lesson, reuse the celebration flash
        // so the student sees the same XP + confetti moment.
        if ($result['lesson_newly_completed']) {
            return redirect()->route('courses.lesson', [
                'course' => $course,
                'lesson' => $lesson,
            ])->with('lessonCompleted', [
                'newlyCompleted' => true,
                'xpAwarded' => $result['xp_awarded'],
            ]);
        }

        return redirect()->route('courses.lesson', [
            'course' => $course,
            'lesson' => $lesson,
        ])->with('itemCompleted', [
            'itemId' => $item->id,
            'xpAwarded' => $result['xp_awarded'],
        ]);
    }

    /**
     * Record that the student has reviewed every card before answering them.
     * This is a study gate only; it does not complete the lesson item.
     */
    public function reviewItem(Course $course, Lesson $lesson, LessonItem $item): RedirectResponse
    {
        $user = auth()->user();
        $this->ensureLessonInCourse($lesson, $course);
        $this->ensureEnrolled($user, $course);

        if ($this->isLessonLockedFor($user, $course, $lesson)) {
            abort(403, 'Complete the previous lesson to unlock this topic.');
        }

        if ($item->lesson_id !== $lesson->id) {
            abort(404);
        }

        if ($item->type !== LessonItemType::StudyDeck || $item->deck === null) {
            abort(404);
        }

        $progress = LessonItemProgress::query()->firstOrCreate(
            [
                'user_id' => $user->id,
                'lesson_item_id' => $item->id,
            ],
            [
                'status' => LessonItemProgress::STATUS_STARTED,
            ],
        );

        $progress->reviewed_at = CarbonImmutable::now();
        $progress->save();

        return back();
    }

    /**
     * Best-effort playback/scroll position for an item. Never required for
     * completion; stored so the player can resume where the student left off.
     */
    public function saveItemProgress(Request $request, Course $course, Lesson $lesson, LessonItem $item): RedirectResponse
    {
        $user = auth()->user();
        $this->ensureLessonInCourse($lesson, $course);
        $this->ensureEnrolled($user, $course);

        if ($this->isLessonLockedFor($user, $course, $lesson)) {
            abort(403, 'Complete the previous lesson to unlock this topic.');
        }

        if ($item->lesson_id !== $lesson->id) {
            abort(404);
        }

        $validated = $request->validate([
            'position' => ['required', 'integer', 'min:0', 'max:2147483647'],
        ]);

        LessonItemProgress::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'lesson_item_id' => $item->id,
            ],
            [
                'status' => LessonItemProgress::STATUS_STARTED,
                'last_position' => $validated['position'],
            ],
        );

        return back();
    }

    /**
     * Save (or replace) the student's personal notepad for one lesson item.
     */
    public function saveItemNote(Request $request, Course $course, Lesson $lesson, LessonItem $item): RedirectResponse
    {
        $user = auth()->user();
        $this->ensureLessonInCourse($lesson, $course);
        $this->ensureEnrolled($user, $course);

        if ($this->isLessonLockedFor($user, $course, $lesson)) {
            abort(403, 'Complete the previous lesson to unlock this topic.');
        }

        if ($item->lesson_id !== $lesson->id) {
            abort(404);
        }

        $validated = $request->validate([
            'body' => ['nullable', 'string', 'max:20000'],
        ]);

        LessonItemNote::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'lesson_item_id' => $item->id,
            ],
            ['body' => $validated['body'] ?? null],
        );

        return back();
    }

    /**
     * One-shot "Ask Echo" explanation for a lesson, optionally focused on
     * the item the student is currently viewing. Content-level, so one
     * generation is cached and reused until the lesson or item is edited.
     */
    public function explainLesson(Request $request, Course $course, Lesson $lesson, AiQuestionGeneratorService $ai): JsonResponse
    {
        $user = auth()->user();
        $this->ensureLessonInCourse($lesson, $course);
        $this->ensureEnrolled($user, $course);

        if ($this->isLessonPaywalledFor($user, $course, $lesson)) {
            abort(403, 'Unlock full course access or join a class section to continue to Module 2 and beyond.');
        }

        if ($this->isLessonLockedFor($user, $course, $lesson)) {
            abort(403, 'Complete the previous lesson to unlock this topic.');
        }

        abort_if(
            StudentPageRegistry::controlFor('chats')['mode'] === StudentPageRegistry::MODE_DISABLED,
            403,
            'Echo is not available right now.',
        );

        $validated = $request->validate([
            'item_id' => ['nullable', 'integer'],
        ]);

        $item = null;

        if (filled($validated['item_id'] ?? null)) {
            $item = $lesson->items()->whereKey((int) $validated['item_id'])->first();
            abort_if($item === null, 404);
        }

        // Content, not per-student state: cache one generation until the
        // lesson or the focused item is edited.
        $cacheKey = 'lesson.explain.'.$lesson->id.'.'.($item?->id ?? 0).'.'
            .($item?->updated_at?->getTimestamp() ?? $lesson->updated_at?->getTimestamp() ?? 0);

        $sourceText = trim(strip_tags($item?->body ?? $lesson->content ?? ''));

        if ($sourceText === '') {
            $sourceText = 'The lesson has no written content yet; answer from the lesson title alone.';
        }

        $sourceText = Str::limit($sourceText, 4000);

        try {
            $explanation = Cache::remember($cacheKey, now()->addHours(6), fn (): string => $ai->explainLesson(
                (string) $lesson->title,
                $sourceText,
                $item !== null ? (string) ($item->title ?? $item->type->label()) : null,
            ));
        } catch (Throwable $exception) {
            Log::warning('Lesson explanation failed: '.$exception->getMessage());

            return response()->json([
                'message' => 'Echo could not explain this lesson right now. Please try again.',
            ], 503);
        }

        $explanation = trim((string) $explanation);

        if ($explanation === '') {
            return response()->json([
                'message' => 'Echo did not return an explanation. Please try again.',
            ], 503);
        }

        return response()->json(['explanation' => $explanation]);
    }

    /**
     * Mark a quiz-less lesson complete.
     *
     * Lessons with a quiz must be completed by passing the quiz — the
     * mark-complete path exists because quiz-less lessons previously had
     * no completion path at all and course progress stalled forever.
     */
    public function completeLesson(Request $request, Course $course, Lesson $lesson, CourseProgressService $progress)
    {
        $user = auth()->user();

        // Verify lesson belongs to this course
        if ($lesson->module->course_id !== $course->id) {
            abort(404);
        }

        // Check enrollment (direct or via section-shared study decks)
        if (! $course->isVisibleTo($user)) {
            abort(403, 'You are not enrolled in this course.');
        }

        if ($this->isLessonPaywalledFor($user, $course, $lesson)) {
            abort(403, 'Unlock full course access or join a class section to continue to Module 2 and beyond.');
        }

        if ($this->isLessonLockedFor($user, $course, $lesson)) {
            abort(403, 'Complete the previous lesson to unlock this topic.');
        }

        if ($lesson->quiz()->exists()) {
            return redirect()->back()->withErrors([
                'lesson' => 'This lesson has a quiz. Pass the quiz to complete this lesson.',
            ]);
        }

        if ($lesson->items()->exists()) {
            return redirect()->back()->withErrors([
                'lesson' => 'Complete each part of this lesson to finish it.',
            ]);
        }

        $result = $progress->completeLesson(
            $user,
            $course,
            $lesson,
            CarbonImmutable::now(),
        );

        return redirect()->route('courses.lesson', [
            'course' => $course,
            'lesson' => $lesson,
        ])->with('lessonCompleted', [
            'newlyCompleted' => $result['newly_completed'],
            'xpAwarded' => $result['xp_awarded'],
        ]);
    }

    /**
     * Submit quiz answers for a lesson.
     */
    public function submitQuiz(Request $request, Course $course, Lesson $lesson, CourseProgressService $progress)
    {
        $user = auth()->user();

        // Verify lesson belongs to this course
        if ($lesson->module->course_id !== $course->id) {
            abort(404);
        }

        // Check enrollment (direct or via section-shared study decks)
        if (! $course->isVisibleTo($user)) {
            abort(403, 'You are not enrolled in this course.');
        }

        if ($this->isLessonPaywalledFor($user, $course, $lesson)) {
            abort(403, 'Unlock full course access or join a class section to continue to Module 2 and beyond.');
        }

        if ($this->isLessonLockedFor($user, $course, $lesson)) {
            abort(403, 'Complete the previous lesson to unlock this topic.');
        }

        $quiz = $lesson->quiz;
        if (! $quiz) {
            return redirect()->back()->withErrors(['quiz' => 'This lesson has no quiz.']);
        }

        $validated = $request->validate([
            'answers' => 'required|array',
            'answers.*.questionIndex' => 'required|integer|min:0',
            'answers.*.selectedOptionIndex' => 'required|integer|min:0',
        ]);

        // Calculate score
        $questions = $quiz->questions;
        $totalQuestions = count($questions);
        $correctAnswers = 0;

        $submittedAnswers = collect($validated['answers'])->keyBy('questionIndex');

        foreach ($questions as $index => $question) {
            $submitted = $submittedAnswers->get($index);
            if (! $submitted) {
                continue;
            }

            $correctOptionIndex = collect($question['options'] ?? [])
                ->search(fn ($opt) => ($opt['is_correct'] ?? false) === true);

            if ($correctOptionIndex !== false && (int) $submitted['selectedOptionIndex'] === (int) $correctOptionIndex) {
                $correctAnswers++;
            }
        }

        $score = $totalQuestions > 0
            ? (int) round(($correctAnswers / $totalQuestions) * 100)
            : 0;

        $passed = $score >= $quiz->pass_score;

        // Check if user has attempts remaining (before writing the attempt)
        $existing = LessonUserProgress::where('user_id', $user->id)
            ->where('lesson_id', $lesson->id)
            ->first();

        if ($quiz->allowed_attempts > 0 && ($existing?->attempts ?? 0) + 1 > $quiz->allowed_attempts) {
            return redirect()->back()->withErrors(['quiz' => 'You have used all your allowed attempts for this quiz.']);
        }

        // Persist the attempt and (on pass) completion through the single
        // progress writer: it never un-completes a lesson, pays XP exactly
        // once, and recounts the pivot from the progress table.
        $progress->applyQuizOutcome(
            $user,
            $course,
            $lesson,
            $score,
            $passed,
            $validated['answers'],
            CarbonImmutable::now(),
        );

        return redirect()->route('courses.lesson', [
            'course' => $course,
            'lesson' => $lesson,
        ])->with('quizResult', [
            'passed' => $passed,
            'score' => $score,
            'passScore' => $quiz->pass_score,
            'totalQuestions' => $totalQuestions,
            'correctAnswers' => $correctAnswers,
        ]);
    }

    /**
     * Map of lesson IDs that are sequentially locked for this user.
     *
     * Completed lessons remain reviewable; the first incomplete lesson is
     * unlocked ("Up next"); every subsequent incomplete lesson stays locked
     * until earlier lessons are finished. Admins bypass the lock.
     *
     * @param  Collection<int, LessonUserProgress>  $allProgress
     * @return array<int, true>
     */
    private function lockedLessonIds(Course $course, $user, Collection $allProgress): array
    {
        if (! $course->enforcesSequence() || $user?->is_admin) {
            return [];
        }

        $locked = [];
        $hasIncompletePrior = false;

        foreach ($course->modules as $module) {
            foreach ($module->lessons as $lesson) {
                $isCompleted = (bool) ($allProgress->get($lesson->id)?->completed ?? false);

                if (! $isCompleted && $hasIncompletePrior) {
                    $locked[$lesson->id] = true;
                }

                if (! $isCompleted) {
                    $hasIncompletePrior = true;
                }
            }
        }

        return $locked;
    }

    /**
     * Map of lesson IDs in Modules 2+ locked behind the guest paywall.
     *
     * @return array<int, true>
     */
    private function paywalledLessonIds(Course $course, $user): array
    {
        if ($user === null || $user->hasFullCourseAccess()) {
            return [];
        }

        $locked = [];

        foreach ($course->modules->values() as $index => $module) {
            if ($index === 0) {
                continue;
            }

            foreach ($module->lessons as $lesson) {
                $locked[(int) $lesson->id] = true;
            }
        }

        return $locked;
    }

    /**
     * Check whether a single lesson is paywalled for the given student.
     */
    private function isLessonPaywalledFor($user, Course $course, Lesson $lesson): bool
    {
        if ($user === null || $user->hasFullCourseAccess()) {
            return false;
        }

        $course->loadMissing(['modules' => function ($query) use ($user) {
            $query->orderBy('sort_order')->with(['lessons' => function ($lessonQuery) use ($user) {
                $lessonQuery
                    ->when(! $user->is_admin, fn ($q) => $q->published())
                    ->orderBy('sort_order');
            }]);
        }]);

        $paywalled = $this->paywalledLessonIds($course, $user);

        return isset($paywalled[(int) $lesson->id]);
    }

    /**
     * Shared paywall state for guest learners on course pages.
     *
     * @return array{locked: bool, isGuest: bool, hasPaidAccess: bool, freeModulesCount: int, lockedModulesCount: int, priceLabel: string, certificateReleasePriceLabel: string, sectionCertificatePaymentRequired: bool, checkoutUrl: string, joinSectionUrl: string, stripeEnabled: bool, courseUuid: string}
     */
    private function paywallPayload(Course $course, $user): array
    {
        $totalModules = $course->modules->count();

        return [
            'locked' => ! $user->hasFullCourseAccess() && $totalModules > 1,
            'isGuest' => $user->isGuestLearner(),
            'hasPaidAccess' => (bool) $user->has_paid_course_access,
            'freeModulesCount' => 1,
            'lockedModulesCount' => max(0, $totalModules - 1),
            'priceLabel' => PaymentPricing::courseAccessPriceLabel(),
            'certificateReleasePriceLabel' => PaymentPricing::certificateReleasePriceLabel($course),
            'sectionCertificatePaymentRequired' => PaymentPricing::sectionCertificatePaymentRequired(),
            'checkoutUrl' => route('courses.access.checkout'),
            'joinSectionUrl' => route('sections.join-by-code'),
            'stripeEnabled' => app(PolarCheckoutService::class)->isConfigured(),
            'polarEnabled' => app(PolarCheckoutService::class)->isConfigured(),
            'courseUuid' => (string) $course->uuid,
        ];
    }

    /**
     * Check whether a single lesson is currently locked for the given student.
     */
    private function isLessonLockedFor($user, Course $course, Lesson $lesson): bool
    {
        if (! $course->enforcesSequence() || $user?->is_admin) {
            return false;
        }

        $course->loadMissing(['modules' => function ($query) use ($user) {
            $query->orderBy('sort_order')->with(['lessons' => function ($lessonQuery) use ($user) {
                $lessonQuery
                    ->when(! $user->is_admin, fn ($q) => $q->published())
                    ->orderBy('sort_order');
            }]);
        }]);

        $lessonIds = $course->modules->pluck('lessons.*.id')->flatten();
        $allProgress = LessonUserProgress::where('user_id', $user->id)
            ->whereIn('lesson_id', $lessonIds)
            ->get()
            ->keyBy('lesson_id');

        $lockedLessonIds = $this->lockedLessonIds($course, $user, $allProgress);

        return isset($lockedLessonIds[$lesson->id]);
    }
}
