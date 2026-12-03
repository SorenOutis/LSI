<?php

namespace App\Http\Controllers;

use App\Models\StudyDeck;
use App\Models\StudySession;
use App\Models\User;
use App\Services\StreakService;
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
    ) {}

    public function start(Request $request, StudyDeck $deck): RedirectResponse
    {
        $user = $request->user();
        $this->ensureDeckIsVisible($deck, $user);

        $session = $this->practice->start($deck, $user, CarbonImmutable::now());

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

        $session->loadMissing('deck:id,title,slug,explain_with_echo');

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
            'results' => $session->isComplete() ? $this->practice->results($session) : null,
        ]);
    }

    public function submit(Request $request, StudySession $session): RedirectResponse
    {
        $this->ensurePracticeBelongsTo($session, $request->user());

        if ($session->isComplete()) {
            return redirect()->route('study.practice.show', $session);
        }

        $validated = $request->validate([
            'answers' => ['required', 'array', 'min:1'],
            'answers.*' => ['nullable'],
        ]);

        $now = CarbonImmutable::now();

        if ($this->practice->grade($session, $validated['answers'], $now)) {
            $xp = $this->xp->awardPracticeCompletion($request->user(), $now);

            if ($xp > 0) {
                $session->forceFill(['xp_awarded' => $xp])->save();
            }

            app(StreakService::class)->touch($request->user());
        }

        return redirect()->route('study.practice.show', $session);
    }

    public function retry(Request $request, StudySession $session): RedirectResponse
    {
        $this->ensurePracticeBelongsTo($session, $request->user());

        $retry = $this->practice->retry($session, $request->user(), CarbonImmutable::now());

        if ($retry === null) {
            return redirect()->route('study.practice.show', $session);
        }

        return redirect()->route('study.practice.show', $retry);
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
