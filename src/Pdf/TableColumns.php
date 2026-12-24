<?php
/**
 * Which columns the table has, and how wide each one is.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Pdf;

use Oxysoft\OxyCatalog\Domain\CatalogRequest;

/**
 * The table's shape, worked out from what the shop asked to print.
 *
 * Pure on purpose. Turning a column off is not just hiding a cell: the room it
 * held has to go somewhere, and a table whose widths no longer add up to the
 * page is how a PDF ends up with a column sliding off the right edge. Doing the
 * arithmetic here means it can be checked without a PDF engine, a database or a
 * shop — including the cases that are tedious to reach by hand, like every
 * optional column switched off at once.
 */
final class TableColumns {

	/**
	 * How much room each column wants, relative to the others.
	 *
	 * Relative, not absolute: the widths are worked out from whichever columns
	 * survive, so these numbers stay meaningful however many are switched off.
	 * The order of this array is the order of the columns on the page.
	 *
	 * @var array<string, int>
	 */
	private const WEIGHTS = array(
		'image'   => 12,
		'sku'     => 14,
		'name'    => 30,
		'excerpt' => 32,
		'price'   => 14,
		'stock'   => 12,
	);

	/**
	 * How each column's text sits in its cell.
	 *
	 * @var array<string, string>
	 */
	private const ALIGNMENT = array(
		'image'   => 'center',
		'sku'     => 'left',
		'name'    => 'left',
		'excerpt' => 'left',
		'price'   => 'right',
		'stock'   => 'center',
	);

	/**
	 * The column that is always printed.
	 *
	 * A row with no product name is not a narrower row, it is a blank one.
	 */
	public const ALWAYS = 'name';

	/**
	 * Work out the columns for a request.
	 *
	 * @param CatalogRequest $request What was asked for.
	 * @return list<Column>
	 */
	public static function plan( CatalogRequest $request ): array {
		$chosen = array();
		$total  = 0;

		foreach ( self::WEIGHTS as $key => $weight ) {
			if ( self::ALWAYS !== $key && ! $request->shows( $key ) ) {
				continue;
			}

			$chosen[ $key ] = $weight;
			$total         += $weight;
		}

		// The product name is always in, so the total is never zero and the
		// division below is always safe. max() rather than a guard clause: a
		// branch that cannot be reached is not insurance, it is a line nobody can
		// test — and if the name ever becomes optional this still divides.
		$total = max( 1, $total );

		$columns   = array();
		$allocated = 0.0;
		$widest    = 0;

		foreach ( $chosen as $key => $weight ) {
			$width      = round( ( $weight / $total ) * 100, 1 );
			$allocated += $width;

			$columns[] = new Column( $key, $width, self::ALIGNMENT[ $key ] );

			if ( $width > $columns[ $widest ]->width ) {
				$widest = count( $columns ) - 1;
			}
		}

		// Rounding six columns to one decimal place almost never lands on 100,
		// and a table that adds up to 99.9 or 100.1 is a table the engine is free
		// to lay out as it likes. The leftover goes to the widest column, where a
		// tenth of a percent is invisible.
		$leftover = round( 100.0 - $allocated, 1 );

		if ( 0.0 !== $leftover ) {
			$columns[ $widest ] = $columns[ $widest ]->widened( $leftover );
		}

		return $columns;
	}

	/**
	 * Whether a column name is one this table knows.
	 *
	 * @param string $key Column name.
	 * @return bool
	 */
	public static function exists( string $key ): bool {
		return isset( self::WEIGHTS[ $key ] );
	}
}
