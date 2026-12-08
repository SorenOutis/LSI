<?php

namespace App\Filament\Resources\Lessons\Schemas;

use App\Enums\LessonItemType;
use App\Models\Exam;
use App\Models\LearningMaterial;
use App\Models\StudyDeck;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class LessonForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('title')
                    ->label('Lesson Title')
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),
                TextInput::make('video_url')
                    ->label('Video URL (YouTube/Vimeo)')
                    ->url()
                    ->placeholder('https://www.youtube.com/watch?v=...')
                    ->helperText('Legacy fallback — preferred: add a Video item below.')
                    ->columnSpan(1),
                TextInput::make('estimated_minutes')
                    ->label('Estimated Minutes')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(600)
                    ->placeholder('e.g. 15')
                    ->columnSpan(1),
                TagsInput::make('objectives')
                    ->label("What You'll Learn")
                    ->placeholder('Add an objective and press Enter')
                    ->helperText('3–5 short outcomes, e.g. "Explain how photosynthesis stores energy".')
                    ->columnSpanFull(),
                TagsInput::make('key_takeaways')
                    ->label('Key Takeaways')
                    ->placeholder('Add a takeaway and press Enter')
                    ->helperText('Shown at the end of the lesson as a recap.')
                    ->columnSpanFull(),

                Section::make('Items (in order)')
                    ->description('The steps students walk through: videos, readings, flashcard decks, practice drills, quizzes and resources. A lesson is complete once every required item is done.')
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('items')
                            ->relationship('items')
                            ->orderColumn('sort_order')
                            ->columns(2)
                            ->schema([
                                Select::make('type')
                                    ->options(LessonItemType::class)
                                    ->default(LessonItemType::Reading->value)
                                    ->required()
                                    ->live()
                                    ->columnSpan(1),
                                TextInput::make('title')
                                    ->label('Step title')
                                    ->placeholder('Auto from the step type')
                                    ->maxLength(255)
                                    ->columnSpan(1),
                                Toggle::make('is_required')
                                    ->label('Required to finish the lesson')
                                    ->default(true)
                                    ->columnSpan(1),
                                TextInput::make('estimated_minutes')
                                    ->label('Minutes')
                                    ->numeric()
                                    ->minValue(0)
                                    ->maxValue(600)
                                    ->columnSpan(1),
                                RichEditor::make('body')
                                    ->label('Reading content')
                                    ->toolbarButtons([
                                        'bold', 'italic', 'underline', 'strike',
                                        'blockquote', 'bulletList', 'orderedList',
                                        'codeBlock', 'link', 'attachFiles',
                                        'h2', 'h3', 'h4',
                                        'alignStart', 'alignCenter', 'alignEnd',
                                    ])
                                    ->visible(fn ($get): bool => ($get('type') ?? LessonItemType::Reading->value) === LessonItemType::Reading->value)
                                    ->columnSpanFull()
                                    ->fileAttachmentsDisk('public')
                                    ->fileAttachmentsDirectory('lesson-content')
                                    ->fileAttachmentsVisibility('public')
                                    ->fileAttachmentsAcceptedFileTypes([
                                        'image/png',
                                        'image/jpeg',
                                        'image/webp',
                                        'image/gif',
                                        'image/svg+xml',
                                    ]),
                                TextInput::make('video_url')
                                    ->label('Video URL (YouTube/Vimeo)')
                                    ->url()
                                    ->placeholder('https://www.youtube.com/watch?v=...')
                                    ->visible(fn ($get): bool => ($get('type') ?? '') === LessonItemType::Video->value)
                                    ->columnSpanFull(),
                                Textarea::make('transcript')
                                    ->label('Video transcript')
                                    ->rows(6)
                                    ->helperText('Optional. Shown next to the video so students can read or search along.')
                                    ->visible(fn ($get): bool => ($get('type') ?? '') === LessonItemType::Video->value)
                                    ->columnSpanFull(),
                                Select::make('study_deck_id')
                                    ->label('Flashcard deck')
                                    ->options(fn (): array => StudyDeck::query()->orderBy('title')->pluck('title', 'id')->all())
                                    ->searchable()
                                    ->visible(fn ($get): bool => in_array($get('type'), [LessonItemType::StudyDeck->value, LessonItemType::Practice->value], true))
                                    ->columnSpanFull(),
                                Select::make('learning_material_id')
                                    ->label('Library material')
                                    ->options(fn (): array => LearningMaterial::query()->orderBy('title')->pluck('title', 'id')->all())
                                    ->searchable()
                                    ->visible(fn ($get): bool => in_array($get('type'), [LessonItemType::Resource->value, LessonItemType::Assignment->value], true))
                                    ->columnSpanFull(),
                                Select::make('exam_id')
                                    ->label('Exam')
                                    ->options(fn (): array => Exam::query()->orderBy('title')->pluck('title', 'id')->all())
                                    ->searchable()
                                    ->visible(fn ($get): bool => $get('type') === LessonItemType::Exam->value)
                                    ->columnSpanFull(),
                            ])
                            ->collapsible()
                            ->itemLabel(fn (array $state): ?string => $state['title'] ?? ucfirst(str_replace('_', ' ', $state['type'] ?? 'step')))
                            ->addActionLabel('Add step'),
                    ]),

                Section::make('Legacy content')
                    ->description('Shown to students only when this lesson has no items. Prefer adding a Reading item above.')
                    ->columnSpanFull()
                    ->collapsed()
                    ->schema([
                        Textarea::make('content')
                            ->label('Lesson content')
                            ->rows(6)
                            ->columnSpanFull(),
                    ]),

                Section::make('Completion quiz')
                    ->description('Optional quiz students must pass to finish this lesson')
                    ->columnSpanFull()
                    ->collapsed()
                    ->schema([
                        Repeater::make('quiz')
                            ->relationship('quiz')
                            ->schema([
                                TextInput::make('pass_score')
                                    ->label('Pass Score (%)')
                                    ->numeric()
                                    ->default(75)
                                    ->required()
                                    ->columnSpan(1),
                                TextInput::make('allowed_attempts')
                                    ->label('Allowed Attempts (0 = unlimited)')
                                    ->numeric()
                                    ->default(0)
                                    ->columnSpan(1),
                                Repeater::make('questions')
                                    ->label('Quiz Questions')
                                    ->columns(2)
                                    ->schema([
                                        TextInput::make('question')
                                            ->label('Question')
                                            ->required()
                                            ->columnSpanFull(),
                                        Repeater::make('options')
                                            ->label('Answer Choices')
                                            ->schema([
                                                TextInput::make('text')
                                                    ->required()
                                                    ->placeholder('Option text'),
                                                Checkbox::make('is_correct')
                                                    ->label('Correct?'),
                                            ])
                                            ->grid(2)
                                            ->itemLabel(fn (array $state): ?string => $state['text'] ?? null)
                                            ->collapsible()
                                            ->addActionLabel('Add Option')
                                            ->columnSpanFull()
                                            ->minItems(2),
                                    ])
                                    ->itemLabel(fn (array $state): ?string => $state['question'] ?? 'New Question')
                                    ->collapsible()
                                    ->addActionLabel('Add Question')
                                    ->columnSpanFull(),
                            ])
                            ->columns(2)
                            ->columnSpanFull(),
                    ]),

                Placeholder::make('legacy_note')
                    ->label('')
                    ->content('Tip: the completion quiz is an all-in-one knowledge check. For step-by-step practice, add Quiz items above instead.')
                    ->columnSpanFull(),
            ]);
    }
}
