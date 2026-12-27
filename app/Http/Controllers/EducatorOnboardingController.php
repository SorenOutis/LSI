<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\Section;
use App\Models\User;
use App\Models\Workspace;
use App\Support\PaymentPricing;
use App\Support\WorkspaceContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class EducatorOnboardingController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user && ($user->isSuperAdmin() || $user->is_admin)) {
            return redirect('/admin');
        }

        $cycle = $request->query('cycle');
        $preferredCycle = in_array($cycle, ['monthly', 'semester'], true) ? $cycle : 'semester';

        return Inertia::render('Educator/Onboarding', [
            'preferredCycle' => $preferredCycle,
            'trialDays' => PaymentPricing::workspaceTrialDays(),
            'trialMaxStudents' => PaymentPricing::workspaceTrialMaxStudents(),
            'pricing' => PaymentPricing::welcomeSummary(),
            'currentUser' => $user ? [
                'name' => $user->name,
                'email' => $user->email,
            ] : null,
        ]);
    }

    public function store(Request $request, WorkspaceContext $context): JsonResponse
    {
        $existingUser = $request->user();

        if ($existingUser && ($existingUser->isSuperAdmin() || $existingUser->is_admin)) {
            return response()->json([
                'ok' => true,
                'redirect' => '/admin',
            ]);
        }

        $rules = [
            'workspace_name' => ['required', 'string', 'max:120'],
            'school_level' => ['required', 'string', 'in:'.Section::SCHOOL_LEVEL_SENIOR_HIGH.','.Section::SCHOOL_LEVEL_COLLEGE],
            'section_name' => ['required', 'string', 'max:100'],
            'preferred_billing_cycle' => ['required', 'string', 'in:monthly,semester'],
            'seed_sample_content' => ['sometimes', 'boolean'],
        ];

        if (! $existingUser) {
            $rules['name'] = ['required', 'string', 'max:120'];
            $rules['email'] = ['required', 'string', 'email', 'max:255', 'unique:users,email'];
            $rules['password'] = ['required', 'confirmed', Password::min(8)];
        }

        $validated = $request->validate($rules);

        $trialDays = PaymentPricing::workspaceTrialDays();
        $seedSample = (bool) ($validated['seed_sample_content'] ?? true);

        [$user, $workspace, $section] = DB::transaction(function () use ($existingUser, $validated, $trialDays, $seedSample): array {
            if ($existingUser) {
                $user = $existingUser;
                $user->forceFill([
                    'is_admin' => true,
                    'is_super_admin' => false,
                ])->save();
            } else {
                $user = User::query()->create([
                    'name' => trim($validated['name']),
                    'email' => strtolower(trim($validated['email'])),
                    'password' => Hash::make($validated['password']),
                    'email_verified_at' => now(),
                    'is_admin' => true,
                    'is_super_admin' => false,
                ]);
            }

            $workspace = Workspace::createForOwner($user, trim($validated['workspace_name']));
            $workspace->forceFill([
                'trial_ends_at' => now()->addDays($trialDays),
                'preferred_billing_cycle' => $validated['preferred_billing_cycle'],
            ])->save();

            $section = Section::withoutGlobalScope('workspace')->create([
                'workspace_id' => $workspace->id,
                'admin_id' => $user->id,
                'name' => trim($validated['section_name']),
                'school_level' => $validated['school_level'],
                'join_code' => Section::generateUniqueJoinCode(),
                'leaderboard_enabled' => true,
                'activity_record_enabled' => true,
            ]);

            if ($seedSample) {
                $this->seedStarterContent($workspace, $user, $section);
            }

            return [$user, $workspace, $section];
        });

        Auth::login($user);
        $request->session()->regenerate();
        $context->set($workspace->id);

        $joinCode = (string) $section->join_code;

        return response()->json([
            'ok' => true,
            'workspace' => [
                'name' => $workspace->name,
                'trialDays' => $trialDays,
                'trialEndsAtLabel' => $workspace->trial_ends_at?->timezone('Asia/Manila')->format('M j, Y · g:i A'),
                'preferredCycle' => $workspace->preferred_billing_cycle,
            ],
            'section' => [
                'name' => $section->name,
                'schoolLevel' => $section->school_level,
                'joinCode' => $joinCode,
                'formattedJoinCode' => Section::formatJoinCode($joinCode),
                'shareUrl' => url('/register?code='.$joinCode),
            ],
            'sampleSeeded' => $seedSample,
            'adminUrl' => '/admin',
        ]);
    }

    private function seedStarterContent(Workspace $workspace, User $owner, Section $section): void
    {
        $exam = Exam::withoutGlobalScope('workspace')->create([
            'uuid' => (string) Str::uuid(),
            'workspace_id' => $workspace->id,
            'admin_id' => $owner->id,
            'title' => 'Sample Diagnostic Quiz',
            'description' => 'A starter draft exam you can customize and publish for '.$section->name.'.',
            'exam_date' => now()->addWeek()->toDateString(),
            'duration_minutes' => 30,
            'status' => 'draft',
            'xp_rewards_enabled' => true,
            'completion_xp' => 50,
        ]);

        if (method_exists($exam, 'sections')) {
            $exam->sections()->syncWithoutDetaching([$section->id]);
        }
    }
}
