<?php

namespace App\Filament\Resources\StudyDecks\Tables;

use App\Enums\StudyDeckStatus;
use App\Filament\Support\WorkspaceTable;
use App\Models\Course;
use App\Models\StudyDeck;
use App\Study\StudyDeckDuplicator;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class StudyDecksTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                WorkspaceTable::column(),
                TextColumn::make('title')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('sourceLesson.module.course.name')
                    ->label('Course')
                    ->badge()
                    ->color('primary')
                    ->placeholder('Standalone')
                    ->searchable(),
                TextColumn::make('sourceLesson.title')
                    ->label('Linked lesson')
                    ->placeholder('—')
                    ->limit(36)
                    ->description(fn (StudyDeck $record): ?string => $record->sourceLesson
                        ? ($record->sourceLesson->is_published === false ? 'Lesson disabled' : 'Lesson live')
                        : null)
                    ->toggleable(),
                TextColumn::make('subject')
                    ->label('Subject')
                    ->badge()
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('category.name')
                    ->label('Category')
                    ->badge()
                    ->placeholder('—')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('cards_count')
                    ->counts('cards')
                    ->label('Cards')
                    ->badge()
                    ->sortable(),
                TextColumn::make('estimated_minutes')
                    ->label('Lesson time')
                    ->suffix(' min')
                    ->badge()
                    ->color('gray')
                    ->sortable(),
                TextColumn::make('practice_xp')
                    ->label('Practice XP')
                    ->badge()
                    ->state(fn (StudyDeck $record): string => $record->effectivePracticeXp() > 0
                        ? '+'.$record->effectivePracticeXp().' XP'
                        : '0 XP')
                    ->color(fn (StudyDeck $record): string => $record->effectivePracticeXp() > 0 ? 'success' : 'gray'),
                TextColumn::make('sections_count')
                    ->counts('sections')
                    ->label('Audience')
                    ->badge()
                    ->formatStateUsing(function (int $state, StudyDeck $record): string {
                        if ($state > 0) {
                            return $state.' '.($state === 1 ? 'section' : 'sections');
                        }

                        $courseSections = $record->sourceLesson?->module?->course?->sections()->count() ?? 0;

                        if ($courseSections > 0) {
                            return 'Course ('.$courseSections.' '.($courseSections === 1 ? 'section' : 'sections').')';
                        }

                        return 'Everyone';
                    })
                    ->color(function (int $state, StudyDeck $record): string {
                        if ($state > 0) {
                            return 'info';
                        }

                        $courseSections = $record->sourceLesson?->module?->course?->sections()->count() ?? 0;

                        return $courseSections > 0 ? 'info' : 'warning';
                    }),
                TextColumn::make('status')
                    ->badge()
                    ->sortable(),
                TextColumn::make('source_type')
                    ->label('Source')
                    ->badge()
                    ->formatStateUsing(function (?string $state, StudyDeck $record): string {
                        $label = match ($state) {
                            'exam' => 'Exam',
                            'lesson' => 'Lesson',
                            'material' => 'Material',
                            'ai' => 'AI',
                            default => 'Manual',
                        };

                        if (in_array($record->generation_status, ['queued', 'running'], true)) {
                            return $label.' · Generating';
                        }

                        if ($record->generation_status === 'failed') {
                            return $label.' · Failed';
                        }

                        return $label;
                    })
                    ->color(fn (?string $state, StudyDeck $record): string => match (true) {
                        $record->generation_status === 'failed' => 'danger',
                        in_array($record->generation_status, ['queued', 'running'], true) => 'warning',
                        $state === 'ai' => 'primary',
                        $state === 'exam' => 'info',
                        default => 'gray',
                    }),
                ToggleColumn::make('explain_with_echo')
                    ->label('Explain with Echo')
                    ->tooltip('Toggle the inline "Explain with Echo" helper for students.')
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->since()
                    ->sortable(),
            ])
            ->filters([
                WorkspaceTable::filter(),
                SelectFilter::make('status')
                    ->options(StudyDeckStatus::class),
                SelectFilter::make('course')
                    ->label('Course')
                    ->options(fn (): array => Course::query()
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('sourceLesson.module', fn (Builder $moduleQuery): Builder => $moduleQuery->where('course_id', (int) $data['value']))
                        : $query),
                SelectFilter::make('subject')
                    ->options(fn (): array => StudyDeck::query()
                        ->whereNotNull('subject')
                        ->distinct()
                        ->orderBy('subject')
                        ->pluck('subject', 'subject')
                        ->all()),
                SelectFilter::make('category')
                    ->relationship('category', 'name')
                    ->label('Category')
                    ->preload()
                    ->searchable(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('duplicate')
                    ->label('Duplicate')
                    ->icon('heroicon-o-document-duplicate')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalHeading('Duplicate this deck?')
                    ->modalDescription('Copies the deck settings and every card into a new draft. Student review progress is not copied.')
                    ->modalSubmitActionLabel('Duplicate deck')
                    ->action(function (StudyDeck $record): void {
                        $result = app(StudyDeckDuplicator::class)->duplicate($record, auth()->user());

                        Notification::make()
                            ->title('Deck duplicated')
                            ->body($result['created'].' '.($result['created'] === 1 ? 'card' : 'cards').' copied into a new draft.')
                            ->success()
                            ->send();
                    }),
                Action::make('publish')
                    ->label('Publish')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Publish this deck?')
                    ->modalDescription('Published decks appear in the student Study hub for their audience.')
                    ->schema(fn (StudyDeck $record): array => $record->sourceLesson ? [
                        Checkbox::make('sync_lesson')
                            ->label('Also enable the linked lesson ("'.$record->sourceLesson->title.'")')
                            ->default(true),
                    ] : [])
                    ->visible(fn (StudyDeck $record): bool => $record->status !== StudyDeckStatus::Published)
                    ->disabled(fn (StudyDeck $record): bool => ! $record->cards()->exists())
                    ->tooltip(fn (StudyDeck $record): ?string => $record->cards()->exists()
                        ? null
                        : 'Add at least one card before publishing.')
                    ->action(function (StudyDeck $record, array $data): void {
                        $record->forceFill([
                            'status' => StudyDeckStatus::Published,
                            'published_at' => now(),
                        ])->save();

                        if (($data['sync_lesson'] ?? false) && $record->sourceLesson !== null) {
                            $record->sourceLesson->forceFill(['is_published' => true])->save();
                        }

                        Notification::make()
                            ->title('Deck published')
                            ->success()
                            ->send();
                    }),
                Action::make('unpublish')
                    ->label('Unpublish')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('Move this deck back to draft?')
                    ->modalDescription('Students will lose access immediately. Existing sessions stay readable.')
                    ->schema(fn (StudyDeck $record): array => $record->sourceLesson ? [
                        Checkbox::make('sync_lesson')
                            ->label('Also disable the linked lesson ("'.$record->sourceLesson->title.'")')
                            ->default(true),
                    ] : [])
                    ->visible(fn (StudyDeck $record): bool => $record->status === StudyDeckStatus::Published)
                    ->action(function (StudyDeck $record, array $data): void {
                        $record->forceFill([
                            'status' => StudyDeckStatus::Draft,
                            'published_at' => null,
                        ])->save();

                        if (($data['sync_lesson'] ?? false) && $record->sourceLesson !== null) {
                            $record->sourceLesson->forceFill(['is_published' => false])->save();
                        }

                        Notification::make()
                            ->title('Deck moved to draft')
                            ->success()
                            ->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulkPublish')
                        ->label('Publish selected')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->schema([
                            Checkbox::make('sync_lessons')
                                ->label('Also enable their linked lessons')
                                ->default(true),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            $count = 0;

                            /** @var StudyDeck $deck */
                            foreach ($records as $deck) {
                                if (! $deck->cards()->exists()) {
                                    continue;
                                }

                                $deck->forceFill([
                                    'status' => StudyDeckStatus::Published,
                                    'published_at' => $deck->published_at ?? now(),
                                ])->save();

                                if (($data['sync_lessons'] ?? false) && $deck->sourceLesson !== null) {
                                    $deck->sourceLesson->forceFill(['is_published' => true])->save();
                                }

                                $count++;
                            }

                            Notification::make()
                                ->title("Published {$count} ".($count === 1 ? 'deck' : 'decks'))
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('bulkUnpublish')
                        ->label('Unpublish selected')
                        ->icon('heroicon-o-arrow-uturn-left')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->schema([
                            Checkbox::make('sync_lessons')
                                ->label('Also disable their linked lessons')
                                ->default(true),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            $count = 0;

                            /** @var StudyDeck $deck */
                            foreach ($records as $deck) {
                                $deck->forceFill([
                                    'status' => StudyDeckStatus::Draft,
                                    'published_at' => null,
                                ])->save();

                                if (($data['sync_lessons'] ?? false) && $deck->sourceLesson !== null) {
                                    $deck->sourceLesson->forceFill(['is_published' => false])->save();
                                }

                                $count++;
                            }

                            Notification::make()
                                ->title("Moved {$count} ".($count === 1 ? 'deck' : 'decks').' to draft')
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
