<?php

namespace App\Http\Controllers;

use App\Exceptions\PendingAiActionException;
use App\Models\ChatSession;
use App\Models\PendingAiAction;
use App\Services\PendingAiActionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PendingAiActionController extends Controller
{
    public function __construct(private readonly PendingAiActionService $actions) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'session_id' => ['nullable'],
        ]);

        $chatSessionId = null;
        if (! empty($validated['session_id'])) {
            $raw = (string) $validated['session_id'];
            if (is_numeric($raw)) {
                $chatSessionId = (int) $raw;
            } elseif (ChatSession::hasUuidColumn() && Str::isUuid($raw)) {
                $chatSessionId = ChatSession::where('uuid', $raw)->value('id');
            }
        }

        try {
            $actions = $this->actions->forUser(
                $request->user(),
                $chatSessionId,
            );

            return response()->json([
                'data' => $actions->map(fn (PendingAiAction $action) => $this->actions->present($action))->values(),
            ]);
        } catch (PendingAiActionException $exception) {
            return $this->error($exception);
        }
    }

    public function approve(Request $request, PendingAiAction $action): JsonResponse
    {
        $validated = $request->validate([
            'nonce' => ['required', 'string', 'size:64'],
        ]);

        try {
            $action = $this->actions->approve(
                $action,
                $request->user(),
                $validated['nonce'],
                $this->auditMetadata($request),
            );

            return response()->json([
                'data' => $this->actions->present($action),
            ], $action->status === PendingAiAction::STATUS_EXECUTING ? 202 : 200);
        } catch (PendingAiActionException $exception) {
            return $this->error($exception, $action);
        }
    }

    public function reject(Request $request, PendingAiAction $action): JsonResponse
    {
        $validated = $request->validate([
            'nonce' => ['required', 'string', 'size:64'],
        ]);

        try {
            $action = $this->actions->reject(
                $action,
                $request->user(),
                $validated['nonce'],
                $this->auditMetadata($request),
            );

            return response()->json([
                'data' => $this->actions->present($action),
            ]);
        } catch (PendingAiActionException $exception) {
            return $this->error($exception, $action);
        }
    }

    public function updateDraft(Request $request, PendingAiAction $action): JsonResponse
    {
        $validated = $request->validate([
            'nonce' => ['nullable', 'string', 'size:64'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'],
            'term' => ['nullable', 'string', 'max:100'],
            'section_id' => ['nullable', 'integer', 'min:1'],
            'grading_component' => ['nullable', 'string', 'in:written_work,performance_task,quarterly_assessment,exclude'],
            'status' => ['nullable', 'string', 'in:draft,published,closed'],
            'url' => ['nullable', 'url', 'max:255'],
            'xp_rewards_enabled' => ['nullable', 'boolean'],
            'completion_xp' => ['nullable', 'integer', 'min:0', 'max:100'],
            'on_time_xp' => ['nullable', 'integer', 'min:0', 'max:100'],
            'accuracy_xp_enabled' => ['nullable', 'boolean'],
            'sets_count' => ['nullable', 'integer', 'min:1', 'max:26'],
            'set_title' => ['nullable', 'string', 'max:255'],
            'blocked_user_ids' => ['nullable', 'array', 'max:500'],
            'blocked_user_ids.*' => ['integer', 'min:1'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:600'],
            'exam_date' => ['nullable', 'string', 'max:64'],
            'ends_at' => ['nullable', 'string', 'max:64'],
            'questions' => ['present', 'array', 'max:100'],
            'questions.*.text' => ['required', 'string', 'max:2000'],
            'questions.*.type' => ['required', 'string', 'in:multiple_choice,true_false,identification,enumeration,matching,fill_in_blanks,sequencing,essay'],
            'questions.*.points' => ['required', 'integer', 'min:1', 'max:100'],
            'questions.*.correct_answer' => ['nullable', 'string', 'max:1000'],
            'questions.*.accepted_answers' => ['nullable', 'array', 'max:20'],
            'questions.*.accepted_answers.*.answer' => ['required_with:questions.*.accepted_answers', 'string', 'max:255'],
            'questions.*.answer_count' => ['nullable', 'integer', 'min:1', 'max:30'],
            'questions.*.enumeration_items' => ['nullable', 'array', 'max:30'],
            'questions.*.enumeration_items.*.answer' => ['required_with:questions.*.enumeration_items', 'string', 'max:255'],
            'questions.*.enumeration_items.*.points' => ['nullable', 'integer', 'min:1', 'max:100'],
            'questions.*.matching_items' => ['nullable', 'array', 'max:30'],
            'questions.*.matching_items.*.prompt' => ['required_with:questions.*.matching_items', 'string', 'max:255'],
            'questions.*.matching_items.*.answer' => ['required_with:questions.*.matching_items', 'string', 'max:255'],
            'questions.*.matching_items.*.points' => ['nullable', 'integer', 'min:1', 'max:100'],
            'questions.*.blanks' => ['nullable', 'array', 'max:30'],
            'questions.*.blanks.*.answer' => ['required_with:questions.*.blanks', 'string', 'max:255'],
            'questions.*.blanks.*.accepted_answers' => ['nullable', 'array', 'max:20'],
            'questions.*.blanks.*.accepted_answers.*' => ['string', 'max:255'],
            'questions.*.blanks.*.points' => ['nullable', 'integer', 'min:1', 'max:100'],
            'questions.*.sequence_items' => ['nullable', 'array', 'max:30'],
            'questions.*.sequence_items.*.text' => ['required_with:questions.*.sequence_items', 'string', 'max:255'],
            'questions.*.sequence_items.*.points' => ['nullable', 'integer', 'min:1', 'max:100'],
            'questions.*.grading_method' => ['nullable', 'string', 'in:ai,manual'],
            'questions.*.options' => ['nullable', 'array', 'max:10'],
            'questions.*.options.*.text' => ['required_with:questions.*.options', 'string', 'max:500'],
            'questions.*.options.*.is_correct' => ['nullable', 'boolean'],
        ]);

        try {
            $action = $this->actions->updateExamDraft(
                $action,
                $request->user(),
                $validated['nonce'] ?? null,
                $validated,
                $this->auditMetadata($request),
            );

            return response()->json([
                'data' => $this->actions->present($action),
            ]);
        } catch (PendingAiActionException $exception) {
            return $this->error($exception, $action);
        }
    }

    public function updateArtifactDraft(Request $request, PendingAiAction $action): JsonResponse
    {
        $validated = $request->validate([
            'nonce' => ['nullable', 'string', 'size:64'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'link' => ['nullable', 'url', 'max:500'],
            'max_score' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'due_date' => ['nullable', 'string', 'max:64'],
        ]);

        try {
            $action = $this->actions->updateArtifactDraft(
                $action,
                $request->user(),
                $validated['nonce'] ?? null,
                $validated,
                $this->auditMetadata($request),
            );

            return response()->json([
                'data' => $this->actions->present($action),
            ]);
        } catch (PendingAiActionException $exception) {
            return $this->error($exception, $action);
        }
    }

    public function updateStudyDeckDraft(Request $request, PendingAiAction $action): JsonResponse
    {
        $validated = $request->validate([
            'nonce' => ['nullable', 'string', 'size:64'],
            'title' => ['required', 'string', 'max:160'],
            'subject' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['nullable', 'string', 'in:draft,published,archived'],
            'section_ids' => ['nullable', 'array', 'max:100'],
            'section_ids.*' => ['integer', 'min:1'],
            'new_cards_per_day' => ['nullable', 'integer', 'min:1', 'max:200'],
            'reviews_per_day' => ['nullable', 'integer', 'min:5', 'max:500'],
            'cards' => ['required', 'array', 'min:1', 'max:100'],
            'cards.*.id' => ['nullable', 'integer', 'min:1'],
            'cards.*.type' => ['required', 'string', 'in:basic,cloze,multiple_choice,true_false,identification'],
            'cards.*.front' => ['required', 'string', 'max:2000'],
            'cards.*.back' => ['nullable', 'string', 'max:2000'],
            'cards.*.answer_text' => ['nullable', 'string', 'max:500'],
            'cards.*.explanation' => ['nullable', 'string', 'max:2000'],
            'cards.*.options' => ['nullable', 'array', 'max:6'],
            'cards.*.options.*.text' => ['required_with:cards.*.options', 'string', 'max:500'],
            'cards.*.options.*.is_correct' => ['nullable', 'boolean'],
            'cards.*.tags' => ['nullable', 'array', 'max:10'],
            'cards.*.tags.*' => ['string', 'max:40'],
        ]);

        try {
            $action = $this->actions->updateStudyDeckDraft(
                $action,
                $request->user(),
                $validated['nonce'] ?? null,
                $validated,
                $this->auditMetadata($request),
            );

            return response()->json([
                'data' => $this->actions->present($action),
            ]);
        } catch (PendingAiActionException $exception) {
            return $this->error($exception, $action);
        }
    }

    /** @return array<string, mixed> */
    private function auditMetadata(Request $request): array
    {
        return [
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
            'request_id' => $request->header('X-Request-ID'),
            'route' => $request->route()?->getName(),
        ];
    }

    private function error(PendingAiActionException $exception, ?PendingAiAction $action = null): JsonResponse
    {
        $payload = ['message' => $exception->getMessage()];
        $freshAction = $action?->fresh();

        if ($freshAction && $freshAction->status !== PendingAiAction::STATUS_PENDING) {
            try {
                $payload['data'] = $this->actions->present($freshAction);
            } catch (PendingAiActionException) {
                // Never leak another user's action while formatting an error.
            }
        }

        return response()->json($payload, $exception->status());
    }
}
