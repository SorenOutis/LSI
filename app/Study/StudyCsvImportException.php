<?php

namespace App\Study;

use RuntimeException;

/**
 * Carries every row-level problem so the admin can fix the sheet in one pass
 * instead of re-uploading once per error.
 */
class StudyCsvImportException extends RuntimeException
{
    /** @param array<int, string> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(implode("\n", $errors));
    }
}
