<?php
/**
 * Turning a shop into a catalogue.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Catalog;

use Oxysoft\OxyCatalog\Domain\Catalog;
use Oxysoft\OxyCatalog\Domain\CatalogRequest;
use Oxysoft\OxyCatalog\Domain\Category;
use Oxysoft\OxyCatalog\Domain\ProductRow;
use Oxysoft\OxyCatalog\Domain\Section;
use Oxysoft\OxyCatalog\Pdf\ImageResolver;
use WC_Product;
use WP_Post;
use WP_Query;

/**
 * Reads WooCommerce, hands back a Catalog.
 *
 * This is the seam. Above it, nothing knows what a product post type is; below
 * it, nothing decides what a catalogue looks like. PRO replaces layouts and
 * price resolvers, never this: one query, written once, is what keeps a PRO
 * catalogue and a free one describing the same shop.
 *
 * **Products are asked for one category at a time, without their children.**
 * A product filed in both "Tools" and "Hammers" appears under both headings,
 * which is what a paper catalogue is for, and asking WooCommerce to include
 * children would instead print every product again under every ancestor.
 */
final class CatalogBuilder {

	/**
	 * How many products to fetch at once.
	 *
	 * Not `-1`. A shop with twenty thousand products would otherwise hydrate
	 * twenty thousand WC_Product objects before the first row was written.
	 */
	private const BATCH = 200;

	/**
	 * Where the categories come from.
	 *
	 * @var CategorySource
	 */
	private CategorySource $categories;

	/**
	 * Where the pictures come from.
	 *
	 * @var ImageResolver
	 */
	private ImageResolver $images;

	/**
	 * Wire the two things a catalogue is built from.
	 *
	 * @param CategorySource $categories The shop's category tree.
	 * @param ImageResolver  $images     Product pictures, resolved to disk.
	 */
	public function __construct( CategorySource $categories, ImageResolver $images ) {
		$this->categories = $categories;
		$this->images     = $images;
	}

	/**
	 * Build the catalogue that was asked for.
	 *
	 * @param CatalogRequest $request   What was asked for.
	 * @param string         $image_size Which registered size to print.
	 * @return Catalog
	 */
	public function build( CatalogRequest $request, string $image_size = 'woocommerce_thumbnail' ): Catalog {
		$tree = $this->categories->tree();

		$wanted = $request->is_whole_shop()
			? array_map(
				static fn ( Category $category ): int => $category->id,
				$tree->in_document_order()
			)
			: $tree->expand( $request->category_ids, $request->include_children );

		$sections = array();

		foreach ( $wanted as $category_id ) {
			$category = $tree->find( $category_id );

			if ( null === $category ) {
				continue;
			}

			$sections[] = new Section(
				$category->id,
				$category->name,
				$category->depth,
				$this->rows( $category->id, $request, $image_size ),
				$category->slug
			);
		}

		$catalog = new Catalog( $sections, $request->title );

		return $request->hide_empty ? $catalog->pruned() : $catalog;
	}

