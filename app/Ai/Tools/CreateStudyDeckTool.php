<?php

namespace App\Ai\Tools;

use App\Ai\Support\StudyDeckDraftPresenter;
use App\Models\Exam;
use App\Models\LearningMaterial;
use App\Models\Lesson;
use App\Models\Section;
use App\Services\AiQuestionGeneratorService;
use App\Study\StudySourceExtractor;
use DomainException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;
use Throwable;

class CreateStudyDeckTool extends PendingWriteTool implements Tool
{
    public function name(): string
    {
        return 'create_study_deck';
    }

    public function description(): Stringable|string
    {
        return 'Prepare a new Study Hub flashcard deck with cards for human review and open it in the interactive Study Deck Preview sidebar (with inline Cards & Key editor and Student View flip preview). Supports authoring cards directly across basic, cloze ({{c1::answer}}), multiple_choice, true_false, and identification types — including optional self-contained SVG diagrams (`diagram_svg` + `image_alt`) on individual cards — or extracting/generating cards from a closed exam, course lesson, or library material. Never writes directly; stages an approval card.';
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

        $title = Str::limit(trim((string) ($request['title'] ?? '')), 160, '');
        $subject = Str::limit(trim((string) ($request['subject'] ?? '')), 100, '') ?: null;
        $description = Str::limit(trim((string) ($request['description'] ?? '')), 5000, '') ?: null;
        $status = trim((string) ($request['status'] ?? 'draft'));
        if (! in_array($status, ['draft', 'published', 'archived'], true)) {
            $status = 'draft';
        }

        $newCardsPerDay = min(200, max(1, (int) ($request['new_cards_per_day'] ?? 20)));
        $reviewsPerDay = min(500, max(5, (int) ($request['reviews_per_day'] ?? 100)));
        $cardCount = min(30, max(3, (int) ($request['card_count'] ?? 10)));

        $requestedSectionIds = collect(is_array($request['section_ids'] ?? null) ? $request['section_ids'] : [])
            ->map(static fn ($id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        $sectionIds = [];
        if ($requestedSectionIds !== []) {
            $validSections = Section::query()
                ->withoutGlobalScope('workspace')
                ->where('workspace_id', $workspaceId)
                ->whereIn('id', $requestedSectionIds)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->values()
                ->all();

            if (count($validSections) !== count($requestedSectionIds)) {
                return 'Error: one or more section_ids do not belong to the active workspace. Use sections_admin for valid section IDs.';
            }

            $sectionIds = $validSections;
        }

        $rawCards = is_array($request['cards'] ?? null) ? $request['cards'] : [];
        $cards = StudyDeckDraftPresenter::normalizeCards($rawCards, 100);

        $sourceType = 'manual';
        $sourceExamId = null;
        $sourceLessonId = null;
        $sourceMaterialId = null;

        $fromClosedExamId = (int) ($request['from_closed_exam_id'] ?? 0);
        $examSetId = isset($request['exam_set_id']) && (int) $request['exam_set_id'] > 0
            ? (int) $request['exam_set_id']
            : null;
        $fromLessonId = (int) ($request['from_lesson_id'] ?? 0);
        $fromMaterialId = (int) ($request['from_material_id'] ?? 0);

        if ($fromClosedExamId > 0) {
            $exam = Exam::query()
                ->withoutGlobalScope('workspace')
                ->where('workspace_id', $workspaceId)
                ->find($fromClosedExamId);

            if (! $exam) {
                return "Error: exam [{$fromClosedExamId}] was not found in this workspace. Use exams_admin for valid IDs.";
            }

            if ($exam->status === 'published' && ! $exam->hasEnded()) {
                return 'Error: this exam is still open/live. Close it or wait for its window to end before building a study deck from its answer keys.';
            }

            $sourceType = 'exam';
            $sourceExamId = $exam->id;
            if ($title === '') {
                $title = Str::limit($exam->title.' — Study Deck', 160, '');
            }
            if ($description === null) {
                $description = 'Built from the closed exam "'.$exam->title.'".';
            }
            if ($sectionIds === [] && $exam->section_id !== null) {
                $sectionIds = [(int) $exam->section_id];
            }
            if ($cards === []) {
                $cards = StudyDeckDraftPresenter::cardsFromExam($exam, $examSetId);
                if ($cards === []) {
                    return 'Error: this exam has no multiple-choice, true/false, identification, or fill-in-the-blanks questions to convert into flashcards.';
                }
            }
        } elseif ($fromLessonId > 0) {
            $lesson = Lesson::query()
                ->whereKey($fromLessonId)
                ->whereHas('module.course', fn ($q) => $q->withoutGlobalScope('workspace')->where('workspace_id', $workspaceId))
                ->first();

            if (! $lesson) {
                return "Error: lesson [{$fromLessonId}] was not found in this workspace.";
            }

            $sourceType = 'lesson';
            $sourceLessonId = $lesson->id;
            if ($title === '') {
                $title = Str::limit($lesson->title.' — Study Deck', 160, '');
            }
            if ($cards === []) {
                try {
                    $extracted = app(StudySourceExtractor::class)->fromLesson($lesson);
                    $generated = app(AiQuestionGeneratorService::class)->generateStudyCards(
                        $extracted['text'],
                        $cardCount,
                        $title,
                    );
                    $cards = StudyDeckDraftPresenter::normalizeCards($generated, 100);
                } catch (DomainException|Throwable $exception) {
                    return 'Error generating flashcards from lesson: '.$exception->getMessage();
                }
            }
        } elseif ($fromMaterialId > 0) {
            $material = LearningMaterial::query()
                ->withoutGlobalScope('workspace')
                ->where('workspace_id', $workspaceId)
                ->find($fromMaterialId);

            if (! $material) {
                return "Error: library material [{$fromMaterialId}] was not found in this workspace. Use materials_admin for valid IDs.";
            }

            $sourceType = 'material';
            $sourceMaterialId = $material->id;
            if ($title === '') {
                $title = Str::limit($material->title.' — Study Deck', 160, '');
            }
            if ($cards === []) {
                try {
                    $generator = app(AiQuestionGeneratorService::class);
                    $extracted = app(StudySourceExtractor::class)->fromMaterial($material, $generator);
                    if ($sectionIds === [] && $extracted['section_ids'] !== []) {
                        $sectionIds = $extracted['section_ids'];
                    }
                    $generated = $generator->generateStudyCards($extracted['text'], $cardCount, $title);
                    $cards = StudyDeckDraftPresenter::normalizeCards($generated, 100);
                } catch (DomainException|Throwable $exception) {
                    return 'Error generating flashcards from material: '.$exception->getMessage();
                }
            }
        }

        if ($title === '') {
            return 'Error: title is required.';
        }

        if ($cards === []) {
            return 'Error: provide at least 1 valid flashcard in `cards` (each with `type`, `front`, and matching answer fields) or specify `from_closed_exam_id`, `from_lesson_id`, or `from_material_id`.';
        }

        $sectionsLabel = StudyDeckDraftPresenter::resolveSectionsLabel($sectionIds, $workspaceId);
        $workspaceName = $this->workspaceName();

        $payload = [
            'title' => $title,
            'subject' => $subject,
            'description' => $description,
            'status' => $status,
            'section_ids' => $sectionIds,
            'new_cards_per_day' => $newCardsPerDay,
            'reviews_per_day' => $reviewsPerDay,
            'source_type' => $sourceType,
            'source_exam_id' => $sourceExamId,
            'source_lesson_id' => $sourceLessonId,
            'source_material_id' => $sourceMaterialId,
            'cards' => $cards,
        ];

        $changes = StudyDeckDraftPresenter::buildChangesPreview($payload, $sectionsLabel, $workspaceName);

        $response = $this->stageAction(
            type: 'create_study_deck',
            title: "Create study deck: {$title}",
            summary: sprintf(
                'Create %s study deck "%s" (%d flashcard%s, %s).',
                $status,
                $title,
                count($cards),
                count($cards) === 1 ? '' : 's',
                $sectionsLabel,
            ),
            payload: $payload,
            changes: $changes,
        );

        if ($this->lastStagedAction !== null && auth()->user()) {
            $replacesId = trim((string) ($request['replaces_action_id'] ?? '')) ?: null;
            $this->pendingActions->supersedePendingStudyDeckDraft(
                $this->chatSessionId,
                $workspaceId,
                auth()->user(),
                $this->lastStagedAction,
                $replacesId,
                $title,
            );

            $response .= ' The Study Deck Preview sidebar is ready so the administrator can flip through Student View or edit cards inline before approving.';
        }

        return $response;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->description('Study deck title (required unless derived from a closed exam, lesson, or material).')->required(),
            'subject' => $schema->string()->description('Optional subject label, e.g. Computer Science, Biology, Networking.'),
            'description' => $schema->string()->description('Optional short deck description for students.'),
            'status' => $schema->string()->description('Deck visibility: draft (default, recommended for review), published, or archived.'),
            'section_ids' => $schema->array()->items($schema->integer())->description('Optional list of workspace section IDs. Leave empty to make visible to all sections in the workspace.'),
            'new_cards_per_day' => $schema->integer()->description('Daily new cards cap (1-200, default 20).'),
            'reviews_per_day' => $schema->integer()->description('Daily review cards cap (5-500, default 100).'),
            'from_closed_exam_id' => $schema->integer()->description('Optional closed exam ID to convert into draft flashcards (refused if exam is still open).'),
            'exam_set_id' => $schema->integer()->description('Optional exam set ID when converting from_closed_exam_id.'),
            'from_lesson_id' => $schema->integer()->description('Optional workspace lesson ID to link and generate draft flashcards from.'),
            'from_material_id' => $schema->integer()->description('Optional workspace library material ID to link and generate draft flashcards from.'),
            'card_count' => $schema->integer()->description('Target card count when generating from a lesson or material (3-30, default 10).'),
            'replaces_action_id' => $schema->string()->description('When revising a pending create_study_deck draft in this chat session, pass its Action Public ID so the prior draft is cleanly superseded.'),
            'cards' => $schema->array()->items(
                $schema->object([
                    'type' => $schema->string()->description('Card type: basic, cloze, multiple_choice, true_false, or identification.')->required(),
                    'front' => $schema->string()->description('Prompt shown before reveal. For cloze, wrap blanks in {{c1::answer}} (or {{c1::answer::hint}}).')->required(),
                    'back' => $schema->string()->description('Answer shown on flip (required for basic; optional extra note for cloze).'),
                    'answer_text' => $schema->string()->description('For identification: accepted answer(s), pipe-separated for synonyms. For true_false: True or False.'),
                    'explanation' => $schema->string()->description('Optional concise explanation shown after reveal.'),
                    'diagram_svg' => $schema->string()->description('Optional self-contained SVG diagram (<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 260">...</svg>) shown on the card front. Sanitized and stored on approval.'),
                    'image_url' => $schema->string()->description('Optional existing image URL/path (e.g. /images/...) shown on the card front.'),
                    'image_alt' => $schema->string()->description('Accessible alt text describing the card diagram or image.'),
                    'options' => $schema->array()->items(
                        $schema->object([
                            'text' => $schema->string()->description('Choice text.')->required(),
                            'is_correct' => $schema->boolean()->description('True for the single correct choice.')->required(),
                        ])
                    )->description('Required for multiple_choice (2-6 choices) and optional for true_false.'),
                ])
            )->description('Flashcards to include in the study deck draft so they appear immediately in the Study Deck Preview sidebar.'),
        ];
    }
}
