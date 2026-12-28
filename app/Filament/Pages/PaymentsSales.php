<?php

namespace App\Filament\Pages;

use App\Mail\PaymentInvoiceMail;
use App\Models\PaymentTransaction;
use App\Services\PolarCheckoutService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class PaymentsSales extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Billing & Revenue';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Payments & Sales';

    protected static ?string $title = 'Payments & Sales';

    protected string $view = 'filament.pages.payments-sales';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportCsv')
                ->label('Export CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->exportCsv()),
        ];
    }

    public function exportCsv(): StreamedResponse
    {
        $filename = 'lsi-payments-'.now()->timezone('Asia/Manila')->format('Y-m-d').'.csv';

        return response()->streamDownload(function (): void {
            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Invoice',
                'Date (PHT)',
                'Type',
                'Customer / Workspace',
                'Email',
                'Description',
                'Amount (PHP)',
                'Provider',
                'Reference',
                'Status',
            ]);

            PaymentTransaction::query()
                ->with(['user:id,name,email', 'workspace:id,name'])
                ->latest('paid_at')
                ->chunk(200, function ($rows) use ($handle): void {
                    foreach ($rows as $row) {
                        $customer = $row->type === PaymentTransaction::TYPE_WORKSPACE_SEATS
                            ? ($row->workspace?->name ?? $row->user?->name ?? 'Workspace')
                            : ($row->user?->name ?? $row->workspace?->name ?? '');

                        fputcsv($handle, [
                            $row->invoiceNumber(),
                            $row->paid_at?->timezone('Asia/Manila')->format('Y-m-d H:i:s') ?? '',
                            PaymentTransaction::typeLabel($row->type),
                            $customer,
                            $row->user?->email ?? '',
                            $row->description ?? '',
                            number_format(((int) $row->amount_centavos) / 100, 2, '.', ''),
                            $row->provider,
                            $row->reference,
                            ucfirst($row->status),
                        ]);
                    }
                });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array{
     *     days: list<array{date: string, shortLabel: string, totalPhp: int, count: int, heightPercent: int}>,
     *     maxDailyPhp: int,
     *     periodTotalPhp: int,
     *     periodCount: int
     * }
     */
    public function getDailyRevenueTrend(int $days = 30): array
    {
        $end = CarbonImmutable::now('Asia/Manila')->endOfDay();
        $start = $end->subDays(max(1, $days - 1))->startOfDay();

        $transactions = PaymentTransaction::query()
            ->where('status', 'paid')
            ->where('paid_at', '>=', $start->utc())
            ->where('paid_at', '<=', $end->utc())
            ->get(['paid_at', 'amount_centavos']);

        $buckets = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $start->addDays($i);
            $key = $day->format('Y-m-d');
            $buckets[$key] = [
                'date' => $key,
                'shortLabel' => $day->format('M j'),
                'centavos' => 0,
                'count' => 0,
            ];
        }

        foreach ($transactions as $tx) {
            if (! $tx->paid_at) {
                continue;
            }
            $key = $tx->paid_at->timezone('Asia/Manila')->format('Y-m-d');
            if (isset($buckets[$key])) {
                $buckets[$key]['centavos'] += (int) $tx->amount_centavos;
                $buckets[$key]['count']++;
            }
        }

        $maxDailyPhp = 0;
        $periodCentavos = 0;
        $periodCount = 0;

        foreach ($buckets as $bucket) {
            $dayPhp = (int) round($bucket['centavos'] / 100);
            if ($dayPhp > $maxDailyPhp) {
                $maxDailyPhp = $dayPhp;
            }
            $periodCentavos += $bucket['centavos'];
            $periodCount += $bucket['count'];
        }

        $result = [];
        foreach ($buckets as $bucket) {
            $dayPhp = (int) round($bucket['centavos'] / 100);
            $heightPercent = $maxDailyPhp > 0 && $dayPhp > 0
                ? max(8, (int) round(($dayPhp / $maxDailyPhp) * 100))
                : 0;

            $result[] = [
                'date' => $bucket['date'],
                'shortLabel' => $bucket['shortLabel'],
                'totalPhp' => $dayPhp,
                'count' => $bucket['count'],
                'heightPercent' => $heightPercent,
            ];
        }

        return [
            'days' => $result,
            'maxDailyPhp' => $maxDailyPhp,
            'periodTotalPhp' => (int) round($periodCentavos / 100),
            'periodCount' => $periodCount,
        ];
    }

    /**
     * @return array{
     *     totalSalesPhp: int,
     *     thisMonthSalesPhp: int,
     *     totalCount: int,
     *     courseAccessCount: int,
     *     courseAccessPhp: int,
     *     certificateCount: int,
     *     certificatePhp: int,
     *     workspaceSeatsCount: int,
     *     workspaceSeatsPhp: int
     * }
     */
    public function getSalesSummary(): array
    {
        $base = PaymentTransaction::query()->where('status', 'paid');

        $totalCentavos = (int) (clone $base)->sum('amount_centavos');
        $thisMonthCentavos = (int) (clone $base)
            ->where('paid_at', '>=', now()->startOfMonth())
            ->sum('amount_centavos');
        $totalCount = (clone $base)->count();

        $byType = (clone $base)
            ->selectRaw('type, COUNT(*) as cnt, COALESCE(SUM(amount_centavos), 0) as sum_centavos')
            ->groupBy('type')
            ->get()
            ->keyBy('type');

        $courseRow = $byType->get(PaymentTransaction::TYPE_COURSE_ACCESS);
        $certRow = $byType->get(PaymentTransaction::TYPE_CERTIFICATE_RELEASE);
        $seatRow = $byType->get(PaymentTransaction::TYPE_WORKSPACE_SEATS);

        return [
            'totalSalesPhp' => (int) round($totalCentavos / 100),
            'thisMonthSalesPhp' => (int) round($thisMonthCentavos / 100),
            'totalCount' => $totalCount,
            'courseAccessCount' => (int) ($courseRow->cnt ?? 0),
            'courseAccessPhp' => (int) round(((int) ($courseRow->sum_centavos ?? 0)) / 100),
            'certificateCount' => (int) ($certRow->cnt ?? 0),
            'certificatePhp' => (int) round(((int) ($certRow->sum_centavos ?? 0)) / 100),
            'workspaceSeatsCount' => (int) ($seatRow->cnt ?? 0),
            'workspaceSeatsPhp' => (int) round(((int) ($seatRow->sum_centavos ?? 0)) / 100),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                PaymentTransaction::query()
                    ->with(['user:id,name,email', 'workspace:id,name', 'course:id,name'])
                    ->latest('paid_at')
            )
            ->columns([
                TextColumn::make('paid_at')
                    ->label('Date (PHT)')
                    ->timezone('Asia/Manila')
                    ->dateTime('M j, Y g:i A')
                    ->sortable(),

                TextColumn::make('type')
                    ->label('Type')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => PaymentTransaction::typeLabel($state))
                    ->color(fn (string $state): string => match ($state) {
                        PaymentTransaction::TYPE_COURSE_ACCESS => 'warning',
                        PaymentTransaction::TYPE_CERTIFICATE_RELEASE => 'info',
                        PaymentTransaction::TYPE_WORKSPACE_SEATS => 'success',
                        default => 'gray',
                    }),

                TextColumn::make('customer')
                    ->label('Customer / Workspace')
                    ->state(function (PaymentTransaction $record): string {
                        if ($record->type === PaymentTransaction::TYPE_WORKSPACE_SEATS) {
                            return $record->workspace?->name ?? $record->user?->name ?? 'Workspace';
                        }

                        if ($record->user) {
                            return $record->user->name.' ('.$record->user->email.')';
                        }

                        return $record->workspace?->name ?? '—';
                    })
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->where(function (Builder $q) use ($search): void {
                            $q->whereHas('user', fn (Builder $uq) => $uq
                                ->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%"))
                                ->orWhereHas('workspace', fn (Builder $wq) => $wq
                                    ->where('name', 'like', "%{$search}%"));
                        });
                    })
                    ->wrap(),

                TextColumn::make('amount_centavos')
                    ->label('Amount')
                    ->formatStateUsing(fn ($state): string => '₱'.number_format((int) round(((int) $state) / 100)))
                    ->sortable(),

                TextColumn::make('provider')
                    ->label('Provider')
                    ->badge()
                    ->color(fn (string $state): string => str_contains(strtolower($state), 'polar') || str_contains(strtolower($state), 'stripe') ? 'primary' : 'gray'),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ucfirst($state))
                    ->color(fn (string $state): string => match ($state) {
                        'paid' => 'success',
                        'refunded' => 'danger',
                        default => 'warning',
                    }),

                TextColumn::make('invoice_number')
                    ->label('Invoice')
                    ->state(fn (PaymentTransaction $record): string => $record->invoiceNumber())
                    ->fontFamily('mono')
                    ->copyable()
                    ->copyMessage('Invoice number copied'),

                TextColumn::make('reference')
                    ->label('Reference')
                    ->fontFamily('mono')
                    ->copyable()
                    ->copyMessage('Reference copied')
                    ->searchable(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->options([
                        PaymentTransaction::TYPE_COURSE_ACCESS => 'LSI Pro',
                        PaymentTransaction::TYPE_CERTIFICATE_RELEASE => 'Certificate Release',
                        PaymentTransaction::TYPE_WORKSPACE_SEATS => 'Workspace Seats',
                    ]),

                SelectFilter::make('provider')
                    ->options(fn (): array => PaymentTransaction::query()
                        ->distinct()
                        ->orderBy('provider')
                        ->pluck('provider', 'provider')
                        ->all()),

                Filter::make('this_month')
                    ->label('This Month')
                    ->query(fn (Builder $query): Builder => $query->where('paid_at', '>=', now()->startOfMonth())),
            ])
            ->recordActions([
                Action::make('resendInvoice')
                    ->label('Resend Invoice')
                    ->icon(Heroicon::OutlinedEnvelope)
                    ->color('gray')
                    ->visible(fn (PaymentTransaction $record): bool => filled($record->user?->email))
                    ->action(function (PaymentTransaction $record): void {
                        $email = (string) $record->user?->email;
                        Mail::to($email)->queue(new PaymentInvoiceMail($record));

                        Notification::make()
                            ->title('Invoice sent')
                            ->body("Receipt emailed to {$email}.")
                            ->success()
                            ->send();
                    }),
                Action::make('refund')
                    ->label('Refund')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('danger')
                    ->visible(fn (PaymentTransaction $record): bool => $record->status === 'paid')
                    ->requiresConfirmation()
                    ->modalHeading('Refund payment & revoke access')
                    ->modalDescription('For Polar orders, this calls the Polar Refunds API and revokes the linked Pro access, certificate release, or workspace seat plan immediately.')
                    ->schema([
                        Select::make('reason')
                            ->label('Reason')
                            ->options([
                                'customer_request' => 'Customer request',
                                'duplicate' => 'Duplicate charge',
                                'fraudulent' => 'Fraudulent / unauthorized',
                                'service_disruption' => 'Service disruption',
                                'satisfaction_guarantee' => 'Satisfaction guarantee',
                                'other' => 'Other',
                            ])
                            ->default('customer_request')
                            ->required(),
                        Textarea::make('comment')
                            ->label('Internal note (optional)')
                            ->rows(2)
                            ->maxLength(500),
                    ])
                    ->action(function (PaymentTransaction $record, array $data): void {
                        try {
                            $result = app(PolarCheckoutService::class)->refundTransaction(
                                $record,
                                (string) ($data['reason'] ?? 'customer_request'),
                                filled($data['comment'] ?? null) ? (string) $data['comment'] : null,
                            );

                            Notification::make()
                                ->title($result['ok'] ? 'Refund processed' : 'Refund skipped')
                                ->body($result['message'])
                                ->color($result['ok'] ? 'success' : 'warning')
                                ->send();
                        } catch (\Throwable $exception) {
                            report($exception);

                            Notification::make()
                                ->title('Refund failed')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
            ])
            ->defaultSort('paid_at', 'desc')
            ->emptyStateHeading('No payments recorded yet')
            ->emptyStateDescription('Polar and demo checkout payments will appear here with their full references and timestamps.');
    }
}
