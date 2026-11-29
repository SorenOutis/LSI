<?php

declare(strict_types=1);

namespace App\Services\Documents;

use RuntimeException;

/**
 * A PDF could not be built. The message is safe to show to an administrator.
 */
final class PdfConversionException extends RuntimeException {}
