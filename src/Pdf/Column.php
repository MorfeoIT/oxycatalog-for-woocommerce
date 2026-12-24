<?php
/**
 * One column of the table.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Pdf;

/**
 * A column: what it holds, how wide it is, how its text sits.
 *
 * The width is a percentage of the table, not millimetres. That way the same
 * plan works on A4 and A5, portrait and landscape, without recalculating: the
 * page decides how much room there is, this decides how it is shared.
 */
final class Column {

	/**
	 * Build a column.
	 *
	 * @param string $key   Which field it holds: image, sku, name, excerpt, price, stock.
	 * @param float  $width Percentage of the table's width.
	 * @param string $align left, right or center.
	 */
	public function __construct(
		public readonly string $key,
		public readonly float $width,
		public readonly string $align = 'left'
	) {
	}

	/**
	 * The same column, a little wider.
	 *
	 * @param float $extra Percentage points to add.
	 * @return self
	 */
	public function widened( float $extra ): self {
		return new self( $this->key, round( $this->width + $extra, 1 ), $this->align );
	}
}
