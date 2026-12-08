<?php

namespace App\Services;

use App\Ai\Support\ArtifactDraftPresenter;
use App\Ai\Support\ExamDraftPresenter;
use App\Ai\Support\StudyDeckDraftPresenter;
use App\Enums\StudyDeckStatus;
use App\Exceptions\PendingAiActionException;
use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\ChatSession;
use App\Models\Exam;
use App\Models\PendingAiAction;
use App\Models\Section;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Models\User;
use App\Models\Workspace;
use App\Study\StudyDeckAnalytics;
use App\Support\WorkspaceContext;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class PendingAiActionService
{
    public const EXPIRATION_MINUTES = 20;

    private const EXECUTION_RETRY_MINUTES = 10;

    private const MAX_VISIBLE_ACTIONS = 20;

    private const ALLOWED_TYPES = [
        'create_exam',
        'update_exam',
        'delete_exam',
        'record_grade',
        'update_grade',
        'delete_grade',
        'grade_submission',
        'create_user',
        'update_user',
        'reset_user_password',
        'delete_user',
        'create_section',
        'update_section',
        'delete_section',
        'create_course',
        'update_course',
        'delete_course',
        'manage_course_module',
        'assign_courses_to_sections',
        'manage_course_certificate',
        'post_announcement',
        'update_announcement',
        'delete_announcement',
        'create_assignment',
        'update_assignment',
        'delete_assignment',
        'create_learning_material',
        'update_learning_material',
        'delete_learning_material',
        'create_activity_task',
        'update_activity_task',
        'delete_activity_task',
        'record_activity_task_score',
        'award_student_xp',
        'manage_exam_blocks',
        'send_notification',
        'reply_support_ticket',
        'season_admin',
        'manage_badges_rewards',
        'manage_lesson',
        'manage_lesson_quiz',
        'create_study_deck',
        'update_study_deck',
        'delete_study_deck',
        'generate_exam_questions',
        'manage_maintenance',
        'export_report',
        'create_document',
        'remember_bot_memory',
    ];

    public function __construct(
        private readonly AiActionExecutor $executor,
        private readonly WorkspaceContext $workspaceContext,
        private readonly ?AiPolicyEngineService $policyEngine = null,
    ) {}

    /**
     * Stage an immutable action for review. The nonce is generated and retained
     * by the server; it is never returned through the model tool response.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $preview
     */
    public function stage(
        string $type,
        string $title,
        string $summary,
        array $payload,
        array $preview,
        ?int $chatSessionId = null,
        ?int $workspaceId = null,
        ?int $botId = null,
        ?int $handoffId = null,
    ): PendingAiAction {
        $user = auth()->user();
        if (! $user?->is_admin) {
            throw new PendingAiActionException('Only administrators can prepare AI write actions.', 403);
        }
        if (! in_array($type, self::ALLOWED_TYPES, true)) {
            throw new PendingAiActionException('This AI action type is not supported.');
        }

        $workspaceId ??= $this->workspaceContext->id();
        if (! $workspaceId) {
            throw new PendingAiActionException('Select an active workspace before preparing a write action.');
        }
        $this->assertWorkspaceAccess($user, $workspaceId);

        // Deterministic Policy Engine Evaluation (The AI reasons, the policy engine authorizes)
        $policyEvaluation = ($this->policyEngine ?? app(AiPolicyEngineService::class))->evaluateAction(
            $type,
            $payload,
            $user,
            $workspaceId,
        );

        if (! $policyEvaluation->allowed) {
            throw new PendingAiActionException(
                $policyEvaluation->reason ?: 'The proposed action violates platform safety policies.'
            );
        }

        $preview['policy'] = $policyEvaluation->policyCode;
        $preview['policy_checks'] = $policyEvaluation->checks;

        if ($chatSessionId && ! ChatSession::query()
            ->whereKey($chatSessionId)
            ->where('user_id', $user->id)
            ->exists()) {
            throw new PendingAiActionException('The chat session for this action could not be verified.', 404);
        }

        $payloadHash = $this->payloadHash($payload, $preview);
        $existing = PendingAiAction::query()
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $user->id)
            ->when($chatSessionId, fn ($query) => $query->where('chat_session_id', $chatSessionId))
            ->when(! $chatSessionId, fn ($query) => $query->whereNull('chat_session_id'))
            ->where('action_type', $type)
            ->where('payload_hash', $payloadHash)
            ->where('status', PendingAiAction::STATUS_PENDING)
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        if ($existing) {
            $this->audit($existing, 'duplicate_request_deduplicated', [
                'source' => 'ai_tool',
            ]);

            return $existing;
        }

        $nonce = Str::random(64);

        return DB::transaction(function () use ($workspaceId, $user, $chatSessionId, $botId, $handoffId, $type, $title, $summary, $payload, $payloadHash, $preview, $nonce): PendingAiAction {
            $action = PendingAiAction::query()->create([
                'workspace_id' => $workspaceId,
                'user_id' => $user->id,
                'chat_session_id' => $chatSessionId,
                'bot_id' => $botId,
                'handoff_id' => $handoffId,
                'action_type' => $type,
                'title' => $title,
                'summary' => $summary,
                'payload' => $payload,
                'payload_hash' => $payloadHash,
                'preview' => $preview,
                'nonce_ciphertext' => Crypt::encryptString($nonce),
                'status' => PendingAiAction::STATUS_PENDING,
                'expires_at' => now()->addMinutes(self::EXPIRATION_MINUTES),
            ]);

            $this->audit($action, 'created', [
                'source' => 'ai_tool',
                'payload_hash' => $payloadHash,
                'expires_at' => $action->expires_at?->toIso8601String(),
            ]);

            return $action;
        });
    }

    /**
     * Mark older pending `create_exam` actions superseded when Echo revises a staged draft
     * in chat, carrying forward the incremented preview revision number.
     */
    public function supersedePendingExamDraft(
        ?int $chatSessionId,
        int $workspaceId,
        User $user,
        PendingAiAction $newAction,
        ?string $replacesActionPublicId,
        string $title,
    ): void {
        if ($newAction->action_type !== 'create_exam' || $workspaceId <= 0) {
            return;
        }

        $normalizedTitle = mb_strtolower(trim($title));

        DB::transaction(function () use ($chatSessionId, $workspaceId, $user, $newAction, $replacesActionPublicId, $normalizedTitle): void {
            $candidates = PendingAiAction::query()
                ->where('workspace_id', $workspaceId)
                ->where('user_id', $user->id)
                ->where('action_type', 'create_exam')
                ->where('status', PendingAiAction::STATUS_PENDING)
                ->whereKeyNot($newAction->id)
                ->when($chatSessionId, fn ($q) => $q->where('chat_session_id', $chatSessionId))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->filter(function (PendingAiAction $candidate) use ($replacesActionPublicId, $normalizedTitle): bool {
                    if ($replacesActionPublicId !== null && $replacesActionPublicId !== '' && $candidate->public_id === $replacesActionPublicId) {
                        return true;
                    }

                    $candidateTitle = mb_strtolower(trim((string) ($candidate->payload['title'] ?? '')));

                    return $normalizedTitle !== '' && $candidateTitle === $normalizedTitle;
                });

            if ($candidates->isEmpty()) {
                return;
            }

            $maxPrevRevision = 1;
            foreach ($candidates as $prior) {
                $maxPrevRevision = max($maxPrevRevision, max(1, (int) ($prior->preview['revision'] ?? 1)));
                $prior->forceFill([
                    'status' => PendingAiAction::STATUS_REJECTED,
                    'rejected_at' => now(),
                ])->save();
                $this->audit($prior, 'superseded_by_revision', [
                    'superseded_by' => $newAction->public_id,
                ]);
            }

            $lockedNew = PendingAiAction::query()->lockForUpdate()->find($newAction->id);
            if (! $lockedNew || $lockedNew->status !== PendingAiAction::STATUS_PENDING) {
                return;
            }

            $preview = is_array($lockedNew->preview) ? $lockedNew->preview : [];
            $preview['revision'] = $maxPrevRevision + 1;
            $payload = is_array($lockedNew->payload) ? $lockedNew->payload : [];
            $newHash = $this->payloadHash($payload, $preview);

            $lockedNew->forceFill([
                'preview' => $preview,
                'payload_hash' => $newHash,
            ])->save();
        });
    }

    /**
     * Mark older pending `create_study_deck` actions superseded when Echo revises a staged draft
     * in chat, carrying forward the incremented preview revision number.
     */
    public function supersedePendingStudyDeckDraft(
        ?int $chatSessionId,
        int $workspaceId,
        User $user,
        PendingAiAction $newAction,
        ?string $replacesActionPublicId,
        string $title,
    ): void {
        if ($newAction->action_type !== 'create_study_deck' || $workspaceId <= 0) {
            return;
        }

        $normalizedTitle = mb_strtolower(trim($title));

        DB::transaction(function () use ($chatSessionId, $workspaceId, $user, $newAction, $replacesActionPublicId, $normalizedTitle): void {
            $candidates = PendingAiAction::query()
                ->where('workspace_id', $workspaceId)
                ->where('user_id', $user->id)
                ->where('action_type', 'create_study_deck')
                ->where('status', PendingAiAction::STATUS_PENDING)
                ->whereKeyNot($newAction->id)
                ->when($chatSessionId, fn ($q) => $q->where('chat_session_id', $chatSessionId))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->filter(function (PendingAiAction $candidate) use ($replacesActionPublicId, $normalizedTitle): bool {
                    if ($replacesActionPublicId !== null && $replacesActionPublicId !== '' && $candidate->public_id === $replacesActionPublicId) {
                        return true;
                    }

                    $candidateTitle = mb_strtolower(trim((string) ($candidate->payload['title'] ?? '')));

                    return $normalizedTitle !== '' && $candidateTitle === $normalizedTitle;
                });

            if ($candidates->isEmpty()) {
                return;
            }

            $maxPrevRevision = 1;
            foreach ($candidates as $prior) {
                $maxPrevRevision = max($maxPrevRevision, max(1, (int) ($prior->preview['revision'] ?? 1)));
                $prior->forceFill([
                    'status' => PendingAiAction::STATUS_REJECTED,
                    'rejected_at' => now(),
                ])->save();
                $this->audit($prior, 'superseded_by_revision', [
                    'superseded_by' => $newAction->public_id,
                ]);
            }

            $lockedNew = PendingAiAction::query()->lockForUpdate()->find($newAction->id);
            if (! $lockedNew || $lockedNew->status !== PendingAiAction::STATUS_PENDING) {
                return;
            }

            $preview = is_array($lockedNew->preview) ? $lockedNew->preview : [];
            $preview['revision'] = $maxPrevRevision + 1;
            $payload = is_array($lockedNew->payload) ? $lockedNew->payload : [];
            $newHash = $this->payloadHash($payload, $preview);

            $lockedNew->forceFill([
                'preview' => $preview,
                'payload_hash' => $newHash,
            ])->save();
        });
    }

    /** @return Collection<int, PendingAiAction> */
    public function forUser(User $user, ?int $chatSessionId = null): Collection
    {
        if (! $user->is_admin) {
            throw new PendingAiActionException('AI actions are available only to administrators.', 403);
        }

        $this->recoverStaleExecutions($user);
        $this->expirePending($user);

        if ($chatSessionId && ! ChatSession::query()
            ->whereKey($chatSessionId)
            ->where('user_id', $user->id)
            ->exists()) {
            throw new PendingAiActionException('Chat session not found.', 404);
        }

        return PendingAiAction::query()
            ->with('workspace:id,public_id,name')
            ->where('user_id', $user->id)
            ->when($chatSessionId, fn ($query) => $query->where('chat_session_id', $chatSessionId))
            ->where('created_at', '>=', now()->subDays(2))
            ->latest('id')
            ->limit(self::MAX_VISIBLE_ACTIONS)
            ->get();
    }

    /**
     * Execute exactly once after a human click supplies the server-issued
     * nonce. A replay of a completed approval returns the original result.
     *
     * @param  array<string, mixed>  $auditMetadata
     */
    public function approve(PendingAiAction $action, User $user, string $nonce, array $auditMetadata = []): PendingAiAction
    {
        $this->assertActor($action, $user);
        $this->assertWorkspaceAccess($user, (int) $action->workspace_id);
        $this->assertIntegrity($action, $nonce);

        $claim = DB::transaction(function () use ($action, $user, $nonce, $auditMetadata): array {
            $locked = PendingAiAction::query()->lockForUpdate()->findOrFail($action->id);
            $this->assertActor($locked, $user);
            $this->assertIntegrity($locked, $nonce);

            if ($locked->status === PendingAiAction::STATUS_EXECUTED) {
                return ['state' => PendingAiAction::STATUS_EXECUTED, 'token' => null];
            }
            if ($locked->status === PendingAiAction::STATUS_EXECUTING) {
                if ($locked->execution_started_at?->lte(now()->subMinutes(self::EXECUTION_RETRY_MINUTES))) {
                    $executionToken = (string) Str::uuid7();
                    $locked->forceFill([
                        'execution_token' => $executionToken,
                        'execution_started_at' => now(),
                    ])->save();
                    $this->audit($locked, 'execution_retried', $auditMetadata);

                    return ['state' => 'claimed', 'token' => $executionToken];
                }

                return ['state' => PendingAiAction::STATUS_EXECUTING, 'token' => null];
            }
            if ($locked->status !== PendingAiAction::STATUS_PENDING) {
                throw new PendingAiActionException("This action is already {$locked->status}.", 409);
            }
            if ($locked->expires_at->isPast()) {
                $locked->forceFill(['status' => PendingAiAction::STATUS_EXPIRED])->save();
                $this->audit($locked, 'expired', $auditMetadata);

                return ['state' => PendingAiAction::STATUS_EXPIRED, 'token' => null];
            }

            $executionToken = (string) Str::uuid7();
            $locked->forceFill([
                'status' => PendingAiAction::STATUS_EXECUTING,
                'approved_at' => now(),
                'execution_token' => $executionToken,
                'execution_started_at' => now(),
                'error' => null,
            ])->save();
            $this->audit($locked, 'approved', $auditMetadata);

            return ['state' => 'claimed', 'token' => $executionToken];
        });

        if ($claim['state'] === PendingAiAction::STATUS_EXPIRED) {
            throw new PendingAiActionException('This approval request expired. Ask Echo to prepare it again.', 410);
        }

        if ($claim['state'] !== 'claimed') {
            return PendingAiAction::query()->with('workspace:id,public_id,name')->findOrFail($action->id);
        }

        $executionToken = $claim['token'];

        try {
            $apply = $this->workspaceContext->run(
                (int) $action->workspace_id,
                fn () => $this->executor->prepare($action->fresh()),
            );

            $this->workspaceContext->run((int) $action->workspace_id, function () use ($action, $apply, $auditMetadata, $executionToken): void {
                DB::transaction(function () use ($action, $apply, $auditMetadata, $executionToken): void {
                    $locked = PendingAiAction::query()->lockForUpdate()->findOrFail($action->id);

                    if ($locked->status === PendingAiAction::STATUS_EXECUTED) {
                        return;
                    }
                    if (
                        $locked->status !== PendingAiAction::STATUS_EXECUTING
                        || ! hash_equals((string) $locked->execution_token, (string) $executionToken)
                    ) {
                        throw new PendingAiActionException('A newer execution attempt replaced this one.', 409);
                    }

                    $result = $apply();
                    $locked->forceFill([
                        'status' => PendingAiAction::STATUS_EXECUTED,
                        'result' => Str::limit($result, 10000, ''),
                        'executed_at' => now(),
                        'error' => null,
                    ])->save();
                    $this->audit($locked, 'executed', array_merge($auditMetadata, [
                        'result_sha256' => hash('sha256', $result),
                    ]));
                });
            });
        } catch (Throwable $exception) {
            $this->markFailed($action, $executionToken, $exception, $auditMetadata);

            if ($exception instanceof PendingAiActionException) {
                throw $exception;
            }

            throw new PendingAiActionException('The action could not be completed: '.$exception->getMessage());
        }

        return PendingAiAction::query()->with('workspace:id,public_id,name')->findOrFail($action->id);
    }

    /**
     * Apply inline teacher edits to a staged draft exam or its created workspace exam.
     *
     * For pending drafts, re-evaluates policy checks, recomputes the canonical payload
     * hash, and rotates the server nonce. For already-created exams, persists changes
     * directly to the workspace exam, sets, blocks, and (when unlocked) parts.
     *
     * @param  array<string, mixed>  $draft
     * @param  array<string, mixed>  $auditMetadata
     */
    public function updateExamDraft(
        PendingAiAction $action,
        User $user,
        ?string $nonce,
        array $draft,
        array $auditMetadata = [],
    ): PendingAiAction {
        $this->assertActor($action, $user);
        $this->assertWorkspaceAccess($user, (int) $action->workspace_id);

        if (! in_array($action->action_type, ['create_exam', 'update_exam'], true)) {
            throw new PendingAiActionException('Only exam drafts can be edited inline.', 422);
        }

        if ($action->status === PendingAiAction::STATUS_PENDING) {
            if (! is_string($nonce) || $nonce === '') {
                throw new PendingAiActionException('The approval token is invalid. Refresh the action and try again.', 403);
            }
            $this->assertIntegrity($action, $nonce);
        } elseif ($action->status !== PendingAiAction::STATUS_EXECUTED) {
            throw new PendingAiActionException("This action is already {$action->status}.", 409);
        }

        $existingPayload = is_array($action->payload) ? $action->payload : [];
        if ($action->action_type === 'update_exam') {
            $targetExamId = (int) ($existingPayload['exam_id'] ?? 0);
            $targetExam = Exam::query()
                ->withoutGlobalScope('workspace')
                ->where('workspace_id', $action->workspace_id)
                ->find($targetExamId);
            if (! $targetExam) {
                throw new PendingAiActionException('The target exam no longer exists in this workspace.', 404);
            }

            $hydrated = ExamDraftPresenter::hydrateFromLiveExam($targetExam, $existingPayload);
            if ($action->status === PendingAiAction::STATUS_PENDING && is_array($existingPayload['changes'] ?? null)) {
                $pendingChanges = $existingPayload['changes'];
                if (array_key_exists('starts_at', $pendingChanges) && ! array_key_exists('exam_date', $pendingChanges)) {
                    $pendingChanges['exam_date'] = $pendingChanges['starts_at'];
                }
                $hydrated = array_merge($hydrated, $pendingChanges);
            }
            $existingPayload = $hydrated;
        }

        $title = Str::limit(trim((string) ($draft['title'] ?? $existingPayload['title'] ?? '')), 255, '');
        if ($title === '') {
            throw new PendingAiActionException('Exam title is required.', 422);
        }

        $descriptionRaw = array_key_exists('description', $draft)
            ? trim((string) ($draft['description'] ?? ''))
            : trim((string) ($existingPayload['description'] ?? ''));
        $description = $descriptionRaw !== '' ? Str::limit($descriptionRaw, 20000, '') : null;

        $termRaw = array_key_exists('term', $draft)
            ? trim((string) ($draft['term'] ?? ''))
            : trim((string) ($existingPayload['term'] ?? ''));
        $term = $termRaw !== '' ? Str::limit($termRaw, 100, '') : ($existingPayload['term'] ?? 'Midterm');

        $duration = array_key_exists('duration_minutes', $draft)
            ? (int) $draft['duration_minutes']
            : (int) ($existingPayload['duration_minutes'] ?? 60);

        $rawExamDate = array_key_exists('exam_date', $draft) && trim((string) $draft['exam_date']) !== ''
            ? (string) $draft['exam_date']
            : (string) ($existingPayload['exam_date'] ?? '');

        try {
            $examDate = $rawExamDate !== '' ? Carbon::parse($rawExamDate) : now()->addDay()->setTime(9, 0);
        } catch (Throwable) {
            throw new PendingAiActionException('Start date/time is invalid.', 422);
        }

        $endsAt = null;
        if (array_key_exists('ends_at', $draft)) {
            $endsAtInput = trim((string) ($draft['ends_at'] ?? ''));
            if ($endsAtInput !== '') {
                try {
                    $endsAt = Carbon::parse($endsAtInput);
                } catch (Throwable) {
                    throw new PendingAiActionException('End date/time is invalid.', 422);
                }

                if ($endsAt->lte($examDate)) {
                    throw new PendingAiActionException('End date/time must be after the exam start time.', 422);
                }
            }
        } elseif (filled($existingPayload['ends_at'] ?? null)) {
            try {
                $endsAt = Carbon::parse((string) $existingPayload['ends_at']);
            } catch (Throwable) {
                $endsAt = null;
            }
        }

        $sectionId = $existingPayload['section_id'] ?? null;
        $sectionName = $existingPayload['section_name'] ?? null;
        $sectionExpectedUpdatedAt = $existingPayload['section_expected_updated_at'] ?? null;

        if (array_key_exists('section_id', $draft)) {
            $requestedSectionId = $draft['section_id'] !== null && $draft['section_id'] !== ''
                ? (int) $draft['section_id']
                : null;

            if ($requestedSectionId === null) {
                $sectionId = null;
                $sectionName = null;
                $sectionExpectedUpdatedAt = null;
            } else {
                $sectionRecord = Section::query()
                    ->withoutGlobalScope('workspace')
                    ->whereKey($requestedSectionId)
                    ->where('workspace_id', $action->workspace_id)
                    ->first();

                if (! $sectionRecord) {
                    throw new PendingAiActionException('Selected section does not exist in this workspace.', 422);
                }

                $sectionId = $sectionRecord->id;
                $sectionName = null;
                $sectionExpectedUpdatedAt = $sectionRecord->updated_at?->toJSON();
            }
        }

        $gradingComponent = array_key_exists('grading_component', $draft)
            ? (trim((string) ($draft['grading_component'] ?? '')) ?: null)
            : ($existingPayload['grading_component'] ?? null);
        if ($gradingComponent !== null && ! in_array($gradingComponent, ['written_work', 'performance_task', 'quarterly_assessment', 'exclude'], true)) {
            $gradingComponent = null;
        }

        $examStatus = array_key_exists('status', $draft)
            ? (trim((string) ($draft['status'] ?? '')) ?: 'draft')
            : (string) ($existingPayload['status'] ?? 'draft');
        if (! in_array($examStatus, ['draft', 'published', 'closed'], true)) {
            $examStatus = 'draft';
        }

        $url = array_key_exists('url', $draft)
            ? (trim((string) ($draft['url'] ?? '')) ?: null)
            : ($existingPayload['url'] ?? null);

        $xpRewardsEnabled = array_key_exists('xp_rewards_enabled', $draft)
            ? filter_var($draft['xp_rewards_enabled'], FILTER_VALIDATE_BOOLEAN)
            : (bool) ($existingPayload['xp_rewards_enabled'] ?? true);

        $completionXp = array_key_exists('completion_xp', $draft)
            ? min(100, max(0, (int) $draft['completion_xp']))
            : (int) ($existingPayload['completion_xp'] ?? 10);

        $onTimeXp = array_key_exists('on_time_xp', $draft)
            ? min(100, max(0, (int) $draft['on_time_xp']))
            : (int) ($existingPayload['on_time_xp'] ?? 5);

        $accuracyXpEnabled = array_key_exists('accuracy_xp_enabled', $draft)
            ? filter_var($draft['accuracy_xp_enabled'], FILTER_VALIDATE_BOOLEAN)
            : (bool) ($existingPayload['accuracy_xp_enabled'] ?? true);

        $setsCount = array_key_exists('sets_count', $draft)
            ? min(26, max(1, (int) $draft['sets_count']))
            : min(26, max(1, (int) ($existingPayload['sets_count'] ?? 1)));

        $setTitle = array_key_exists('set_title', $draft)
            ? (Str::limit(trim((string) ($draft['set_title'] ?? '')), 255, '') ?: null)
            : ($existingPayload['set_title'] ?? null);

        $blockedUserIds = array_values((array) ($existingPayload['blocked_user_ids'] ?? []));
        if (array_key_exists('blocked_user_ids', $draft) && is_array($draft['blocked_user_ids'])) {
            $candidateIds = collect($draft['blocked_user_ids'])
                ->map(static fn ($id): int => (int) $id)
                ->filter(static fn (int $id): bool => $id > 0)
                ->unique()
                ->values();

            $blockedUserIds = $candidateIds->isEmpty()
                ? []
                : User::query()
                    ->whereIn('id', $candidateIds)
                    ->where('is_admin', false)
                    ->where(function ($membership) use ($action): void {
                        $wsId = (int) $action->workspace_id;
                        $membership->whereHas('workspaces', fn ($q) => $q->whereKey($wsId))
                            ->orWhereHas('sections', fn ($q) => $q->where('sections.workspace_id', $wsId))
                            ->orWhere('current_workspace_id', $wsId);
                    })
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->values()
                    ->all();
        }

        $questions = ExamDraftPresenter::normalizeQuestions(
            is_array($draft['questions'] ?? null) ? $draft['questions'] : (array) ($existingPayload['questions'] ?? [])
        );

        $newPayload = [
            'title' => $title,
            'description' => $description,
            'term' => $term,
            'grading_component' => $gradingComponent,
            'status' => $examStatus,
            'url' => $url,
            'xp_rewards_enabled' => $xpRewardsEnabled,
            'completion_xp' => $completionXp,
            'on_time_xp' => $onTimeXp,
            'accuracy_xp_enabled' => $accuracyXpEnabled,
            'sets_count' => $setsCount,
            'set_title' => $setTitle,
            'exam_date' => $examDate->toIso8601String(),
            'ends_at' => $endsAt?->toIso8601String(),
            'duration_minutes' => $duration,
            'section_id' => $sectionId,
            'section_name' => $sectionName,
            'section_expected_updated_at' => $sectionExpectedUpdatedAt,
            'blocked_user_ids' => $blockedUserIds,
            'questions' => $questions,
        ];

        $policyEvaluation = ($this->policyEngine ?? app(AiPolicyEngineService::class))->evaluateAction(
            'create_exam',
            $newPayload,
            $user,
            (int) $action->workspace_id,
        );

        if (! $policyEvaluation->allowed) {
            throw new PendingAiActionException(
                $policyEvaluation->reason ?: 'The proposed exam draft violates platform safety policies.',
                422,
            );
        }

        $expired = DB::transaction(function () use (
            $action,
            $user,
            $nonce,
            $newPayload,
            $title,
            $description,
            $term,
            $gradingComponent,
            $examStatus,
            $url,
            $xpRewardsEnabled,
            $completionXp,
            $onTimeXp,
            $accuracyXpEnabled,
            $setsCount,
            $setTitle,
            $examDate,
            $endsAt,
            $duration,
            $sectionId,
            $blockedUserIds,
            $questions,
            $policyEvaluation,
            $auditMetadata,
        ): bool {
            $locked = PendingAiAction::query()->lockForUpdate()->findOrFail($action->id);
            $this->assertActor($locked, $user);

            if ($locked->status === PendingAiAction::STATUS_PENDING) {
                $this->assertIntegrity($locked, (string) $nonce);

                if ($locked->expires_at->isPast()) {
                    $locked->forceFill(['status' => PendingAiAction::STATUS_EXPIRED])->save();
                    $this->audit($locked, 'expired', $auditMetadata);

                    return true;
                }

                [$sectionLabel, $workspaceName] = $this->resolveExamDisplayContext($locked, $newPayload);

                $nextRevision = max(1, (int) ($locked->preview['revision'] ?? 1)) + 1;
                $newChanges = ExamDraftPresenter::buildChangesPreview($newPayload, $sectionLabel, $workspaceName);

                $newPreview = [
                    'changes' => $newChanges,
                    'policy' => $policyEvaluation->policyCode,
                    'policy_checks' => $policyEvaluation->checks,
                    'revision' => $nextRevision,
                ];

                $storedPayload = $newPayload;
                $summary = "Create the {$examStatus} exam \"{$title}\" for {$sectionLabel}.";

                if ($locked->action_type === 'update_exam') {
                    $targetExamId = (int) ($locked->payload['exam_id'] ?? 0);
                    $targetExam = Exam::query()
                        ->withoutGlobalScope('workspace')
                        ->where('workspace_id', $locked->workspace_id)
                        ->lockForUpdate()
                        ->find($targetExamId);
                    if (! $targetExam) {
                        throw new PendingAiActionException('The target exam no longer exists in this workspace.', 404);
                    }

                    $changesPayload = array_merge($newPayload, [
                        'starts_at' => $newPayload['exam_date'],
                    ]);
                    if ($targetExam->submissions()->exists()) {
                        unset($changesPayload['questions']);
                    }

                    $storedPayload = [
                        'exam_id' => $targetExam->id,
                        'expected_updated_at' => $targetExam->updated_at?->toJSON(),
                        'changes' => $changesPayload,
                    ];
                    $summary = "Update \"{$title}\" (exam #{$targetExam->id}).";
                }

                $newNonce = Str::random(64);
                $newHash = $this->payloadHash($storedPayload, $newPreview);

                $locked->forceFill([
                    'summary' => $summary,
                    'payload' => $storedPayload,
                    'payload_hash' => $newHash,
                    'preview' => $newPreview,
                    'nonce_ciphertext' => Crypt::encryptString($newNonce),
                    'expires_at' => now()->addMinutes(self::EXPIRATION_MINUTES),
                ])->save();

                $this->audit($locked, 'draft_updated', array_merge($auditMetadata, [
                    'revision' => $nextRevision,
                    'question_count' => count($newPayload['questions']),
                    'payload_hash' => $newHash,
                ]));

                return false;
            }

            if ($locked->status !== PendingAiAction::STATUS_EXECUTED) {
                throw new PendingAiActionException("This action is already {$locked->status}.", 409);
            }

            $examId = $locked->action_type === 'update_exam'
                ? (int) ($locked->payload['exam_id'] ?? 0)
                : ((is_string($locked->result) && preg_match('/\(ID\s+(\d+)\)/i', $locked->result, $matches) === 1) ? (int) $matches[1] : 0);

            if ($examId <= 0) {
                throw new PendingAiActionException('The created exam reference could not be found.', 409);
            }

            $exam = Exam::query()
                ->withoutGlobalScope('workspace')
                ->where('workspace_id', $locked->workspace_id)
                ->lockForUpdate()
                ->find($examId);

            if (! $exam) {
                throw new PendingAiActionException('The created exam no longer exists in this workspace.', 404);
            }

            $exam->fill([
                'title' => $title,
                'description' => $description,
                'term' => $term,
                'grading_component' => $gradingComponent,
                'status' => $examStatus,
                'url' => $url,
                'xp_rewards_enabled' => $xpRewardsEnabled,
                'completion_xp' => $completionXp,
                'on_time_xp' => $onTimeXp,
                'accuracy_xp_enabled' => $accuracyXpEnabled,
                'exam_date' => $examDate,
                'starts_at' => $examDate,
                'ends_at' => $endsAt,
                'duration_minutes' => $duration,
                'section_id' => $sectionId,
            ])->save();

            app(ExamBlockService::class)->sync($exam, $blockedUserIds);

            $firstSet = $this->executor->syncExamSets($exam, $setsCount, $setTitle);

            $hasSubmissions = $exam->submissions()->exists();
            if (! $hasSubmissions) {
                $this->executor->replaceExamPrimaryParts($exam, $firstSet, $questions);
            }

            [$sectionLabel, $workspaceName] = $this->resolveExamDisplayContext($locked, $newPayload);

            $nextRevision = max(1, (int) ($locked->preview['revision'] ?? 1)) + 1;
            $newChanges = ExamDraftPresenter::buildChangesPreview($newPayload, $sectionLabel, $workspaceName);

            $newPreview = [
                'changes' => $newChanges,
                'policy' => $policyEvaluation->policyCode,
                'policy_checks' => $policyEvaluation->checks,
                'revision' => $nextRevision,
            ];

            $storedPayload = $locked->action_type === 'update_exam'
                ? [
                    'exam_id' => $exam->id,
                    'expected_updated_at' => $exam->updated_at?->toJSON(),
                    'changes' => array_merge($newPayload, ['starts_at' => $newPayload['exam_date']]),
                ]
                : $newPayload;

            $newHash = $this->payloadHash($storedPayload, $newPreview);
            $questionCount = $hasSubmissions
                ? $exam->parts()->get()->sum(static fn ($p): int => is_array($p->questions) ? count($p->questions) : 0)
                : count($questions);
            $prefix = $exam->status === 'draft' ? 'Draft exam updated' : ucfirst($exam->status).' exam updated';

            $locked->forceFill([
                'summary' => $locked->action_type === 'update_exam'
                    ? "Update \"{$exam->title}\" (exam #{$exam->id})."
                    : "Create the {$examStatus} exam \"{$title}\" for {$sectionLabel}.",
                'payload' => $storedPayload,
                'payload_hash' => $newHash,
                'preview' => $newPreview,
                'result' => "{$prefix}: \"{$exam->title}\" (ID {$exam->id}) with {$questionCount} question(s) saved.",
            ])->save();

            $this->audit($locked, 'executed_exam_updated', array_merge($auditMetadata, [
                'exam_id' => $exam->id,
                'revision' => $nextRevision,
                'questions_locked_by_submissions' => $hasSubmissions,
                'question_count' => $questionCount,
                'payload_hash' => $newHash,
            ]));

            return false;
        });

        if ($expired) {
            throw new PendingAiActionException('This approval request expired. Ask Echo to prepare it again.', 410);
        }

        return PendingAiAction::query()->with('workspace:id,public_id,name')->findOrFail($action->id);
    }

    /**
     * Save inline edits to a staged or executed announcement/assignment artifact draft.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $auditMetadata
     */
    public function updateArtifactDraft(
        PendingAiAction $action,
        User $user,
        ?string $nonce,
        array $input,
        array $auditMetadata = [],
    ): PendingAiAction {
        $this->assertActor($action, $user);
        $this->assertWorkspaceAccess($user, (int) $action->workspace_id);

        if (! in_array($action->action_type, ['post_announcement', 'update_announcement', 'create_assignment', 'update_assignment'], true)) {
            throw new PendingAiActionException('Only announcement and assignment artifacts can be edited inline.', 422);
        }

        $isExecuted = $action->status === PendingAiAction::STATUS_EXECUTED;
        if (! $isExecuted) {
            if (! is_string($nonce) || $nonce === '') {
                throw new PendingAiActionException('The approval token is missing. Refresh the action and try again.', 403);
            }
            $this->assertIntegrity($action, $nonce);
        }

        $expired = DB::transaction(function () use ($action, $user, $nonce, $input, $auditMetadata, $isExecuted): bool {
            $locked = PendingAiAction::query()->lockForUpdate()->findOrFail($action->id);
            $this->assertActor($locked, $user);

            if (! $isExecuted) {
                $this->assertIntegrity($locked, (string) $nonce);
                if ($locked->status !== PendingAiAction::STATUS_PENDING) {
                    throw new PendingAiActionException("This action is already {$locked->status}.", 409);
                }
                if ($locked->expires_at->isPast()) {
                    $locked->forceFill(['status' => PendingAiAction::STATUS_EXPIRED])->save();
                    $this->audit($locked, 'expired', $auditMetadata);

                    return true;
                }
            } elseif ($locked->status !== PendingAiAction::STATUS_EXECUTED) {
                throw new PendingAiActionException("This action is already {$locked->status}.", 409);
            }

            $existingPayload = is_array($locked->payload) ? $locked->payload : [];
            $existingChanges = is_array($existingPayload['changes'] ?? null) ? $existingPayload['changes'] : [];
            $nextRevision = max(1, (int) ($locked->preview['revision'] ?? 1)) + 1;

            if (in_array($locked->action_type, ['post_announcement', 'update_announcement'], true)) {
                $title = Str::limit(trim((string) ($input['title'] ?? '')), 255, '');
                $description = trim((string) ($input['description'] ?? ''));
                $link = isset($input['link']) && trim((string) $input['link']) !== '' ? trim((string) $input['link']) : null;

                if ($title === '') {
                    throw new PendingAiActionException('Announcement title cannot be empty.', 422);
                }
                if ($description === '') {
                    $description = $title;
                }

                if ($isExecuted) {
                    $recordId = (int) ($existingPayload['announcement_id'] ?? 0);
                    if ($recordId <= 0 && is_string($locked->result) && preg_match('/\(ID\s+(\d+)\)/i', $locked->result, $match)) {
                        $recordId = (int) $match[1];
                    }
                    $announcement = $recordId > 0
                        ? Announcement::query()->where('workspace_id', $locked->workspace_id)->find($recordId)
                        : null;
                    if (! $announcement) {
                        throw new PendingAiActionException('The created announcement could not be found in this workspace.', 404);
                    }
                    $announcement->forceFill([
                        'title' => $title,
                        'description' => $description,
                        'link' => $link,
                    ])->save();
                }

                $newPayload = $locked->action_type === 'update_announcement'
                    ? array_merge($existingPayload, [
                        'changes' => array_merge($existingChanges, [
                            'title' => $title,
                            'description' => $description,
                            'link' => $link,
                        ]),
                    ])
                    : [
                        'title' => $title,
                        'description' => $description,
                        'link' => $link,
                    ];

                $newPreview = [
                    'changes' => [
                        ['field' => 'Title', 'before' => null, 'after' => $title],
                        ['field' => 'Body', 'before' => null, 'after' => $description],
                        ['field' => 'Link', 'before' => null, 'after' => $link],
                    ],
                    'policy' => $locked->preview['policy'] ?? null,
                    'policy_checks' => $locked->preview['policy_checks'] ?? [],
                    'revision' => $nextRevision,
                ];

                $newHash = $this->payloadHash($newPayload, $newPreview);
                $locked->forceFill([
                    'summary' => "Post \"{$title}\" immediately to student dashboards.",
                    'payload' => $newPayload,
                    'payload_hash' => $newHash,
                    'preview' => $newPreview,
                ])->save();
            } else {
                $title = Str::limit(trim((string) ($input['title'] ?? '')), 255, '');
                $description = isset($input['description']) ? trim((string) $input['description']) : null;
                $maxScore = max(1, min(1000, (int) ($input['max_score'] ?? $existingChanges['max_score'] ?? $existingPayload['max_score'] ?? 100)));
                $dueDateRaw = isset($input['due_date']) && trim((string) $input['due_date']) !== ''
                    ? trim((string) $input['due_date'])
                    : ($existingChanges['due_date'] ?? $existingPayload['due_date'] ?? null);

                if ($title === '') {
                    throw new PendingAiActionException('Assignment title cannot be empty.', 422);
                }

                $dueCarbon = $dueDateRaw ? Carbon::parse((string) $dueDateRaw) : null;

                if ($isExecuted) {
                    $recordId = (int) ($existingPayload['assignment_id'] ?? 0);
                    if ($recordId <= 0 && is_string($locked->result) && preg_match('/\(ID\s+(\d+)\)/i', $locked->result, $match)) {
                        $recordId = (int) $match[1];
                    }
                    $assignment = $recordId > 0
                        ? Assignment::query()->where('workspace_id', $locked->workspace_id)->find($recordId)
                        : null;
                    if (! $assignment) {
                        throw new PendingAiActionException('The created assignment could not be found in this workspace.', 404);
                    }
                    $assignment->forceFill([
                        'title' => $title,
                        'description' => $description,
                        'max_score' => $maxScore,
                        'due_date' => $dueCarbon ?? $assignment->due_date,
                    ])->save();
                }

                $newPayload = $locked->action_type === 'update_assignment'
                    ? array_merge($existingPayload, [
                        'changes' => array_merge($existingChanges, [
                            'title' => $title,
                            'description' => $description,
                            'max_score' => $maxScore,
                            'due_date' => $dueCarbon?->toIso8601String(),
                        ]),
                    ])
                    : array_merge($existingPayload, [
                        'title' => $title,
                        'description' => $description,
                        'max_score' => $maxScore,
                        'due_date' => $dueCarbon?->toIso8601String(),
                    ]);

                $newPreview = [
                    'changes' => [
                        ['field' => 'Title', 'before' => null, 'after' => $title],
                        ['field' => 'Max Score', 'before' => null, 'after' => $maxScore],
                        ['field' => 'Due Date', 'before' => null, 'after' => $dueCarbon?->format('M d, Y g:i A') ?? 'Not set'],
                    ],
                    'policy' => $locked->preview['policy'] ?? null,
                    'policy_checks' => $locked->preview['policy_checks'] ?? [],
                    'revision' => $nextRevision,
                ];

                $newHash = $this->payloadHash($newPayload, $newPreview);
                $locked->forceFill([
                    'payload' => $newPayload,
                    'payload_hash' => $newHash,
                    'preview' => $newPreview,
                ])->save();
            }

            $this->audit($locked, 'artifact_draft_updated', array_merge($auditMetadata, [
                'revision' => $nextRevision,
                'executed' => $isExecuted,
            ]));

            return false;
        });

        if ($expired) {
            throw new PendingAiActionException('This approval request expired. Ask Echo to prepare it again.', 410);
        }

        return PendingAiAction::query()->with('workspace:id,public_id,name')->findOrFail($action->id);
    }

    /** @param array<string, mixed> $auditMetadata */
    public function reject(PendingAiAction $action, User $user, string $nonce, array $auditMetadata = []): PendingAiAction
    {
        $this->assertActor($action, $user);
        $this->assertWorkspaceAccess($user, (int) $action->workspace_id);
        $this->assertIntegrity($action, $nonce);

        $expired = DB::transaction(function () use ($action, $user, $nonce, $auditMetadata): bool {
            $locked = PendingAiAction::query()->lockForUpdate()->findOrFail($action->id);
            $this->assertActor($locked, $user);
            $this->assertIntegrity($locked, $nonce);

            if ($locked->status === PendingAiAction::STATUS_REJECTED) {
                return false;
            }
            if ($locked->status !== PendingAiAction::STATUS_PENDING) {
                throw new PendingAiActionException("This action is already {$locked->status}.", 409);
            }
            if ($locked->expires_at->isPast()) {
                $locked->forceFill(['status' => PendingAiAction::STATUS_EXPIRED])->save();
                $this->audit($locked, 'expired', $auditMetadata);

                return true;
            }

            $locked->forceFill([
                'status' => PendingAiAction::STATUS_REJECTED,
                'rejected_at' => now(),
            ])->save();
            $this->audit($locked, 'rejected', $auditMetadata);

            return false;
        });

        if ($expired) {
            throw new PendingAiActionException('This approval request expired. Ask Echo to prepare it again.', 410);
        }

        return PendingAiAction::query()->with('workspace:id,public_id,name')->findOrFail($action->id);
    }

    /**
     * Apply inline teacher edits to a staged study deck draft or its created workspace StudyDeck.
     *
     * @param  array<string, mixed>  $draft
     * @param  array<string, mixed>  $auditMetadata
     */
    public function updateStudyDeckDraft(
        PendingAiAction $action,
        User $user,
        ?string $nonce,
        array $draft,
        array $auditMetadata = [],
    ): PendingAiAction {
        $this->assertActor($action, $user);
        $this->assertWorkspaceAccess($user, (int) $action->workspace_id);

        if (! in_array($action->action_type, ['create_study_deck', 'update_study_deck'], true)) {
            throw new PendingAiActionException('Only study deck drafts can be edited inline.', 422);
        }

        if ($action->status === PendingAiAction::STATUS_PENDING) {
            if (! is_string($nonce) || $nonce === '') {
                throw new PendingAiActionException('The approval token is invalid. Refresh the action and try again.', 403);
            }
            $this->assertIntegrity($action, $nonce);
        } elseif ($action->status !== PendingAiAction::STATUS_EXECUTED) {
            throw new PendingAiActionException("This action is already {$action->status}.", 409);
        }

        $existingPayload = is_array($action->payload) ? $action->payload : [];
        $targetDeck = null;

        if ($action->action_type === 'update_study_deck') {
            $targetDeckId = (int) ($existingPayload['deck_id'] ?? 0);
            $targetDeck = StudyDeck::query()
                ->withoutGlobalScope('workspace')
                ->where('workspace_id', $action->workspace_id)
                ->find($targetDeckId);

            if (! $targetDeck) {
                throw new PendingAiActionException('The target study deck no longer exists in this workspace.', 404);
            }

            $hydrated = StudyDeckDraftPresenter::hydrateFromLiveDeck($targetDeck, $existingPayload);
            if ($action->status === PendingAiAction::STATUS_PENDING && is_array($existingPayload['changes'] ?? null)) {
                $hydrated = array_merge($hydrated, $existingPayload['changes']);
            }
            $existingPayload = $hydrated;
        } elseif ($action->status === PendingAiAction::STATUS_EXECUTED && is_string($action->result)) {
            if (preg_match('/\(ID\s+(\d+)\)/i', $action->result, $matches) === 1) {
                $targetDeck = StudyDeck::query()
                    ->withoutGlobalScope('workspace')
                    ->where('workspace_id', $action->workspace_id)
                    ->find((int) $matches[1]);
            }
        }

        $title = Str::limit(trim((string) ($draft['title'] ?? $existingPayload['title'] ?? '')), 160, '');
        if ($title === '') {
            throw new PendingAiActionException('Study deck title is required.', 422);
        }

        $subjectRaw = array_key_exists('subject', $draft)
            ? trim((string) ($draft['subject'] ?? ''))
            : trim((string) ($existingPayload['subject'] ?? ''));
        $subject = $subjectRaw !== '' ? Str::limit($subjectRaw, 100, '') : null;

        $descriptionRaw = array_key_exists('description', $draft)
            ? trim((string) ($draft['description'] ?? ''))
            : trim((string) ($existingPayload['description'] ?? ''));
        $description = $descriptionRaw !== '' ? Str::limit($descriptionRaw, 5000, '') : null;

        $deckStatus = array_key_exists('status', $draft)
            ? (trim((string) ($draft['status'] ?? '')) ?: 'draft')
            : (string) ($existingPayload['status'] ?? 'draft');
        if (! in_array($deckStatus, ['draft', 'published', 'archived'], true)) {
            $deckStatus = 'draft';
        }

        $newCardsPerDay = array_key_exists('new_cards_per_day', $draft)
            ? min(200, max(1, (int) $draft['new_cards_per_day']))
            : min(200, max(1, (int) ($existingPayload['new_cards_per_day'] ?? 20)));

        $reviewsPerDay = array_key_exists('reviews_per_day', $draft)
            ? min(500, max(5, (int) $draft['reviews_per_day']))
            : min(500, max(5, (int) ($existingPayload['reviews_per_day'] ?? 100)));

        $sectionIds = collect((array) ($existingPayload['section_ids'] ?? []))
            ->map(static fn ($id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        if (array_key_exists('section_ids', $draft) && is_array($draft['section_ids'])) {
            $requestedIds = collect($draft['section_ids'])
                ->map(static fn ($id): int => (int) $id)
                ->filter(static fn (int $id): bool => $id > 0)
                ->unique()
                ->values()
                ->all();

            if ($requestedIds === []) {
                $sectionIds = [];
            } else {
                $validIds = Section::query()
                    ->withoutGlobalScope('workspace')
                    ->where('workspace_id', $action->workspace_id)
                    ->whereIn('id', $requestedIds)
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->values()
                    ->all();

                if (count($validIds) !== count($requestedIds)) {
                    throw new PendingAiActionException('One or more selected sections do not exist in this workspace.', 422);
                }

                $sectionIds = $validIds;
            }
        }

        $cards = StudyDeckDraftPresenter::normalizeCards(
            is_array($draft['cards'] ?? null) ? $draft['cards'] : (array) ($existingPayload['cards'] ?? []),
            100,
        );

        if ($cards === []) {
            throw new PendingAiActionException('A study deck must include at least 1 valid flashcard.', 422);
        }

        $newPayload = [
            'title' => $title,
            'subject' => $subject,
            'description' => $description,
            'status' => $deckStatus,
            'section_ids' => $sectionIds,
            'new_cards_per_day' => $newCardsPerDay,
            'reviews_per_day' => $reviewsPerDay,
            'source_type' => (string) ($existingPayload['source_type'] ?? 'manual'),
            'source_exam_id' => $existingPayload['source_exam_id'] ?? null,
            'source_lesson_id' => $existingPayload['source_lesson_id'] ?? null,
            'source_material_id' => $existingPayload['source_material_id'] ?? null,
            'cards' => $cards,
        ];

        $policyEvaluation = ($this->policyEngine ?? app(AiPolicyEngineService::class))->evaluateAction(
            'create_study_deck',
            $newPayload,
            $user,
            (int) $action->workspace_id,
        );

        if (! $policyEvaluation->allowed) {
            throw new PendingAiActionException(
                $policyEvaluation->reason ?: 'The proposed study deck draft violates platform safety policies.',
                422,
            );
        }

        $action->loadMissing('workspace:id,name');
        $workspaceName = $action->workspace?->name ?? 'Active Workspace';
        $sectionsLabel = StudyDeckDraftPresenter::resolveSectionsLabel($sectionIds, (int) $action->workspace_id);
        $newChanges = StudyDeckDraftPresenter::buildChangesPreview($newPayload, $sectionsLabel, $workspaceName);

        $expired = DB::transaction(function () use (
            $action,
            $user,
            $nonce,
            $newPayload,
            $newChanges,
            $policyEvaluation,
            $targetDeck,
            $auditMetadata,
        ): bool {
            $locked = PendingAiAction::query()->lockForUpdate()->findOrFail($action->id);
            $this->assertActor($locked, $user);

            if ($locked->status === PendingAiAction::STATUS_PENDING) {
                $this->assertIntegrity($locked, (string) $nonce);

                if ($locked->expires_at->isPast()) {
                    $locked->forceFill(['status' => PendingAiAction::STATUS_EXPIRED])->save();
                    $this->audit($locked, 'expired', $auditMetadata);

                    return true;
                }

                $preview = is_array($locked->preview) ? $locked->preview : [];
                $preview['revision'] = max(1, (int) ($preview['revision'] ?? 1)) + 1;
                $preview['changes'] = $newChanges;
                $preview['policy'] = $policyEvaluation->policyCode;
                $preview['policy_checks'] = $policyEvaluation->checks;

                $storedPayload = $locked->action_type === 'update_study_deck'
                    ? [
                        'deck_id' => (int) ($locked->payload['deck_id'] ?? $targetDeck?->id ?? 0),
                        'expected_updated_at' => $locked->payload['expected_updated_at'] ?? null,
                        'changes' => $newPayload,
                    ]
                    : $newPayload;

                $newNonce = Str::random(64);
                $locked->forceFill([
                    'title' => ($locked->action_type === 'update_study_deck' ? 'Update study deck: ' : 'Create study deck: ').$newPayload['title'],
                    'summary' => sprintf(
                        '%s %s study deck "%s" (%d flashcard%s).',
                        $locked->action_type === 'update_study_deck' ? 'Update' : 'Create',
                        $newPayload['status'],
                        $newPayload['title'],
                        count($newPayload['cards']),
                        count($newPayload['cards']) === 1 ? '' : 's',
                    ),
                    'payload' => $storedPayload,
                    'preview' => $preview,
                    'payload_hash' => $this->payloadHash($storedPayload, $preview),
                    'nonce_ciphertext' => Crypt::encryptString($newNonce),
                    'expires_at' => now()->addMinutes(self::EXPIRATION_MINUTES),
                ])->save();

                $this->audit($locked, 'study_deck_draft_edited', array_merge($auditMetadata, [
                    'revision' => $preview['revision'],
                    'cards' => count($newPayload['cards']),
                ]));

                return false;
            }

            if ($locked->status !== PendingAiAction::STATUS_EXECUTED) {
                throw new PendingAiActionException("This action is already {$locked->status}.", 409);
            }

            if (! $targetDeck) {
                throw new PendingAiActionException('The created study deck could not be found in this workspace.', 404);
            }

            $lockedDeck = StudyDeck::query()
                ->withoutGlobalScope('workspace')
                ->where('workspace_id', $locked->workspace_id)
                ->lockForUpdate()
                ->find($targetDeck->id);

            if (! $lockedDeck) {
                throw new PendingAiActionException('The created study deck no longer exists.', 404);
            }

            $lockedDeck->title = $newPayload['title'];
            $lockedDeck->subject = $newPayload['subject'];
            $lockedDeck->description = $newPayload['description'];
            $lockedDeck->status = StudyDeckStatus::from($newPayload['status']);
            $lockedDeck->new_cards_per_day = $newPayload['new_cards_per_day'];
            $lockedDeck->reviews_per_day = $newPayload['reviews_per_day'];
            if ($lockedDeck->status === StudyDeckStatus::Published && $lockedDeck->published_at === null) {
                $lockedDeck->published_at = now();
            }
            $lockedDeck->save();

            $lockedDeck->sections()->sync($newPayload['section_ids']);
            $this->syncStudyDeckCards($lockedDeck, $newPayload['cards']);
            StudyDeckAnalytics::forget((int) $lockedDeck->id);

            $preview = is_array($locked->preview) ? $locked->preview : [];
            $preview['revision'] = max(1, (int) ($preview['revision'] ?? 1)) + 1;
            $preview['changes'] = $newChanges;

            $locked->forceFill([
                'title' => ($locked->action_type === 'update_study_deck' ? 'Update study deck: ' : 'Create study deck: ').$newPayload['title'],
                'payload' => $locked->action_type === 'update_study_deck'
                    ? ['deck_id' => $lockedDeck->id, 'changes' => $newPayload]
                    : $newPayload,
                'preview' => $preview,
            ])->save();

            $this->audit($locked, 'created_study_deck_edited_from_canvas', array_merge($auditMetadata, [
                'deck_id' => $lockedDeck->id,
                'revision' => $preview['revision'],
                'cards' => count($newPayload['cards']),
            ]));

            return false;
        });

        if ($expired) {
            throw new PendingAiActionException('This approval request expired. Ask Echo to prepare it again.', 410);
        }

        return PendingAiAction::query()->with('workspace:id,public_id,name')->findOrFail($action->id);
    }

    /**
     * Sync StudyCard rows in-place so existing student review states are preserved
     * when cards are edited or reordered from the Study Deck Preview canvas.
     *
     * @param  list<array<string, mixed>>  $cards
     */
    private function syncStudyDeckCards(StudyDeck $deck, array $cards): void
    {
        $existingById = $deck->cards()->get()->keyBy('id');
        $keptIds = [];

        foreach (array_values($cards) as $position => $cardData) {
            $cardId = isset($cardData['id']) ? (int) $cardData['id'] : 0;
            $attributes = [
                'type' => (string) $cardData['type'],
                'front' => (string) $cardData['front'],
                'back' => $cardData['back'] ?? null,
                'options' => $cardData['options'] ?? null,
                'answer_text' => $cardData['answer_text'] ?? null,
                'explanation' => $cardData['explanation'] ?? null,
                'tags' => ! empty($cardData['tags']) ? $cardData['tags'] : null,
                'position' => $position,
            ];

            if ($cardId > 0 && $existingById->has($cardId)) {
                /** @var StudyCard $existing */
                $existing = $existingById->get($cardId);
                $existing->fill($attributes)->save();
                $keptIds[] = $existing->id;
            } else {
                $created = $deck->cards()->create($attributes);
                $keptIds[] = $created->id;
            }
        }

        $deck->cards()->whereNotIn('id', $keptIds)->delete();
    }

    /** @return array<string, mixed> */
    public function present(PendingAiAction $action): array
    {
        $user = auth()->user();
        if (! $user || ! $user->is_admin || (int) $action->user_id !== (int) $user->id) {
            throw new PendingAiActionException('AI action not found.', 404);
        }

        $action->loadMissing('workspace:id,public_id,name', 'bot:id,name,slug', 'handoff:id,from_bot_id,to_bot_id,depth');

        return [
            'id' => $action->public_id,
            'actionType' => $action->action_type,
            'impact' => $this->impactFor($action->action_type),
            'title' => $action->title,
            'summary' => $action->summary,
            'status' => $action->status,
            'policy' => $action->preview['policy'] ?? null,
            'policyChecks' => $action->preview['policy_checks'] ?? [],
            'bot' => $action->bot ? [
                'id' => $action->bot->id,
                'name' => $action->bot->name,
                'slug' => $action->bot->slug,
            ] : null,
            'handoff' => $action->handoff ? [
                'id' => $action->handoff->id,
                'fromBotId' => $action->handoff->from_bot_id,
                'toBotId' => $action->handoff->to_bot_id,
                'depth' => $action->handoff->depth,
            ] : null,
            'workspace' => $action->workspace ? [
                'id' => $action->workspace->public_id,
                'name' => $action->workspace->name,
            ] : null,
            'changes' => $action->preview['changes'] ?? [],
            'examDraft' => ExamDraftPresenter::present($action),
            'studyDeckDraft' => StudyDeckDraftPresenter::present($action),
            'artifactDraft' => ArtifactDraftPresenter::present($action),
            'createdAt' => $action->created_at?->toIso8601String(),
            'expiresAt' => $action->expires_at?->toIso8601String(),
            'approvedAt' => $action->approved_at?->toIso8601String(),
            'executedAt' => $action->executed_at?->toIso8601String(),
            'result' => $action->result,
            'error' => $action->error,
            // Only the authenticated owner receives this DTO. The model tool
            // response never includes the nonce.
            'nonce' => $action->status === PendingAiAction::STATUS_PENDING
                ? $this->nonce($action)
                : null,
        ];
    }

    /**
     * Plain-language impact metadata shown on the approval card.
     *
     * @return array{level: string, label: string, note: string}
     */
    private function impactFor(string $type): array
    {
        if (str_starts_with($type, 'delete_')) {
            return [
                'level' => 'high',
                'label' => 'High impact',
                'note' => 'This permanently deletes data and cannot be undone.',
            ];
        }

        if ($type === 'manage_maintenance') {
            return [
                'level' => 'high',
                'label' => 'Platform-wide',
                'note' => 'This change affects every user in the workspace.',
            ];
        }

        return [
            'level' => 'standard',
            'label' => 'Standard change',
            'note' => 'Nothing is saved until you approve.',
        ];
    }

    /**
     * Resolve display labels for the section and workspace on an exam action.
     *
     * @param  array<string, mixed>  $payload
     * @return array{0: string, 1: string}
     */
    private function resolveExamDisplayContext(PendingAiAction $action, array $payload): array
    {
        $action->loadMissing('workspace:id,name');

        $sectionLabel = 'All sections';
        $workspaceName = $action->workspace?->name ?? 'Active Workspace';

        if (! empty($payload['section_id'])) {
            $matchedSection = Section::query()
                ->withoutGlobalScope('workspace')
                ->find((int) $payload['section_id']);
            if ($matchedSection) {
                $sectionLabel = "{$matchedSection->name} (#{$matchedSection->id})";
            }
        } elseif (! empty($payload['section_name'])) {
            $sectionLabel = "{$payload['section_name']} (new section)";
        }

        foreach ((array) ($action->preview['changes'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            if (strtolower((string) ($row['field'] ?? '')) === 'workspace' && filled($row['after'] ?? null)) {
                $workspaceName = (string) $row['after'];
            }
        }

        return [$sectionLabel, $workspaceName];
    }

    /** @param array<string, mixed> $metadata */
    private function audit(PendingAiAction $action, string $event, array $metadata = []): void
    {
        $action->audits()->create([
            'workspace_id' => $action->workspace_id,
            'actor_id' => auth()->id(),
            'event' => $event,
            'metadata' => $metadata === [] ? null : $metadata,
        ]);
    }

    private function assertActor(PendingAiAction $action, User $user): void
    {
        if (! $user->is_admin || (int) $action->user_id !== (int) $user->id) {
            throw new PendingAiActionException('AI action not found.', 404);
        }
    }

    private function assertWorkspaceAccess(User $user, int $workspaceId): void
    {
        $workspaceActive = Workspace::query()
            ->whereKey($workspaceId)
            ->whereNull('archived_at')
            ->exists();
        $isWorkspaceAdmin = $user->workspaces()
            ->whereKey($workspaceId)
            ->wherePivotIn('role', [Workspace::ROLE_OWNER, Workspace::ROLE_ADMIN])
            ->exists();

        if (! $workspaceActive || (! $user->isSuperAdmin() && ! $isWorkspaceAdmin)) {
            throw new PendingAiActionException('You no longer have administrator access to this action\'s workspace.', 403);
        }
    }

    private function assertIntegrity(PendingAiAction $action, string $nonce): void
    {
        if (! hash_equals($this->nonce($action), (string) $nonce)) {
            $this->audit($action, 'invalid_nonce', [
                'nonce_sha256' => hash('sha256', $nonce),
            ]);
            throw new PendingAiActionException('The approval token is invalid. Refresh the action and try again.', 403);
        }
        if (! hash_equals((string) $action->payload_hash, $this->payloadHash($action->payload ?? [], $action->preview ?? []))) {
            $this->audit($action, 'payload_integrity_failed');
            throw new PendingAiActionException('The action payload failed its integrity check.', 409);
        }
    }

    private function nonce(PendingAiAction $action): string
    {
        try {
            return Crypt::decryptString($action->nonce_ciphertext);
        } catch (Throwable) {
            throw new PendingAiActionException('The approval token can no longer be verified. Ask Echo to prepare the action again.', 409);
        }
    }

    private function payloadHash(array $payload, array $preview): string
    {
        $canonicalPayload = json_encode(
            $this->canonicalize([
                'payload' => $payload,
                'preview' => $preview,
            ]),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION,
        );

        return hash_hmac('sha256', $canonicalPayload, (string) config('app.key'));
    }

    private function canonicalize(mixed $value): mixed
    {
        if (is_float($value) && floor($value) === $value) {
            return (int) $value;
        }

        if (! is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
        }

        ksort($value);

        return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
    }

    /** @param array<string, mixed> $auditMetadata */
    private function markFailed(PendingAiAction $action, ?string $executionToken, Throwable $exception, array $auditMetadata): void
    {
        DB::transaction(function () use ($action, $executionToken, $exception, $auditMetadata): void {
            $locked = PendingAiAction::query()->lockForUpdate()->find($action->id);
            if (
                ! $locked
                || $locked->status !== PendingAiAction::STATUS_EXECUTING
                || ! hash_equals((string) $locked->execution_token, (string) $executionToken)
            ) {
                return;
            }

            $message = Str::limit($exception->getMessage() ?: 'Execution failed.', 2000, '');
            $locked->forceFill([
                'status' => PendingAiAction::STATUS_FAILED,
                'failed_at' => now(),
                'error' => $message,
            ])->save();
            $this->audit($locked, 'failed', array_merge($auditMetadata, [
                'exception' => $exception::class,
                'message' => $message,
            ]));
        });
    }

    private function recoverStaleExecutions(User $user): void
    {
        PendingAiAction::query()
            ->where('user_id', $user->id)
            ->where('status', PendingAiAction::STATUS_EXECUTING)
            ->where('execution_started_at', '<=', now()->subMinutes(self::EXECUTION_RETRY_MINUTES))
            ->orderBy('id')
            ->limit(100)
            ->get()
            ->each(function (PendingAiAction $action): void {
                DB::transaction(function () use ($action): void {
                    $locked = PendingAiAction::query()->lockForUpdate()->find($action->id);
                    if (
                        ! $locked
                        || $locked->status !== PendingAiAction::STATUS_EXECUTING
                        || $locked->execution_started_at?->gt(now()->subMinutes(self::EXECUTION_RETRY_MINUTES))
                    ) {
                        return;
                    }

                    $locked->forceFill([
                        'status' => PendingAiAction::STATUS_PENDING,
                        'approved_at' => null,
                        'execution_token' => null,
                        'execution_started_at' => null,
                    ])->save();
                    $this->audit($locked, 'stale_execution_recovered', [
                        'source' => 'listing',
                    ]);
                });
            });
    }

    private function expirePending(User $user): void
    {
        PendingAiAction::query()
            ->where('user_id', $user->id)
            ->where('status', PendingAiAction::STATUS_PENDING)
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->limit(100)
            ->get()
            ->each(function (PendingAiAction $action): void {
                $action->forceFill(['status' => PendingAiAction::STATUS_EXPIRED])->save();
                $this->audit($action, 'expired', ['source' => 'listing']);
            });
    }
}
