<?php
/**
 * How many products a selection would print.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Catalog;

/**
 * Counts printings, in one query, for the whole tree at once.
 *
 * **Printings, not products.** A product filed in both "Tools" and "Hammers"
 * is printed under both, so it counts twice — which is the number that predicts
 * how long the job takes and how many pages come out, and therefore the number
 * the screen has to show.
 *
 * **One query for every category, not one query per category.** A shop with two
 * hundred categories would otherwise cost two hundred round trips every time
 * somebody ticks a box. Grouping in the database gives the count beside each
 * category and the total, together, from a single pass.
 *
 * That is why this reaches for `$wpdb` where the rest of the plugin uses
 * WooCommerce's own API: there is no WooCommerce call that answers "how many
 * published products in each of these categories, ignoring the ones hidden from
 * the catalogue", and doing it with WP_Query means the round trips this exists
 * to avoid.
 */
final class ProductCounter {

	/**
	 * How long a count stays good.
	 *
	 * Short on purpose: it exists so that ticking five boxes in a row does not
	 * ask the database five times, not to remember anything between one visit
	 * and the next.
	 */
	private const CACHE_TTL = 120;

	/**
	 * Count the products in every category at once.
	 *
	 * How many sit directly in each one, with the subcategories not included:
	 * those get sections of their own, and counting them twice would make the
	 * estimate promise a catalogue twice the size of the one that comes out.
	 *
	 * @param bool $exclude_outofstock Leave out what cannot be sold.
	 * @return array<int, int> Count by term id. Categories with none are absent.
	 */
	public function per_category( bool $exclude_outofstock ): array {
		$key    = 'oxycatalog_counts_' . ( $exclude_outofstock ? 'instock' : 'all' );
		$cached = get_transient( $key );

		if ( is_array( $cached ) ) {
			/**
			 * What this method stored on an earlier call.
			 *
			 * @var array<int, int> $cached
			 */
			return $cached;
		}

		$counts = $this->query( $exclude_outofstock );

		set_transient( $key, $counts, self::CACHE_TTL );

		return $counts;
	}

	/**
	 * How many rows a selection would print.
	 *
	 * @param list<int> $term_ids           The categories that will get a section.
	 * @param bool      $exclude_outofstock Leave out what cannot be sold.
	 * @return int
	 */
	public function printings( array $term_ids, bool $exclude_outofstock ): int {
		$counts = $this->per_category( $exclude_outofstock );
		$total  = 0;

		foreach ( $term_ids as $term_id ) {
			$total += $counts[ $term_id ] ?? 0;
		}

		return $total;
	}

	/**
	 * Forget the counts.
	 *
	 * @return void
	 */
	public function forget(): void {
		delete_transient( 'oxycatalog_counts_instock' );
		delete_transient( 'oxycatalog_counts_all' );
	}

	/**
	 * Ask the database.
	 *
	 * The query is a **constant string**. There was a version of this that built
	 * the list of placeholders from a count, and it was prepared correctly — but
	 * a query assembled at run time cannot be read as safe by anything that is
	 * not running it, which includes the plugin directory's own review. Two
	 * placeholders, always both there, with 0 standing for "nothing to exclude",
	 * costs a comparison against a row id that does not exist and buys a query
	 * anybody can see the whole of.
	 *
	 * @param bool $exclude_outofstock Leave out what cannot be sold.
	 * @return array<int, int>
	 */
	private function query( bool $exclude_outofstock ): array {
		global $wpdb;

		$hidden      = $this->visibility_term_id( 'exclude-from-catalog' );
		$unavailable = $exclude_outofstock ? $this->visibility_term_id( 'outofstock' ) : 0;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- See the note on the class: one grouped query replaces one per category, and per_category() caches the result in a transient.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tt.term_id AS term_id, COUNT(*) AS total
				FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
				WHERE tt.taxonomy = %s
				AND p.post_type = 'product'
				AND p.post_status = 'publish'
				AND NOT EXISTS (
					SELECT 1 FROM {$wpdb->term_relationships} marker
					WHERE marker.object_id = p.ID
					AND marker.term_taxonomy_id IN ( %d, %d )
				)
				GROUP BY tt.term_id",
				CategorySource::TAXONOMY,
				$hidden,
				$unavailable
			),
			ARRAY_A
		);

		$counts = array();

		if ( ! is_array( $rows ) ) {
			return $counts;
		}

		foreach ( $rows as $row ) {
			$counts[ (int) $row['term_id'] ] = (int) $row['total'];
		}

		return $counts;
	}

	/**
	 * The term_taxonomy_id of one of WooCommerce's visibility markers.
	 *
	 * `term_taxonomy_id`, not `term_id`: that is what the relationships table
	 * holds, and on most installs the two numbers happen to be equal, which is
	 * exactly what makes the mistake survive testing.
	 *
	 * 0 when the marker does not exist — a shop where nothing has ever been
	 * hidden. It is a row id nothing can match, which is what the query wants.
	 *
	 * @param string $name Which marker.
	 * @return int
	 */
	private function visibility_term_id( string $name ): int {
		$term = get_term_by( 'name', $name, 'product_visibility' );

		return $term instanceof \WP_Term ? (int) $term->term_taxonomy_id : 0;
	}
}
