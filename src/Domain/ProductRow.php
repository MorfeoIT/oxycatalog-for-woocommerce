<?php
/**
 * One product, as it will be printed.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Domain;

/**
 * A row of the catalogue.
 *
 * Everything here is already a string, already formatted, already decided. The
 * price arrives as WooCommerce formatted it — with the shop's currency, its
 * separators and its tax setting applied — because a catalogue that re-derived
 * that would sooner or later print a different price from the shop's own pages,
 * which is the one mistake a price list is not allowed to make.
 *
 * `image_path` is an absolute path on disk, not a URL. The PDF engine renders
 * with the network switched off: a URL here would either fetch something while
 * rendering, which is how a catalogue becomes a way to make the server issue
 * requests, or silently print nothing.
 */
final class ProductRow {

	/**
	 * Build a row.
	 *
	 * @param int    $product_id Product id, for filters and reporting.
	 * @param string $name       As it will be printed.
	 * @param string $sku        SKU, empty when the product has none.
	 * @param string $price      Formatted by WooCommerce; a range for variable products.
	 * @param string $excerpt    Short description, already stripped of markup.
	 * @param string $stock      Availability, as a phrase rather than a number.
	 * @param string $image_path Absolute path to an image on disk, empty when there is none.
	 * @param int    $menu_order The shop's own ordering.
	 */
	public function __construct(
		public readonly int $product_id,
		public readonly string $name,
		public readonly string $sku = '',
		public readonly string $price = '',
		public readonly string $excerpt = '',
		public readonly string $stock = '',
		public readonly string $image_path = '',
		public readonly int $menu_order = 0
	) {
	}

	/**
	 * Whether this row has an image to print.
	 *
	 * @return bool
	 */
	public function has_image(): bool {
		return '' !== $this->image_path;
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
			max( 0, $int( 'product_id' ) ),
			$string( 'name' ),
			$string( 'sku' ),
			$string( 'price' ),
			$string( 'excerpt' ),
			$string( 'stock' ),
			$string( 'image_path' ),
			$int( 'menu_order' )
		);
	}
}
