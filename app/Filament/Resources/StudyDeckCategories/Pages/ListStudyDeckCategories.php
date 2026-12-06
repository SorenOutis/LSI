<?php

namespace App\Filament\Resources\StudyDeckCategories\Pages;

use App\Filament\Resources\StudyDeckCategories\StudyDeckCategoryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStudyDeckCategories extends ListRecords
{
    protected static string $resource = StudyDeckCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    public function getSubheading(): ?string
    {
        return 'Group study decks so students can pick the topics they want to learn.';
    }
}
