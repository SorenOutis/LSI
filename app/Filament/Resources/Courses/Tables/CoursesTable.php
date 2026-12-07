<?php

namespace App\Filament\Resources\Courses\Tables;

use App\Filament\Support\WorkspaceTable;
use App\Models\Course;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class CoursesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                WorkspaceTable::column(),
                ImageColumn::make('cover_photo')
                    ->disk('public')
                    ->toggleable(),
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('description')
                    ->limit(50)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('total_lessons')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('modules_count')
                    ->label('Modules')
                    ->counts('modules')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('sections_count')
                    ->counts('sections')
                    ->label('Audience')
                    ->badge()
                    ->formatStateUsing(fn (int $state): string => $state > 0
                        ? $state.' '.($state === 1 ? 'section' : 'sections')
                        : 'Everyone')
                    ->color(fn (int $state): string => $state > 0 ? 'info' : 'warning'),
                ToggleColumn::make('is_published')
                    ->label('Published')
                    ->tooltip('Toggle whether students can see and access this course.')
                    ->sortable(),
                TextColumn::make('certificate_status')
                    ->label('Certificate')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        Course::CERTIFICATE_COMING_SOON => 'Coming soon',
                        Course::CERTIFICATE_DISABLED => 'Disabled',
                        default => 'Enabled',
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        Course::CERTIFICATE_COMING_SOON => 'warning',
                        Course::CERTIFICATE_DISABLED => 'gray',
                        default => 'success',
                    })
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                WorkspaceTable::filter(),
                SelectFilter::make('sections')
                    ->relationship('sections', 'name')
                    ->label('Section')
                    ->preload()
                    ->searchable(),
                TernaryFilter::make('is_published')
                    ->label('Published')
                    ->trueLabel('Published only')
                    ->falseLabel('Hidden / disabled only'),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
