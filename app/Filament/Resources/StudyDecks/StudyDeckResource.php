<?php

namespace App\Filament\Resources\StudyDecks;

use App\Filament\Resources\StudyDecks\Pages\CreateStudyDeck;
use App\Filament\Resources\StudyDecks\Pages\EditStudyDeck;
use App\Filament\Resources\StudyDecks\Pages\ListStudyDecks;
use App\Filament\Resources\StudyDecks\Pages\PreviewStudyDeck;
use App\Filament\Resources\StudyDecks\Pages\StudyDeckInsights;
use App\Filament\Resources\StudyDecks\RelationManagers\PracticeCardsRelationManager;
use App\Filament\Resources\StudyDecks\RelationManagers\ReviewCardsRelationManager;
use App\Filament\Resources\StudyDecks\Schemas\StudyDeckForm;
use App\Filament\Resources\StudyDecks\Tables\StudyDecksTable;
use App\Models\StudyDeck;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class StudyDeckResource extends Resource
{
    protected static ?string $model = StudyDeck::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    protected static string|\UnitEnum|null $navigationGroup = 'Academics';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Study Decks';

    protected static ?string $modelLabel = 'study deck';

    protected static ?string $pluralModelLabel = 'study decks';

    protected static ?string $recordTitleAttribute = 'title';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }

    public static function form(Schema $schema): Schema
    {
        return StudyDeckForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StudyDecksTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            ReviewCardsRelationManager::class,
            PracticeCardsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStudyDecks::route('/'),
            'create' => CreateStudyDeck::route('/create'),
            'edit' => EditStudyDeck::route('/{record}/edit'),
            'preview' => PreviewStudyDeck::route('/{record}/preview'),
            'insights' => StudyDeckInsights::route('/{record}/insights'),
        ];
    }
}
