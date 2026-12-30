<?php

namespace App\Filament\Resources\Exams\Schemas;

use App\Enums\EssayGradingMethod;
use App\Enums\QuestionType;
use App\Models\Exam;
use App\Models\Section as SectionModel;
use App\Services\ExamBlockService;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

class ExamForm
{
    /**
     * Grow or shrink the "sets" repeater so it holds exactly the requested
     * number of sets.
     *
     * Both the live field and the save hooks recompute the delta from the
     * repeater's current items, so a stale counter can never delete a set that
     * is on screen. Removing a set removes its questions — the admin does that
     * deliberately, either with the repeater's delete button or by lowering the
     * number.
     */
    public static function syncSetCount(array $data): array
    {
        $desired = max(1, min(26, (int) ($data['sets_count'] ?? 1)));

        // The counter is a form-only control: it must never reach the model.
        unset($data['sets_count']);

        // Without the repeater in the payload there is nothing to size — a
        // partial save must not conjure a set out of thin air.
        if (! array_key_exists('sets', $data)) {
            return $data;
        }

        $items = array_values((array) ($data['sets'] ?? []));

        while (count($items) > $desired) {
            array_pop($items);
        }

        while (count($items) < $desired) {
            $items[] = [];
        }

        $data['sets'] = $items;

        return $data;
    }

