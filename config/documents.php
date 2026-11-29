<?php

return [
    /*
    | PDF export for generated documents.
    |
    | Echo renders Word/PowerPoint/Excel files itself, then converts them to
    | PDF. A Gotenberg sidecar (DOCUMENTS_PDF_GOTENBERG_URL) is preferred
    | because it keeps LibreOffice out of the web container; without one the
    | converter falls back to a LibreOffice binary on this machine. When
    | neither exists the feature switches itself off and Echo says so.
    */
    'pdf' => [
        'enabled' => filter_var(env('DOCUMENTS_PDF_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'gotenberg_url' => (string) env('DOCUMENTS_PDF_GOTENBERG_URL', ''),
        'gotenberg_timeout' => (int) env('DOCUMENTS_PDF_GOTENBERG_TIMEOUT', 60),
        'binary' => (string) env('DOCUMENTS_PDF_BINARY', 'soffice'),
        'timeout' => (int) env('DOCUMENTS_PDF_TIMEOUT', 120),
        'lock_wait' => (int) env('DOCUMENTS_PDF_LOCK_WAIT', 20),
        'work_dir' => env('DOCUMENTS_PDF_WORK_DIR'),
    ],
];
