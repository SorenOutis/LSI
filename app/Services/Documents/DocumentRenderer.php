<?php

declare(strict_types=1);

namespace App\Services\Documents;

interface DocumentRenderer
{
    /**
     * @param  array<string, mixed>  $document  Normalised document model.
     * @return string Raw file bytes.
     */
    public function render(array $document, string $workspaceName): string;
}
