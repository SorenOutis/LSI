<?php

namespace App\Filament\Resources\CourseCertificates\Tables;

use App\Models\CourseCertificate;
use App\Models\Section as StudentSection;
use App\Services\CourseCertificateService;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CourseCertificatesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['user.sections', 'course']))
            ->defaultSort('issued_at', 'desc')
            ->columns([
                TextColumn::make('student_name')
                    ->label('Student')
                    ->state(fn (CourseCertificate $record): string => app(CourseCertificateService::class)->resolveDisplayStudentName($record))
                    ->description(fn (CourseCertificate $record): ?string => $record->user?->email)
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('user', function (Builder $userQuery) use ($search): void {
                            $userQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('first_name', 'like', "%{$search}%")
                                ->orWhere('last_name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%");
                        });
                    }),
                TextColumn::make('sections')
                    ->label('Section')
                    ->badge()
                    ->color('info')
                    ->state(function (CourseCertificate $record): array {
                        $names = $record->user?->sections->pluck('name')->all() ?? [];

                        return $names !== [] ? $names : ['Unassigned'];
                    }),
                TextColumn::make('course.name')
                    ->label('Course')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('certificate_code')
                    ->label('Certificate ID')
                    ->fontFamily('mono')
                    ->badge()
                    ->color('gray')
                    ->copyable()
                    ->searchable(),
                TextColumn::make('verification_code')
                    ->label('Verify ID')
                    ->fontFamily('mono')
                    ->badge()
                    ->color('success')
                    ->copyable()
                    ->searchable(),
                TextColumn::make('issued_at')
                    ->label('Completion Date')
                    ->date('M j, Y')
                    ->sortable(),
                TextColumn::make('release_status')
                    ->label('Release Status')
                    ->badge()
                    ->color(fn (CourseCertificate $record): string => $record->isReleasedFor($record->user) ? 'success' : 'warning')
                    ->state(fn (CourseCertificate $record): string => $record->isReleasedFor($record->user) ? 'Released' : 'Pending Payment'),
            ])
            ->filters([
                SelectFilter::make('course_id')
                    ->label('Course')
                    ->relationship('course', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('section_id')
                    ->label('Section')
                    ->options(fn (): array => StudentSection::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(function (Builder $query, array $data): Builder {
                        if (blank($data['value'] ?? null)) {
                            return $query;
                        }

                        return $query->whereHas('user.sections', fn (Builder $sectionQuery): Builder => $sectionQuery->where('sections.id', $data['value']));
                    }),
                TrashedFilter::make()
                    ->label('Revoked / Deleted'),
            ])
            ->recordActions([
                Action::make('download')
                    ->label('PNG')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->url(fn (CourseCertificate $record): string => route('study.certificates.download', ['certificate' => $record->uuid]))
                    ->openUrlInNewTab()
                    ->hidden(fn (CourseCertificate $record): bool => $record->trashed()),
                Action::make('verify')
                    ->label('Verify')
                    ->icon('heroicon-o-shield-check')
                    ->url(fn (CourseCertificate $record): string => route('certificate.public', ['uuid' => $record->uuid]))
                    ->openUrlInNewTab()
                    ->hidden(fn (CourseCertificate $record): bool => $record->trashed()),
                Action::make('releaseFree')
                    ->label('Release Free')
                    ->icon('heroicon-o-lock-open')
                    ->color('success')
                    ->hidden(fn (CourseCertificate $record): bool => $record->trashed() || $record->isReleasedFor($record->user))
                    ->requiresConfirmation()
                    ->action(function (CourseCertificate $record): void {
                        app(CourseCertificateService::class)->applyReleaseMode($record, requirePayment: false);

                        Notification::make()
                            ->title('Certificate released')
                            ->body("Certificate {$record->certificate_code} is now free to download.")
                            ->success()
                            ->send();
                    }),
                Action::make('requirePayment')
                    ->label('Require Payment')
                    ->icon('heroicon-o-lock-closed')
                    ->color('warning')
                    ->hidden(fn (CourseCertificate $record): bool => $record->trashed() || ! $record->isReleasedFor($record->user))
                    ->requiresConfirmation()
                    ->action(function (CourseCertificate $record): void {
                        app(CourseCertificateService::class)->applyReleaseMode($record, requirePayment: true);

                        Notification::make()
                            ->title('Payment required')
                            ->body("Certificate {$record->certificate_code} now requires payment before download.")
                            ->warning()
                            ->send();
                    }),
                EditAction::make()
                    ->hidden(fn (CourseCertificate $record): bool => $record->trashed()),
                DeleteAction::make()
                    ->label('Revoke'),
                RestoreAction::make(),
                ForceDeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label('Revoke selected'),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                ]),
            ]);
    }
}