    /**
     * Take the blocked-student picker out of the form payload.
     *
     * `blocked_user_ids` drives a pivot table, not a column, so it must never
     * reach the model — the create/edit pages write it through
     * ExamBlockService once the exam row exists. Returns null when the payload
     * carries no picker at all, so a partial save can never wipe an existing
     * block list.
     *
     * @return array<int, int>|null
     */
    public static function extractBlockedUserIds(array &$data): ?array
    {
        if (! array_key_exists('blocked_user_ids', $data)) {
            return null;
        }

        $userIds = array_map('intval', (array) $data['blocked_user_ids']);
        $userIds = array_values(array_unique(array_filter(
            $userIds,
            fn (int $userId): bool => $userId > 0,
        )));

        unset($data['blocked_user_ids']);

        return $userIds;
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Tabs::make('ExamBuilder')
                    ->persistTabInQueryString('tab')
                    ->columnSpanFull()
                    ->tabs([
                        Tab::make('Basics & Schedule')
                            ->icon(Heroicon::OutlinedDocumentText)
                            ->schema([
                                Section::make('Exam Details')
                                    ->description('Give the exam a clear title, assign a section, and choose whether students can see it yet.')
                                    ->columns(2)
                                    ->schema([
                                        TextInput::make('title')
                                            ->placeholder('e.g., Midterm Exam — Data Structures')
                                            ->required()
                                            ->maxLength(255)
                                            ->columnSpanFull(),
                                        Select::make('section_id')
                                            ->relationship('section', 'name')
                                            ->label('Section')
                                            ->placeholder('Select a section (Optional)')
                                            ->helperText('If selected, only students in this section can see and take this exam.')
                                            ->native(false)
                                            ->searchable()
                                            ->preload()
                                            ->live()
                                            ->afterStateUpdated(fn (Set $set) => $set('term', null))
                                            ->columnSpan(1),
                                        Select::make('status')
                                            ->options([
                                                'draft' => 'Draft (hidden from students)',
                                                'published' => 'Published (visible to students)',
                                                'closed' => 'Closed (no new submissions)',
                                            ])
                                            ->native(false)
                                            ->required()
                                            ->default('draft')
                                            ->columnSpan(1),
                                        Textarea::make('description')
                                            ->placeholder('Short overview or instructions shown before students start...')
                                            ->rows(2)
                                            ->maxLength(65535)
                                            ->columnSpanFull(),
                                    ]),
                                Section::make('Schedule & Time Limit')
                                    ->description('Set when the exam opens, when it closes, and how many minutes students have.')
                                    ->columns(3)
                                    ->schema([
                                        DateTimePicker::make('starts_at')
                                            ->label('Starts At')
                                            ->timezone(config('app.timezone'))
                                            ->required(fn (?Exam $record): bool => $record === null)
                                            ->helperText('Opens for submissions at this time.')
                                            ->beforeOrEqual('ends_at')
                                            ->default(fn (?Exam $record): ?string => $record === null ? now()->addDay()->setTime(9, 0)->format('Y-m-d H:i:s') : null)
                                            ->native(false)
                                            ->displayFormat('Y-m-d H:i')
                                            ->columnSpan(1),
                                        DateTimePicker::make('ends_at')
                                            ->label('Ends At')
                                            ->timezone(config('app.timezone'))
                                            ->required(fn (?Exam $record): bool => $record === null)
                                            ->helperText('Closes for submissions at this time.')
                                            ->after('starts_at')
                                            ->default(fn (?Exam $record): ?string => $record === null ? now()->addDay()->setTime(10, 0)->format('Y-m-d H:i:s') : null)
                                            ->native(false)
                                            ->displayFormat('Y-m-d H:i')
                                            ->columnSpan(1),
                                        TextInput::make('duration_minutes')
                                            ->label('Duration')
                                            ->suffix('min')
                                            ->required()
                                            ->numeric()
                                            ->default(60)
                                            ->columnSpan(1),
                                    ]),
                                Section::make('Grading & External Link')
                                    ->description('Optional grading sheet mapping and external reference URL.')
                                    ->columns(2)
                                    ->collapsed()
                                    ->schema([
                                        Select::make('term')
                                            ->label('Grading Period / Term')
                                            ->placeholder('Select grading period (Optional)')
                                            ->options(function (Get $get, ?Exam $record) {
                                                $sectionId = $get('section_id') ?? $record?->section_id;
                                                $section = $sectionId ? SectionModel::find($sectionId) : null;

                                                return SectionModel::examTermOptions($section?->school_level);
                                            })
                                            ->searchable()
                                            ->helperText(function (Get $get, ?Exam $record) {
                                                $sectionId = $get('section_id') ?? $record?->section_id;
                                                $section = $sectionId ? SectionModel::find($sectionId) : null;

                                                if ($section?->school_level === SectionModel::SCHOOL_LEVEL_SENIOR_HIGH) {
                                                    return 'Senior High School grading quarters (1st / 2nd Quarter).';
                                                }

                                                if ($section?->school_level === SectionModel::SCHOOL_LEVEL_COLLEGE) {
                                                    return 'College grading periods (Prelim, Midterm, Final).';
                                                }

                                                return 'Pick a section to scope options to Senior High quarters or College periods.';
                                            })
                                            ->columnSpan(1),
                                        Select::make('grading_component')
                                            ->label('Grading Sheet Component')
                                            ->placeholder('Auto-detect from title')
                                            ->native(false)
                                            ->options(function (Get $get, ?Exam $record): array {
                                                $sectionId = $get('section_id') ?? $record?->section_id;
                                                $section = $sectionId ? SectionModel::find($sectionId) : null;
                                                $isShs = $section?->school_level === SectionModel::SCHOOL_LEVEL_SENIOR_HIGH;
                                                $isCollege = $section?->school_level === SectionModel::SCHOOL_LEVEL_COLLEGE;

                                                return [
                                                    'written_work' => $isShs
                                                        ? 'Written Work'
                                                        : ($isCollege ? 'Class Standing (Activity / Quiz)' : 'Written Work / Class Standing'),
                                                    'performance_task' => 'Performance Task',
                                                    'quarterly_assessment' => $isShs
                                                        ? 'Quarterly Assessment'
                                                        : ($isCollege ? 'Major Exam' : 'Quarterly Assessment / Major Exam'),
                                                    'exclude' => 'Exclude from Grading Sheet',
                                                ];
                                            })
                                            ->helperText('Leave blank to infer from title (Quiz → Written Work, Exam → Major Exam/QA).')
                                            ->columnSpan(1),
                                        TextInput::make('url')
                                            ->label('External Reference URL (Optional)')
                                            ->placeholder('https://...')
                                            ->url()
                                            ->maxLength(255)
                                            ->columnSpanFull(),
                                    ]),
                            ]),
                        Tab::make('Questions')
                            ->icon(Heroicon::OutlinedQueueList)
                            ->badge(function (Get $get): ?string {
                                $count = 0;

                                foreach ((array) ($get('sets') ?? []) as $set) {
                                    foreach ((array) ($set['parts'] ?? []) as $part) {
                                        $count += count((array) ($part['questions'] ?? []));
                                    }
                                }

                                return $count > 0 ? (string) $count : null;
                            })
                            ->schema([
                                Grid::make(2)
                                    ->schema([
                                        TextInput::make('sets_count')
                                            ->label('Number of exam versions (sets)')
                                            ->helperText('Keep at 1 for a standard single-version exam. Increase to shuffle students across Set A, Set B, etc.')
                                            ->numeric()
                                            ->minValue(1)
                                            ->maxValue(26)
                                            ->default(fn (?Exam $record): int => max(1, $record?->sets()->count() ?: 1))
                                            ->live()
                                            ->afterStateUpdated(function (Get $get, Set $set, mixed $state): void {
                                                $desired = max(1, min(26, (int) $state ?: 1));
                                                $items = array_values((array) ($get('sets') ?? []));

                                                while (count($items) > $desired) {
                                                    array_pop($items);
                                                }

                                                while (count($items) < $desired) {
                                                    $items[] = [];
                                                }

                                                $set('sets', $items);
                                            })
                                            ->columnSpan(1),
                                    ]),
                                Repeater::make('sets')
                                    ->hiddenLabel()
                                    ->relationship('sets')
                                    ->orderColumn('sort_order')
                                    ->columns(1)
                                    ->schema([
                                        TextInput::make('title')
                                            ->label('Set title (optional)')
                                            ->placeholder('Set A')
                                            ->helperText('Leave blank to auto-name (Set A, Set B, …).')
                                            ->maxLength(255)
                                            ->columnSpanFull(),
                                        Hidden::make('sort_order')
                                            ->default(0),
                                        Repeater::make('parts')
                                            ->label('Parts')
                                            ->relationship('parts')
                                            ->columns(1)
                                            ->schema([
                                                Grid::make(3)
                                                    ->schema([
                                                        TextInput::make('title')
                                                            ->label('Part Title')
                                                            ->placeholder('e.g., Part I - Multiple Choice')
                                                            ->required()
                                                            ->maxLength(255)
                                                            ->columnSpan(2),
                                                        TextInput::make('points')
                                                            ->label('Default Points / Question')
                                                            ->numeric()
                                                            ->default(1)
                                                            ->required()
                                                            ->columnSpan(1),
                                                    ]),
                                                Textarea::make('instructions')
                                                    ->label('Instructions (optional)')
                                                    ->placeholder('Short instructions for this part...')
                                                    ->rows(2)
                                                    ->maxLength(65535)
                                                    ->columnSpanFull(),
                                                Repeater::make('questions')
                                                    ->label('Questions')
                                                    ->columns(2)
                                                    ->cloneable()
                                                    ->schema([
                                                        TextInput::make('text')
                                                            ->label('Question')
                                                            ->required()
                                                            ->placeholder('Enter the question text')
                                                            ->helperText(fn (Get $get): ?string => $get('type') === QuestionType::FillInBlanks->value
                                                                ? 'Mark each blank with [blank] or three underscores (___). Example: The capital of France is [blank].'
                                                                : null)
                                                            ->columnSpanFull(),
                                                        Select::make('type')
                                                            ->label('Question Type')
                                                            ->options(QuestionType::options())
                                                            ->native(false)
                                                            ->required()
                                                            ->live()
                                                            ->afterStateUpdated(function (Get $get, Set $set, ?string $state): void {
                                                                $existingOptions = array_values((array) ($get('options') ?? []));
                                                                $allBlank = collect($existingOptions)->every(
                                                                    fn (mixed $item): bool => trim((string) (is_array($item) ? ($item['text'] ?? '') : '')) === '',
                                                                );

                                                                if ($state === QuestionType::TrueFalse->value && $allBlank) {
                                                                    $set('options', [
                                                                        ['text' => 'True', 'is_correct' => true],
                                                                        ['text' => 'False', 'is_correct' => false],
                                                                    ]);
                                                                } elseif ($state === QuestionType::MultipleChoice->value && $allBlank && count($existingOptions) < 2) {
                                                                    $set('options', [
                                                                        ['text' => '', 'is_correct' => true],
                                                                        ['text' => '', 'is_correct' => false],
                                                                    ]);
                                                                }
                                                            })
                                                            ->columnSpan(1),
                                                        TextInput::make('points')
                                                            ->label('Points')
                                                            ->numeric()
                                                            ->default(fn ($get) => $get('../../points') ?? 1)
                                                            ->required(fn (Get $get): bool => ! (QuestionType::tryFromStored($get('type'))?->usesItemPoints() ?? false))
                                                            ->visible(fn (Get $get): bool => ! (QuestionType::tryFromStored($get('type'))?->usesItemPoints() ?? false))
                                                            ->helperText(fn (Get $get): ?string => (QuestionType::tryFromStored($get('type'))?->usesItemPoints() ?? false)
                                                                ? 'Points come from the items below.'
                                                                : null)
                                                            ->columnSpan(1),
                                                        Radio::make('grading_method')
                                                            ->label('Essay Grading')
                                                            ->options(EssayGradingMethod::options())
                                                            ->default(EssayGradingMethod::Ai->value)
                                                            ->formatStateUsing(fn (?string $state): string => EssayGradingMethod::tryFrom($state)?->value ?? EssayGradingMethod::Ai->value)
                                                            ->helperText('Automatic grades are applied as soon as the AI finishes. Manual essays stay pending until a teacher enters the final score.')
                                                            ->required(fn ($get): bool => $get('type') === 'essay')
                                                            ->visible(fn ($get): bool => $get('type') === 'essay')
                                                            ->dehydrated(fn ($get): bool => $get('type') === 'essay')
                                                            ->inline()
                                                            ->columnSpanFull(),
                                                        Repeater::make('options')
                                                            ->label('Choices')
                                                            ->schema([
                                                                TextInput::make('text')
                                                                    ->required()
                                                                    ->placeholder('Choice text'),
                                                                Checkbox::make('is_correct')
                                                                    ->label('Correct?'),
                                                            ])
                                                            ->visible(fn ($get) => $get('type') === 'multiple_choice' || $get('type') === 'true_false')
                                                            ->grid(2)
                                                            ->itemLabel(fn (array $state): ?string => $state['text'] ?? null)
                                                            ->addActionLabel('Add choice')
                                                            ->columnSpanFull(),
                                                        TextInput::make('correct_answer')
                                                            ->label('Correct Answer')
                                                            ->visible(fn ($get) => $get('type') === 'identification')
                                                            ->maxLength(255)
                                                            ->columnSpan(1),
                                                        Repeater::make('accepted_answers')
                                                            ->label('Other Accepted Answers')
                                                            ->helperText('Optional alternatives that should also receive full credit, such as Virus or Malware.')
                                                            ->schema([
                                                                TextInput::make('answer')
                                                                    ->label('Accepted Answer')
                                                                    ->required()
                                                                    ->maxLength(255),
                                                            ])
                                                            ->visible(fn ($get): bool => $get('type') === QuestionType::Identification->value)
                                                            ->dehydrated(fn ($get): bool => $get('type') === QuestionType::Identification->value)
                                                            ->itemLabel(fn (array $state): ?string => $state['answer'] ?? null)
                                                            ->addActionLabel('Add accepted answer')
                                                            ->collapsible()
                                                            ->columnSpanFull(),
                                                        Repeater::make('matching_items')
                                                            ->label('Matching Pairs')
                                                            ->helperText('Add each prompt, its correct match, and the points for that pair. Students will see the right-side choices in a different order.')
                                                            ->schema([
                                                                TextInput::make('prompt')
                                                                    ->label('Left Item')
                                                                    ->required()
                                                                    ->maxLength(255),
                                                                TextInput::make('answer')
                                                                    ->label('Correct Match')
                                                                    ->required()
                                                                    ->maxLength(255),
                                                                TextInput::make('points')
                                                                    ->label('Points')
                                                                    ->numeric()
                                                                    ->minValue(0)
                                                                    ->required()
                                                                    ->default(1),
                                                            ])
                                                            ->minItems(1)
                                                            ->columns(3)
                                                            ->visible(fn ($get): bool => $get('type') === QuestionType::Matching->value)
                                                            ->dehydrated(fn ($get): bool => $get('type') === QuestionType::Matching->value)
                                                            ->itemLabel(fn (array $state): ?string => $state['prompt'] ?? null)
                                                            ->addActionLabel('Add matching pair')
                                                            ->collapsible()
                                                            ->columnSpanFull(),
                                                        Repeater::make('enumeration_items')
                                                            ->label('Enumeration Answers')
                                                            ->helperText('Add each expected item and its individual points. Students may answer these in any order.')
                                                            ->schema([
                                                                TextInput::make('answer')
                                                                    ->label('Expected Answer')
                                                                    ->required()
                                                                    ->maxLength(255),
                                                                TextInput::make('points')
                                                                    ->label('Points')
                                                                    ->numeric()
                                                                    ->minValue(0)
                                                                    ->required()
                                                                    ->default(1),
                                                            ])
                                                            ->minItems(1)
                                                            ->columns(2)
                                                            ->visible(fn ($get): bool => $get('type') === QuestionType::Enumeration->value)
                                                            ->dehydrated(fn ($get): bool => $get('type') === QuestionType::Enumeration->value)
                                                            ->columnSpanFull(),
                                                        TextInput::make('answer_count')
                                                            ->label('Answers Required From Student')
                                                            ->helperText('How many answers must the student list? Defaults to the number of answers above. Add extra accepted answers above to build a bank: any of them may fill the required slots, and each slot is worth its item points.')
                                                            ->numeric()
                                                            ->minValue(1)
                                                            ->visible(fn ($get): bool => $get('type') === QuestionType::Enumeration->value)
                                                            ->dehydrated(fn ($get): bool => $get('type') === QuestionType::Enumeration->value)
                                                            ->columnSpan(1),
                                                        Repeater::make('blanks')
                                                            ->label('Blanks')
                                                            ->helperText('One row per blank, in the order they appear in the question text. Students see one answer field per blank.')
                                                            ->schema([
                                                                TextInput::make('answer')
                                                                    ->label('Correct Word / Phrase')
                                                                    ->required()
                                                                    ->maxLength(255),
                                                                TextInput::make('points')
                                                                    ->label('Points')
                                                                    ->numeric()
                                                                    ->minValue(0)
                                                                    ->required()
                                                                    ->default(1),
                                                                TagsInput::make('accepted_answers')
                                                                    ->label('Other Accepted Answers')
                                                                    ->helperText('Optional. Add every alternative spelling or synonym that should earn the point.')
                                                                    ->columnSpanFull(),
                                                            ])
                                                            ->minItems(1)
                                                            ->columns(2)
                                                            ->visible(fn ($get): bool => $get('type') === QuestionType::FillInBlanks->value)
                                                            ->dehydrated(fn ($get): bool => $get('type') === QuestionType::FillInBlanks->value)
                                                            ->itemLabel(fn (array $state): ?string => $state['answer'] ?? null)
                                                            ->addActionLabel('Add blank')
                                                            ->collapsible()
                                                            ->columnSpanFull(),
                                                        Repeater::make('sequence_items')
                                                            ->label('Steps In The Correct Order')
                                                            ->helperText('Add the steps top to bottom in the correct order. Students see them shuffled and must put them back in order.')
                                                            ->schema([
                                                                TextInput::make('text')
                                                                    ->label('Step')
                                                                    ->required()
                                                                    ->maxLength(255),
                                                                TextInput::make('points')
                                                                    ->label('Points')
                                                                    ->numeric()
                                                                    ->minValue(0)
                                                                    ->required()
                                                                    ->default(1),
                                                            ])
                                                            ->minItems(2)
                                                            ->columns(2)
                                                            ->visible(fn ($get): bool => $get('type') === QuestionType::Sequencing->value)
                                                            ->dehydrated(fn ($get): bool => $get('type') === QuestionType::Sequencing->value)
                                                            ->itemLabel(fn (array $state): ?string => $state['text'] ?? null)
                                                            ->addActionLabel('Add step')
                                                            ->collapsible()
                                                            ->columnSpanFull(),
                                                        Section::make('Question Image (Optional)')
                                                            ->compact()
                                                            ->collapsed()
                                                            ->columnSpanFull()
                                                            ->schema([
                                                                FileUpload::make('image_path')
                                                                    ->hiddenLabel()
                                                                    ->helperText('Optional. Students see this image above the answer fields.')
                                                                    ->image()
                                                                    ->disk('public')
                                                                    ->directory('exam-questions')
                                                                    ->visibility('public')
                                                                    ->maxSize(5120)
                                                                    ->columnSpanFull(),
                                                            ]),
                                                    ])
                                                    ->itemLabel(function (array $state): string {
                                                        $typeLabel = QuestionType::tryFromStored($state['type'] ?? null)?->label() ?? 'Question';
                                                        $points = $state['points'] ?? null;
                                                        $meta = $points !== null && $points !== '' ? "{$typeLabel} · {$points} pt" : $typeLabel;
                                                        $text = trim((string) ($state['text'] ?? ''));

                                                        return $text !== '' ? "{$meta} — ".Str::limit($text, 60) : $meta;
                                                    })
                                                    ->collapsible()
                                                    ->addActionLabel('Add Question'),
                                                Hidden::make('sort_order')
                                                    ->default(0),
                                                Hidden::make('type')
                                                    ->default('section'),
                                            ])
                                            ->orderColumn('sort_order')
                                            ->collapsible()
                                            ->itemLabel(function (array $state): string {
                                                $title = trim((string) ($state['title'] ?? ''));
                                                $questionCount = count((array) ($state['questions'] ?? []));

                                                return ($title !== '' ? $title : 'New Part')." ({$questionCount} ".Str::plural('question', $questionCount).')';
                                            })
                                            ->addActionLabel('Add Part'),
                                    ])
                                    ->minItems(1)
                                    ->collapsed(fn (?Exam $record): bool => ($record?->sets()->count() ?? 1) > 1)
                                    ->itemLabel(function (array $state): string {
                                        $title = trim((string) ($state['title'] ?? ''));
                                        $parts = (array) ($state['parts'] ?? []);
                                        $partCount = count($parts);
                                        $questionCount = 0;

                                        foreach ($parts as $part) {
                                            $questionCount += count((array) ($part['questions'] ?? []));
                                        }

                                        return ($title !== '' ? $title : 'Set A')." · {$partCount} ".Str::plural('part', $partCount)." · {$questionCount} ".Str::plural('question', $questionCount);
                                    })
                                    ->addActionLabel('Add Set')
                                    ->defaultItems(1),
                            ]),
                        Tab::make('Settings & Access')
                            ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                            ->schema([
                                Section::make('XP Rewards')
                                    ->description('Academic points remain the exam score. These separate XP rewards are granted once, after the final part is submitted.')
                                    ->columns(3)
                                    ->schema([
                                        Checkbox::make('xp_rewards_enabled')
                                            ->label('Enable XP rewards')
                                            ->helperText('Enabled by default for new exams. Turn this on manually for older exams.')
                                            ->default(true)
                                            ->columnSpanFull(),
                                        TextInput::make('completion_xp')
                                            ->label('Completion XP')
                                            ->helperText('Granted for completing every part.')
                                            ->numeric()
                                            ->minValue(0)
                                            ->maxValue(100)
                                            ->default(10)
                                            ->required(),
                                        TextInput::make('on_time_xp')
                                            ->label('On-time XP')
                                            ->helperText('Granted when no part was submitted late.')
                                            ->numeric()
                                            ->minValue(0)
                                            ->maxValue(100)
                                            ->default(5)
                                            ->required(),
                                        Checkbox::make('accuracy_xp_enabled')
                                            ->label('Enable accuracy XP')
                                            ->helperText('70% = 5 XP, 85% = 10 XP, 95% = 15 XP (highest tier only).')
                                            ->default(true),
                                    ]),
                                Section::make('Blocked Students')
                                    ->description('Blocked students cannot see this exam in any state — scheduled, open, ended or closed. Their existing submissions, grades and XP are left untouched.')
                                    ->collapsed(fn (?Exam $record): bool => $record === null || app(ExamBlockService::class)->blockedUserIds($record) === [])
                                    ->schema([
                                        Select::make('blocked_user_ids')
                                            ->label('Blocked students')
                                            ->multiple()
                                            // Students already blocked are always among the
                                            // options, even if they left the section — a Select
                                            // drops values it has no option for, which is what
                                            // used to make a saved block list look empty.
                                            ->options(fn (Get $get, ?Exam $record): array => app(ExamBlockService::class)
                                                ->optionsFor(
                                                    $get('section_id') !== null ? (int) $get('section_id') : null,
                                                    $record,
                                                ))
                                            ->default(fn (?Exam $record): array => $record
                                                ? app(ExamBlockService::class)->blockedUserIds($record)
                                                : [])
                                            ->searchable()
                                            ->preload()
                                            ->helperText('Pick a section above to narrow this list to its students. Leave it empty to block nobody.')
                                            ->columnSpanFull(),
                                    ]),
                            ]),
                    ]),
            ]);
    }
}
