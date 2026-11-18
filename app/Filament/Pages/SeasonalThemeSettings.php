<?php

namespace App\Filament\Pages;

use App\Support\SeasonalTheme;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;

class SeasonalThemeSettings extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return (bool) $user?->isSuperAdmin();
    }

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-sparkles';

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 4;

    protected static ?string $title = 'Seasonal Theme';

    protected static ?string $navigationLabel = 'Seasonal Theme';

    protected string $view = 'filament.pages.seasonal-theme-settings';

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(SeasonalTheme::formState());
    }

    public function form(Schema $form): Schema
    {
        return $form
            ->schema([
                Section::make('Christmas Theme')
                    ->description('Enable festive accents, winter colors, and optional snowfall on the student dashboard. Students can still opt out of visual effects in Appearance settings.')
                    ->schema([
                        Toggle::make('christmas_theme_enabled')
                            ->label('Enable Christmas theme')
                            ->helperText('Master switch for the seasonal theme. When an optional date range is set below, the theme only appears within those dates.')
                            ->live(),

                        Toggle::make('christmas_snow_enabled')
                            ->label('Enable falling snow')
                            ->helperText('Displays a lightweight snowfall overlay (automatically disabled during exams and for reduced-motion / low-end devices).')
                            ->visible(fn ($get) => (bool) $get('christmas_theme_enabled')),

                        TextInput::make('christmas_greeting')
                            ->label('Seasonal greeting')
                            ->placeholder(SeasonalTheme::DEFAULT_GREETING)
                            ->maxLength(80)
                            ->visible(fn ($get) => (bool) $get('christmas_theme_enabled'))
                            ->columnSpanFull(),

                        Grid::make(2)
                            ->schema([
                                DatePicker::make('christmas_start_date')
                                    ->label('Start date (optional)')
                                    ->helperText('Leave blank to activate immediately.')
                                    ->native(false)
                                    ->displayFormat('M j, Y')
                                    ->columnSpan(1),

                                DatePicker::make('christmas_end_date')
                                    ->label('End date (optional)')
                                    ->helperText('Leave blank for no automatic end date.')
                                    ->native(false)
                                    ->displayFormat('M j, Y')
                                    ->afterOrEqual('christmas_start_date')
                                    ->columnSpan(1),
                            ])
                            ->visible(fn ($get) => (bool) $get('christmas_theme_enabled'))
                            ->columnSpanFull(),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $data = $this->form->getState();

        SeasonalTheme::save($data);

        Notification::make()
            ->title('Seasonal theme settings saved')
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
