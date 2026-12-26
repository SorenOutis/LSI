<?php

declare(strict_types=1);

namespace App\Filament\Resources\EchoUnmatchedPrompts\Schemas;

use App\Models\EchoUnmatchedPrompt;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class EchoUnmatchedPromptForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Prompt & Echo Response')
                    ->columnSpanFull()
                    ->schema([
                        Textarea::make('prompt')
                            ->label('Student Prompt')
                            ->required()
                            ->rows(2)
                            ->columnSpanFull(),
                        Grid::make(2)->schema([
                            Select::make('status')
                                ->options([
                                    EchoUnmatchedPrompt::STATUS_PENDING => 'Pending',
                                    EchoUnmatchedPrompt::STATUS_ANSWERED => 'Answered (Live)',
                                    EchoUnmatchedPrompt::STATUS_IGNORED => 'Ignored',
                                ])
                                ->default(EchoUnmatchedPrompt::STATUS_PENDING)
                                ->required()
                                ->columnSpan(1),
                            TextInput::make('match_keywords')
                                ->label('Match Keywords (optional)')
                                ->placeholder('e.g. tuition, enrollment date, uniform')
                                ->helperText('Comma-separated phrases that should also trigger this custom reply.')
                                ->columnSpan(1),
                        ]),
                        Textarea::make('custom_reply')
                            ->label('Custom Echo Reply')
                            ->rows(5)
                            ->columnSpanFull()
                            ->helperText('Supports Markdown and clickable new-tab pill buttons like [Open Certificates](/study/certificates) or [Open Support](/support).'),
                    ]),
            ]);
    }
}
