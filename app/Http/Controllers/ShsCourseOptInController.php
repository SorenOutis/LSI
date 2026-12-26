<?php

namespace App\Http\Controllers;

use App\Models\Course;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ShsCourseOptInController extends Controller
{
    public const TOUR_ID = 'shs-it-courses-optin';

    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'action' => ['required', 'string', Rule::in(['enroll', 'skip'])],
            'course_ids' => ['required_if:action,enroll', 'array', 'max:20'],
            'course_ids.*' => ['integer'],
        ]);

        if ($validated['action'] === 'skip') {
            $user->markOnboardingTour(self::TOUR_ID, 'skipped');

            return back();
        }

        $workspaceIds = $user->workspaces()
            ->pluck('workspaces.id')
            ->merge($user->sections()->pluck('sections.workspace_id'))
            ->when($user->current_workspace_id !== null, fn (Collection $ids) => $ids->push($user->current_workspace_id))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $requestedIds = collect($validated['course_ids'] ?? [])
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $validCourseIds = $workspaceIds !== [] && $requestedIds !== []
            ? Course::withoutGlobalScope('workspace')
                ->whereIn('id', $requestedIds)
                ->whereIn('workspace_id', $workspaceIds)
                ->where('is_published', true)
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all()
            : [];

        if ($validCourseIds === []) {
            throw ValidationException::withMessages([
                'course_ids' => ['Please select at least one available course.'],
            ]);
        }

        $user->courses()->syncWithoutDetaching($validCourseIds);

        if ($user->isSeniorHighStudent()) {
            $tours = $user->onboardingTours();
            $tours[self::TOUR_ID] = 'done';
            $user->forceFill(['onboarding_tours' => $tours])->save();
        }

        return back()->with('status', 'Courses added to your dashboard!');
    }
}
