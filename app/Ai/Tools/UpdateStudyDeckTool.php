<?php

namespace App\Ai\Tools;

use App\Ai\Support\StudyDeckDraftPresenter;
use App\Enums\StudyDeckStatus;
use App\Models\Section;
use App\Models\StudyDeck;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateStudyDeckTool extends PendingWriteTool implements Tool
{
    public function name(): string
    {
        return 'update_study_deck';
    }

    public function description(): Stringable|string
    {
        return 'Prepare an update to an existing Study Hub flashcard deck (title, subject, description, status, sections, daily limits, or its full cards list) for human review and open it in the Study Deck Preview sidebar. Never writes directly; stages an approval card.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->adminError()) {
            return $error;
        }

        $workspaceId = $this->workspaceId();
        if (! $workspaceId) {
            return 'Error: no active workspace selected.';
        }

        $deck = StudyDeck::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->with([
                'sections' => fn ($q) => $q->withoutGlobalScope('workspace')->select(['sections.id', 'sections.name']),
                'cards',
            ])
            ->find((int) ($request['deck_id'] ?? 0));

        if (! $deck) {
            return 'Error: study deck not found in this workspace. Use study_decks_admin for valid deck IDs.';
        }

        $updates = [];
        $preview = [];

        if (isset($request['title'])) {
            $newTitle = Str::limit(trim((string) $request['title']), 160, '');
            if ($newTitle === '') {
                return 'Error: title cannot be empty.';
            }
            if ($newTitle !== (string) $deck->title) {
                $updates['title'] = $newTitle;
                $preview[] = ['field' => 'Title', 'before' => $deck->title, 'after' => $newTitle];
            }
        }

        if (isset($request['subject'])) {
            $newSubject = Str::limit(trim((string) $request['subject']), 100, '') ?: null;
            if ($newSubject !== ($deck->subject ?: null)) {
                $updates['subject'] = $newSubject;
                $preview[] = ['field' => 'Subject', 'before' => $deck->subject ?: 'General', 'after' => $newSubject ?: 'General'];
            }
        }

        if (isset($request['description'])) {
            $newDescription = Str::limit(trim((string) $request['description']), 5000, '') ?: null;
            if ($newDescription !== ($deck->description ?: null)) {
                $updates['description'] = $newDescription;
                $preview[] = ['field' => 'Description', 'before' => $deck->description ?: 'None', 'after' => $newDescription ?: 'None'];
            }
        }

        if ($status = $request['status'] ?? null) {
            $statusValue = trim((string) $status);
            if (! in_array($statusValue, ['draft', 'published', 'archived'], true)) {
                return 'Error: status must be one of draft, published, archived.';
            }
            $currentStatus = $deck->status instanceof StudyDeckStatus ? $deck->status->value : (string) $deck->status;
            if ($statusValue !== $currentStatus) {
                $updates['status'] = $statusValue;
                $preview[] = ['field' => 'Status', 'before' => $currentStatus, 'after' => $statusValue];
            }
        }

        $allRequest = $request->all();
        if (array_key_exists('section_ids', $allRequest) && is_array($allRequest['section_ids'])) {
            $requestedSectionIds = collect($allRequest['section_ids'])
                ->map(static fn ($id): int => (int) $id)
                ->filter(static fn (int $id): bool => $id > 0)
                ->unique()
                ->values()
                ->all();

            if ($requestedSectionIds !== []) {
                $validIds = Section::query()
                    ->withoutGlobalScope('workspace')
                    ->where('workspace_id', $workspaceId)
                    ->whereIn('id', $requestedSectionIds)
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->values()
                    ->all();

                if (count($validIds) !== count($requestedSectionIds)) {
                    return 'Error: one or more section_ids do not belong to this workspace.';
                }
                $requestedSectionIds = $validIds;
            }

            $currentSectionIds = $deck->sections->pluck('id')->map(static fn ($id): int => (int) $id)->sort()->values()->all();
            $sortedNext = $requestedSectionIds;
            sort($sortedNext);

            if ($sortedNext !== $currentSectionIds) {
                $updates['section_ids'] = $requestedSectionIds;
                $preview[] = [
                    'field' => 'Sections',
                    'before' => StudyDeckDraftPresenter::resolveSectionsLabel($currentSectionIds, $workspaceId),
                    'after' => StudyDeckDraftPresenter::resolveSectionsLabel($requestedSectionIds, $workspaceId),
                ];
            }
        }

        if (isset($request['new_cards_per_day'])) {
            $newLimit = min(200, max(1, (int) $request['new_cards_per_day']));
            if ($newLimit !== (int) $deck->new_cards_per_day) {
                $updates['new_cards_per_day'] = $newLimit;
                $preview[] = ['field' => 'New Cards / Day', 'before' => (int) $deck->new_cards_per_day, 'after' => $newLimit];
            }
        }

        if (isset($request['reviews_per_day'])) {
            $reviewLimit = min(500, max(5, (int) $request['reviews_per_day']));
            if ($reviewLimit !== (int) $deck->reviews_per_day) {
                $updates['reviews_per_day'] = $reviewLimit;
                $preview[] = ['field' => 'Reviews / Day', 'before' => (int) $deck->reviews_per_day, 'after' => $reviewLimit];
            }
        }

        if (array_key_exists('explain_with_echo', $allRequest)) {
            $newExplain = (bool) $allRequest['explain_with_echo'];
            if ($newExplain !== (bool) ($deck->explain_with_echo ?? true)) {
                $updates['explain_with_echo'] = $newExplain;
                $preview[] = [
                    'field' => 'Explain with Echo',
                    'before' => ($deck->explain_with_echo ?? true) ? 'Enabled' : 'Disabled',
                    'after' => $newExplain ? 'Enabled' : 'Disabled',
                ];
            }
        }

        if (array_key_exists('practice_xp', $allRequest)) {
            $newXp = min(500, max(0, (int) $allRequest['practice_xp']));
            if ($newXp !== (int) ($deck->practice_xp ?? 0)) {
                $updates['practice_xp'] = $newXp;
                $preview[] = ['field' => 'Practice XP', 'before' => (int) ($deck->practice_xp ?? 0), 'after' => $newXp];
            }
        }

        if (array_key_exists('sync_lesson', $allRequest) && isset($updates['status']) && $deck->source_lesson_id !== null) {
            $syncLesson = (bool) $allRequest['sync_lesson'];
            if ($syncLesson) {
                $updates['sync_lesson'] = true;
                $targetLessonState = $updates['status'] === 'published' ? 'Enabled' : 'Disabled';
                $preview[] = ['field' => 'Linked Lesson', 'before' => null, 'after' => $targetLessonState];
            }
        }

        if (array_key_exists('cards', $allRequest) && is_array($allRequest['cards'])) {
            $normalizedCards = StudyDeckDraftPresenter::normalizeCards($allRequest['cards'], 100);
            if ($normalizedCards === []) {
                return 'Error: cards must contain at least 1 valid flashcard.';
            }

            $updates['cards'] = $normalizedCards;
            $practiceCount = count(array_filter(
                $normalizedCards,
                static fn (array $c): bool => in_array($c['type'] ?? '', StudyDeckDraftPresenter::PRACTICE_TYPES, true),
            ));
            $preview[] = [
                'field' => 'Cards',
                'before' => $deck->cards->count().' card(s)',
                'after' => count($normalizedCards)." card(s) ({$practiceCount} practice-eligible)",
            ];
        }

        if ($updates === []) {
            return "No changes were detected for study deck \"{$deck->title}\" (ID {$deck->id}).";
        }

        $response = $this->stageAction(
            type: 'update_study_deck',
            title: "Update study deck: {$deck->title}",
            summary: sprintf('Update study deck "%s" (ID %d).', $deck->title, $deck->id),
            payload: [
                'deck_id' => $deck->id,
                'expected_updated_at' => $deck->updated_at?->toJSON(),
                'changes' => $updates,
            ],
            changes: $preview,
        );

        if ($this->lastStagedAction !== null) {
            $response .= ' The Study Deck Preview sidebar is ready for inline review before approving.';
        }

        return $response;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'deck_id' => $schema->integer()->description('ID of the workspace study deck to update.')->required(),
            'title' => $schema->string()->description('Optional new deck title.'),
            'subject' => $schema->string()->description('Optional new subject label.'),
            'description' => $schema->string()->description('Optional new description.'),
            'status' => $schema->string()->description('Optional new status: draft, published, or archived.'),
            'section_ids' => $schema->array()->items($schema->integer())->description('Optional complete list of target section IDs (empty array = all workspace sections).'),
            'new_cards_per_day' => $schema->integer()->description('Optional daily new cards cap (1-200).'),
            'reviews_per_day' => $schema->integer()->description('Optional daily reviews cap (5-500).'),
            'explain_with_echo' => $schema->boolean()->description('Optional toggle for the inline "Explain with Echo" student helper.'),
            'practice_xp' => $schema->integer()->description('Optional one-time practice XP reward (0-500).'),
            'sync_lesson' => $schema->boolean()->description('When changing status to published or draft/archived, pass true to also enable or disable the deck’s linked course lesson.'),
            'cards' => $schema->array()->items(
                $schema->object([
                    'id' => $schema->integer()->description('Existing card ID to preserve student review history when editing in place.'),
                    'type' => $schema->string()->description('Card type: basic, cloze, multiple_choice, true_false, or identification.')->required(),
                    'front' => $schema->string()->description('Card front/prompt. For cloze, use {{c1::answer}}.')->required(),
                    'back' => $schema->string()->description('Card back/answer.'),
                    'answer_text' => $schema->string()->description('Exact answer text for identification or true_false.'),
                    'explanation' => $schema->string()->description('Optional explanation shown after reveal.'),
                    'diagram_svg' => $schema->string()->description('Optional self-contained SVG diagram (<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 260">...</svg>) shown on the card front. Sanitized and stored on approval.'),
                    'image_url' => $schema->string()->description('Optional existing image URL/path shown on the card front.'),
                    'image_alt' => $schema->string()->description('Accessible alt text describing the card diagram or image.'),
                    'options' => $schema->array()->items(
                        $schema->object([
                            'text' => $schema->string()->description('Choice text.')->required(),
                            'is_correct' => $schema->boolean()->description('True for the correct choice.')->required(),
                        ])
                    )->description('Choices for multiple_choice or true_false.'),
                ])
            )->description('Complete updated cards list when adding, modifying, reordering, or removing cards.'),
        ];
    }
}
