<?php
/**
 * What was asked for.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Domain;

/**
 * One press of the Generate button, as a value.
 *
 * It exists so that the thing being asked for can be checked, stored and — from
 * PRO's saved profiles — replayed, without any of that needing a form, a nonce
 * or a database. Everything arrives already narrowed to what it must be: the
 * category ids are positive integers, the layout is one of the layouts that
 * exist, and the fields are booleans.
 */
final class CatalogRequest {

	/**
	 * The one layout the free plugin ships.
	 */
	public const LAYOUT_TABLE = 'table';

	/**
	 * The fields that can be turned on and off, and their defaults.
	 *
	 * @var array<string, bool>
	 */
	private const FIELDS = array(
		'image'   => true,
		'sku'     => true,
		'price'   => true,
		'excerpt' => true,
		'stock'   => false,
	);

	/**
	 * Build a request.
	 *
	 * @param list<int>           $category_ids       What was ticked. Empty means the whole shop.
	 * @param bool                $include_children   Bring the subcategories along.
	 * @param bool                $hide_empty         Drop headings with nothing under them.
	 * @param bool                $exclude_outofstock Leave out what cannot be sold.
	 * @param array<string, bool> $fields             Which columns appear.
	 * @param string              $layout             Which layout renders it.
	 * @param string              $title              What the shop calls this catalogue.
	 */
	public function __construct(
		public readonly array $category_ids = array(),
		public readonly bool $include_children = true,
		public readonly bool $hide_empty = true,
		public readonly bool $exclude_outofstock = false,
		public readonly array $fields = self::FIELDS,
		public readonly string $layout = self::LAYOUT_TABLE,
		public readonly string $title = ''
	) {
	}

	/**
	 * Whether a field is printed.
	 *
	 * A field nobody has heard of is off. Answering "on" to an unknown name is
	 * how a typo in a template quietly adds a column.
	 *
	 * @param string $field Field name.
	 * @return bool
	 */
	public function shows( string $field ): bool {
		return ( $this->fields[ $field ] ?? false ) && array_key_exists( $field, self::FIELDS );
	}

	/**
	 * Whether the request covers the whole shop.
	 *
	 * @return bool
	 */
	public function is_whole_shop(): bool {
		return array() === $this->category_ids;
	}

	/**
	 * As it is stored, so that a queued job can be replayed later.
	 *
	 * The shape from_array() reads, so that a request written today is still
	 * readable by the worker that picks it up in a minute — or by the same worker
	 * after an update, which is the case that actually bites.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'category_ids'       => $this->category_ids,
			'include_children'   => $this->include_children,
			'hide_empty'         => $this->hide_empty,
			'exclude_outofstock' => $this->exclude_outofstock,
			'fields'             => $this->fields,
			'layout'             => $this->layout,
			'title'              => $this->title,
		);
	}

	/**
	 * Build from posted or stored values.
	 *
	 * Nothing here trusts its input: this is what a form hands over.
	 *
	 * @param array<string, mixed> $data       Raw values.
	 * @param list<string>         $layouts    Layout names that actually exist. PRO adds to this.
	 * @return self
	 */
	public static function from_array( array $data, array $layouts = array( self::LAYOUT_TABLE ) ): self {
		$flag = static fn ( string $key, bool $fallback ): bool =>
			array_key_exists( $key, $data ) ? (bool) $data[ $key ] : $fallback;

		$ids = array();

		if ( isset( $data['category_ids'] ) && is_array( $data['category_ids'] ) ) {
			foreach ( $data['category_ids'] as $id ) {
				if ( is_numeric( $id ) && (int) $id > 0 ) {
					$ids[ (int) $id ] = true;
				}
			}
		}

		$fields = array();

		foreach ( self::FIELDS as $name => $default_value ) {
			$fields[ $name ] = isset( $data['fields'] ) && is_array( $data['fields'] )
				? (bool) ( $data['fields'][ $name ] ?? false )
				: $default_value;
		}

		$layout = isset( $data['layout'] ) && is_string( $data['layout'] ) ? $data['layout'] : self::LAYOUT_TABLE;

		// An unknown layout falls back to the table rather than failing. That is
		// what a shop looks like the day a PRO licence lapses: the setting still
		// says 'grid', the layout is gone, and the right answer is a plainer
		// catalogue, not a screen that refuses to work.
		if ( ! in_array( $layout, $layouts, true ) ) {
			$layout = self::LAYOUT_TABLE;
		}

		return new self(
			array_map( 'intval', array_keys( $ids ) ),
			$flag( 'include_children', true ),
			$flag( 'hide_empty', true ),
			$flag( 'exclude_outofstock', false ),
			$fields,
			$layout,
			isset( $data['title'] ) && is_scalar( $data['title'] ) ? trim( (string) $data['title'] ) : ''
		);
	}
}
