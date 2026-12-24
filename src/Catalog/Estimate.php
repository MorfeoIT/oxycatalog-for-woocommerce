<?php
/**
 * What a catalogue will cost before anybody waits for it.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Catalog;

/**
 * How long, how many pages, how much memory — worked out from measurements.
 *
 * The numbers below are not guesses. They come from four runs on 01/09/2026, A4
 * portrait with 14 mm thumbnails, on a shop where **every product had its own
 * photograph** — which matters, because the engine stores one copy of each
 * distinct picture and a test that reuses a handful of them reports a third of
 * the real memory:
 *
 * | products | images | time   | peak memory | file    | pages |
 * |----------|--------|--------|-------------|---------|-------|
 * |    2 000 | yes    |  8.3 s |      100 MB | 19.9 MB |   137 |
 * |    5 000 | yes    | 21.7 s |      216 MB | 49.7 MB |   342 |
 * |    5 000 | no     | 16.9 s |       32 MB |  0.6 MB |   199 |
 * |   20 000 | no     | 73.5 s |       60 MB |  2.5 MB |   796 |
 *
 * All four fit a straight line with a fixed overhead, which is what this class
 * is: `cost = base + per_row × rows`. The point of it is one sentence on the
 * screen — "about 340 pages, 22 seconds, and it needs 220 MB where this site
 * allows 256" — instead of a shop owner waiting ten minutes to find out.
 *
 * Pure, so the arithmetic can be checked without a shop. Estimates, not
 * promises: a shop with enormous descriptions or a slow disk will differ, which
 * is why the screen says "about".
 */
final class Estimate {

	/**
	 * Rows on one A4 page, with and without a thumbnail.
	 *
	 * The picture is what sets the row height: 14.6 measured with, 25.1 without.
	 */
	private const ROWS_PER_PAGE_WITH_IMAGES    = 14.6;
	private const ROWS_PER_PAGE_WITHOUT_IMAGES = 25.1;

	/**
	 * Milliseconds a row costs.
	 */
	private const MS_PER_ROW_WITH_IMAGES    = 4.3;
	private const MS_PER_ROW_WITHOUT_IMAGES = 3.7;

	/**
	 * Megabytes the engine needs before it has laid out anything.
	 *
	 * Fitted across all four runs, which agree on it to within a rounding error.
	 *
	 * **This is the engine alone.** The runs were made in a bare command-line
	 * process with no WordPress in it, so it does not include the shop, the admin
	 * or WooCommerce — which on a real request are already holding tens of
	 * megabytes before the first page is laid out. That is why exceeds_memory()
	 * asks what is in use rather than assuming it starts from nothing: leaving it
	 * out is how an estimate cheerfully promises that five thousand products with
	 * photographs fit into 256 MB, which they do not.
	 */
	private const BASE_MEMORY_MB = 22.7;

	/**
	 * Megabytes a row adds to the peak.
	 *
	 * With pictures this is almost entirely the picture: about 40 KB each. It is
	 * the number that decides the ceiling on ordinary hosting.
	 */
	private const MEMORY_MB_PER_ROW_WITH_IMAGES    = 0.0387;
	private const MEMORY_MB_PER_ROW_WITHOUT_IMAGES = 0.00187;

	/**
	 * Megabytes a row adds to the finished file.
	 */
	private const FILE_MB_PER_ROW_WITH_IMAGES    = 0.010;
	private const FILE_MB_PER_ROW_WITHOUT_IMAGES = 0.00013;

	/**
	 * Build an estimate.
	 *
	 * @param int   $rows      How many rows will be printed. Printings, not
	 *                         products: one filed in two categories prints twice.
	 * @param int   $pages     How many pages that comes to.
	 * @param float $seconds   Roughly how long it will take.
	 * @param float $memory_mb Roughly what the peak will be.
	 * @param float $file_mb   Roughly how big the file will be.
	 */
	private function __construct(
		public readonly int $rows,
		public readonly int $pages,
		public readonly float $seconds,
		public readonly float $memory_mb,
		public readonly float $file_mb
	) {
	}

