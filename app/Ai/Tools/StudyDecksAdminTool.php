<?php

namespace App\Ai\Tools;

use App\Ai\Support\StudyDeckDraftPresenter;
use App\Ai\Support\ToolList;
use App\Enums\StudyCardType;
use App\Enums\StudyDeckStatus;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Study\StudyDeckAnalytics;
use App\Support\WorkspaceContext;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class StudyDecksAdminTool implements Tool
{
    public function name(): string
    {
        return 'study_decks_admin';
    }

    public function description(): Stringable|string
    {
        return 'List study flashcard decks in the active workspace with their IDs, subjects, status, card counts, practice-eligible card counts, sections, and daily limits. Pass deck_id to inspect a single deck\'s cards and Deck Insights analytics (learners, reviews, completion rate, and most-missed cards).';
    }

    public function handle(Request $request): Stringable|string
    {
        $admin = auth()->user();

        if (! $admin?->is_admin) {
            return 'Only admins can use this tool.';
        }

        $workspaceId = app(WorkspaceContext::class)->id();
        if (! $workspaceId) {
            return 'Error: no active workspace selected.';
        }

        $deckId = (int) ($request['deck_id'] ?? 0);
        if ($deckId > 0) {
            return $this->deckDetail($deckId, $workspaceId);
        }

        $search = trim((string) ($request['search'] ?? ''));
        $sectionId = (int) ($request['section_id'] ?? 0);
        $status = trim((string) ($request['status'] ?? ''));
        $limit = min(max((int) ($request['limit'] ?? 25), 1), 50);

        if ($status !== '' && StudyDeckStatus::tryFrom($status) === null) {
            $allowed = array_map(fn (StudyDeckStatus $case): string => $case->value, StudyDeckStatus::cases());

            return 'Error: status must be one of: '.implode(', ', $allowed).'.';
        }

        $query = StudyDeck::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->with([
                'sections' => fn ($q) => $q->withoutGlobalScope('workspace')->select(['sections.id', 'sections.name']),
                'sourceLesson.module.course.sections' => fn ($q) => $q->withoutGlobalScope('workspace')->select(['sections.id', 'sections.name']),
            ])
            ->withCount('cards')
            ->withCount([
                'cards as practice_cards_count' => fn ($q) => $q->whereIn('type', StudyDeckDraftPresenter::PRACTICE_TYPES),
            ])
            ->when($search !== '', fn ($builder) => $builder->where(function ($sub) use ($search): void {
                $sub->where('title', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%");
            }))
            ->when($sectionId > 0, fn ($builder) => $builder->whereHas('sections', fn ($sub) => $sub->where('sections.id', $sectionId)))
            ->when($status !== '', fn ($builder) => $builder->where('status', $status));

        $total = (clone $query)->count();

        $decks = $query
            ->latest('updated_at')
            ->limit($limit)
            ->get()
            ->map(function (StudyDeck $deck): array {
                $lesson = $deck->sourceLesson;
                $course = $lesson?->module?->course;
                $courseSections = $course?->sections->pluck('name')->values()->all() ?? [];

                return [
                    'id' => $deck->id,
                    'title' => $deck->title,
                    'subject' => $deck->subject ?: 'General',
                    'status' => $deck->status instanceof StudyDeckStatus ? $deck->status->value : (string) $deck->status,
                    'source_type' => $deck->source_type ?: 'manual',
                    'course_name' => $course?->name,
                    'linked_lesson_title' => $lesson?->title,
                    'linked_lesson_published' => $lesson !== null ? (bool) ($lesson->is_published ?? true) : null,
                    'cards_count' => (int) $deck->cards_count,
                    'practice_cards_count' => (int) $deck->practice_cards_count,
                    'new_cards_per_day' => (int) $deck->new_cards_per_day,
                    'reviews_per_day' => (int) $deck->reviews_per_day,
                    'sections' => $deck->sections->isEmpty()
                        ? ($courseSections !== [] ? $courseSections : ['All sections'])
                        : $deck->sections->pluck('name')->values()->all(),
                    'editor_url' => "/admin/study-decks/{$deck->id}/edit",
                ];
            })
            ->values()
            ->all();

        return ToolList::json('decks', $decks, $total, [
            'filters' => array_filter([
                'search' => $search !== '' ? $search : null,
                'section_id' => $sectionId > 0 ? $sectionId : null,
                'status' => $status !== '' ? $status : null,
            ], fn ($value): bool => $value !== null),
            'message' => $total === 0
                ? 'There are no study decks matching in this workspace yet.'
                : null,
        ]);
    }

    private function deckDetail(int $deckId, int $workspaceId): string
    {
        $deck = StudyDeck::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->with([
                'sections' => fn ($q) => $q->withoutGlobalScope('workspace')->select(['sections.id', 'sections.name']),
                'cards',
                'sourceExam:id,title',
                'sourceLesson:id,title',
                'sourceMaterial:id,title',
            ])
            ->find($deckId);

        if (! $deck) {
            return "Error: study deck [{$deckId}] was not found in this workspace.";
        }

        $analytics = app(StudyDeckAnalytics::class)->forDeck($deck);

        $cards = $deck->cards
            ->take(50)
            ->map(fn (StudyCard $card): array => [
                'id' => $card->id,
                'position' => (int) $card->position,
                'type' => $card->type instanceof StudyCardType ? $card->type->value : (string) $card->type,
                'front' => (string) $card->front,
                'back' => $card->back,
                'answer_text' => $card->answer_text,
                'options' => $card->options,
                'explanation' => $card->explanation,
            ])
            ->values()
            ->all();

        return (string) json_encode([
            'deck' => [
                'id' => $deck->id,
                'title' => $deck->title,
                'subject' => $deck->subject ?: 'General',
                'description' => $deck->description,
                'status' => $deck->status instanceof StudyDeckStatus ? $deck->status->value : (string) $deck->status,
                'source_type' => $deck->source_type ?: 'manual',
                'source_exam' => $deck->sourceExam ? ['id' => $deck->sourceExam->id, 'title' => $deck->sourceExam->title] : null,
                'source_lesson' => $deck->sourceLesson ? ['id' => $deck->sourceLesson->id, 'title' => $deck->sourceLesson->title] : null,
                'source_material' => $deck->sourceMaterial ? ['id' => $deck->sourceMaterial->id, 'title' => $deck->sourceMaterial->title] : null,
                'new_cards_per_day' => (int) $deck->new_cards_per_day,
                'reviews_per_day' => (int) $deck->reviews_per_day,
                'sections' => $deck->sections->map(fn ($s): array => ['id' => $s->id, 'name' => $s->name])->values()->all(),
                'cards_total' => $deck->cards->count(),
                'editor_url' => "/admin/study-decks/{$deck->id}/edit",
            ],
            'analytics' => [
                'learners' => $analytics['learners'],
                'reviews' => $analytics['reviews'],
                'again_rate_percent' => $analytics['again_rate'],
                'completed_sessions' => $analytics['completed_sessions'],
                'abandoned_sessions' => $analytics['abandoned_sessions'],
                'completion_rate_percent' => $analytics['completion_rate'],
                'hardest_cards' => array_slice($analytics['cards'], 0, 5),
            ],
            'cards' => $cards,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'deck_id' => $schema->integer()->description('Optional study deck ID to inspect its full cards list and Deck Insights analytics.'),
            'search' => $schema->string()->description('Optional title or subject search term.'),
            'section_id' => $schema->integer()->description('Optional class section ID to filter decks assigned to that section.'),
            'status' => $schema->string()->description('Optional status filter: draft, published, or archived.'),
            'limit' => $schema->integer()->description('Maximum decks to return in list mode (1-50, default 25).'),
        ];
    }
}
