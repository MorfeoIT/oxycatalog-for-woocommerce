<?php
/**
 * The catalogue: what gets printed, and what gets dropped first.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Tests\Unit;

use Oxysoft\OxyCatalog\Domain\Catalog;
use Oxysoft\OxyCatalog\Domain\ProductRow;
use Oxysoft\OxyCatalog\Domain\Section;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Oxysoft\OxyCatalog\Domain\Catalog
 * @covers \Oxysoft\OxyCatalog\Domain\Section
 * @covers \Oxysoft\OxyCatalog\Domain\ProductRow
 */
final class CatalogTest extends TestCase {

	/**
	 * A section with the given number of products.
	 *
	 * @param string $title Heading.
	 * @param int    $depth Depth in the tree.
	 * @param int    $rows  How many products.
	 * @return Section
	 */
	private function section( string $title, int $depth, int $rows = 0 ): Section {
		$products = array();

		for ( $i = 1; $i <= $rows; $i++ ) {
			$products[] = new ProductRow( ( $depth + 1 ) * 100 + $i, $title . ' ' . $i );
		}

		return new Section( crc32( $title ), $title, $depth, $products );
	}

	/**
	 * The headings that survived.
	 *
	 * @param list<Section> $sections Sections.
	 * @return list<string>
	 */
	private function titles( array $sections ): array {
		return array_map( static fn ( Section $s ): string => $s->title, $sections );
	}

	public function test_an_empty_heading_with_nothing_underneath_is_dropped(): void {
		$kept = Catalog::prune(
			array(
				$this->section( 'Tools', 0, 2 ),
				$this->section( 'Discontinued', 0 ),
			)
		);

		$this->assertSame( array( 'Tools' ), $this->titles( $kept ) );
	}

	public function test_an_empty_heading_is_kept_when_a_subcategory_has_products(): void {
		// The shape of a well-organised shop: the top category is a heading, the
		// products live one level down. Dropping it would leave the subcategory
		// floating with no title above it.
		$kept = Catalog::prune(
			array(
				$this->section( 'Tools', 0 ),
				$this->section( 'Hammers', 1, 3 ),
			)
		);

		$this->assertSame( array( 'Tools', 'Hammers' ), $this->titles( $kept ) );
	}

	public function test_it_reaches_down_more_than_one_level(): void {
		$kept = Catalog::prune(
			array(
				$this->section( 'Tools', 0 ),
				$this->section( 'Hammers', 1 ),
				$this->section( 'Claw', 2, 1 ),
			)
		);

		$this->assertSame( array( 'Tools', 'Hammers', 'Claw' ), $this->titles( $kept ) );
	}

	public function test_a_full_branch_does_not_rescue_an_empty_sibling(): void {
		// The case the backward pass exists for: what 'Tools' holds must not leak
		// sideways into 'Paint', which comes after it and has nothing.
		$kept = Catalog::prune(
			array(
				$this->section( 'Tools', 0 ),
				$this->section( 'Hammers', 1, 2 ),
				$this->section( 'Paint', 0 ),
				$this->section( 'Gloss', 1 ),
				$this->section( 'Clearance', 0 ),
			)
		);

		$this->assertSame( array( 'Tools', 'Hammers' ), $this->titles( $kept ) );
	}

	public function test_an_empty_subcategory_goes_while_its_parent_stays(): void {
		$kept = Catalog::prune(
			array(
				$this->section( 'Tools', 0, 1 ),
				$this->section( 'Hammers', 1 ),
				$this->section( 'Saws', 1, 2 ),
			)
		);

		$this->assertSame( array( 'Tools', 'Saws' ), $this->titles( $kept ) );
	}

	public function test_everything_empty_leaves_nothing(): void {
		$kept = Catalog::prune(
			array(
				$this->section( 'Tools', 0 ),
				$this->section( 'Hammers', 1 ),
			)
		);

		$this->assertSame( array(), $kept );
	}

	public function test_a_product_filed_twice_is_printed_twice_and_counted_once(): void {
		$row = new ProductRow( 55, 'Claw hammer' );

		$catalog = new Catalog(
			array(
				new Section( 1, 'Tools', 0, array( $row ) ),
				new Section( 2, 'Offers', 0, array( $row ) ),
			)
		);

		// Printings, which is what predicts how long the job takes.
		$this->assertSame( 2, $catalog->row_count() );
		// Distinct products, which is what the shop owner recognises as its size.
		$this->assertSame( 1, $catalog->product_count() );
		$this->assertSame( 2, $catalog->section_count() );
		$this->assertFalse( $catalog->is_empty() );
	}

	public function test_a_catalogue_with_no_products_is_empty(): void {
		$catalog = new Catalog( array( new Section( 1, 'Tools' ) ) );

		$this->assertTrue( $catalog->is_empty() );
		$this->assertSame( 0, $catalog->pruned()->section_count() );
	}

	public function test_pruning_keeps_the_title(): void {
		$catalog = new Catalog( array( $this->section( 'Tools', 0, 1 ) ), 'Spring 2027' );

		$this->assertSame( 'Spring 2027', $catalog->pruned()->title );
	}

	public function test_a_row_knows_whether_it_has_a_picture(): void {
		$this->assertFalse( ( new ProductRow( 1, 'No picture' ) )->has_image() );
		$this->assertTrue( ( new ProductRow( 1, 'Pictured', '', '', '', '', '/uploads/a.jpg' ) )->has_image() );
	}
}
