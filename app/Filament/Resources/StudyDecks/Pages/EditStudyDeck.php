<?php

namespace App\Filament\Resources\StudyDecks\Pages;

use App\Filament\Resources\StudyDecks\StudyDeckResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditStudyDeck extends EditRecord
{
    protected static string $resource = StudyDeckResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
