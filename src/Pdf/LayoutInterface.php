<?php
/**
 * Turning a catalogue into markup.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Pdf;

use Oxysoft\OxyCatalog\Domain\Catalog;
use Oxysoft\OxyCatalog\Domain\CatalogRequest;

/**
 * One way of laying a catalogue out on paper.
 *
 * The free plugin ships one: the table. PRO registers the grid of photographs,
 * the full-page product sheet, the cover and the contents page as further
 * implementations of this same interface — which is what keeps the family rule
 * honest. Everything a layout needs has already been worked out in the Domain:
 * the tree, the sections, the prices, the pruning. A layout arranges; it does
 * not calculate, and a PRO layout that started calculating would be a second
 * copy of a calculation nobody could then reconcile.
 *
 * `body()` returns fragments rather than a string, for the reason set out on
 * PdfRendererInterface: mPDF refuses anything longer than PHP's
 * `pcre.backtrack_limit`, and a shop of a few thousand rows crosses it.
 */
interface LayoutInterface {

	/**
	 * The name this layout is stored under.
	 *
	 * @return string
	 */
	public function key(): string;

	/**
	 * What to call it on the screen, translated.
	 *
	 * @return string
	 */
	public function label(): string;

	/**
	 * The styles, written once before anything else.
	 *
	 * @param CatalogRequest $request What was asked for.
	 * @param PageFormat     $page    The page being produced.
	 * @return string
	 */
	public function head( CatalogRequest $request, PageFormat $page ): string;

	/**
	 * The document, in pieces.
	 *
	 * Each piece must be complete markup on its own: a table cannot be opened in
	 * one and closed in the next.
	 *
	 * @param Catalog        $catalog The sections, already pruned and in order.
	 * @param CatalogRequest $request What was asked for.
	 * @param PageFormat     $page    The page being produced.
	 * @return iterable<string>
	 */
	public function body( Catalog $catalog, CatalogRequest $request, PageFormat $page ): iterable;
}
