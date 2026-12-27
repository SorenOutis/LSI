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
                Toggle::make('is_global')
                    ->label('Display globally to all learners')
                    ->default(true)
                    ->helperText('When enabled, this course is visible to learners across all workspaces. Turn off to restrict it to its assigned workspace only.')
                    ->columnSpanFull(),
                Toggle::make('enforce_sequence')
                    ->label('Lock lessons sequentially')
                    ->default(true)
                    ->helperText('When enabled, students must complete each lesson in order before unlocking the next topic. Turn off to allow jumping to any lesson freely.')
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
                            ->label('Certificate template image (private)')
                            ->image()
                            ->disk('local')
                            ->visibility('private')
                            ->directory('course-certificates')
                            ->helperText('Stored privately — students only receive the server-rendered certificate with their name, completion date, signature, and IDs baked in.')
                            ->visible(fn (Get $get): bool => ($get('certificate_status') ?? Course::CERTIFICATE_ENABLED) !== Course::CERTIFICATE_DISABLED)
                            ->columnSpanFull(),
                        Grid::make(3)
                            ->visible(fn (Get $get): bool => ($get('certificate_status') ?? Course::CERTIFICATE_ENABLED) !== Course::CERTIFICATE_DISABLED)
                            ->columnSpanFull()
                            ->schema([
                                FileUpload::make('certificate_signature_image')
                                    ->label('Authorized signature image (private)')
                                    ->image()
                                    ->disk('local')
                                    ->visibility('private')
                                    ->directory('course-certificate-signatures')
                                    ->helperText('Transparent PNG recommended. Rendered directly onto the certificate.')
                                    ->columnSpan(1),
                                TextInput::make('certificate_signatory_name')
                                    ->label('Signatory printed name')
                                    ->maxLength(160)
                                    ->placeholder('e.g., Dr. Maria Santos')
                                    ->helperText('Printed name shown below/over the authorized signature.')
                                    ->columnSpan(1),
                                TextInput::make('certificate_signatory_title')
                                    ->label('Signatory title (optional)')
                                    ->maxLength(160)
                                    ->placeholder('e.g., Course Director')
                                    ->helperText('Optional role shown under the printed name.')
                                    ->columnSpan(1),
                            ]),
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
                                    ->default(48)
                                    ->helperText('50 = vertical center')
                                    ->columnSpan(1),
                                ColorPicker::make('certificate_config.name_color')
                                    ->label('Certificate text color')
                                    ->default('#252A2E')
                                    ->helperText('Defaults to dark charcoal for the cream certificate template.')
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
                        Grid::make(4)
                            ->visible(fn (Get $get): bool => ($get('certificate_status') ?? Course::CERTIFICATE_ENABLED) !== Course::CERTIFICATE_DISABLED)
                            ->columnSpanFull()
                            ->schema([
                                TextInput::make('certificate_config.date_x')
                                    ->label('Date X position (%)')
                                    ->numeric()
                                    ->minValue(10)
                                    ->maxValue(90)
                                    ->default(35)
                                    ->columnSpan(1),
                                TextInput::make('certificate_config.date_y')
                                    ->label('Date Y position (%)')
                                    ->numeric()
                                    ->minValue(15)
                                    ->maxValue(95)
                                    ->default(79)
                                    ->columnSpan(1),
                                TextInput::make('certificate_config.signature_x')
                                    ->label('Signature X position (%)')
                                    ->numeric()
                                    ->minValue(10)
                                    ->maxValue(90)
                                    ->default(34)
                                    ->columnSpan(1),
                                TextInput::make('certificate_config.signature_y')
                                    ->label('Signature Y position (%)')
                                    ->numeric()
                                    ->minValue(15)
                                    ->maxValue(95)
                                    ->default(84)
                                    ->columnSpan(1),
                            ]),
                        Grid::make(4)
                            ->visible(fn (Get $get): bool => ($get('certificate_status') ?? Course::CERTIFICATE_ENABLED) !== Course::CERTIFICATE_DISABLED)
                            ->columnSpanFull()
                            ->schema([
                                TextInput::make('certificate_config.code_x')
                                    ->label('Certificate ID X position (%)')
                                    ->numeric()
                                    ->minValue(10)
                                    ->maxValue(90)
                                    ->default(65)
                                    ->helperText('Over the template\'s Certificate ID label.')
                                    ->columnSpan(1),
                                TextInput::make('certificate_config.code_y')
                                    ->label('Certificate ID Y position (%)')
                                    ->numeric()
                                    ->minValue(15)
                                    ->maxValue(95)
                                    ->default(79)
                                    ->columnSpan(1),
                                TextInput::make('certificate_config.verify_x')
                                    ->label('Verify ID X position (%)')
                                    ->numeric()
                                    ->minValue(10)
                                    ->maxValue(90)
                                    ->default(84)
                                    ->helperText('Over the template\'s Verify ID label.')
                                    ->columnSpan(1),
                                TextInput::make('certificate_config.verify_y')
                                    ->label('Verify ID Y position (%)')
                                    ->numeric()
                                    ->minValue(15)
                                    ->maxValue(95)
                                    ->default(84)
                                    ->columnSpan(1),
                            ]),
                        Grid::make(4)
                            ->visible(fn (Get $get): bool => ($get('certificate_status') ?? Course::CERTIFICATE_ENABLED) !== Course::CERTIFICATE_DISABLED)
                            ->columnSpanFull()
                            ->schema([
                                Select::make('certificate_config.code_size')
                                    ->label('Bottom line text size')
                                    ->options([
                                        'sm' => 'Small',
                                        'md' => 'Medium',
                                        'lg' => 'Large',
                                        'xl' => 'Extra Large',
                                    ])
                                    ->default('md')
                                    ->helperText('Applies to the completion date, Certificate ID and Verify ID.')
                                    ->columnSpan(1),
                            ]),
                        Grid::make(4)
                            ->visible(fn (Get $get): bool => ($get('certificate_status') ?? Course::CERTIFICATE_ENABLED) !== Course::CERTIFICATE_DISABLED)
                            ->columnSpanFull()
                            ->schema([
                                Toggle::make('certificate_config.show_qr')
                                    ->label('Render verification QR code')
                                    ->default(true)
                                    ->helperText('Replaces the lower-center QR code with a live scan link to /certificate/{uuid}.')
                                    ->columnSpan(1),
                                TextInput::make('certificate_config.qr_x')
                                    ->label('QR X position (%)')
                                    ->numeric()
                                    ->minValue(10)
                                    ->maxValue(90)
                                    ->default(50)
                                    ->columnSpan(1),
                                TextInput::make('certificate_config.qr_y')
                                    ->label('QR Y position (%)')
                                    ->numeric()
                                    ->minValue(15)
                                    ->maxValue(95)
                                    ->default(81)
                                    ->columnSpan(1),
                                TextInput::make('certificate_config.qr_size')
                                    ->label('QR size (% of height)')
                                    ->numeric()
                                    ->minValue(6)
                                    ->maxValue(28)
                                    ->default(9)
                                    ->columnSpan(1),
                            ]),
                        Grid::make(3)
                            ->visible(fn (Get $get): bool => ($get('certificate_status') ?? Course::CERTIFICATE_ENABLED) !== Course::CERTIFICATE_DISABLED)
                            ->columnSpanFull()
                            ->schema([
                                Toggle::make('certificate_config.show_date')
                                    ->label('Automatically render completion date')
                                    ->default(true)
                                    ->columnSpan(1),
                                Toggle::make('certificate_config.show_code')
                                    ->label('Render Certificate ID')
                                    ->default(true)
                                    ->columnSpan(1),
                                Toggle::make('certificate_config.show_verify')
                                    ->label('Render Verify ID on certificate')
                                    ->default(false)
                                    ->columnSpan(1),
                            ]),
                        TextInput::make('certificate_config.release_price_php')
                            ->label('Certificate release price override (PHP)')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(99999)
                            ->prefix('₱')
                            ->placeholder('Platform default')
                            ->helperText('Leave blank to use the global price in Platform Settings. Set to 0 to release this course certificate for free.')
                            ->visible(fn (Get $get): bool => ($get('certificate_status') ?? Course::CERTIFICATE_ENABLED) !== Course::CERTIFICATE_DISABLED)
                            ->columnSpan(2),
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
