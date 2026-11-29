<?php

return [
    /*
    | PDF export for generated documents.
    |
    | Echo renders Word/PowerPoint/Excel files itself, then converts them with a
    | local LibreOffice install. The feature turns itself off when no binary is
    | found, so deployments without LibreOffice keep working unchanged.
    */
    'pdf' => [
        'enabled' => filter_var(env('DOCUMENTS_PDF_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'binary' => (string) env('DOCUMENTS_PDF_BINARY', 'soffice'),
        'timeout' => (int) env('DOCUMENTS_PDF_TIMEOUT', 120),
        'lock_wait' => (int) env('DOCUMENTS_PDF_LOCK_WAIT', 20),
        'work_dir' => env('DOCUMENTS_PDF_WORK_DIR'),
    ],
];
