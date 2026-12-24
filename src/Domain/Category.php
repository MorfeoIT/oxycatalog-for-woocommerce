<?php
/**
 * One category in the catalogue's tree.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Domain;

/**
 * A product category, with whatever sits underneath it.
 *
 * Deliberately not a WP_Term. Nothing here knows about taxonomies, term meta or
 * `get_terms()`, which is what lets the whole tree — the ordering, the arbitrary
 * depth, the branches that turn out to be empty — be built and checked in a unit
 * test that runs in milliseconds and needs no database.
 *
 * The name is a copy taken when the catalogue is built. A category renamed
 * tomorrow does not rename itself inside a PDF printed today, and that is the
 * correct behaviour for a document.
 */
final class Category {

	/**
	 * Build a category.
	 *
	 * @param int            $id         Term id.
	 * @param string         $name       As it will be printed.
	 * @param string         $slug       Term slug, for anchors and filenames.
	 * @param int            $parent_id  Parent term id, 0 at the top.
	 * @param int            $menu_order The shop's own ordering.
	 * @param int            $depth      0 at the top, 1 for a subcategory, and so on.
	 * @param list<Category> $children   Categories underneath this one, already ordered.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $name,
		public readonly string $slug = '',
		public readonly int $parent_id = 0,
		public readonly int $menu_order = 0,
		public readonly int $depth = 0,
		public readonly array $children = array()
	) {
	}

	/**
	 * The same category, at a given depth, with the given children.
	 *
	 * The tree is assembled top down, so depth and children are only known after
	 * the flat list has been read. Returning a new object rather than mutating
	 * keeps the value object honest.
	 *
	 * @param list<Category> $children Ordered children.
	 * @param int            $depth    Depth in the tree.
	 * @return self
	 */
	public function nested( array $children, int $depth ): self {
		return new self(
			$this->id,
			$this->name,
			$this->slug,
			$this->parent_id,
			$this->menu_order,
			$depth,
			$children
		);
	}

	/**
	 * Every category id underneath this one, at any depth.
	 *
	 * @return list<int>
	 */
	public function descendant_ids(): array {
		$ids = array();

		foreach ( $this->children as $child ) {
			$ids[] = $child->id;
			$ids   = array_merge( $ids, $child->descendant_ids() );
		}

		return $ids;
	}

	/**
	 * Build from stored or posted values.
	 *
	 * @param array<string, mixed> $data Raw values.
	 * @return self
	 */
	public static function from_array( array $data ): self {
		$string = static fn ( string $key ): string =>
			isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? trim( (string) $data[ $key ] ) : '';

		$int = static fn ( string $key ): int =>
			isset( $data[ $key ] ) && is_numeric( $data[ $key ] ) ? (int) $data[ $key ] : 0;

		return new self(
			max( 0, $int( 'id' ) ),
			$string( 'name' ),
			$string( 'slug' ),
			max( 0, $int( 'parent' ) ),
			$int( 'menu_order' )
		);
	}
}
