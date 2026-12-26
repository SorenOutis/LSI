<?php

declare(strict_types=1);

namespace App\Filament\Resources\EchoUnmatchedPrompts;

use App\Filament\Resources\EchoUnmatchedPrompts\Pages\CreateEchoUnmatchedPrompt;
use App\Filament\Resources\EchoUnmatchedPrompts\Pages\EditEchoUnmatchedPrompt;
use App\Filament\Resources\EchoUnmatchedPrompts\Pages\ListEchoUnmatchedPrompts;
use App\Filament\Resources\EchoUnmatchedPrompts\Schemas\EchoUnmatchedPromptForm;
use App\Filament\Resources\EchoUnmatchedPrompts\Tables\EchoUnmatchedPromptsTable;
use App\Models\EchoUnmatchedPrompt;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

class EchoUnmatchedPromptResource extends Resource
{
    protected static ?string $model = EchoUnmatchedPrompt::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-ellipsis';

    protected static string|UnitEnum|null $navigationGroup = 'AI Studio';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Echo Missed Prompts';

    protected static ?string $modelLabel = 'Missed Prompt';

    protected static ?string $pluralModelLabel = 'Echo Missed Prompts';

    protected static ?string $recordTitleAttribute = 'prompt';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getModel()::query()
            ->where('status', EchoUnmatchedPrompt::STATUS_PENDING)
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        return EchoUnmatchedPromptForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return EchoUnmatchedPromptsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEchoUnmatchedPrompts::route('/'),
            'create' => CreateEchoUnmatchedPrompt::route('/create'),
            'edit' => EditEchoUnmatchedPrompt::route('/{record}/edit'),
        ];
    }
}
