<?php

namespace App\Filament\Resources\StudyDeckCategories\Pages;

use App\Filament\Resources\StudyDeckCategories\StudyDeckCategoryResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditStudyDeckCategory extends EditRecord
{
    protected static string $resource = StudyDeckCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
