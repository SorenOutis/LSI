<?php

namespace App\Http\Controllers;

use App\Support\StudyPreferences;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Stores the five answers from the Study setup flow and closes the flow for
 * this account, so it only auto-opens once on any device.
 */
class StudySetupController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $skipped = $request->boolean('skipped');

        $validated = $request->validate([
            'skipped' => ['sometimes', 'boolean'],
            'goals' => [$skipped ? 'nullable' : 'required', 'array', 'min:1'],
            'goals.*' => ['string', Rule::in(StudyPreferences::GOALS)],
            'subjects' => ['sometimes', 'array', 'max:12'],
            'subjects.*' => ['string', 'max:80'],
            'level' => ['nullable', 'string', Rule::in(StudyPreferences::LEVELS)],
            'daily_minutes' => ['nullable', 'integer', Rule::in(StudyPreferences::DAILY_MINUTES)],
        ]);

        $user = $request->user();

        if ($skipped) {
            $user->markOnboardingTour('study-setup', 'skipped');

            return back();
        }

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
