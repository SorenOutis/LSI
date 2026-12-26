<?php

declare(strict_types=1);

namespace App\Filament\Resources\EchoUnmatchedPrompts\Tables;

use App\Models\EchoUnmatchedPrompt;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class EchoUnmatchedPromptsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('prompt')
                    ->label('Prompt')
                    ->searchable()
                    ->wrap()
                    ->limit(90),
                TextColumn::make('hit_count')
                    ->label('Times Asked')
                    ->badge()
                    ->color('info')
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        EchoUnmatchedPrompt::STATUS_ANSWERED => 'success',
                        EchoUnmatchedPrompt::STATUS_IGNORED => 'gray',
                        default => 'warning',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        EchoUnmatchedPrompt::STATUS_ANSWERED => 'Answered',
                        EchoUnmatchedPrompt::STATUS_IGNORED => 'Ignored',
                        default => 'Pending',
                    }),
                TextColumn::make('user.name')
                    ->label('Last Asked By')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('last_asked_at')
                    ->label('Last Asked')
                    ->since()
                    ->sortable(),
            ])
            ->defaultSort('last_asked_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        EchoUnmatchedPrompt::STATUS_PENDING => 'Pending',
                        EchoUnmatchedPrompt::STATUS_ANSWERED => 'Answered',
                        EchoUnmatchedPrompt::STATUS_IGNORED => 'Ignored',
                    ]),
            ])
            ->recordActions([
                Action::make('respond')
                    ->label('Respond')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('success')
                    ->fillForm(fn (EchoUnmatchedPrompt $record): array => [
                        'custom_reply' => $record->custom_reply,
                        'match_keywords' => $record->match_keywords,
                    ])
                    ->schema([
                        TextInput::make('match_keywords')
                            ->label('Match Keywords (optional)')
                            ->placeholder('e.g. uniform, tuition, library hours')
                            ->helperText('Comma-separated phrases that should also trigger this reply.'),
                        Textarea::make('custom_reply')
                            ->label('Custom Echo Reply')
                            ->required()
                            ->rows(5)
                            ->helperText('Supports Markdown and clickable buttons like [Open Support](/support).'),
                    ])
                    ->action(function (array $data, EchoUnmatchedPrompt $record): void {
                        $record->update([
                            'custom_reply' => $data['custom_reply'],
                            'match_keywords' => $data['match_keywords'] ?? null,
                            'status' => EchoUnmatchedPrompt::STATUS_ANSWERED,
                        ]);

                        Notification::make()
                            ->title('Echo reply published')
                            ->body('Students asking this prompt will now receive your custom reply.')
                            ->success()
                            ->send();
                    }),
                Action::make('ignore')
                    ->label('Ignore')
                    ->icon('heroicon-o-eye-slash')
                    ->color('gray')
                    ->visible(fn (EchoUnmatchedPrompt $record): bool => $record->status !== EchoUnmatchedPrompt::STATUS_IGNORED)
                    ->action(function (EchoUnmatchedPrompt $record): void {
                        $record->update([
                            'status' => EchoUnmatchedPrompt::STATUS_IGNORED,
                        ]);

                        Notification::make()
                            ->title('Prompt marked as ignored')
                            ->success()
                            ->send();
                    }),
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
