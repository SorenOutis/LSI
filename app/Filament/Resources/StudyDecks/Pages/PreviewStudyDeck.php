<?php

namespace App\Filament\Resources\StudyDecks\Pages;

use App\Filament\Resources\StudyDecks\StudyDeckResource;
use App\Models\StudyDeck;
use Filament\Resources\Pages\Page;

class PreviewStudyDeck extends Page
{
    protected static string $resource = StudyDeckResource::class;

    protected string $view = 'filament.study-decks.preview';

    public StudyDeck $deck;

    public function mount(string $record): void
    {
        $this->deck = StudyDeck::query()
            ->with(['cards' => fn ($query) => $query->orderBy('position')->orderBy('id')])
            ->findOrFail($record);
    }

    public function getTitle(): string
    {
        return 'Preview: '.$this->deck->title;
    }
}
