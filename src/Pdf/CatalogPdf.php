<?php
/**
 * From a catalogue to a file.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Pdf;

use Oxysoft\OxyCatalog\Domain\Catalog;
use Oxysoft\OxyCatalog\Domain\CatalogRequest;

/**
 * Puts the layout and the engine together, and nothing else.
 *
 * Small on purpose: it is the only place that knows both halves, so it is the
 * only place that has to change when either is replaced.
 */
final class CatalogPdf {

	/**
	 * The registered layouts.
	 *
	 * @var Layouts
	 */
	private Layouts $layouts;

	/**
	 * The engine.
	 *
	 * @var PdfRendererInterface
	 */
	private PdfRendererInterface $renderer;

	/**
	 * Wire the layout register to the engine.
	 *
	 * @param Layouts              $layouts  The registered layouts.
	 * @param PdfRendererInterface $renderer The engine.
	 */
	public function __construct( Layouts $layouts, PdfRendererInterface $renderer ) {
		$this->layouts  = $layouts;
		$this->renderer = $renderer;
	}

	/**
	 * Produce the document.
	 *
	 * @param Catalog        $catalog The sections, already pruned and in order.
	 * @param CatalogRequest $request What was asked for.
	 * @param PageFormat     $page    Paper size, orientation and margins.
	 * @return string The PDF, as bytes.
	 *
	 * @throws PdfException If no document could be produced.
	 */
	public function render( Catalog $catalog, CatalogRequest $request, PageFormat $page ): string {
		$layout = $this->layouts->get( $request->layout );

		/**
		 * Filters the styles written before the document.
		 *
		 * @since 1.1
		 *
		 * @param string          $head    The stylesheet.
		 * @param CatalogRequest  $request What was asked for.
		 * @param PageFormat      $page    The page being produced.
		 * @param LayoutInterface $layout  The layout that produced it.
		 */
		$head = apply_filters( 'oxycatalog_document_head', $layout->head( $request, $page ), $request, $page, $layout );

		/**
		 * Filters the document's fragments.
		 *
		 * An add-on that wants a cover, or a contents page, returns an iterable
		 * that yields its own fragments and then everything this one yields.
		 * Note that the value is **lazy**: reading it more than once is not
		 * allowed, because a generator only runs once, and a listener that
		 * flattened it into an array would put the whole catalogue in memory —
		 * which is the one thing the fragments exist to avoid.
		 *
		 * @since 1.1
		 *
		 * @param iterable<string> $body    The fragments.
		 * @param Catalog          $catalog The catalogue.
		 * @param CatalogRequest   $request What was asked for.
		 * @param PageFormat       $page    The page being produced.
		 */
		$body = apply_filters(
			'oxycatalog_document_body',
			$layout->body( $catalog, $request, $page ),
			$catalog,
			$request,
			$page
		);

		return $this->renderer->render( $head, $body, $page );
	}

	/**
	 * A filename for a catalogue, safe on any filesystem.
	 *
	 * @param CatalogRequest $request What was asked for.
	 * @param string         $stamp   When it was made, as Y-m-d-His.
	 * @return string
	 */
	public function filename( CatalogRequest $request, string $stamp ): string {
		$name = '' !== $request->title ? $request->title : get_bloginfo( 'name' );
		$name = sanitize_title( $name );

		if ( '' === $name ) {
			$name = 'catalogue';
		}

		return sprintf( '%s-%s.pdf', $name, sanitize_file_name( $stamp ) );
	}
}
