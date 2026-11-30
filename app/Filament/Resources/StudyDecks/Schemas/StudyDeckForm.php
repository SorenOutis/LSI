<?php

namespace App\Filament\Resources\StudyDecks\Schemas;

use App\Enums\StudyDeckStatus;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class StudyDeckForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Deck details')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('title')
                            ->required()
                            ->maxLength(160)
                            ->columnSpanFull(),
                        Textarea::make('description')
                            ->rows(3)
                            ->columnSpanFull(),
                        Select::make('sections')
                            ->relationship('sections', 'name')
                            ->label('Visible to sections')
                            ->multiple()
                            ->preload()
                            ->searchable()
                            ->helperText('Students in these sections can study the deck. Leave empty to keep it authoring-only.')
                            ->columnSpanFull(),
                    ]),
                Section::make('Study settings')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('status')
                            ->options(StudyDeckStatus::class)
                            ->required()
                            ->default(StudyDeckStatus::Draft->value),
                        TextInput::make('new_cards_per_day')
                            ->label('New cards / day')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(200)
                            ->required()
                            ->default(20),
                        TextInput::make('reviews_per_day')
                            ->label('Reviews / day')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(500)
                            ->required()
                            ->default(100),
                    ]),
            ]);
    }
}
