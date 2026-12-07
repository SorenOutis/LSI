<?php

namespace App\Filament\Resources\CourseCertificates\Pages;

use App\Filament\Resources\CourseCertificates\CourseCertificateResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCourseCertificate extends EditRecord
{
    protected static string $resource = CourseCertificateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
