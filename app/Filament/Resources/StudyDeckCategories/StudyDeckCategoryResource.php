<?php

namespace App\Filament\Resources\StudyDeckCategories;

use App\Filament\Resources\StudyDeckCategories\Pages\CreateStudyDeckCategory;
use App\Filament\Resources\StudyDeckCategories\Pages\EditStudyDeckCategory;
use App\Filament\Resources\StudyDeckCategories\Pages\ListStudyDeckCategories;
use App\Filament\Resources\StudyDeckCategories\Schemas\StudyDeckCategoryForm;
use App\Filament\Resources\StudyDeckCategories\Tables\StudyDeckCategoriesTable;
use App\Models\StudyDeckCategory;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class StudyDeckCategoryResource extends Resource
{
    protected static ?string $model = StudyDeckCategory::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static string|\UnitEnum|null $navigationGroup = 'Academics';

    protected static ?int $navigationSort = 5;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Study Categories';

    protected static ?string $modelLabel = 'study category';

    protected static ?string $pluralModelLabel = 'study categories';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }

    public static function form(Schema $schema): Schema
    {
        return StudyDeckCategoryForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StudyDeckCategoriesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStudyDeckCategories::route('/'),
            'create' => CreateStudyDeckCategory::route('/create'),
            'edit' => EditStudyDeckCategory::route('/{record}/edit'),
        ];
    }
}
