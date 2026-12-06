<?php

namespace App\Filament\Resources\StudyDecks\RelationManagers;

use App\Enums\StudyCardType;
use App\Models\StudyCard;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Read-only view of the cards a practice attempt can drill. Every row is the
 * same review card, filtered by type, so there is only one copy to maintain.
 */
class PracticeCardsRelationManager extends RelationManager
{
    protected static string $relationship = 'cards';

    protected static ?string $title = 'Practice cards';

    protected static ?string $recordTitleAttribute = 'front';

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $count = $ownerRecord->cards()
            ->whereIn('type', StudyCardType::autoGradedValues())
            ->count();

        return $count === 0 ? null : (string) $count;
    }

    public function table(Table $table): Table
    {
        return $table
            ->description('Generated automatically from Review cards. Practice uses up to 30 of these cards per attempt, weakest first.')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('type', StudyCardType::autoGradedValues()))
            ->defaultSort('position')
            ->columns([
                TextColumn::make('front')
                    ->label('Prompt')
                    ->formatStateUsing(fn (StudyCard $record): string => $record->promptText())
                    ->limit(70)
                    ->searchable(),
                TextColumn::make('type')
                    ->badge(),
                TextColumn::make('practice_answer')
                    ->label('Answer key')
                    ->state(fn (StudyCard $record): string => $record->answerText())
                    ->limit(60)
                    ->wrap(),
                TextColumn::make('updated_at')
                    ->since()
                    ->sortable(),
            ])
            ->emptyStateHeading('No practice cards yet')
            ->emptyStateDescription('Add a multiple-choice, true / false or identification card under Review cards and it will appear here automatically.');
    }
}
