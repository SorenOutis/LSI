<?php

namespace App\Filament\Resources\Workspaces\Tables;

use App\Models\Workspace;
use App\Support\WorkspaceContext;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class WorkspacesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('slug')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('access_status')
                    ->label('Plan / Status')
                    ->badge()
                    ->state(fn (Workspace $record): string => $record->accessStatusLabel())
                    ->color(fn (Workspace $record): string => $record->accessStatusColor()),
                TextColumn::make('paid_seats')
                    ->label('Paid Seats')
                    ->formatStateUsing(fn ($state): string => ((int) $state).' paid')
                    ->sortable(),
                TextColumn::make('admins_count')
                    ->counts('admins')
                    ->label('Admins')
                    ->badge(),
                TextColumn::make('students_count')
                    ->counts('students')
                    ->label('Students')
                    ->badge(),
                TextColumn::make('sections_count')
                    ->counts('sections')
                    ->label('Sections'),
                TextColumn::make('trial_or_plan_expiry')
                    ->label('Expiry (PHT)')
                    ->state(function (Workspace $record): string {
                        if ($record->is_complimentary) {
                            return 'Never';
                        }

                        if ($record->plan_expires_at !== null) {
                            return $record->plan_expires_at->timezone('Asia/Manila')->format('M j, Y');
                        }

                        if ($record->trial_ends_at !== null) {
                            return $record->trial_ends_at->timezone('Asia/Manila')->format('M j, Y');
                        }

                        return '—';
                    }),
                IconColumn::make('archived_at')
                    ->label('Archived')
                    ->boolean()
                    ->getStateUsing(fn (Workspace $record): bool => $record->isArchived())
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('archived')
                    ->label('Archived')
                    ->queries(
                        true: fn ($query) => $query->whereNotNull('archived_at'),
                        false: fn ($query) => $query->whereNull('archived_at'),
                        blank: fn ($query) => $query,
                    ),
            ])
            ->recordActions([
                Action::make('inspect')
                    ->label('Enter workspace')
                    ->icon('heroicon-o-arrow-right-start-on-rectangle')
                    ->visible(fn (Workspace $record): bool => ! $record->isArchived())
                    ->action(function (Workspace $record) {
                        app(WorkspaceContext::class)->inspect($record);

                        return redirect('/admin');
                    }),
                Action::make('extendTrial')
                    ->label('Extend Trial (+14d)')
                    ->icon(Heroicon::OutlinedClock)
                    ->color('info')
                    ->visible(fn (Workspace $record): bool => ! $record->isArchived() && ! $record->is_complimentary)
                    ->action(function (Workspace $record): void {
                        $base = ($record->trial_ends_at !== null && $record->trial_ends_at->isFuture())
                            ? $record->trial_ends_at
                            : now();

                        $record->forceFill([
                            'trial_ends_at' => $base->addDays(14),
                            'locked_at' => null,
                            'trial_reminder_sent_at' => null,
                            'trial_expired_notified_at' => null,
                        ])->save();

                        Notification::make()
                            ->title('Trial extended')
                            ->body("{$record->name} now has 14 extra trial days.")
                            ->success()
                            ->send();
                    }),
                Action::make('toggleComplimentary')
                    ->label(fn (Workspace $record): string => $record->is_complimentary ? 'Revoke Complimentary' : 'Grant Complimentary')
                    ->icon(Heroicon::OutlinedSparkles)
                    ->color(fn (Workspace $record): string => $record->is_complimentary ? 'gray' : 'success')
                    ->requiresConfirmation()
                    ->visible(fn (Workspace $record): bool => ! $record->isArchived())
                    ->action(function (Workspace $record): void {
                        $next = ! $record->is_complimentary;
                        $record->forceFill([
                            'is_complimentary' => $next,
                            'locked_at' => $next ? null : $record->locked_at,
                        ])->save();

                        Notification::make()
                            ->title($next ? 'Complimentary access granted' : 'Complimentary access revoked')
                            ->success()
                            ->send();
                    }),
                Action::make('lockWorkspace')
                    ->label('Lock')
                    ->icon(Heroicon::OutlinedLockClosed)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Lock this workspace?')
                    ->modalDescription('Workspace admins will be redirected to the pause screen until unlocked. All data stays safely preserved.')
                    ->visible(fn (Workspace $record): bool => ! $record->isArchived() && ! $record->isManuallyLocked())
                    ->action(function (Workspace $record): void {
                        $record->forceFill(['locked_at' => now()])->save();

                        Notification::make()
                            ->title('Workspace locked')
                            ->body("{$record->name} is now paused.")
                            ->warning()
                            ->send();
                    }),
                Action::make('unlockWorkspace')
                    ->label('Unlock')
                    ->icon(Heroicon::OutlinedLockOpen)
                    ->color('success')
                    ->visible(fn (Workspace $record): bool => ! $record->isArchived() && $record->isManuallyLocked())
                    ->action(function (Workspace $record): void {
                        $record->forceFill(['locked_at' => null])->save();

                        Notification::make()
                            ->title('Workspace unlocked')
                            ->body("{$record->name} access has been restored.")
                            ->success()
                            ->send();
                    }),
                EditAction::make(),
                Action::make('archive')
                    ->color('danger')
                    ->icon('heroicon-o-archive-box')
                    ->requiresConfirmation()
                    ->modalHeading('Archive workspace?')
                    ->modalDescription('Access is disabled, but all tenant data is preserved. The workspace can be restored later.')
                    ->visible(fn (Workspace $record): bool => ! $record->isArchived())
                    ->action(function (Workspace $record): void {
                        $record->archive(auth()->user());
                    }),
                Action::make('restore')
                    ->color('success')
                    ->icon('heroicon-o-arrow-path')
                    ->requiresConfirmation()
                    ->visible(fn (Workspace $record): bool => $record->isArchived())
                    ->action(function (Workspace $record): void {
                        $record->restore();
                    }),
            ])
            ->defaultSort('name');
    }
}