	/**
	 * The products filed directly in one category.
	 *
	 * @param int            $category_id The category.
	 * @param CatalogRequest $request     What was asked for.
	 * @param string         $image_size  Which registered size to print.
	 * @return list<ProductRow>
	 */
	private function rows( int $category_id, CatalogRequest $request, string $image_size ): array {
		$rows = array();
		$page = 1;

		do {
			$query = new WP_Query(
				array(
					'post_type'              => 'product',
					'post_status'            => 'publish',
					'posts_per_page'         => self::BATCH,
					'paged'                  => $page,
					'orderby'                => array(
						'menu_order' => 'ASC',
						'title'      => 'ASC',
					),
					'fields'                 => 'ids',
					'ignore_sticky_posts'    => true,
					'no_found_rows'          => false,
					'update_post_term_cache' => false,
					'tax_query'              => $this->taxonomy_filter( $category_id, $request ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Selecting a category is the entire job.
				)
			);

			foreach ( $query->posts as $found ) {
				// 'fields' => 'ids' above means these are ids, but WP_Query's own
				// signature does not promise that, and a filter on the query can
				// change it. Narrowing here costs nothing and keeps the promise.
				$product_id = $found instanceof WP_Post ? (int) $found->ID : (int) $found;

				$row = $this->row( $product_id, $request, $image_size );

				if ( null !== $row ) {
					$rows[] = $row;
				}
			}

			$total = (int) $query->max_num_pages;

			wp_reset_postdata();

			++$page;
		} while ( $page <= $total );

		return $rows;
	}

	/**
	 * Which products the query is allowed to return.
	 *
	 * @param int            $category_id The category.
	 * @param CatalogRequest $request     What was asked for.
	 * @return array<int|string, mixed>
	 */
	private function taxonomy_filter( int $category_id, CatalogRequest $request ): array {
		$filter = array(
			'relation' => 'AND',
			array(
				'taxonomy'         => CategorySource::TAXONOMY,
				'field'            => 'term_id',
				'terms'            => array( $category_id ),
				// See the note on the class: children get their own section.
				'include_children' => false,
			),
			// A product the shop has hidden from its own catalogue does not belong
			// in a printed one either. This is the same term WooCommerce uses for
			// the "Hidden" catalogue visibility.
			array(
				'taxonomy' => 'product_visibility',
				'field'    => 'name',
				'terms'    => array( 'exclude-from-catalog' ),
				'operator' => 'NOT IN',
			),
		);

		if ( $request->exclude_outofstock ) {
			$filter[] = array(
				'taxonomy' => 'product_visibility',
				'field'    => 'name',
				'terms'    => array( 'outofstock' ),
				'operator' => 'NOT IN',
			);
		}

		return $filter;
	}

	/**
	 * One product, as a row.
	 *
	 * @param int            $product_id The product.
	 * @param CatalogRequest $request    What was asked for.
	 * @param string         $image_size Which registered size to print.
	 * @return ProductRow|null Null when the product cannot be loaded.
	 */
	private function row( int $product_id, CatalogRequest $request, string $image_size ): ?ProductRow {
		$product = wc_get_product( $product_id );

		if ( ! $product instanceof WC_Product ) {
			return null;
		}

		$image = '';

		if ( $request->shows( 'image' ) ) {
			$image = $this->images->path( (int) $product->get_image_id(), $image_size );
		}

		$row = new ProductRow(
			$product_id,
			$product->get_name(),
			$request->shows( 'sku' ) ? $product->get_sku() : '',
			$request->shows( 'price' ) ? $this->price( $product ) : '',
			$request->shows( 'excerpt' ) ? $this->excerpt( $product ) : '',
			$request->shows( 'stock' ) ? $this->availability( $product ) : '',
			$image,
			(int) $product->get_menu_order()
		);

		/**
		 * Filters one row before it is printed.
		 *
		 * @since 0.1.0
		 *
		 * @param ProductRow $row     The row.
		 * @param WC_Product $product The product it came from.
		 * @param CatalogRequest $request What was asked for.
		 */
		return apply_filters( 'oxycatalog_product_row', $row, $product, $request );
	}

	/**
	 * Whether the product can be had, in words.
	 *
	 * Not simply WooCommerce's own `wc_get_stock_html()`, and this is the one
	 * place the catalogue deliberately says more than the shop's pages do.
	 *
	 * That function returns what the shop has *chosen to display*: on a product
	 * that is in stock and not stock-managed — which is most products in most
	 * shops — it returns nothing at all. On a web page that is fine, because the
	 * absence of a warning means it can be bought. On paper it is a column with a
	 * heading and ninety empty cells, which reads as a broken catalogue.
	 *
	 * So the shop's own wording is used when there is any, and otherwise the
	 * stock status is stated plainly. What a printed catalogue owes the reader is
	 * the fact, not the shop's display preference.
	 *
	 * @param WC_Product $product The product.
	 * @return string
	 */
	private function availability( WC_Product $product ): string {
		$shop_says = trim( wp_strip_all_tags( wc_get_stock_html( $product ) ) );

		if ( '' !== $shop_says ) {
			return $shop_says;
		}

		switch ( $product->get_stock_status() ) {
			case 'outofstock':
				return __( 'Out of stock', 'oxycatalog-for-woocommerce' );

			case 'onbackorder':
				return __( 'On backorder', 'oxycatalog-for-woocommerce' );

			default:
				return __( 'In stock', 'oxycatalog-for-woocommerce' );
		}
	}

	/**
	 * The price, exactly as the shop's own pages show it.
	 *
	 * Taken from WooCommerce's formatted output and then stripped of markup,
	 * rather than read from the price field and formatted here. A catalogue that
	 * worked its own currency, separators and tax treatment out would sooner or
	 * later disagree with the shop, and a price list is the one document that may
	 * not do that.
	 *
	 * **The screen-reader spans have to go first, contents and all.** WooCommerce
	 * puts a spoken version of the price inside the visible one — for a variable
	 * product, `<span class="screen-reader-text">Price range: $39 through $71</span>`
	 * sits right after `$39 – $71`. Stripping tags keeps the text, so every
	 * variable product would print its price twice, the second time as an English
	 * sentence. It is invisible on a web page and impossible to miss on paper.
	 *
	 * @param WC_Product $product The product.
	 * @return string
	 */
	private function price( WC_Product $product ): string {
		return self::plain_price( $product->get_price_html() );
	}

	/**
	 * WooCommerce's price markup, reduced to what should be printed.
	 *
	 * Separate and public so that the rule can be checked on its own, with the
	 * markup WooCommerce actually produces, and without a shop. It was written
	 * from a real variable product on a real bench; the case it exists for is the
	 * kind that is invisible on a web page and impossible to miss on paper.
	 *
	 * @param string $html What get_price_html() returned.
	 * @return string
	 */
	public static function plain_price( string $html ): string {
		$visible = preg_replace(
			'#<span[^>]*class="[^"]*screen-reader-text[^"]*"[^>]*>.*?</span>#is',
			'',
			$html
		);

		if ( null !== $visible ) {
			$html = $visible;
		}

		$text = trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );

		// The markup between the ends of a range leaves two spaces behind, and a
		// "from" price can arrive with a stray one too.
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * The short description, as plain text.
	 *
	 * Shortcodes are stripped rather than run: a catalogue is built in the
	 * background, where a shortcode expecting a page around it either prints
	 * nothing useful or fails outright.
	 *
	 * @param WC_Product $product The product.
	 * @return string
	 */
	private function excerpt( WC_Product $product ): string {
		$text = strip_shortcodes( $product->get_short_description() );

		return trim( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) );
	}
}
