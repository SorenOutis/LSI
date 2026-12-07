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
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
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
            ])
            ->recordActions([
                Action::make('download')
                    ->label('PNG')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->url(fn (CourseCertificate $record): string => route('study.certificates.download', ['certificate' => $record->id]))
                    ->openUrlInNewTab(),
                Action::make('verify')
                    ->label('Verify')
                    ->icon('heroicon-o-shield-check')
                    ->url(fn (CourseCertificate $record): string => route('certificates.verify', ['code' => $record->verification_code ?: $record->certificate_code]))
                    ->openUrlInNewTab(),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
