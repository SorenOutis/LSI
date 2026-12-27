<?php

namespace App\Http\Controllers;

use App\Models\AiBot;
use App\Models\Course;
use App\Models\Setting;
use App\Support\PaymentPricing;
use Laravel\Fortify\Features;

class WelcomeController extends Controller
{
    public function __invoke()
    {
        $botProfiles = AiBot::withoutGlobalScopes()
            ->where('is_active', true)
            ->orderByRaw('workspace_id IS NULL DESC')
            ->orderByDesc('updated_at')
            ->orderBy('id')
            ->get(['slug', 'name', 'title', 'avatar', 'policy'])
            ->unique('slug')
            ->mapWithKeys(function (AiBot $bot): array {
                $avatarUrl = $bot->avatarUrl();
                $emoji = is_string($bot->avatar) && $avatarUrl === null && trim($bot->avatar) !== ''
                    ? trim($bot->avatar)
                    : null;
                $role = $bot->title ?: ($bot->policy['identity']['role'] ?? null);

                return [
                    $bot->slug => [
                        'name' => $bot->name,
                        'role' => is_string($role) && trim($role) !== '' ? trim($role) : null,
                        'avatarUrl' => $avatarUrl,
                        'avatar' => $emoji,
                    ],
                ];
            })
            ->all();

        $botAvatars = collect($botProfiles)
            ->map(fn (array $profile): ?string => $profile['avatarUrl'])
            ->filter()
            ->all();

        $featuredCourses = Course::withoutGlobalScopes()
            ->where('is_published', true)
            ->where('is_global', true)
            ->with([
                'modules' => fn ($query) => $query
                    ->withoutGlobalScopes()
                    ->withCount(['lessons' => fn ($lessons) => $lessons->withoutGlobalScopes()])
                    ->orderBy('sort_order'),
            ])
            ->orderBy('id')
            ->limit(6)
            ->get(['id', 'uuid', 'name', 'description', 'total_lessons', 'certificate_status'])
            ->map(function (Course $course): array {
                $modules = $course->modules;
                $lessonsCount = (int) $modules->sum('lessons_count');
                $firstModule = $modules->first();

                return [
                    'id' => $course->id,
                    'name' => $course->name,
                    'description' => $course->description,
                    'modulesCount' => $modules->count(),
                    'lessonsCount' => $lessonsCount > 0 ? $lessonsCount : (int) $course->total_lessons,
                    'firstModuleTitle' => $firstModule?->title,
                    'certificateEnabled' => $course->certificatesEnabled(),
                ];
            })
            ->values()
            ->all();

        return inertia('Welcome', [
            'canRegister' => Features::enabled(Features::registration()) && (bool) Setting::get('registration_enabled', true),
            'botAvatars' => $botAvatars,
            'botProfiles' => $botProfiles,
            'pricing' => PaymentPricing::welcomeSummary(),
            'featuredCourses' => $featuredCourses,
        ]);
    }
}
