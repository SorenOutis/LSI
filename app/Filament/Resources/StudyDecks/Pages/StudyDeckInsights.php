<?php

namespace App\Filament\Resources\StudyDecks\Pages;

use App\Filament\Resources\StudyDecks\StudyDeckResource;
use App\Models\StudyDeck;
use App\Study\StudyDeckAnalytics;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;

class StudyDeckInsights extends Page
{
    protected static string $resource = StudyDeckResource::class;

    protected string $view = 'filament.study-decks.insights';

    public StudyDeck $deck;

    /** @var array<string, mixed> */
    public array $analytics = [];

    public function mount(string $record): void
    {
        $this->deck = StudyDeck::query()->findOrFail($record);
        $this->analytics = app(StudyDeckAnalytics::class)->forDeck($this->deck);
    }

    public function getTitle(): string
    {
        return 'Insights: '.$this->deck->title;
    }

    public function getBreadcrumb(): string
    {
        return 'Insights';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('edit')
                ->label('Edit deck')
                ->icon('heroicon-o-pencil-square')
                ->color('gray')
                ->url(fn (): string => StudyDeckResource::getUrl('edit', ['record' => $this->deck])),
            Action::make('preview')
                ->label('Preview as student')
                ->icon('heroicon-o-eye')
                ->color('gray')
                ->url(fn (): string => StudyDeckResource::getUrl('preview', ['record' => $this->deck]))
                ->openUrlInNewTab(),
        ];
    }
}
