<?php

namespace App\Filament\Resources\StudyDecks\Pages;

use App\Filament\Resources\StudyDecks\Actions\BuildDeckFromExamAction;
use App\Filament\Resources\StudyDecks\Actions\GenerateAiDeckAction;
use App\Filament\Resources\StudyDecks\StudyDeckResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStudyDecks extends ListRecords
{
    protected static string $resource = StudyDeckResource::class;

    protected function getHeaderActions(): array
    {
        return [
            GenerateAiDeckAction::make('generateAiDeck'),
            BuildDeckFromExamAction::make('buildFromExam'),
            CreateAction::make(),
        ];
    }

    public function getSubheading(): ?string
    {
        return 'Build flashcard decks for spaced review. Publish a deck once its cards are ready.';
    }
}
