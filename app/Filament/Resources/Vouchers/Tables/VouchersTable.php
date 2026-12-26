<?php

namespace App\Filament\Resources\Vouchers\Tables;

use App\Models\Voucher;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class VouchersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label('Code')
                    ->fontFamily('mono')
                    ->weight('bold')
                    ->copyable()
                    ->copyMessage('Voucher code copied')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('name')
                    ->label('Label')
                    ->placeholder('—')
                    ->searchable()
                    ->wrap(),

                TextColumn::make('discount')
                    ->label('Discount')
                    ->badge()
                    ->state(fn (Voucher $record): string => $record->discountLabel())
                    ->color(fn (Voucher $record): string => $record->discount_type === Voucher::DISCOUNT_FREE ? 'success' : 'info'),

                TextColumn::make('applies_to')
                    ->label('Applies To')
                    ->badge()
                    ->formatStateUsing(fn (Voucher $record): string => $record->appliesToLabel())
                    ->color('gray'),

                TextColumn::make('uses_count')
                    ->label('Redemptions')
                    ->state(fn (Voucher $record): string => $record->uses_count.' / '.($record->max_uses ?? '∞'))
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (Voucher $record): string => $record->statusLabel())
                    ->color(fn (Voucher $record): string => $record->statusColor()),

                TextColumn::make('expires_at')
                    ->label('Expires (PHT)')
                    ->timezone('Asia/Manila')
                    ->dateTime('M j, Y g:i A')
                    ->placeholder('No expiry')
                    ->sortable(),

                TextColumn::make('created_at')
                    ->label('Created')
                    ->timezone('Asia/Manila')
                    ->dateTime('M j, Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('discount_type')
                    ->label('Discount Type')
                    ->options([
                        Voucher::DISCOUNT_FREE => '100% Free',
                        Voucher::DISCOUNT_PERCENT => 'Percentage Off',
                        Voucher::DISCOUNT_FIXED => 'Fixed Amount Off',
                    ]),
                SelectFilter::make('applies_to')
                    ->label('Applies To')
                    ->options([
                        Voucher::APPLIES_ALL => 'All Checkouts',
                        Voucher::APPLIES_COURSE_ACCESS => 'LSI Pro Lifetime',
                        Voucher::APPLIES_CERTIFICATE_RELEASE => 'Certificate Release',
                    ]),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label('Redemptions')
                    ->icon(Heroicon::OutlinedUsers),
                EditAction::make(),
                Action::make('closeCode')
                    ->label('Close Code')
                    ->icon(Heroicon::OutlinedLockClosed)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Close voucher code?')
                    ->modalDescription('Learners will immediately be blocked from redeeming this code until you reopen it.')
                    ->visible(fn (Voucher $record): bool => $record->is_active && $record->closed_at === null)
                    ->action(function (Voucher $record): void {
                        $record->forceFill([
                            'is_active' => false,
                            'closed_at' => now(),
                        ])->save();

                        Notification::make()
                            ->title('Voucher closed')
                            ->body("{$record->code} is now closed and can no longer be redeemed.")
                            ->warning()
                            ->send();
                    }),
                Action::make('reopenCode')
                    ->label('Reopen')
                    ->icon(Heroicon::OutlinedLockOpen)
                    ->color('success')
                    ->visible(fn (Voucher $record): bool => ! $record->is_active || $record->closed_at !== null)
                    ->action(function (Voucher $record): void {
                        $record->forceFill([
                            'is_active' => true,
                            'closed_at' => null,
                        ])->save();

                        Notification::make()
                            ->title('Voucher reopened')
                            ->body("{$record->code} is active again.")
                            ->success()
                            ->send();
                    }),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('No voucher codes yet')
            ->emptyStateDescription('Generate scholarship or promo codes to let students unlock LSI Pro or certificates at a discount.');
    }
}