	/**
	 * Work out what a job will cost.
	 *
	 * @param int  $rows        How many rows will be printed.
	 * @param bool $with_images Whether the thumbnail column is on.
	 * @return self
	 */
	public static function for_rows( int $rows, bool $with_images ): self {
		$rows = max( 0, $rows );

		if ( 0 === $rows ) {
			return new self( 0, 0, 0.0, 0.0, 0.0 );
		}

		$per_page   = $with_images ? self::ROWS_PER_PAGE_WITH_IMAGES : self::ROWS_PER_PAGE_WITHOUT_IMAGES;
		$per_row_ms = $with_images ? self::MS_PER_ROW_WITH_IMAGES : self::MS_PER_ROW_WITHOUT_IMAGES;
		$per_row_mb = $with_images ? self::MEMORY_MB_PER_ROW_WITH_IMAGES : self::MEMORY_MB_PER_ROW_WITHOUT_IMAGES;
		$per_row_kb = $with_images ? self::FILE_MB_PER_ROW_WITH_IMAGES : self::FILE_MB_PER_ROW_WITHOUT_IMAGES;

		return new self(
			$rows,
			(int) max( 1, ceil( $rows / $per_page ) ),
			round( ( $rows * $per_row_ms ) / 1000, 1 ),
			round( self::BASE_MEMORY_MB + ( $rows * $per_row_mb ), 1 ),
			round( $rows * $per_row_kb, 2 )
		);
	}

	/**
	 * The coefficients, for the screen to do the same sum while somebody types.
	 *
	 * Handed to the browser rather than written out again in JavaScript. Two
	 * copies of a calculation are two calculations, and the day they disagree
	 * nobody can say which one is right — here that would mean a screen promising
	 * eighty pages and a file arriving with two hundred.
	 *
	 * @return array<string, array<string, float>>
	 */
	public static function model(): array {
		return array(
			'withImages'    => array(
				'rowsPerPage'  => self::ROWS_PER_PAGE_WITH_IMAGES,
				'msPerRow'     => self::MS_PER_ROW_WITH_IMAGES,
				'mbPerRow'     => self::MEMORY_MB_PER_ROW_WITH_IMAGES,
				'fileMbPerRow' => self::FILE_MB_PER_ROW_WITH_IMAGES,
			),
			'withoutImages' => array(
				'rowsPerPage'  => self::ROWS_PER_PAGE_WITHOUT_IMAGES,
				'msPerRow'     => self::MS_PER_ROW_WITHOUT_IMAGES,
				'mbPerRow'     => self::MEMORY_MB_PER_ROW_WITHOUT_IMAGES,
				'fileMbPerRow' => self::FILE_MB_PER_ROW_WITHOUT_IMAGES,
			),
			'base'          => array( 'memoryMb' => self::BASE_MEMORY_MB ),
		);
	}

	/**
	 * Whether this job would ask for more memory than the site allows.
	 *
	 * `$in_use_mb` is what the request is already holding — WordPress, the admin,
	 * WooCommerce and the plugins — because `memory_mb` describes the PDF engine
	 * on its own and a real request never starts from zero. Passing 0 measures a
	 * bare process, which is a thing no shop is.
	 *
	 * A tenth of the limit is kept back. Nothing about this is exact enough to
	 * spend the last megabyte on.
	 *
	 * @param float $limit_mb  What PHP will allow, in megabytes. 0 means no limit.
	 * @param float $in_use_mb What the request is already holding.
	 * @return bool
	 */
	public function exceeds_memory( float $limit_mb, float $in_use_mb = 0.0 ): bool {
		if ( $limit_mb <= 0 ) {
			return false;
		}

		return ( max( 0.0, $in_use_mb ) + $this->memory_mb ) > ( $limit_mb * 0.9 );
	}

	/**
	 * Whether this is too long to sit through in a browser request.
	 *
	 * Thirty seconds is the usual `max_execution_time`, and well past the point
	 * at which a person decides the page has hung.
	 *
	 * @return bool
	 */
	public function too_slow_for_a_request(): bool {
		return $this->seconds > 20.0;
	}
}
