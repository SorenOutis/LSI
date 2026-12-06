<?php

namespace App\Filament\Resources\Courses\RelationManagers;

use App\Filament\Resources\CourseModules\CourseModuleResource;
use App\Models\CourseModule;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Modules of a course, edited in place. Each module row links to the hidden
 * module editor where its lessons live.
 */
class ModulesRelationManager extends RelationManager
{
    protected static string $relationship = 'modules';

    protected static ?string $title = 'Modules';

    protected static ?string $recordTitleAttribute = 'title';

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $count = $ownerRecord->modules()->count();

        return $count === 0 ? null : (string) $count;
    }

    public function table(Table $table): Table
    {
        return $table
            ->reorderable('sort_order')
            ->columns([
                TextColumn::make('title')
                    ->searchable()
                    ->limit(60),
                TextColumn::make('lessons_count')
                    ->label('Lessons')
                    ->counts('lessons')
                    ->badge(),
                TextColumn::make('sort_order'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->form(fn (): array => self::getModuleFields()),
            ])
            ->recordActions([
                Action::make('openModule')
                    ->label('Lessons')
                    ->icon('heroicon-m-academic-cap')
                    ->color('success')
                    ->url(fn (CourseModule $record): string => CourseModuleResource::getUrl('edit', ['record' => $record])),
                DeleteAction::make(),
            ])
            ->emptyStateHeading('No modules yet')
            ->emptyStateDescription('Add the first module to start building this course.');
    }

    public static function getModuleFields(): array
    {
        return [
            TextInput::make('title')
                ->label('Module Title')
                ->required()
                ->maxLength(255)
                ->columnSpanFull(),
            Textarea::make('description')
                ->maxLength(65535)
                ->columnSpanFull(),
            Hidden::make('sort_order')
                ->default(0),
        ];
    }
}
