<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Support\AdPolicy;
use BackedEnum;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Artisan;
use Throwable;
use UnitEnum;

class AdsenseSettings extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    private const ATTESTATION_MAX_AGE_DAYS = 90;

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return (bool) $user?->isSuperAdmin();
    }

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 6;

    protected static ?string $title = 'AdSense';

    protected static ?string $navigationLabel = 'AdSense';

    protected static ?string $slug = 'adsense';

    protected string $view = 'filament.pages.adsense-settings';

    public ?array $data = [];

    public string $checkOutput = '';

    public bool $checkPassed = false;

    public function mount(): void
    {
        $this->form->fill([
            'kill_switch' => AdPolicy::killSwitchEngaged(),
            'cmp_verified_at' => $this->attestationDate('adsense.cmp_verified_at'),
            'teen_treatment_verified_at' => $this->attestationDate('adsense.teen_treatment_verified_at'),
        ]);
    }

    public function getSubheading(): ?string
    {
        return 'Ads load only on the allowlisted public pages below. The environment switch always wins, so this screen reports the effective state and lets a super admin pause ads without changing config.';
    }

    public function form(Schema $form): Schema
    {
        return $form
            ->schema([
                Section::make('Emergency controls')
                    ->description('The database kill switch applies to every workspace immediately. ADSENSE_ENABLED=false always wins, so this switch can only pause ads, never enable them.')
                    ->schema([
                        Toggle::make('kill_switch')
                            ->label('Pause all AdSense loading')
                            ->helperText('When engaged, every ad-eligible page stops emitting the AdSense loader on the next request.'),
                    ]),

                Section::make('Policy attestations')
                    ->description('Record when the dashboard-side policy work was last verified. Dates older than 90 days are flagged as stale.')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                DatePicker::make('cmp_verified_at')
                                    ->label('Google CMP verified')
                                    ->helperText('Certified CMP is live for EEA, UK, and Switzerland.')
                                    ->maxDate(today())
                                    ->native(false)
                                    ->displayFormat('M j, Y'),

                                DatePicker::make('teen_treatment_verified_at')
                                    ->label('Teen treatment verified')
                                    ->helperText('AdSense teen (TFAT) treatment matches the student audience.')
                                    ->maxDate(today())
                                    ->native(false)
                                    ->displayFormat('M j, Y'),
                            ]),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->form->validate();

        $data = $this->form->getState();

        Setting::setGlobal('adsense.kill_switch', (bool) ($data['kill_switch'] ?? false));
        Setting::setGlobal('adsense.cmp_verified_at', $this->normalizeDate($data['cmp_verified_at'] ?? null));
        Setting::setGlobal('adsense.teen_treatment_verified_at', $this->normalizeDate($data['teen_treatment_verified_at'] ?? null));

        Notification::make()
            ->title('AdSense settings saved')
            ->success()
            ->send();
    }

    public function runCheck(): void
    {
        abort_unless(static::canAccess(), 403);

        try {
            $exitCode = Artisan::call('adsense:check');
            $output = trim(Artisan::output());
        } catch (Throwable $exception) {
            $exitCode = 1;
            $output = $exception->getMessage();
        }

        $this->checkOutput = $output;
        $this->checkPassed = $exitCode === 0;

        $notification = Notification::make()
            ->title($this->checkPassed ? 'AdSense check passed' : 'AdSense check failed')
            ->body($this->checkPassed ? 'The configuration check exited without errors.' : 'Review the output below.');

        if ($this->checkPassed) {
            $notification->success();
        } else {
            $notification->danger();
        }

        $notification->send();
    }

    /**
     * @return array<string, array{label: string, value: string, badge: string, color: string, full?: bool}>
     */
    public function statusRows(): array
    {
        $environmentEnabled = (bool) config('adsense.enabled', false);
        $configuredClient = AdPolicy::configuredClient();
        $client = AdPolicy::client();
        $effective = AdPolicy::enabled();
        $killSwitch = AdPolicy::killSwitchEngaged();
        $adsTxtPresent = AdPolicy::adsTxtPresent();
        $adsTxtMatches = AdPolicy::adsTxtMatches();
        $slot = trim((string) config('adsense.slot', ''));

        return [
            'effective' => [
                'label' => 'Effective state',
                'value' => $effective ? 'Ad loader can emit' : 'Ad loader is suppressed',
                'badge' => $effective ? 'On' : 'Off',
                'color' => $effective ? 'success' : 'gray',
            ],
            'environment' => [
                'label' => 'Environment switch (ADSENSE_ENABLED)',
                'value' => $environmentEnabled ? 'Enabled' : 'Disabled',
                'badge' => $environmentEnabled ? 'On' : 'Off',
                'color' => $environmentEnabled ? 'success' : 'gray',
            ],
            'kill_switch' => [
                'label' => 'Database kill switch',
                'value' => $killSwitch ? 'Engaged; ads are paused' : 'Off',
                'badge' => $killSwitch ? 'Engaged' : 'Off',
                'color' => $killSwitch ? 'danger' : 'success',
            ],
            'client' => [
                'label' => 'Publisher ID',
                'value' => $configuredClient === '' ? 'Not set' : AdPolicy::maskedClient(),
                'badge' => $client === '' ? 'Invalid' : 'Valid',
                'color' => $client === '' ? 'danger' : 'success',
            ],
            'ads_txt' => [
                'label' => 'public/ads.txt',
                'value' => $adsTxtPresent ? 'Present' : 'Missing',
                'badge' => $adsTxtPresent ? 'OK' : 'Missing',
                'color' => $adsTxtPresent ? 'success' : 'danger',
            ],
            'ads_txt_match' => [
                'label' => 'ads.txt record',
                'value' => $adsTxtMatches ? 'Contains this publisher' : 'No matching record',
                'badge' => $adsTxtMatches ? 'Match' : 'Mismatch',
                'color' => $adsTxtMatches ? 'success' : 'danger',
            ],
            'slot' => [
                'label' => 'Ad slot (ADSENSE_SLOT_ID)',
                'value' => $slot === '' ? 'Not set' : $slot,
                'badge' => $slot === '' ? 'Missing' : 'Set',
                'color' => $slot === '' ? 'warning' : 'success',
            ],
            'cmp' => $this->attestationStatus('adsense.cmp_verified_at', 'Google CMP verified'),
            'teen' => $this->attestationStatus('adsense.teen_treatment_verified_at', 'Teen treatment verified'),
            'paths' => [
                'label' => 'Ad-eligible paths (read-only)',
                'value' => implode(', ', AdPolicy::ALLOWED_PATHS),
                'badge' => 'Read-only',
                'color' => 'gray',
                'full' => true,
            ],
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('runCheck')
                ->label('Run check')
                ->icon('heroicon-o-play')
                ->action(fn () => $this->runCheck()),
            Action::make('openAdsense')
                ->label('Open AdSense')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->url('https://adsense.google.com/')
                ->openUrlInNewTab(),
        ];
    }

    /**
     * @return array{label: string, value: string, badge: string, color: string}
     */
    private function attestationStatus(string $key, string $label): array
    {
        try {
            $raw = Setting::getGlobal($key);
        } catch (Throwable) {
            return [
                'label' => $label,
                'value' => 'Settings unavailable',
                'badge' => 'Check',
                'color' => 'danger',
            ];
        }

        if (! is_string($raw) || trim($raw) === '') {
            return [
                'label' => $label,
                'value' => 'Not recorded',
                'badge' => 'Missing',
                'color' => 'warning',
            ];
        }

        try {
            $date = CarbonImmutable::parse($raw);
        } catch (Throwable) {
            return [
                'label' => $label,
                'value' => 'Unreadable date',
                'badge' => 'Check',
                'color' => 'danger',
            ];
        }

        $isStale = $date->lt(now()->subDays(self::ATTESTATION_MAX_AGE_DAYS));

        return [
            'label' => $label,
            'value' => $date->format('M j, Y'),
            'badge' => $isStale ? 'Stale' : 'Current',
            'color' => $isStale ? 'warning' : 'success',
        ];
    }

    private function attestationDate(string $key): ?string
    {
        try {
            $raw = Setting::getGlobal($key);
        } catch (Throwable) {
            return null;
        }

        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($raw)->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }

    private function normalizeDate(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return trim((string) $value);
    }
}
