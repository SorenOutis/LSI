<?php

namespace App\Ai\Tools;

use App\Study\StudyOverviewService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class StudyTool implements Tool
{
    public function description(): Stringable|string
    {
        return 'Get the current student\'s spaced-repetition study decks from courses available to them, cards due today, new cards available, study XP earned today, and practice sessions completed today.';
    }

    public function handle(Request $request): Stringable|string
    {
        $user = auth()->user();

        if (! $user) {
            return 'No user is currently authenticated.';
        }

        $overview = app(StudyOverviewService::class)->forUser($user, CarbonImmutable::now());
        $search = mb_strtolower(trim((string) ($request['search'] ?? '')));

        $courses = collect($overview['courses'] ?? [])
            ->when($search !== '', fn ($items) => $items->filter(
                function (array $course) use ($search): bool {
                    if (str_contains(mb_strtolower($course['title']), $search)) {
                        return true;
                    }

                    foreach ($course['decks'] as $deck) {
                        if (str_contains(mb_strtolower($deck['title']), $search)) {
                            return true;
                        }
                        if (! empty($deck['lesson_title']) && str_contains(mb_strtolower((string) $deck['lesson_title']), $search)) {
                            return true;
                        }
                    }

                    return false;
                }
            ))
            ->map(fn (array $course): array => [
                'id' => $course['id'],
                'title' => $course['title'],
                'due_today' => $course['due'],
                'new_today' => $course['new'],
                'url' => '/study',
                'decks' => collect($course['decks'])->map(fn (array $deck): array => [
                    'id' => $deck['id'],
                    'title' => $deck['title'],
                    'lesson_title' => $deck['lesson_title'] ?? null,
                    'due_today' => $deck['due'],
                    'new_today' => $deck['new'],
                    'url' => '/study',
                ])->values()->all(),
            ])
            ->values()
            ->all();

        $decks = collect($overview['decks'])
            ->when($search !== '', fn ($items) => $items->filter(
                fn (array $deck): bool => str_contains(mb_strtolower($deck['title']), $search)
                    || (! empty($deck['course_title']) && str_contains(mb_strtolower((string) $deck['course_title']), $search))
            ))
            ->map(fn (array $deck): array => [
                'id' => $deck['id'],
                'title' => $deck['title'],
                'course_title' => $deck['course_title'] ?? null,
                'lesson_title' => $deck['lesson_title'] ?? null,
                'due_today' => $deck['due'],
                'new_today' => $deck['new'],
                'url' => '/study',
            ])
            ->values()
            ->all();

        return (string) json_encode([
            'study_hub_url' => '/study',
            'due_today' => $overview['due'],
            'new_available_today' => $overview['new'],
            'daily_limit_reached' => $overview['limited'],
            'reviews_today' => $overview['reviews_today'],
            'xp_today' => $overview['xp_today'],
            'practice_sessions_today' => $overview['practice_today'],
            'courses' => $courses,
            'decks' => $decks,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Optional course or deck title keyword filter.'),
        ];
    }
}
