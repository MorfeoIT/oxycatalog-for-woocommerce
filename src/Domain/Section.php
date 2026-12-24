<?php
/**
 * One heading in the catalogue, and what sits under it.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Domain;

/**
 * A category, printed: its title, its depth, and its products.
 *
 * A section holds only the products that belong to *this* category, not to its
 * subcategories: those get sections of their own, immediately after, at a
 * greater depth. That is what makes the printed order match the tree, and what
 * lets a category with nothing of its own still act as a heading over the
 * subcategories underneath it.
 *
 * The consequence is deliberate and has to be said out loud, because from the
 * outside it looks like a fault: **a product filed in two categories is printed
 * twice**, once under each. In a paper catalogue that is what a reader wants —
 * they look under one heading, not both.
 */
final class Section {

	/**
	 * Build a section.
	 *
	 * @param int              $category_id Term id.
	 * @param string           $title       Category name, as it will be printed.
	 * @param int              $depth       0 for a top-level category, 1 for a subcategory.
	 * @param list<ProductRow> $rows        Products filed directly in this category.
	 * @param string           $slug        Term slug, for anchors and bookmarks.
	 */
	public function __construct(
		public readonly int $category_id,
		public readonly string $title,
		public readonly int $depth = 0,
		public readonly array $rows = array(),
		public readonly string $slug = ''
	) {
	}

	/**
	 * The same section with these rows.
	 *
	 * @param list<ProductRow> $rows Products.
	 * @return self
	 */
	public function with_rows( array $rows ): self {
		return new self( $this->category_id, $this->title, $this->depth, $rows, $this->slug );
	}

	/**
	 * Whether this heading has any product of its own.
	 *
	 * Not the same question as "should this section be printed": a category with
	 * no products of its own is kept when something underneath it has some.
	 * Catalog::prune() answers that one.
	 *
	 * @return bool
	 */
	public function is_empty(): bool {
		return array() === $this->rows;
	}

	/**
	 * How many products are printed under this heading.
	 *
	 * @return int
	 */
	public function row_count(): int {
		return count( $this->rows );
	}
}
