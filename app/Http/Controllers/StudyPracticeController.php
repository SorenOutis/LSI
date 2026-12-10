<?php

namespace App\Http\Controllers;

use App\Models\StudyDeck;
use App\Models\StudySession;
use App\Models\User;
use App\Services\CourseProgressService;
use App\Services\StreakService;
use App\Study\StudyDeckPath;
use App\Study\StudyPracticeService;
use App\Study\StudyXpService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StudyPracticeController extends Controller
{
    public function __construct(
        private readonly StudyPracticeService $practice,
        private readonly StudyXpService $xp,
        private readonly StudyDeckPath $path,
        private readonly CourseProgressService $progress,
    ) {}

    public function start(Request $request, StudyDeck $deck): RedirectResponse
    {
        $user = $request->user();
        $this->ensureDeckIsVisible($deck, $user);

        $now = CarbonImmutable::now();

        if ($this->isCourseTest($deck)) {
            if (($completed = $this->practice->completedAttempt($deck, $user)) !== null) {
                return redirect()->route('study.practice.show', $completed);
            }

            if (($active = $this->practice->activeAttempt($deck, $user, $now)) !== null) {
                return redirect()->route('study.practice.show', $active);
            }
        }

        $session = $this->practice->start($deck, $user, $now);

        if ($session === null) {
            return redirect()->route('study.show', ['deck' => $deck, 'practice' => 'empty']);
        }

        return redirect()->route('study.practice.show', $session);
    }

    public function show(Request $request, StudySession $session): Response|RedirectResponse
    {
        $this->ensurePracticeBelongsTo($session, $request->user());

        if ($session->status === StudySession::STATUS_ACTIVE
            && $session->expires_at !== null
            && $session->expires_at->lessThanOrEqualTo(CarbonImmutable::now())) {
            $session->forceFill([
                'status' => StudySession::STATUS_EXPIRED,
                'completed_at' => CarbonImmutable::now(),
                'expires_at' => null,
            ])->save();

            return redirect()->route('study.show', ['deck' => $session->study_deck_id, 'expired' => 1]);
        }

        $session->loadMissing('deck:id,title,slug,practice_xp,explain_with_echo');

        $results = $session->isComplete() ? $this->practice->results($session, $request->user()) : null;

        if ($results !== null && $session->study_deck_id !== null) {
            // The session's deck is partially loaded; the next step needs the
            // source-lesson chain, so fetch the full tenant-scoped row.
            $deck = StudyDeck::query()
                ->with('sourceLesson.module.course:id,uuid,name,workspace_id')
                ->find($session->study_deck_id);

            if ($deck !== null) {
                $results['next_step'] = $this->path->nextStep($deck, $request->user(), 'practice');
                $results['retake_locked'] = $this->isCourseTest($deck);

                // Backfill course credit for attempts graded before tests became
                // the lesson's terminal assessment. The writer is idempotent.
                $this->progress->completePracticeItem(
                    $request->user(),
                    $deck,
                    CarbonImmutable::now(),
                );
            }
        }

        return Inertia::render('Study/Practice', [
            'session' => [
                'id' => $session->id,
                'status' => $session->status,
                'deck' => [
                    'id' => $session->deck?->id,
                    'title' => $session->deck?->title ?? 'Study deck',
                ],
                'total' => $session->cards_total,
                'explain_with_echo' => (bool) $session->deck?->explain_with_echo,
            ],
            'questions' => $session->isComplete() ? [] : $this->practice->questions($session),
            'results' => $results,
        ]);
    }

    public function submit(Request $request, StudySession $session): RedirectResponse
    {
        $this->ensurePracticeBelongsTo($session, $request->user());

        if ($session->isComplete()) {
            return redirect()->route('study.practice.show', $session);
        }

        if ($session->deck !== null && $this->isCourseTest($session->deck)) {
            $completed = $this->practice->completedAttempt($session->deck, $request->user());

            if ($completed !== null && ! $completed->is($session)) {
                return redirect()->route('study.practice.show', $completed);
            }
        }

        $validated = $request->validate([
            'answers' => ['required', 'array', 'min:1'],
            'answers.*' => ['nullable'],
        ]);

        $now = CarbonImmutable::now();

        if ($this->practice->grade($session, $validated['answers'], $now)) {
            $this->xp->awardPracticeCompletion($request->user(), $now, $session);

            app(StreakService::class)->touch($request->user());

            // A graded drill is the practice item's completion signal, the
            // same way a passed quiz completes the quiz item. Without this,
            // "practice" was just a checkbox a student could skip.
            if ($session->study_deck_id !== null) {
                $deck = StudyDeck::query()->find($session->study_deck_id);

                if ($deck !== null) {
                    $this->progress->completePracticeItem($request->user(), $deck, $now);
                    $this->progress->completeReviewedDeckItem($request->user(), $deck, $now);
                }
            }
        }

        return redirect()->route('study.practice.show', $session);
    }

    public function retry(Request $request, StudySession $session): RedirectResponse
    {
        $this->ensurePracticeBelongsTo($session, $request->user());

        if ($session->deck !== null && $this->isCourseTest($session->deck)) {
            return redirect()->route('study.practice.show', $session);
        }

        $retry = $this->practice->retry($session, $request->user(), CarbonImmutable::now());

        if ($retry === null) {
            return redirect()->route('study.practice.show', $session);
        }

        return redirect()->route('study.practice.show', $retry);
    }

    /**
     * A deck sourced from a course lesson is a one-shot course test.
     */
    private function isCourseTest(StudyDeck $deck): bool
    {
        return $deck->source_lesson_id !== null;
    }

    private function ensureDeckIsVisible(StudyDeck $deck, User $user): void
    {
        abort_unless($deck->isVisibleTo($user), 403, 'This deck is not available to you.');
    }

    private function ensurePracticeBelongsTo(StudySession $session, User $user): void
    {
        abort_unless((int) $session->user_id === (int) $user->id, 403);
        abort_unless($session->mode === StudySession::MODE_PRACTICE, 404);
    }
}
