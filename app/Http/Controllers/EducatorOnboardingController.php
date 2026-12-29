<?php

namespace App\Http\Controllers;

use App\Filament\Pages\EducatorRequests;
use App\Mail\EducatorAccessRequestedMail;
use App\Models\EducatorAccessRequest;
use App\Models\Exam;
use App\Models\Section;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PolarCheckoutService;
use App\Support\PaymentPricing;
use App\Support\WorkspaceContext;
use Carbon\CarbonImmutable;
use Filament\Actions\Action as FilamentAction;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

class EducatorOnboardingController extends Controller
{
    public const PENDING_CHECKOUT_SESSION_KEY = 'educator_onboarding_pending_checkout';

    public function show(Request $request): SymfonyResponse|RedirectResponse
    {
        $user = $request->user();
        $pending = $this->resolvePendingCheckout($request, $user);

        if ($user && ($user->isSuperAdmin() || ($user->is_admin && $pending === null))) {
            return redirect('/admin');
        }

        $approvalRequired = EducatorAccessRequest::isApprovalRequired();
        $token = trim((string) $request->query('token', ''));
        $invitePayload = null;
        $inviteError = null;

        if ($token !== '') {
            $accessRequest = EducatorAccessRequest::query()
                ->where('invite_token', $token)
                ->first();

            if ($accessRequest !== null && $request->hasValidSignature() && $accessRequest->isInviteValid()) {
                $invitePayload = [
                    'token' => (string) $accessRequest->invite_token,
                    'name' => $accessRequest->name,
                    'email' => $accessRequest->email,
                    'workspaceName' => $accessRequest->workspace_name,
                    'schoolLevel' => $accessRequest->school_level,
                    'expiresAtLabel' => $accessRequest->invite_expires_at?->timezone('Asia/Manila')->format('M j, Y · g:i A'),
                ];
            } else {
                $inviteError = 'This invite link is invalid, expired, or has already been used. Please request a new invite below.';
            }
        }

        $cycle = $request->query('cycle');
        $preferredCycle = in_array($cycle, ['monthly', 'semester'], true) ? $cycle : 'semester';
        $monthsParam = $request->query('months');
        $initialMonths = is_numeric($monthsParam)
            ? PaymentPricing::normalizeWorkspaceMonths((int) $monthsParam)
            : ($pending !== null ? $pending['months'] : ($preferredCycle === 'monthly' ? 1 : 6));

        $pendingPayload = null;
        if ($pending !== null) {
            $pendingPayload = [
                'workspaceName' => $pending['workspace']->name,
                'sectionName' => $pending['section']->name,
                'schoolLevel' => $pending['section']->school_level,
                'months' => $initialMonths,
                'canceled' => $request->query('checkout') === 'canceled',
            ];
        }

        $isLoggedInStudent = $user !== null && ! $user->is_admin && ! $user->isSuperAdmin();

        return Inertia::render('Educator/Onboarding', [
            'preferredCycle' => $preferredCycle,
            'initialMonths' => $initialMonths,
            'stripeConfigured' => app(PolarCheckoutService::class)->isConfigured(),
            'polarConfigured' => app(PolarCheckoutService::class)->isConfigured(),
            'trialDays' => PaymentPricing::workspaceTrialDays(),
            'trialMaxStudents' => PaymentPricing::workspaceTrialMaxStudents(),
            'pricing' => PaymentPricing::welcomeSummary(),
            'currentUser' => $user ? [
                'name' => $user->name,
                'email' => $user->email,
            ] : null,
            'isLoggedInStudent' => $isLoggedInStudent,
            'approvalRequired' => $approvalRequired,
            'invite' => $invitePayload,
            'inviteError' => $inviteError,
            'pendingCheckout' => $pendingPayload,
        ])->toResponse($request)->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function requestAccess(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'workspace_name' => ['required', 'string', 'max:120'],
            'school_level' => ['required', 'string', 'in:'.Section::SCHOOL_LEVEL_SENIOR_HIGH.','.Section::SCHOOL_LEVEL_COLLEGE],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'email.unique' => 'An account with this email already exists. Use a separate educator email to request a workspace.',
        ]);

        $email = strtolower(trim($validated['email']));
        $record = EducatorAccessRequest::query()->updateOrCreate(
            ['email' => $email, 'status' => EducatorAccessRequest::STATUS_PENDING],
            [
                'name' => trim($validated['name']),
                'workspace_name' => trim($validated['workspace_name']),
                'school_level' => $validated['school_level'],
                'notes' => filled($validated['notes'] ?? null) ? trim((string) $validated['notes']) : null,
            ],
        );

