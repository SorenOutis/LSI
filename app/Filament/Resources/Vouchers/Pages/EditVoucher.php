<?php

namespace App\Filament\Resources\Vouchers\Pages;

use App\Filament\Resources\Vouchers\VoucherResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditVoucher extends EditRecord
{
    protected static string $resource = VoucherResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $isActive = (bool) ($data['is_active'] ?? true);
        if (! $isActive && $this->record->closed_at === null) {
            $data['closed_at'] = now();
        } elseif ($isActive) {
            $data['closed_at'] = null;
        }

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make()->label('Redemptions'),
            DeleteAction::make(),
        ];
    }
}
