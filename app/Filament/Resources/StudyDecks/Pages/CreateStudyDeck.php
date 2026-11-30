<?php

namespace App\Filament\Resources\StudyDecks\Pages;

use App\Filament\Resources\StudyDecks\StudyDeckResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStudyDeck extends CreateRecord
{
    protected static string $resource = StudyDeckResource::class;

    /** Land on the deck so the admin can add cards straight away. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