        $superAdmins = User::query()->where('is_super_admin', true)->get();
        if ($superAdmins->isNotEmpty()) {
            $notification = FilamentNotification::make()
                ->title('New educator access request')
                ->body("{$record->name} ({$record->email}) requested a workspace for {$record->workspace_name}.")
                ->icon('heroicon-o-academic-cap')
                ->warning()
                ->actions([
                    FilamentAction::make('review')
                        ->label('Review request')
                        ->url(EducatorRequests::getUrl())
                        ->button(),
                ])
                ->toDatabase();

            foreach ($superAdmins as $superAdmin) {
                $superAdmin->notifyNow($notification);

                if (filled($superAdmin->email)) {
                    try {
                        Mail::to($superAdmin->email)->queue(new EducatorAccessRequestedMail($record));
                    } catch (Throwable) {
                        // Never block an educator access request if mail fails to queue.
                    }
                }
            }
        }

        return response()->json([
            'ok' => true,
            'email' => $record->email,
            'message' => 'Your request has been sent for review. Once approved, we will email your verified setup link to '.$record->email.'.',
        ]);
    }

    public function store(Request $request, WorkspaceContext $context, PolarCheckoutService $polar): JsonResponse
    {
        $existingUser = $request->user();
        $pending = $this->resolvePendingCheckout($request, $existingUser);

        if ($existingUser && $pending === null && ($existingUser->isSuperAdmin() || $existingUser->is_admin)) {
            return response()->json([
                'ok' => true,
                'redirect' => '/admin',
            ]);
        }

        $trialDays = PaymentPricing::workspaceTrialDays();

        if ($pending !== null) {
            $validated = $request->validate([
                'subscribe_now' => ['sometimes', 'boolean'],
                'months' => ['sometimes', 'integer', 'min:1', 'max:12'],
            ]);

            $user = $existingUser;
            $workspace = $pending['workspace'];
            $section = $pending['section'];
            $seedSample = $pending['sample_seeded'];
            $context->set($workspace->id);
        } else {
            if ($existingUser !== null && ! $existingUser->is_admin && ! $existingUser->isSuperAdmin()) {
                return response()->json([
                    'message' => 'Student accounts cannot be converted into educator accounts. Please sign out and use a separate educator email.',
                ], 422);
            }

            $rules = [
                'workspace_name' => ['required', 'string', 'max:120'],
                'school_level' => ['required', 'string', 'in:'.Section::SCHOOL_LEVEL_SENIOR_HIGH.','.Section::SCHOOL_LEVEL_COLLEGE],
                'section_name' => ['required', 'string', 'max:100'],
                'preferred_billing_cycle' => ['sometimes', 'string', 'in:monthly,semester'],
                'seed_sample_content' => ['sometimes', 'boolean'],
                'subscribe_now' => ['sometimes', 'boolean'],
                'months' => ['sometimes', 'integer', 'min:1', 'max:12'],
                'invite_token' => ['nullable', 'string', 'max:128'],
            ];

            if (! $existingUser) {
                $rules['name'] = ['required', 'string', 'max:120'];
                $rules['email'] = ['required', 'string', 'email', 'max:255', 'unique:users,email'];
                $rules['password'] = ['required', 'confirmed', Password::min(8)];
                $rules['terms'] = ['sometimes', 'accepted'];
            }

            $validated = $request->validate($rules);

            $matchedInvite = null;
            $inviteToken = trim((string) ($validated['invite_token'] ?? ''));

            if ($inviteToken !== '') {
                $matchedInvite = EducatorAccessRequest::query()
                    ->where('invite_token', $inviteToken)
                    ->first();

                if ($matchedInvite === null || ! $matchedInvite->isInviteValid()) {
                    return response()->json([
                        'message' => 'This invite link is invalid, expired, or has already been used.',
                    ], 422);
                }

                $submittedEmail = strtolower(trim((string) ($existingUser?->email ?? $validated['email'] ?? '')));
                if ($submittedEmail !== strtolower((string) $matchedInvite->email)) {
                    return response()->json([
                        'message' => 'This invite link is bound to a different email address.',
                    ], 422);
                }
            } elseif (EducatorAccessRequest::isApprovalRequired()) {
                return response()->json([
                    'message' => 'Educator access requires super-admin approval. Please submit an access request first.',
                ], 403);
            }

            $seedSample = (bool) ($validated['seed_sample_content'] ?? true);

            [$user, $workspace, $section] = DB::transaction(function () use ($existingUser, $validated, $trialDays, $seedSample, $matchedInvite): array {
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
                        'is_admin' => true,
                        'is_super_admin' => false,
                    ]);
                    $user->forceFill([
                        'email_verified_at' => now(),
                    ])->save();
                }

                $workspace = Workspace::createForOwner($user, trim($validated['workspace_name']));
                $workspace->forceFill([
                    'trial_ends_at' => now()->addDays($trialDays),
                    'preferred_billing_cycle' => $validated['preferred_billing_cycle'] ?? 'semester',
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

                if ($matchedInvite !== null) {
                    EducatorAccessRequest::query()
                        ->whereKey($matchedInvite->id)
                        ->update([
                            'status' => EducatorAccessRequest::STATUS_COMPLETED,
                            'invite_token' => null,
                            'completed_at' => now(),
                            'user_id' => $user->id,
                            'workspace_id' => $workspace->id,
                        ]);
                }

                return [$user, $workspace, $section];
            });

            Auth::login($user);
            $request->session()->regenerate();
            $context->set($workspace->id);
        }

        $joinCode = (string) $section->join_code;
        $subscribeNow = (bool) ($validated['subscribe_now'] ?? false);
        $subscribed = false;
        $checkoutUrl = null;
        $paidPlan = null;

        if ($subscribeNow) {
            $months = PaymentPricing::normalizeWorkspaceMonths((int) ($validated['months'] ?? 6));
            $seatCount = $workspace->billableSeatCount();
            $billingCycle = $months === 6 ? 'semester' : 'monthly';
            $summary = PaymentPricing::workspaceDurationSummary($seatCount, $months);

            $workspace->forceFill([
                'preferred_billing_cycle' => $billingCycle,
            ])->save();

            if ($polar->isConfigured()) {
                $request->session()->put(self::PENDING_CHECKOUT_SESSION_KEY, [
                    'workspace_id' => $workspace->id,
                    'section_id' => $section->id,
                    'months' => $months,
                    'sample_seeded' => $seedSample,
                ]);

                $successUrl = route('admin.workspace-seats.checkout.success');
                $cancelUrl = route('educator.onboarding', [
                    'months' => $months,
                    'checkout' => 'canceled',
                ]);

                try {
                    $session = $polar->createWorkspaceSeatCheckoutSession(
                        $user,
                        $workspace,
                        $seatCount,
                        $billingCycle,
                        $successUrl,
                        $cancelUrl,
                        $months,
                        $request->ip(),
                    );
                } catch (Throwable $exception) {
                    report($exception);

                    return response()->json([
                        'message' => $polar->friendlyCheckoutErrorMessage($exception),
                    ], 422);
                }

                $checkoutUrl = $session['url'];
            } else {
                $reference = 'WS-'.CarbonImmutable::now()->format('Y').'-'.strtoupper(Str::random(8));
                $transaction = $polar->grantWorkspaceSeatPlan(
                    $workspace,
                    $user,
                    $reference,
                    $seatCount,
                    $billingCycle,
                    $summary['totalPhp'] * 100,
                    'Demo Checkout',
                    $months,
                );

                $request->session()->forget(self::PENDING_CHECKOUT_SESSION_KEY);
                $workspace->refresh();
                $subscribed = true;
                $paidPlan = [
                    'months' => $months,
                    'label' => $summary['label'],
                    'totalPhp' => $summary['totalPhp'],
                    'expiresAtLabel' => $workspace->plan_expires_at?->timezone('Asia/Manila')->format('M j, Y · g:i A'),
                    'invoiceNumber' => $transaction->invoiceNumber(),
                ];
            }
        } else {
            $request->session()->forget(self::PENDING_CHECKOUT_SESSION_KEY);
        }

        return response()->json([
            'ok' => true,
            'subscribed' => $subscribed,
            'checkoutUrl' => $checkoutUrl,
            'paidPlan' => $paidPlan,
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

    /**
     * @return array{workspace: Workspace, section: Section, months: int, sample_seeded: bool}|null
     */
    private function resolvePendingCheckout(Request $request, ?User $user): ?array
    {
        $raw = $request->session()->get(self::PENDING_CHECKOUT_SESSION_KEY);

        if (! $user || ! is_array($raw)) {
            return null;
        }

        $workspaceId = (int) ($raw['workspace_id'] ?? 0);
        $sectionId = (int) ($raw['section_id'] ?? 0);

        $workspace = $workspaceId > 0 ? Workspace::query()->find($workspaceId) : null;
        $section = $sectionId > 0
            ? Section::withoutGlobalScope('workspace')
                ->where('workspace_id', $workspaceId)
                ->find($sectionId)
            : null;

        if (
            ! $workspace
            || ! $section
            || (int) $workspace->created_by !== (int) $user->id
            || $workspace->hasActivePaidPlan()
        ) {
            $request->session()->forget(self::PENDING_CHECKOUT_SESSION_KEY);

            return null;
        }

        return [
            'workspace' => $workspace,
            'section' => $section,
            'months' => PaymentPricing::normalizeWorkspaceMonths((int) ($raw['months'] ?? 6)),
            'sample_seeded' => (bool) ($raw['sample_seeded'] ?? true),
        ];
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
