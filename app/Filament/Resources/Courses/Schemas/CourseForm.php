<?php

namespace App\Filament\Resources\Courses\Schemas;

use App\Models\Course;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class CourseForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),
                Toggle::make('is_published')
                    ->label('Published to students')
                    ->default(true)
                    ->helperText('Turn off to hide this entire course from the student Study Hub without deleting it.')
                    ->columnSpanFull(),
                Select::make('sections')
                    ->relationship('sections', 'name')
                    ->label('Visible to sections')
                    ->multiple()
                    ->preload()
                    ->searchable()
                    ->helperText('Students in these sections can access this course. Leave empty to make it available to every student in this workspace.')
                    ->columnSpanFull(),
                Textarea::make('description')
                    ->maxLength(65535)
                    ->columnSpanFull(),
                TextInput::make('total_lessons')
                    ->numeric()
                    ->default(0)
                    ->helperText('Optional legacy fallback. Students always progress against the live modules/lessons count.'),
                FileUpload::make('cover_photo')
                    ->image()
                    ->disk('public')
                    ->visibility('public')
                    ->directory('course-covers')
                    ->columnSpan(1),
                Section::make('Course Certificate')
                    ->description('Control whether students earn a certificate for this course, show a Coming Soon state, or hide certificates completely.')
                    ->collapsible()
                    ->columnSpanFull()
                    ->schema([
                        Select::make('certificate_status')
                            ->label('Certificate availability')
                            ->options([
                                Course::CERTIFICATE_ENABLED => 'Enabled — issue certificate at 100%',
                                Course::CERTIFICATE_COMING_SOON => 'Coming soon — show Coming Soon badge/button',
                                Course::CERTIFICATE_DISABLED => 'Disabled — hide certificates for this course',
                            ])
                            ->default(Course::CERTIFICATE_ENABLED)
                            ->required()
                            ->live()
                            ->helperText('Disabled hides all certificate badges/buttons for this course; Coming soon lets students know a certificate is on the way.')
                            ->columnSpanFull(),
                        FileUpload::make('certificate_template_image')
                            ->label('Certificate template image')
                            ->image()
                            ->disk('public')
                            ->visibility('public')
                            ->directory('course-certificates')
                            ->helperText('Recommended: landscape PNG or JPG (e.g. 1600×1130) with blank space where the student name will appear.')
                            ->visible(fn (Get $get): bool => ($get('certificate_status') ?? Course::CERTIFICATE_ENABLED) !== Course::CERTIFICATE_DISABLED)
                            ->columnSpanFull(),
                        Grid::make(4)
                            ->visible(fn (Get $get): bool => ($get('certificate_status') ?? Course::CERTIFICATE_ENABLED) !== Course::CERTIFICATE_DISABLED)
                            ->columnSpanFull()
                            ->schema([
                                TextInput::make('certificate_config.name_x')
                                    ->label('Name X position (%)')
                                    ->numeric()
                                    ->minValue(10)
                                    ->maxValue(90)
                                    ->default(50)
                                    ->helperText('50 = centered horizontally')
                                    ->columnSpan(1),
                                TextInput::make('certificate_config.name_y')
                                    ->label('Name Y position (%)')
                                    ->numeric()
                                    ->minValue(10)
                                    ->maxValue(90)
                                    ->default(50)
                                    ->helperText('50 = vertical center')
                                    ->columnSpan(1),
                                ColorPicker::make('certificate_config.name_color')
                                    ->label('Name text color')
                                    ->default('#111827')
                                    ->columnSpan(1),
                                Select::make('certificate_config.name_size')
                                    ->label('Name text size')
                                    ->options([
                                        'sm' => 'Small',
                                        'md' => 'Medium',
                                        'lg' => 'Large',
                                        'xl' => 'Extra Large',
                                    ])
                                    ->default('md')
                                    ->columnSpan(1),
                            ]),
                        Grid::make(3)
                            ->columnSpanFull()
                            ->schema([
                                Toggle::make('certificate_config.show_date')
                                    ->label('Overlay completion date')
                                    ->default(true)
                                    ->columnSpan(1),
                                TextInput::make('certificate_config.date_y')
                                    ->label('Date Y position (%)')
                                    ->numeric()
                                    ->minValue(15)
                                    ->maxValue(95)
                                    ->default(66)
                                    ->columnSpan(1),
                                Toggle::make('certificate_config.show_code')
                                    ->label('Overlay certificate ID')
                                    ->default(true)
                                    ->columnSpan(1),
                            ]),
                    ]),
                Section::make('Learner Badge')
                    ->description('Upload a course learner badge unlocked upon finishing this course (separate from XP Level Badges).')
                    ->collapsible()
                    ->columnSpanFull()
                    ->schema([
                        Grid::make(2)
                            ->columnSpanFull()
                            ->schema([
                                TextInput::make('learner_badge_name')
                                    ->label('Learner badge title')
                                    ->maxLength(120)
                                    ->placeholder('e.g., CS Foundations Graduate')
                                    ->columnSpan(1),
                                FileUpload::make('learner_badge_image')
                                    ->label('Learner badge image')
                                    ->image()
                                    ->disk('public')
                                    ->visibility('public')
                                    ->directory('course-learner-badges')
                                    ->helperText('Recommended: square PNG, WebP, or SVG.')
                                    ->columnSpan(1),
                            ]),
                        Textarea::make('learner_badge_description')
                            ->label('Learner badge description')
                            ->rows(2)
                            ->maxLength(500)
                            ->placeholder('Awarded for completing all lessons and assessments in this course.')
                            ->columnSpanFull(),
                    ]),
                Placeholder::make('structure')
                    ->label('Course structure')
                    ->content(new HtmlString('Build this course on the <strong>Modules</strong> tab — each module holds its lessons, and each lesson holds its items, content and quiz.'))
                    ->columnSpanFull(),
            ]);
    }
}
