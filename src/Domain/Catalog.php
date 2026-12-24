<?php
/**
 * The whole catalogue, ready to be laid out.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Domain;

/**
 * Sections in printing order, and nothing else.
 *
 * This is the last object that knows nothing about PDFs. A layout takes one of
 * these and produces pages; that separation is what lets the free plugin's table
 * and PRO's grid and full-page sheet read exactly the same catalogue, and what
 * keeps the calculation in the free plugin where the family rule says it lives.
 */
final class Catalog {

	/**
	 * Hold a catalogue.
	 *
	 * @param list<Section> $sections In printing order: parent before child.
	 * @param string        $title    What the shop calls this catalogue.
	 */
	public function __construct(
		public readonly array $sections = array(),
		public readonly string $title = ''
	) {
	}

	/**
	 * Drop the headings that would promise pages nobody printed.
	 *
	 * A section stays when it has products of its own, **or** when something
	 * underneath it has some: a category used purely as a heading is exactly
	 * what a well-organised shop looks like, and dropping it would leave its
	 * subcategories floating with no parent title.
	 *
	 * Everything else goes. An empty heading in a catalogue is not a small
	 * cosmetic problem: PRO's contents page is built from these sections, so an
	 * empty one becomes an index entry pointing at a page that lists nothing.
	 *
	 * One backward pass. `$content_below[$d]` answers "has anything been kept at
	 * a depth greater than $d, inside the subtree still open at that depth" —
	 * and walking backwards is what makes children arrive before the parent that
	 * needs the answer.
	 *
	 * @param list<Section> $sections In printing order.
	 * @return list<Section>
	 */
	public static function prune( array $sections ): array {
		$keep          = array();
		$content_below = array();

		for ( $i = count( $sections ) - 1; $i >= 0; $i-- ) {
			$depth = $sections[ $i ]->depth;
			$kept  = ! $sections[ $i ]->is_empty() || ( $content_below[ $depth ] ?? false );

			$keep[ $i ] = $kept;

			// This section closes every subtree deeper than itself: what those
			// held has already been counted, and must not leak sideways into the
			// sibling that comes before.
			foreach ( array_keys( $content_below ) as $open_depth ) {
				if ( $open_depth >= $depth ) {
					unset( $content_below[ $open_depth ] );
				}
			}

			if ( ! $kept ) {
				continue;
			}

			// Every ancestor now has something underneath it.
			for ( $ancestor = 0; $ancestor < $depth; $ancestor++ ) {
				$content_below[ $ancestor ] = true;
			}
		}

		$out = array();

		foreach ( $sections as $index => $section ) {
			if ( $keep[ $index ] ?? false ) {
				$out[] = $section;
			}
		}

		return $out;
	}

	/**
	 * The same catalogue with the empty headings removed.
	 *
	 * @return self
	 */
	public function pruned(): self {
		return new self( self::prune( $this->sections ), $this->title );
	}

	/**
	 * How many products the catalogue prints.
	 *
	 * Counts printings, not products: one filed in two categories counts twice,
	 * because it is printed twice. This is the number that predicts how long the
	 * job will take, which is what it is for.
	 *
	 * @return int
	 */
	public function row_count(): int {
		$total = 0;

		foreach ( $this->sections as $section ) {
			$total += $section->row_count();
		}

		return $total;
	}

	/**
	 * How many headings there are.
	 *
	 * @return int
	 */
	public function section_count(): int {
		return count( $this->sections );
	}

	/**
	 * How many distinct products appear, however many times each is printed.
	 *
	 * @return int
	 */
	public function product_count(): int {
		$seen = array();

		foreach ( $this->sections as $section ) {
			foreach ( $section->rows as $row ) {
				$seen[ $row->product_id ] = true;
			}
		}

		return count( $seen );
	}

	/**
	 * Whether there is anything at all to print.
	 *
	 * @return bool
	 */
	public function is_empty(): bool {
		return 0 === $this->row_count();
	}
}
