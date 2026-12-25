<?php

namespace App\Filament\Resources\CourseCertificates\Pages;

use App\Filament\Resources\CourseCertificates\CourseCertificateResource;
use Carbon\CarbonImmutable;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Str;

class EditCourseCertificate extends EditRecord
{
    protected static string $resource = CourseCertificateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['release_without_payment'] = $this->record->isReleasedFor($this->record->user);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $releaseFree = (bool) ($data['release_without_payment'] ?? false);
        unset($data['release_without_payment']);

        $meta = is_array($data['meta'] ?? null) ? $data['meta'] : (is_array($this->record->meta) ? $this->record->meta : []);
        $meta['require_payment'] = ! $releaseFree;
        $data['meta'] = $meta;

        if ($releaseFree) {
            if ($this->record->paid_at === null) {
                $data['paid_at'] = CarbonImmutable::now();
                $data['payment_reference'] = 'ADMIN-WAIVED-'.strtoupper(Str::random(6));
                $data['payment_amount_centavos'] = 0;
            }
        } else {
            $data['paid_at'] = null;
            $data['payment_reference'] = null;
            $data['payment_amount_centavos'] = null;
        }

        return $data;
    }
}
