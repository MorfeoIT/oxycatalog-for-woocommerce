<?php
/**
 * The category hierarchy, built from a flat list.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Tests\Unit;

use Oxysoft\OxyCatalog\Domain\Category;
use Oxysoft\OxyCatalog\Domain\CategoryTree;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Oxysoft\OxyCatalog\Domain\CategoryTree
 * @covers \Oxysoft\OxyCatalog\Domain\Category
 */
final class CategoryTreeTest extends TestCase {

	/**
	 * Build a category quickly.
	 *
	 * @param int    $id         Term id.
	 * @param string $name       Name.
	 * @param int    $parent     Parent id.
	 * @param int    $menu_order Ordering.
	 * @return Category
	 */
	private function cat( int $id, string $name, int $parent = 0, int $menu_order = 0 ): Category {
		return new Category( $id, $name, strtolower( $name ), $parent, $menu_order );
	}

	/**
	 * The names of every category, in the order they would be printed.
	 *
	 * @param CategoryTree $tree The tree.
	 * @return list<string>
	 */
	private function printed( CategoryTree $tree ): array {
		return array_map(
			static fn ( Category $c ): string => str_repeat( '-', $c->depth ) . $c->name,
			$tree->in_document_order()
		);
	}

	public function test_it_nests_children_under_their_parent(): void {
		$tree = CategoryTree::from_flat(
			array(
				$this->cat( 1, 'Tools' ),
				$this->cat( 2, 'Hammers', 1 ),
				$this->cat( 3, 'Claw', 2 ),
			)
		);

		$this->assertSame( array( 'Tools', '-Hammers', '--Claw' ), $this->printed( $tree ) );
		$this->assertCount( 1, $tree->roots );
	}

	public function test_a_parent_comes_before_its_children(): void {
		$tree = CategoryTree::from_flat(
			array(
				$this->cat( 3, 'Claw', 2 ),
				$this->cat( 2, 'Hammers', 1 ),
				$this->cat( 1, 'Tools' ),
			)
		);

		$this->assertSame( array( 'Tools', '-Hammers', '--Claw' ), $this->printed( $tree ) );
	}

	public function test_order_is_the_shops_and_only_then_the_alphabet(): void {
		$tree = CategoryTree::from_flat(
			array(
				$this->cat( 1, 'Zinc', 0, 1 ),
				$this->cat( 2, 'Alloy', 0, 5 ),
				$this->cat( 3, 'brass', 0, 1 ),
			)
		);

		// menu_order first: Zinc and brass are both 1, so they come before Alloy
		// at 5. Between them, natural order ignoring case: brass, then Zinc.
		$this->assertSame( array( 'brass', 'Zinc', 'Alloy' ), $this->printed( $tree ) );
	}

	public function test_a_category_whose_parent_is_missing_becomes_a_root(): void {
		// What the list looks like the moment somebody ticks one subcategory:
		// its parent was never in the set.
		$tree = CategoryTree::from_flat( array( $this->cat( 2, 'Hammers', 1 ) ) );

		$this->assertSame( array( 'Hammers' ), $this->printed( $tree ) );
		$this->assertSame( 0, $tree->roots[0]->depth );
	}

	public function test_a_cycle_is_survived_rather_than_walked(): void {
		// Impossible through the WordPress interface, seen after a bad import.
		// Walking it would hang the request.
		$tree = CategoryTree::from_flat(
			array(
				$this->cat( 1, 'A', 2 ),
				$this->cat( 2, 'B', 1 ),
			)
		);

		$this->assertCount( 2, $tree->in_document_order() );
	}

	public function test_a_duplicate_id_does_not_appear_twice(): void {
		$tree = CategoryTree::from_flat(
			array(
				$this->cat( 1, 'First' ),
				$this->cat( 1, 'Second' ),
			)
		);

		$this->assertSame( array( 'First' ), $this->printed( $tree ) );
	}

	public function test_descendant_ids_reach_every_depth(): void {
		$tree = CategoryTree::from_flat(
			array(
				$this->cat( 1, 'Tools' ),
				$this->cat( 2, 'Hammers', 1 ),
				$this->cat( 3, 'Claw', 2 ),
				$this->cat( 4, 'Saws', 1 ),
			)
		);

		$root = $tree->find( 1 );

		$this->assertNotNull( $root );
		$this->assertEqualsCanonicalizing( array( 2, 3, 4 ), $root->descendant_ids() );
	}

	public function test_expand_brings_the_subcategories_along(): void {
		$tree = CategoryTree::from_flat(
			array(
				$this->cat( 1, 'Tools' ),
				$this->cat( 2, 'Hammers', 1 ),
				$this->cat( 3, 'Claw', 2 ),
				$this->cat( 9, 'Paint' ),
			)
		);

		$this->assertSame( array( 1, 2, 3 ), $tree->expand( array( 1 ), true ) );
		$this->assertSame( array( 1 ), $tree->expand( array( 1 ), false ) );
	}

	public function test_expand_answers_in_printing_order_not_ticking_order(): void {
		$tree = CategoryTree::from_flat(
			array(
				$this->cat( 1, 'Tools' ),
				$this->cat( 2, 'Hammers', 1 ),
				$this->cat( 9, 'Paint' ),
			)
		);

		// Ticked 2, 9, 1. Printed 9, 1, 2: 'Paint' and 'Tools' share a menu_order,
		// so the name decides between them, and 'Hammers' follows its parent.
		$this->assertSame( array( 9, 1, 2 ), $tree->expand( array( 2, 9, 1 ), true ) );
	}

	public function test_expand_ignores_a_category_that_is_not_there(): void {
		$tree = CategoryTree::from_flat( array( $this->cat( 1, 'Tools' ) ) );

		$this->assertSame( array( 1 ), $tree->expand( array( 1, 404 ), true ) );
	}

	public function test_an_empty_shop_is_an_empty_tree(): void {
		$this->assertSame( array(), CategoryTree::from_flat( array() )->roots );
		$this->assertSame( array(), CategoryTree::empty()->in_document_order() );
	}
}
