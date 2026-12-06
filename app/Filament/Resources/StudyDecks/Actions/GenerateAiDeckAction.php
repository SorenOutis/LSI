<?php

namespace App\Filament\Resources\StudyDecks\Actions;

use App\Enums\StudyDeckStatus;
use App\Jobs\GenerateStudyDeckJob;
use App\Models\LearningMaterial;
use App\Models\Lesson;
use App\Models\StudyDeck;
use App\Services\AiQuestionGeneratorService;
use App\Services\AiSdkProviderService;
use App\Study\StudySourceExtractor;
use App\Support\WorkspaceContext;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Str;
use Throwable;

class GenerateAiDeckAction extends Action
{
    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label('Generate with AI')
            ->icon('heroicon-o-sparkles')
            ->color('gray')
            ->modalHeading('Generate a draft study deck with AI')
            ->modalDescription('Generates draft flashcards from a course lesson, library material, or pasted notes. AI decks always start as drafts for your review.')
            ->modalSubmitActionLabel('Generate draft deck')
            ->form([
                Select::make('source_kind')
                    ->label('Source')
                    ->options([
                        'lesson' => 'Course lesson',
                        'material' => 'Library material',
                        'text' => 'Paste notes / text',
                    ])
                    ->default('lesson')
                    ->required()
                    ->live(),
                Select::make('lesson_id')
                    ->label('Lesson')
                    ->options(fn (): array => Lesson::query()
                        ->with('module.course')
                        ->orderBy('title')
                        ->limit(150)
                        ->get()
                        ->mapWithKeys(fn (Lesson $lesson): array => [
                            $lesson->id => $lesson->module?->course
                                ? "{$lesson->module->course->name} — {$lesson->title}"
                                : $lesson->title,
                        ])
                        ->all())
                    ->searchable()
                    ->visible(fn (Get $get): bool => $get('source_kind') === 'lesson')
                    ->required(fn (Get $get): bool => $get('source_kind') === 'lesson'),
                Select::make('material_id')
                    ->label('Library material')
                    ->options(fn (): array => LearningMaterial::query()
                        ->orderBy('title')
                        ->limit(150)
                        ->pluck('title', 'id')
                        ->all())
                    ->searchable()
                    ->visible(fn (Get $get): bool => $get('source_kind') === 'material')
                    ->required(fn (Get $get): bool => $get('source_kind') === 'material'),
                Textarea::make('source_text')
                    ->label('Source text / notes')
                    ->rows(6)
                    ->minLength(30)
                    ->placeholder('Paste lecture notes, definitions, or reading excerpts…')
                    ->visible(fn (Get $get): bool => $get('source_kind') === 'text')
                    ->required(fn (Get $get): bool => $get('source_kind') === 'text'),
                TextInput::make('title')
                    ->label('Deck title (optional)')
                    ->maxLength(160)
                    ->placeholder('Defaults to "<source title> — Study Deck"'),
                TextInput::make('count')
                    ->label('Cards to generate')
                    ->numeric()
                    ->minValue(3)
                    ->maxValue(30)
                    ->default(10)
                    ->required(),
                Select::make('provider')
                    ->label('AI provider (optional)')
                    ->options(fn (): array => AiSdkProviderService::configuredProviders())
                    ->placeholder('Platform default'),
            ])
            ->action(function (array $data): void {
                $extractor = app(StudySourceExtractor::class);
                $generator = app(AiQuestionGeneratorService::class);
                $sourceKind = (string) ($data['source_kind'] ?? 'text');
                $lessonId = null;
                $materialId = null;
                $sectionIds = [];

                try {
                    if ($sourceKind === 'lesson') {
                        $lesson = Lesson::query()->find($data['lesson_id'] ?? null);

                        if ($lesson === null) {
                            throw new DomainException('That lesson no longer exists.');
                        }

                        $extracted = $extractor->fromLesson($lesson);
                        $lessonId = $lesson->id;
                    } elseif ($sourceKind === 'material') {
                        $material = LearningMaterial::query()->find($data['material_id'] ?? null);

                        if ($material === null) {
                            throw new DomainException('That library material no longer exists.');
                        }

                        $extracted = $extractor->fromMaterial($material, $generator);
                        $materialId = $material->id;
                        $sectionIds = $extracted['section_ids'];
                    } else {
                        $pasted = trim((string) ($data['source_text'] ?? ''));

                        if (mb_strlen($pasted) < 30) {
                            throw new DomainException('Paste at least 30 characters of source notes.');
                        }

                        $extracted = [
                            'title' => 'AI Study Deck',
                            'text' => $pasted,
                            'section_ids' => [],
                        ];
                    }
                } catch (DomainException $exception) {
                    Notification::make()
                        ->title('Deck was not generated')
                        ->body($exception->getMessage())
                        ->danger()
                        ->persistent()
                        ->send();

                    return;
                }

                $user = auth()->user();
                $workspaceId = app(WorkspaceContext::class)->id() ?? $user?->current_workspace_id;
                $title = trim((string) ($data['title'] ?? '')) ?: Str::limit($extracted['title'], 160, '');
                $count = max(3, min(30, (int) ($data['count'] ?? 10)));
                $provider = filled($data['provider'] ?? null) ? (string) $data['provider'] : null;

                $deck = StudyDeck::create([
                    'workspace_id' => $workspaceId,
                    'admin_id' => $user?->id,
                    'title' => $title,
                    'description' => 'Draft flashcards generated with AI for teacher review.',
                    'status' => StudyDeckStatus::Draft,
                    'source_type' => 'ai',
                    'source_lesson_id' => $lessonId,
                    'source_material_id' => $materialId,
                    'generation_status' => 'queued',
                ]);

                if ($sectionIds !== []) {
                    $deck->sections()->sync($sectionIds);
                }

                try {
                    GenerateStudyDeckJob::dispatch(
                        $deck->id,
                        $extracted['text'],
                        $count,
                        $provider,
                        $deck->title,
                    );
                } catch (Throwable) {
                    // The job already persisted generation_status = 'failed' and generation_error.
                }

                $deck->refresh();

                if ($deck->generation_status === 'ready') {
                    $created = $deck->cards()->count();

                    Notification::make()
                        ->title("Generated {$created} draft ".($created === 1 ? 'card' : 'cards'))
                        ->body('Review and edit the cards before publishing.')
                        ->success()
                        ->send();

                    return;
                }

                if ($deck->generation_status === 'failed') {
                    Notification::make()
                        ->title('AI generation failed — deck kept as draft')
                        ->body($deck->generation_error ?: 'Please try again or choose another AI provider.')
                        ->danger()
                        ->persistent()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title('AI deck generation queued')
                    ->body('Your draft cards will appear here once generation finishes.')
                    ->info()
                    ->send();
            });
    }
}
