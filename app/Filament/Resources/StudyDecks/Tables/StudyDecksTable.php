<?php

namespace App\Filament\Resources\StudyDecks\Tables;

use App\Enums\StudyDeckStatus;
use App\Filament\Support\WorkspaceTable;
use App\Models\StudyDeck;
use App\Study\StudyDeckDuplicator;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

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
                    ->formatStateUsing(fn (int $state): string => $state > 0
                        ? $state.' '.($state === 1 ? 'section' : 'sections')
                        : 'Everyone')
                    ->color(fn (int $state): string => $state > 0 ? 'info' : 'warning'),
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
                    ->visible(fn (StudyDeck $record): bool => $record->status !== StudyDeckStatus::Published)
                    ->disabled(fn (StudyDeck $record): bool => ! $record->cards()->exists())
                    ->tooltip(fn (StudyDeck $record): ?string => $record->cards()->exists()
                        ? null
                        : 'Add at least one card before publishing.')
                    ->action(function (StudyDeck $record): void {
                        $record->forceFill([
                            'status' => StudyDeckStatus::Published,
                            'published_at' => now(),
                        ])->save();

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
                    ->visible(fn (StudyDeck $record): bool => $record->status === StudyDeckStatus::Published)
                    ->action(function (StudyDeck $record): void {
                        $record->forceFill([
                            'status' => StudyDeckStatus::Draft,
                            'published_at' => null,
                        ])->save();

                        Notification::make()
                            ->title('Deck moved to draft')
                            ->success()
                            ->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
