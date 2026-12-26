<?php

namespace App\Filament\Resources\Vouchers\Pages;

use App\Filament\Resources\Vouchers\VoucherResource;
use App\Models\Voucher;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewVoucher extends ViewRecord
{
    protected static string $resource = VoucherResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('closeCode')
                ->label('Close Code')
                ->icon(Heroicon::OutlinedLockClosed)
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn (Voucher $record): bool => $record->is_active && $record->closed_at === null)
                ->action(function (Voucher $record): void {
                    $record->forceFill(['is_active' => false, 'closed_at' => now()])->save();

                    Notification::make()
                        ->title('Voucher closed')
                        ->body("{$record->code} can no longer be redeemed.")
                        ->warning()
                        ->send();
                }),
            Action::make('reopenCode')
                ->label('Reopen Code')
                ->icon(Heroicon::OutlinedLockOpen)
                ->color('success')
                ->visible(fn (Voucher $record): bool => ! $record->is_active || $record->closed_at !== null)
                ->action(function (Voucher $record): void {
                    $record->forceFill(['is_active' => true, 'closed_at' => null])->save();

                    Notification::make()
                        ->title('Voucher reopened')
                        ->body("{$record->code} is active again.")
                        ->success()
                        ->send();
                }),
            EditAction::make(),
        ];
    }
}
