<?php

namespace App\Filament\Resources\CourseCertificates\Pages;

use App\Filament\Resources\CourseCertificates\CourseCertificateResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCourseCertificates extends ListRecords
{
    protected static string $resource = CourseCertificateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Issue Certificate'),
        ];
    }
}
