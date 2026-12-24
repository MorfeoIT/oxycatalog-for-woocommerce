<?php
/**
 * Turning markup into a document.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Pdf;

/**
 * The PDF engine, behind a door.
 *
 * There is one implementation, and the interface exists anyway. Replacing the
 * engine has to stay a decision rather than a rewrite: the choice of mPDF was
 * made for one feature — a contents page that knows its page numbers — and it
 * costs 5.5 MB in the package. If that trade ever stops being worth it, what
 * changes is a factory in the container, not every layout.
 *
 * **The body arrives in pieces, and that is not an optimisation.** mPDF refuses
 * outright to parse a string longer than PHP's `pcre.backtrack_limit`, which is
 * a megabyte by default and lower on some hosting. A catalogue of about two and
 * a half thousand rows crosses it, and what a shop gets is not a slow catalogue
 * but no catalogue at all. Handing the engine one fragment at a time is what
 * makes a large shop possible; the signature says so because a layout that
 * returned one enormous string would work in testing and fail in production.
 */
interface PdfRendererInterface {

	/**
	 * Lay out a document.
	 *
	 * @param string           $head Styles and page footers. Written once, first.
	 * @param iterable<string> $body Fragments, written in order. Each one must be
	 *                               complete markup on its own: a table cannot be
	 *                               opened in one fragment and closed in the next.
	 * @param PageFormat       $page Paper size, orientation and margins.
	 * @return string The PDF, as bytes.
	 *
	 * @throws PdfException If no document could be produced.
	 */
	public function render( string $head, iterable $body, PageFormat $page ): string;
}
