<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Support\PaymentPricing;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class PricingSettings extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyDollar;

    protected static string|UnitEnum|null $navigationGroup = 'Billing & Revenue';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Pricing & Trial Settings';

    protected static ?string $title = 'Pricing & Trial Settings';

    protected static ?string $slug = 'pricing-settings';

    protected string $view = 'filament.pages.pricing-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }

    public function mount(): void
    {
        $this->form->fill([
            PaymentPricing::KEY_SECTION_CERTIFICATE_PAID => PaymentPricing::sectionCertificatePaymentRequired(),
            PaymentPricing::KEY_COURSE_ACCESS_PRICE_PHP => PaymentPricing::courseAccessPricePhp(),
            PaymentPricing::KEY_CERTIFICATE_RELEASE_PRICE_PHP => PaymentPricing::certificateReleasePricePhp(),
            PaymentPricing::KEY_CERTIFICATE_WATERMARK_TEXT => PaymentPricing::watermarkText(),
            PaymentPricing::KEY_WORKSPACE_SEAT_MONTHLY_PRICE_PHP => PaymentPricing::workspaceSeatMonthlyPricePhp(),
            PaymentPricing::KEY_WORKSPACE_SEAT_SEMESTER_PRICE_PHP => PaymentPricing::workspaceSeatSemesterPricePhp(),
            PaymentPricing::KEY_WORKSPACE_DISCOUNT_3M_PERCENT => PaymentPricing::workspaceDiscount3mPercent(),
            PaymentPricing::KEY_WORKSPACE_DISCOUNT_6M_PERCENT => PaymentPricing::workspaceDiscount6mPercent(),
            PaymentPricing::KEY_WORKSPACE_DISCOUNT_12M_PERCENT => PaymentPricing::workspaceDiscount12mPercent(),
            PaymentPricing::KEY_WORKSPACE_TRIAL_DAYS => PaymentPricing::workspaceTrialDays(),
            PaymentPricing::KEY_WORKSPACE_TRIAL_MAX_STUDENTS => PaymentPricing::workspaceTrialMaxStudents(),
        ]);
    }

    public function form(Schema $form): Schema
    {
        return $form
            ->statePath('data')
            ->schema([
                Section::make('Student Pricing & Certificates')
                    ->description('Control Student Lifetime Pro pricing, section certificate release fees, and unpaid preview watermarks.')
                    ->schema([
                        Toggle::make(PaymentPricing::KEY_SECTION_CERTIFICATE_PAID)
                            ->label('Require payment to release section student certificates')
                            ->helperText('When enabled, students who joined a class section see a watermarked preview until they pay to release and download their certificate. LSI Pro learners always receive certificates free.'),

                        Grid::make(3)
                            ->schema([
                                TextInput::make(PaymentPricing::KEY_COURSE_ACCESS_PRICE_PHP)
                                    ->label('Student Lifetime Pro (PHP)')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(1)
                                    ->maxValue(99999)
                                    ->prefix('₱')
                                    ->required()
                                    ->helperText('One-time price for learners to unlock Modules 2+ across all courses.'),

                                TextInput::make(PaymentPricing::KEY_CERTIFICATE_RELEASE_PRICE_PHP)
                                    ->label('Certificate Release Fee (PHP)')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(0)
                                    ->maxValue(99999)
                                    ->prefix('₱')
                                    ->required()
                                    ->helperText('Default one-time fee per certificate for section students.'),

                                TextInput::make(PaymentPricing::KEY_CERTIFICATE_WATERMARK_TEXT)
                                    ->label('Preview Watermark Text')
                                    ->maxLength(40)
                                    ->required()
                                    ->placeholder('KOAMISHIN')
                                    ->helperText('Tiled diagonally across unpaid certificate previews.'),
                            ]),
                    ]),

                Section::make('Workspace Per-Seat Pricing & Multi-Month Discounts')
                    ->description('Set the base monthly per-seat rate and automatic discount percentages shown on the Workspace Billing slider and Welcome page.')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                TextInput::make(PaymentPricing::KEY_WORKSPACE_SEAT_MONTHLY_PRICE_PHP)
                                    ->label('Workspace Seat — Monthly Base Rate (PHP)')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(1)
                                    ->maxValue(99999)
                                    ->prefix('₱')
                                    ->required()
                                    ->helperText('Base monthly rate per seat used across the 1–12 month billing slider.'),

                                TextInput::make(PaymentPricing::KEY_WORKSPACE_SEAT_SEMESTER_PRICE_PHP)
                                    ->label('Workspace Seat — Semester Display Rate (PHP)')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(1)
                                    ->maxValue(99999)
                                    ->prefix('₱')
                                    ->required()
                                    ->helperText('Semester reference rate shown on the Welcome page pricing toggle.'),
                            ]),

                        Grid::make(3)
                            ->schema([
                                TextInput::make(PaymentPricing::KEY_WORKSPACE_DISCOUNT_3M_PERCENT)
                                    ->label('3–5 Months Discount (%)')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(0)
                                    ->maxValue(80)
                                    ->suffix('%')
                                    ->required()
                                    ->helperText('Applied when a workspace selects 3 to 5 months.'),

                                TextInput::make(PaymentPricing::KEY_WORKSPACE_DISCOUNT_6M_PERCENT)
                                    ->label('6–11 Months Discount (%)')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(0)
                                    ->maxValue(80)
                                    ->suffix('%')
                                    ->required()
                                    ->helperText('Applied when a workspace selects 6 to 11 months.'),

                                TextInput::make(PaymentPricing::KEY_WORKSPACE_DISCOUNT_12M_PERCENT)
                                    ->label('12 Months Discount (%)')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(0)
                                    ->maxValue(80)
                                    ->suffix('%')
                                    ->required()
                                    ->helperText('Applied when a workspace selects 12 months.'),
                            ]),
                    ]),

                Section::make('Educator Free Trial Controls')
                    ->description('Configure the free trial duration and maximum students allowed before a newly onboarded school workspace needs to activate a paid plan.')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                TextInput::make(PaymentPricing::KEY_WORKSPACE_TRIAL_DAYS)
                                    ->label('Workspace Free Trial Duration (Days)')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(1)
                                    ->maxValue(90)
                                    ->required()
                                    ->helperText('Number of free trial days granted to newly onboarded educator workspaces.'),

                                TextInput::make(PaymentPricing::KEY_WORKSPACE_TRIAL_MAX_STUDENTS)
                                    ->label('Workspace Trial Max Students')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(5)
                                    ->maxValue(500)
                                    ->required()
                                    ->helperText('Maximum students allowed to join sections while a workspace is on its free trial.'),
                            ]),
                    ]),
            ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        Setting::setGlobal(
            PaymentPricing::KEY_SECTION_CERTIFICATE_PAID,
            ($data[PaymentPricing::KEY_SECTION_CERTIFICATE_PAID] ?? true) ? '1' : '0',
        );
        Setting::setGlobal(
            PaymentPricing::KEY_COURSE_ACCESS_PRICE_PHP,
            (string) max(1, (int) ($data[PaymentPricing::KEY_COURSE_ACCESS_PRICE_PHP] ?? PaymentPricing::DEFAULT_COURSE_ACCESS_PRICE_PHP)),
        );
        Setting::setGlobal(
            PaymentPricing::KEY_CERTIFICATE_RELEASE_PRICE_PHP,
            (string) max(0, (int) ($data[PaymentPricing::KEY_CERTIFICATE_RELEASE_PRICE_PHP] ?? PaymentPricing::DEFAULT_CERTIFICATE_RELEASE_PRICE_PHP)),
        );
        $watermarkText = trim((string) ($data[PaymentPricing::KEY_CERTIFICATE_WATERMARK_TEXT] ?? 'KOAMISHIN'));
        Setting::setGlobal(
            PaymentPricing::KEY_CERTIFICATE_WATERMARK_TEXT,
            $watermarkText !== '' ? mb_substr($watermarkText, 0, 40) : 'KOAMISHIN',
        );
        Setting::setGlobal(
            PaymentPricing::KEY_WORKSPACE_SEAT_MONTHLY_PRICE_PHP,
            (string) max(1, (int) ($data[PaymentPricing::KEY_WORKSPACE_SEAT_MONTHLY_PRICE_PHP] ?? PaymentPricing::DEFAULT_WORKSPACE_SEAT_MONTHLY_PRICE_PHP)),
        );
        Setting::setGlobal(
            PaymentPricing::KEY_WORKSPACE_SEAT_SEMESTER_PRICE_PHP,
            (string) max(1, (int) ($data[PaymentPricing::KEY_WORKSPACE_SEAT_SEMESTER_PRICE_PHP] ?? PaymentPricing::DEFAULT_WORKSPACE_SEAT_SEMESTER_PRICE_PHP)),
        );
        Setting::setGlobal(
            PaymentPricing::KEY_WORKSPACE_DISCOUNT_3M_PERCENT,
            (string) max(0, min(80, (int) ($data[PaymentPricing::KEY_WORKSPACE_DISCOUNT_3M_PERCENT] ?? PaymentPricing::DEFAULT_WORKSPACE_DISCOUNT_3M_PERCENT))),
        );
        Setting::setGlobal(
            PaymentPricing::KEY_WORKSPACE_DISCOUNT_6M_PERCENT,
            (string) max(0, min(80, (int) ($data[PaymentPricing::KEY_WORKSPACE_DISCOUNT_6M_PERCENT] ?? PaymentPricing::DEFAULT_WORKSPACE_DISCOUNT_6M_PERCENT))),
        );
        Setting::setGlobal(
            PaymentPricing::KEY_WORKSPACE_DISCOUNT_12M_PERCENT,
            (string) max(0, min(80, (int) ($data[PaymentPricing::KEY_WORKSPACE_DISCOUNT_12M_PERCENT] ?? PaymentPricing::DEFAULT_WORKSPACE_DISCOUNT_12M_PERCENT))),
        );
        Setting::setGlobal(
            PaymentPricing::KEY_WORKSPACE_TRIAL_DAYS,
            (string) max(1, min(90, (int) ($data[PaymentPricing::KEY_WORKSPACE_TRIAL_DAYS] ?? PaymentPricing::DEFAULT_WORKSPACE_TRIAL_DAYS))),
        );
        Setting::setGlobal(
            PaymentPricing::KEY_WORKSPACE_TRIAL_MAX_STUDENTS,
            (string) max(5, min(500, (int) ($data[PaymentPricing::KEY_WORKSPACE_TRIAL_MAX_STUDENTS] ?? PaymentPricing::DEFAULT_WORKSPACE_TRIAL_MAX_STUDENTS))),
        );

        Setting::flushAllCaches();

        Notification::make()
            ->title('Pricing & trial settings saved')
            ->body('Updated rates apply immediately across the Welcome page, Student Checkout, and Workspace Billing.')
            ->success()
            ->send();
    }

    protected function getFormActions(): array
    {
        return [
            Action::make('save')
                ->label('Save Settings')
                ->submit('save'),
        ];
    }
}
