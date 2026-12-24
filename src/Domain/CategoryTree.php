<?php
/**
 * The shop's category hierarchy, as a catalogue has to walk it.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Domain;

/**
 * A flat list of categories, turned into the tree that gets printed.
 *
 * Three behaviours here are decisions, not implementation details, and each one
 * came from a way a real shop's taxonomy is untidy.
 *
 * **Order is the shop's, not the alphabet's.** Categories are sorted by
 * `menu_order` and only then by name. A shop that has dragged its categories
 * into the order it wants them in expects the catalogue to agree with the menu.
 *
 * **A category whose parent is missing becomes a root.** That is not an error
 * case, it is the normal one: as soon as somebody picks a single subcategory,
 * the list handed here has children whose parents were never in it. Dropping
 * them would silently print an empty catalogue.
 *
 * **A cycle is survived, not crashed on.** A term that is its own ancestor
 * cannot happen through the WordPress UI and does happen after a bad import.
 * Walking one would hang the request, so the loop is broken and the term is
 * treated as a root.
 */
final class CategoryTree {

	/**
	 * Hold a finished tree.
	 *
	 * Private: a tree only ever comes from from_flat() or empty(), so there is no
	 * way to hand one a set of roots whose depths disagree with where they sit.
	 *
	 * @param list<Category> $roots Top-level categories, ordered, with their children.
	 */
	private function __construct( public readonly array $roots ) {
	}

	/**
	 * An empty tree.
	 *
	 * @return self
	 */
	public static function empty(): self {
		return new self( array() );
	}

	/**
	 * Build the tree from a flat list.
	 *
	 * Any children already carried by the given categories are ignored: the
	 * hierarchy comes from `parent`, which is the only thing the shop actually
	 * stores.
	 *
	 * @param list<Category> $flat Categories in any order.
	 * @return self
	 */
	public static function from_flat( array $flat ): self {
		$by_id    = array();
		$children = array();

		foreach ( $flat as $category ) {
			// A duplicate id is a caller's mistake, and the last one would
			// otherwise win silently. First one wins, which at least makes the
			// result stable.
			if ( isset( $by_id[ $category->id ] ) ) {
				continue;
			}

			$by_id[ $category->id ] = $category;
		}

		foreach ( $by_id as $id => $category ) {
			$parent = self::effective_parent( $category, $by_id );

			$children[ $parent ][] = $id;
		}

		return new self( self::build_level( 0, $by_id, $children, 0 ) );
	}

	/**
	 * The parent this category can actually hang from.
	 *
	 * 0 when the parent is not in the set, and 0 when following the chain of
	 * parents comes back round to the category itself.
	 *
	 * @param Category             $category The category.
	 * @param array<int, Category> $by_id    Every category in the set.
	 * @return int
	 */
	private static function effective_parent( Category $category, array $by_id ): int {
		if ( 0 === $category->parent_id || ! isset( $by_id[ $category->parent_id ] ) ) {
			return 0;
		}

		$seen   = array( $category->id => true );
		$cursor = $by_id[ $category->parent_id ];

		while ( true ) {
			if ( isset( $seen[ $cursor->id ] ) ) {
				return 0;
			}

			$seen[ $cursor->id ] = true;

			if ( 0 === $cursor->parent_id || ! isset( $by_id[ $cursor->parent_id ] ) ) {
				return $category->parent_id;
			}

			$cursor = $by_id[ $cursor->parent_id ];
		}
	}

	/**
	 * Build one level of the tree, and everything under it.
	 *
	 * @param int                   $parent_id Parent id, 0 for the top level.
	 * @param array<int, Category>  $by_id    Every category in the set.
	 * @param array<int, list<int>> $children Child ids, by parent id.
	 * @param int                   $depth    Depth of this level.
	 * @return list<Category>
	 */
	private static function build_level( int $parent_id, array $by_id, array $children, int $depth ): array {
		$ids   = $children[ $parent_id ] ?? array();
		$level = array();

		foreach ( $ids as $id ) {
			$level[] = $by_id[ $id ]->nested(
				self::build_level( $id, $by_id, $children, $depth + 1 ),
				$depth
			);
		}

		usort(
			$level,
			static function ( Category $a, Category $b ): int {
				if ( $a->menu_order !== $b->menu_order ) {
					return $a->menu_order <=> $b->menu_order;
				}

				// strnatcasecmp, not strcmp: a shop with "Size 2" and "Size 10"
				// expects them in that order, and case is not a sorting opinion.
				$by_name = strnatcasecmp( $a->name, $b->name );

				if ( 0 !== $by_name ) {
					return $by_name;
				}

				// Same position, same name. The id decides, so that the same shop
				// produces the same catalogue twice running instead of whatever
				// order the sort happened to land on.
				return $a->id <=> $b->id;
			}
		);

		return $level;
	}

	/**
	 * Every category, parent before child, in the order they will be printed.
	 *
	 * @return list<Category>
	 */
	public function in_document_order(): array {
		return self::flatten( $this->roots );
	}

	/**
	 * Depth-first walk.
	 *
	 * @param list<Category> $level Categories at one level.
	 * @return list<Category>
	 */
	private static function flatten( array $level ): array {
		$out = array();

		foreach ( $level as $category ) {
			$out[] = $category;
			$out   = array_merge( $out, self::flatten( $category->children ) );
		}

		return $out;
	}

	/**
	 * One category, wherever it is in the tree.
	 *
	 * @param int $id Term id.
	 * @return Category|null
	 */
	public function find( int $id ): ?Category {
		foreach ( $this->in_document_order() as $category ) {
			if ( $category->id === $id ) {
				return $category;
			}
		}

		return null;
	}

	/**
	 * Turn a selection into the set of categories that will get a section.
	 *
	 * With `$include_children` the descendants of everything picked come along,
	 * which is what "and its subcategories" means on the screen.
	 *
	 * The result is in document order, not in the order they were ticked: what
	 * comes back is a printing order, and a caller that had to re-sort it would
	 * be re-deriving the hierarchy this class exists to own.
	 *
	 * @param list<int> $ids              What was ticked.
	 * @param bool      $include_children Whether to bring the descendants along.
	 * @return list<int>
	 */
	public function expand( array $ids, bool $include_children ): array {
		$wanted = array();

		foreach ( $ids as $id ) {
			$category = $this->find( $id );

			if ( null === $category ) {
				continue;
			}

			$wanted[ $category->id ] = true;

			if ( ! $include_children ) {
				continue;
			}

			foreach ( $category->descendant_ids() as $descendant ) {
				$wanted[ $descendant ] = true;
			}
		}

		$ordered = array();

		foreach ( $this->in_document_order() as $category ) {
			if ( isset( $wanted[ $category->id ] ) ) {
				$ordered[] = $category->id;
			}
		}

		return $ordered;
	}
}
