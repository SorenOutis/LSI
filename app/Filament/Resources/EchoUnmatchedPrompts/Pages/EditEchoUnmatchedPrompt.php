<?php

declare(strict_types=1);

namespace App\Filament\Resources\EchoUnmatchedPrompts\Pages;

use App\Filament\Resources\EchoUnmatchedPrompts\EchoUnmatchedPromptResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditEchoUnmatchedPrompt extends EditRecord
{
    protected static string $resource = EchoUnmatchedPromptResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
