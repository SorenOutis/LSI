<?php

namespace App\Filament\Resources\CourseCertificates;

use App\Filament\Resources\CourseCertificates\Pages\CreateCourseCertificate;
use App\Filament\Resources\CourseCertificates\Pages\EditCourseCertificate;
use App\Filament\Resources\CourseCertificates\Pages\ListCourseCertificates;
use App\Filament\Resources\CourseCertificates\Schemas\CourseCertificateForm;
use App\Filament\Resources\CourseCertificates\Tables\CourseCertificatesTable;
use App\Models\CourseCertificate;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class CourseCertificateResource extends Resource
{
    protected static ?string $model = CourseCertificate::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-academic-cap';

    protected static string|\UnitEnum|null $navigationGroup = 'Academics';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Issued Certificates';

    protected static ?string $modelLabel = 'Certificate';

    protected static ?string $pluralModelLabel = 'Issued Certificates';

    protected static ?string $recordTitleAttribute = 'certificate_code';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }

    public static function form(Schema $schema): Schema
    {
        return CourseCertificateForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CourseCertificatesTable::configure($table);
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCourseCertificates::route('/'),
            'create' => CreateCourseCertificate::route('/create'),
            'edit' => EditCourseCertificate::route('/{record}/edit'),
        ];
    }
}
