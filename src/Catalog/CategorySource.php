<?php
/**
 * Where the categories come from.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Catalog;

use Oxysoft\OxyCatalog\Domain\Category;
use Oxysoft\OxyCatalog\Domain\CategoryTree;
use WP_Term;

/**
 * The shop's product categories, turned into something the Domain can walk.
 *
 * The one place that says `product_cat`. Everything downstream deals in
 * Category objects, which is what lets the tree be built and checked without a
 * database — see CategoryTree, where the awkward cases live.
 */
final class CategorySource {

	/**
	 * The taxonomy WooCommerce files products under.
	 */
	public const TAXONOMY = 'product_cat';

	/**
	 * Every category in the shop.
	 *
	 * `hide_empty` is false on purpose. A category with no products of its own
	 * but full subcategories is the ordinary shape of a well-organised shop, and
	 * asking the database to hide it would lose the subcategories with it.
	 * Emptiness is decided later, after the filters have run, by Catalog::prune().
	 *
	 * @return CategoryTree
	 */
	public function tree(): CategoryTree {
		$terms = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);

		if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
			return CategoryTree::empty();
		}

		$flat = array();

		foreach ( $terms as $term ) {
			if ( ! $term instanceof WP_Term ) {
				continue;
			}

			$flat[] = new Category(
				(int) $term->term_id,
				$term->name,
				$term->slug,
				(int) $term->parent,
				$this->menu_order( (int) $term->term_id )
			);
		}

		return CategoryTree::from_flat( $flat );
	}

	/**
	 * Where the shop has dragged this category in its own ordering.
	 *
	 * WooCommerce keeps it in term meta rather than on the term, and a category
	 * that has never been dragged has none at all. Absent has to mean 0, so that
	 * an untouched shop falls back to alphabetical instead of to whatever order
	 * the database felt like.
	 *
	 * @param int $term_id The category.
	 * @return int
	 */
	private function menu_order( int $term_id ): int {
		$order = get_term_meta( $term_id, 'order', true );

		return is_numeric( $order ) ? (int) $order : 0;
	}
}
