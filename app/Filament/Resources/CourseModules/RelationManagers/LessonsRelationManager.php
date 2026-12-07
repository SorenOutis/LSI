<?php

namespace App\Filament\Resources\CourseModules\RelationManagers;

use App\Filament\Resources\Lessons\LessonResource;
use App\Models\Lesson;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Lessons inside one module. Quick fields (title, video, minutes, objectives)
 * edit inline; content, items and the quiz open in the full lesson editor.
 */
class LessonsRelationManager extends RelationManager
{
    protected static string $relationship = 'lessons';

    protected static ?string $title = 'Lessons';

    protected static ?string $recordTitleAttribute = 'title';

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $count = $ownerRecord->lessons()->count();

        return $count === 0 ? null : (string) $count;
    }

    public static function getQuickLessonFields(): array
    {
        return [
            TextInput::make('title')
                ->label('Lesson Title')
                ->required()
                ->maxLength(255)
                ->columnSpanFull(),
            TextInput::make('video_url')
                ->label('Video URL (YouTube/Vimeo)')
                ->url()
                ->placeholder('https://www.youtube.com/watch?v=...')
                ->columnSpan(1),
            TextInput::make('estimated_minutes')
                ->label('Estimated Minutes')
                ->numeric()
                ->minValue(0)
                ->maxValue(600)
                ->columnSpan(1),
            TagsInput::make('objectives')
                ->label("What You'll Learn")
                ->columnSpanFull(),
            TagsInput::make('key_takeaways')
                ->label('Key Takeaways')
                ->columnSpanFull(),
            RichEditor::make('content')
                ->label('Lesson content (legacy fallback)')
                ->toolbarButtons(['bold', 'italic', 'link', 'attachFiles', 'bulletList', 'orderedList', 'h2', 'h3'])
                ->fileAttachmentsDisk('public')
                ->fileAttachmentsDirectory('lesson-content')
                ->fileAttachmentsVisibility('public')
                ->fileAttachmentsAcceptedFileTypes([
                    'image/png',
                    'image/jpeg',
                    'image/webp',
                    'image/gif',
                    'image/svg+xml',
                ])
                ->columnSpanFull(),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                TextColumn::make('title')
                    ->searchable()
                    ->limit(60),
                TextColumn::make('items_count')
                    ->label('Steps')
                    ->counts('items')
                    ->badge(),
                TextColumn::make('estimated_minutes')
                    ->label('Minutes')
                    ->placeholder('—'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->form(fn (): array => self::getQuickLessonFields()),
            ])
            ->recordActions([
                Action::make('editFull')
                    ->label('Open editor')
                    ->icon('heroicon-m-pencil-square')
                    ->url(fn (Lesson $record): string => LessonResource::getUrl('edit', ['record' => $record])),
                DeleteAction::make(),
            ])
            ->emptyStateHeading('No lessons yet')
            ->emptyStateDescription('Add the first lesson for this module.');
    }
}
