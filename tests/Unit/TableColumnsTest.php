<?php
/**
 * The table's shape, worked out from what was asked for.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Tests\Unit;

use Oxysoft\OxyCatalog\Domain\CatalogRequest;
use Oxysoft\OxyCatalog\Pdf\Column;
use Oxysoft\OxyCatalog\Pdf\TableColumns;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Oxysoft\OxyCatalog\Pdf\TableColumns
 * @covers \Oxysoft\OxyCatalog\Pdf\Column
 */
final class TableColumnsTest extends TestCase {

	/**
	 * A request showing exactly these fields.
	 *
	 * @param list<string> $fields Which to switch on.
	 * @return CatalogRequest
	 */
	private function showing( array $fields ): CatalogRequest {
		$all = array( 'image' => false, 'sku' => false, 'name' => false, 'excerpt' => false, 'price' => false, 'stock' => false );

		foreach ( $fields as $field ) {
			$all[ $field ] = true;
		}

		return new CatalogRequest( fields: $all );
	}

	/**
	 * The column names, in order.
	 *
	 * @param list<Column> $columns The plan.
	 * @return list<string>
	 */
	private function keys( array $columns ): array {
		return array_map( static fn ( Column $c ): string => $c->key, $columns );
	}

	/**
	 * What the widths add up to.
	 *
	 * @param list<Column> $columns The plan.
	 * @return float
	 */
	private function total( array $columns ): float {
		return round( array_sum( array_map( static fn ( Column $c ): float => $c->width, $columns ) ), 4 );
	}

	public function test_the_default_columns_are_in_page_order(): void {
		$columns = TableColumns::plan( CatalogRequest::from_array( array() ) );

		$this->assertSame( array( 'image', 'sku', 'name', 'excerpt', 'price' ), $this->keys( $columns ) );
	}

	public function test_switching_a_column_off_removes_it(): void {
		$columns = TableColumns::plan( $this->showing( array( 'sku', 'name', 'price' ) ) );

		$this->assertSame( array( 'sku', 'name', 'price' ), $this->keys( $columns ) );
	}

	/**
	 * @dataProvider combinations
	 *
	 * @param list<string> $fields Which columns are on.
	 */
	public function test_the_widths_always_add_up_to_a_hundred( array $fields ): void {
		// The one that matters. Rounding six columns to a decimal place lands on
		// 99.9 or 100.1 more often than not, and a table whose widths do not add
		// up is one the engine lays out however it likes — which shows up as a
		// column sliding off the right edge of the paper.
		$this->assertSame( 100.0, $this->total( TableColumns::plan( $this->showing( $fields ) ) ) );
	}

	/**
	 * Every combination of optional columns.
	 *
	 * @return iterable<string, array{0: list<string>}>
	 */
	public static function combinations(): iterable {
		$optional = array( 'image', 'sku', 'excerpt', 'price', 'stock' );

		for ( $mask = 0; $mask < ( 1 << count( $optional ) ); $mask++ ) {
			$fields = array( 'name' );

			foreach ( $optional as $bit => $field ) {
				if ( 0 !== ( $mask & ( 1 << $bit ) ) ) {
					$fields[] = $field;
				}
			}

			yield implode( '+', $fields ) => array( $fields );
		}
	}

	public function test_the_product_name_is_never_dropped(): void {
		// Every optional column off, including the name's own flag. A row without
		// a name is not a narrower row, it is a blank one.
		$columns = TableColumns::plan( $this->showing( array() ) );

		$this->assertSame( array( 'name' ), $this->keys( $columns ) );
		$this->assertSame( 100.0, $this->total( $columns ) );
	}

	public function test_prices_sit_to_the_right_and_pictures_in_the_middle(): void {
		$by_key = array();

		foreach ( TableColumns::plan( CatalogRequest::from_array( array( 'fields' => array( 'image' => true, 'price' => true, 'stock' => true, 'name' => true ) ) ) ) as $column ) {
			$by_key[ $column->key ] = $column->align;
		}

		$this->assertSame( 'right', $by_key['price'] );
		$this->assertSame( 'center', $by_key['image'] );
		$this->assertSame( 'center', $by_key['stock'] );
		$this->assertSame( 'left', $by_key['name'] );
	}

	public function test_it_knows_which_columns_exist(): void {
		$this->assertTrue( TableColumns::exists( 'sku' ) );
		$this->assertFalse( TableColumns::exists( 'weight' ) );
	}

	public function test_widening_leaves_the_original_alone(): void {
		$column = new Column( 'name', 30.0 );

		$this->assertSame( 30.4, $column->widened( 0.4 )->width );
		$this->assertSame( 30.0, $column->width );
	}
}
