<?php

namespace App\Filament\Resources\CourseCertificates\Schemas;

use App\Models\User;
use App\Services\CourseCertificateService;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class CourseCertificateForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Certificate Assignment')
                    ->description('Select the student, course, and completion date for this certificate.')
                    ->columnSpanFull()
                    ->schema([
                        Grid::make(2)
                            ->columnSpanFull()
                            ->schema([
                                Select::make('user_id')
                                    ->label('Student')
                                    ->relationship(
                                        name: 'user',
                                        titleAttribute: 'name',
                                        modifyQueryUsing: fn (Builder $query): Builder => $query
                                            ->where('is_admin', false)
                                            ->orderBy('last_name')
                                            ->orderBy('first_name'),
                                    )
                                    ->getOptionLabelFromRecordUsing(fn (User $record): string => app(CourseCertificateService::class)->resolveStudentName($record)." ({$record->email})")
                                    ->searchable(['first_name', 'last_name', 'name', 'email'])
                                    ->preload()
                                    ->required()
                                    ->columnSpan(1),
                                Select::make('course_id')
                                    ->label('Course')
                                    ->relationship(
                                        name: 'course',
                                        titleAttribute: 'name',
                                        modifyQueryUsing: fn (Builder $query): Builder => $query->orderBy('name'),
                                    )
                                    ->searchable()
                                    ->preload()
                                    ->required()
                                    ->columnSpan(1),
                                DateTimePicker::make('issued_at')
                                    ->label('Completion / Issued Date')
                                    ->default(fn () => now())
                                    ->required()
                                    ->columnSpan(1),
                                TextInput::make('meta.student_name')
                                    ->label('Printed Student Name (optional override)')
                                    ->maxLength(160)
                                    ->placeholder('Leave blank to use student account name')
                                    ->columnSpan(1),
                            ]),
                    ]),
                Section::make('Certificate & Verification IDs')
                    ->description('Mixed alphanumeric identifiers saved to the database for auditing and public verification.')
                    ->columnSpanFull()
                    ->schema([
                        Grid::make(2)
                            ->columnSpanFull()
                            ->schema([
                                TextInput::make('certificate_code')
                                    ->label('Certificate ID')
                                    ->default(fn (): string => app(CourseCertificateService::class)->generateUniqueCode())
                                    ->required()
                                    ->maxLength(32)
                                    ->unique(ignoreRecord: true)
                                    ->helperText('Mixed letters & numbers (e.g. LSI-2026-K7M4P9X2).')
                                    ->columnSpan(1),
                                TextInput::make('verification_code')
                                    ->label('Verify ID')
                                    ->default(fn (): string => app(CourseCertificateService::class)->generateUniqueVerificationCode())
                                    ->required()
                                    ->maxLength(32)
                                    ->unique(ignoreRecord: true)
                                    ->helperText('Mixed letters & numbers used on /certificates/verify/{code}.')
                                    ->columnSpan(1),
                            ]),
                    ]),
                Section::make('Release & Payment')
                    ->description('Choose whether the student must pay to remove the watermark and download, or release the certificate for free immediately.')
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make('release_without_payment')
                            ->label('Release immediately without payment (waive fee)')
                            ->default(false)
                            ->helperText('Turn OFF to require the student to pay before removing the watermark and downloading. Turn ON to release for free immediately.'),
                    ]),
            ]);
    }
}
