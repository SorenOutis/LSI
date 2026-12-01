<?php

namespace App\Filament\Resources\StudyDecks\RelationManagers;

use App\Enums\StudyCardType;
use App\Models\StudyCard;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CardsRelationManager extends RelationManager
{
    protected static string $relationship = 'cards';

    protected static ?string $title = 'Cards';

    protected static ?string $recordTitleAttribute = 'front';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('type')
                    ->options(StudyCardType::class)
                    ->required()
                    ->default(StudyCardType::Basic->value),
                TextInput::make('position')
                    ->numeric()
                    ->default(0)
                    ->helperText('Manual ordering inside the deck.'),
                Textarea::make('front')
                    ->label('Front / prompt')
                    ->rows(2)
                    ->required()
                    ->helperText('Cloze cards use {{c1::answer}} or {{c1::answer::hint}}. The blank is hidden until reveal.')
                    ->columnSpanFull(),
                Textarea::make('back')
                    ->label('Back / answer')
                    ->rows(2)
                    ->columnSpanFull(),
                Textarea::make('explanation')
                    ->rows(2)
                    ->helperText('Shown after the card is answered.')
                    ->columnSpanFull(),
                Repeater::make('options')
                    ->label('Answer options')
                    ->helperText('Used by multiple-choice and true / false cards. True / false cards without options fall back to a True / False pair.')
                    ->defaultItems(0)
                    ->columns(2)
                    ->schema([
                        TextInput::make('text'),
                        Toggle::make('is_correct')
                            ->label('Correct'),
                    ])
                    ->columnSpanFull(),
                TextInput::make('answer_text')
                    ->label('Accepted answer')
                    ->maxLength(255)
                    ->helperText('Used for identification and true / false cards.'),
                TagsInput::make('tags')
                    ->helperText('Optional topics for filtering and analytics.'),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->reorderable('position')
            ->columns([
                TextColumn::make('front')
                    ->label('Prompt')
                    ->formatStateUsing(fn (StudyCard $record): string => $record->promptText())
                    ->limit(70)
                    ->searchable(),
                TextColumn::make('type')
                    ->badge(),
                TextColumn::make('updated_at')
                    ->since()
                    ->sortable(),
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make()->iconButton(),
                DeleteAction::make()->iconButton(),
            ]);
    }
}
