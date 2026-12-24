<?php
/**
 * The one layout the free plugin ships.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Pdf;

use Generator;
use Oxysoft\OxyCatalog\Domain\Catalog;
use Oxysoft\OxyCatalog\Domain\CatalogRequest;
use Oxysoft\OxyCatalog\Domain\Section;

/**
 * A spreadsheet on paper: one row per product, with a thumbnail.
 *
 * The heading of each category and subcategory becomes an `h1`/`h2`/`h3`, which
 * is what the engine turns into the PDF's bookmarks — so the free catalogue can
 * be navigated even though the printed contents page is PRO.
 *
 * **A section's table is split into several tables when it gets long**, and that
 * is not a detail. Fragments handed to the engine have a hard size ceiling, and
 * a table has to be complete inside one of them, so a category with four
 * thousand products cannot be one table. Consecutive tables repeat their header
 * row and sit flush against each other, which on the page is indistinguishable
 * from one table breaking across pages — which is what it would have done anyway.
 */
final class TableLayout implements LayoutInterface {

	/**
	 * How much of the engine's fragment ceiling one table may use.
	 *
	 * The rest is headroom for the heading that may precede it and for the markup
	 * the engine adds while rewriting. Measured against bytes rather than a row
	 * count, because a shop with long descriptions has rows several times the size
	 * of a shop without.
	 */
	private const BUDGET = 0.7;

	/**
	 * Never put fewer than this many rows in a table.
	 *
	 * Insurance against a pathological row — a description of tens of kilobytes —
	 * turning the catalogue into one table per product.
	 */
	private const MIN_ROWS = 10;

	/**
	 * How wide the thumbnail is, in millimetres.
	 *
	 * 14 mm gives about fourteen rows to an A4 page, which is what makes this read
	 * as a price list rather than a photo album. Larger and the pictures start
	 * driving the row height; the shop that wants that wants the PRO grid.
	 */
	public const THUMBNAIL_MM = 14.0;

	/**
	 * {@inheritDoc}
	 */
	public function key(): string {
		return CatalogRequest::LAYOUT_TABLE;
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Table with thumbnails', 'oxycatalog-for-woocommerce' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param CatalogRequest $request What was asked for.
	 * @param PageFormat     $page    The page being produced.
	 * @return string
	 */
	public function head( CatalogRequest $request, PageFormat $page ): string {
		return Templates::render(
			'pdf/styles.php',
			array(
				'request' => $request,
				'page'    => $page,
			)
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Catalog        $catalog The sections, already pruned and in order.
	 * @param CatalogRequest $request What was asked for.
	 * @param PageFormat     $page    The page being produced.
	 * @return Generator<int, string>
	 */
	public function body( Catalog $catalog, CatalogRequest $request, PageFormat $page ): Generator {
		$columns = TableColumns::plan( $request );
		$budget  = (int) ( MpdfRenderer::fragment_limit() * self::BUDGET );

		// The page furniture is a fragment like any other, and has to come first:
		// mPDF needs the footer defined before the page it appears on.
		yield Templates::render(
			'pdf/furniture.php',
			array(
				'title' => $request->title,
				'page'  => $page,
			)
		);

		// Whether anything has been written yet. An add-on that starts each
		// category on a fresh page needs to know, or it puts a page break before
		// the very first heading and leaves a blank sheet at the front.
		$opened = false;

		foreach ( $catalog->sections as $section ) {
			$heading = Templates::render(
				'pdf/heading.php',
				array( 'section' => $section )
			);

			/**
			 * Filters what goes immediately before a section's heading.
			 *
			 * Exists so that "start each category on a new page" can be one
			 * decision for the whole document instead of one per layout. A
			 * `<pagebreak />` returned here works in the table, in an add-on's
			 * grid and in anything written later, because every layout asks.
			 *
			 * @since 0.1.0
			 *
			 * @param string         $before  Nothing, by default.
			 * @param Section        $section The section about to open.
			 * @param bool           $opened  Whether anything has been written yet.
			 * @param CatalogRequest $request What was asked for.
			 */
			$heading = (string) apply_filters( 'oxycatalog_before_section', '', $section, $opened, $request ) . $heading;

			if ( $section->is_empty() ) {
				// A category kept only because something underneath it has
				// products. It gets its title and nothing else.
				yield $heading;

				$opened = true;

				continue;
			}

			$first = true;

			foreach ( $this->batches( $section, $columns, $request, $budget ) as $table ) {
				yield ( $first ? $heading : '' ) . $table;

				$first  = false;
				$opened = true;
			}
		}
	}

	/**
	 * Break a section's rows into tables that fit inside a fragment.
	 *
	 * @param Section        $section The section.
	 * @param list<Column>   $columns The table's shape.
	 * @param CatalogRequest $request What was asked for.
	 * @param int            $budget  Bytes one table may take.
	 * @return Generator<int, string>
	 */
	private function batches( Section $section, array $columns, CatalogRequest $request, int $budget ): Generator {
		$batch = array();
		$size  = 0;

		foreach ( $section->rows as $row ) {
			// The cost of a row is dominated by its own text: name, SKU, price and
			// description. The path to its picture is counted too, since a deep
			// uploads path is not free either.
			$cost = strlen( $row->name ) + strlen( $row->sku ) + strlen( $row->price )
				+ strlen( $row->excerpt ) + strlen( $row->stock ) + strlen( $row->image_path ) + 200;

			if ( array() !== $batch && count( $batch ) >= self::MIN_ROWS && $size + $cost > $budget ) {
				yield $this->table( $batch, $columns, $request );

				$batch = array();
				$size  = 0;
			}

			$batch[] = $row;
			$size   += $cost;
		}

		if ( array() !== $batch ) {
			yield $this->table( $batch, $columns, $request );
		}
	}

	/**
	 * One complete table.
	 *
	 * @param list<\Oxysoft\OxyCatalog\Domain\ProductRow> $rows    The products in it.
	 * @param list<Column>                                $columns The table's shape.
	 * @param CatalogRequest                              $request What was asked for.
	 * @return string
	 */
	private function table( array $rows, array $columns, CatalogRequest $request ): string {
		/**
		 * Filters how wide a thumbnail is, in millimetres.
		 *
		 * The template writes the width as an inline style, and an inline style
		 * beats a stylesheet — so this is the only way an add-on can change it.
		 * Clamped rather than trusted: a width of zero prints nothing and a width
		 * of two hundred lays the column off the paper, and neither failure says
		 * what it is.
		 *
		 * @since 1.2
		 *
		 * @param float          $millimetres How wide, by default 14.
		 * @param CatalogRequest $request     What was asked for.
		 */
		$thumbnail = (float) apply_filters( 'oxycatalog_thumbnail_mm', self::THUMBNAIL_MM, $request );

		return Templates::render(
			'pdf/table.php',
			array(
				'rows'         => $rows,
				'columns'      => $columns,
				'request'      => $request,
				'thumbnail_mm' => max( 5.0, min( 60.0, $thumbnail ) ),
			)
		);
	}
}
