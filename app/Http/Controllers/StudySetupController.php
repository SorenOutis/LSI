<?php

namespace App\Http\Controllers;

use App\Models\StudyDeck;
use App\Support\StudyPreferences;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Stores the answers from the Study setup flow and closes the flow for
 * this account. Subjects are required (when the workspace has any) so the
 * Study page only shows courses for the subjects the student picked.
 */
class StudySetupController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        $sectionIds = $user->sections()->pluck('sections.id')->all();
        $hasSubjects = StudyDeck::query()
            ->published()
            ->visibleToSections($sectionIds)
            ->whereNotNull('subject')
            ->exists();

        $validated = $request->validate([
            'goals' => ['required', 'array', 'min:1'],
            'goals.*' => ['string', Rule::in(StudyPreferences::GOALS)],
            'subjects' => $hasSubjects
                ? ['required', 'array', 'min:1', 'max:12']
                : ['sometimes', 'nullable', 'array', 'max:12'],
            'subjects.*' => ['string', 'max:80'],
            'level' => ['nullable', 'string', Rule::in(StudyPreferences::LEVELS)],
            'daily_minutes' => ['nullable', 'integer', Rule::in(StudyPreferences::DAILY_MINUTES)],
        ]);

        StudyPreferences::save($user, [
            'goals' => $validated['goals'] ?? [],
            'subjects' => $validated['subjects'] ?? [],
            'level' => $validated['level'] ?? null,
            'daily_minutes' => $validated['daily_minutes'] ?? null,
        ]);

        $user->markOnboardingTour('study-setup', 'done');

        return back();
    }
}
