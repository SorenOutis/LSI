<?php

namespace App\Filament\Resources\StudyDecks\Schemas;

use App\Enums\StudyDeckStatus;
use App\Models\StudyDeck;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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
                        TextInput::make('subject')
                            ->label('Subject')
                            ->maxLength(80)
                            ->placeholder('Biology, Algebra, Law…')
                            ->helperText('Optional grouping shown on the student hub.')
                            ->columnSpanFull(),
                        Select::make('sections')
                            ->relationship('sections', 'name')
                            ->label('Visible to sections')
                            ->multiple()
                            ->preload()
                            ->searchable()
                            ->helperText('Students in these sections can study the deck. Leave empty to make it available to every student in this workspace.')
                            ->columnSpanFull(),
                        Select::make('source_lesson_id')
                            ->relationship('sourceLesson', 'title')
                            ->label('Linked lesson')
                            ->searchable()
                            ->preload()
                            ->placeholder('None')
                            ->helperText('Optional lesson students can open from this deck.'),
                        Select::make('source_material_id')
                            ->relationship('sourceMaterial', 'title')
                            ->label('Linked library material')
                            ->searchable()
                            ->preload()
                            ->placeholder('None')
                            ->helperText('Optional library material linked to this deck.'),
                    ]),
                Section::make('Study settings')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('status')
                            ->options(StudyDeckStatus::class)
                            ->required()
                            ->default(StudyDeckStatus::Draft->value)
                            ->rule(fn (?StudyDeck $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                                if ($value !== StudyDeckStatus::Published->value || $record?->cards()->exists()) {
                                    return;
                                }

                                $fail('Add at least one card before publishing this deck.');
                            }),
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
                        Toggle::make('explain_with_echo')
                            ->label('Explain with Echo')
                            ->default(true)
                            ->helperText('Shows an "Explain with Echo" button on review cards and practice results. The explanation opens inline on the same page instead of sending students to Chats. Turn it off to keep this deck self-contained.')
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
