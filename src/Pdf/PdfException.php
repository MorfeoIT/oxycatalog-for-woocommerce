<?php
/**
 * Something went wrong while making a document.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Pdf;

use RuntimeException;

/**
 * A catalogue could not be produced.
 *
 * The messages name paths and library errors. They are for a log and for whoever
 * is looking at a refusal, never for a shop's customers.
 */
final class PdfException extends RuntimeException {
}
