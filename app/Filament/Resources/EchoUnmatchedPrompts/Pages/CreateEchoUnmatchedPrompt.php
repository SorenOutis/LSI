<?php

declare(strict_types=1);

namespace App\Filament\Resources\EchoUnmatchedPrompts\Pages;

use App\Filament\Resources\EchoUnmatchedPrompts\EchoUnmatchedPromptResource;
use Filament\Resources\Pages\CreateRecord;

class CreateEchoUnmatchedPrompt extends CreateRecord
{
    protected static string $resource = EchoUnmatchedPromptResource::class;
}
