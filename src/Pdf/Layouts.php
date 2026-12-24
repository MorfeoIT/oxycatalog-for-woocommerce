<?php
/**
 * The layouts a shop can choose between.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Pdf;

use Oxysoft\OxyCatalog\Domain\CatalogRequest;

/*
 * The exceptions in this file name template paths and layout identifiers written
 * by us, and are read in a log by whoever is fixing them — never printed to a
 * shop's customers. Escaping them would put HTML entities in a stack trace.
 */
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * A register of layouts, keyed by name.
 *
 * The free plugin puts one in it. PRO adds the grid, the full-page sheet, the
 * cover and the contents page — by adding, not by replacing, so that a shop
 * whose licence has lapsed keeps the table it has always had instead of finding
 * a screen that no longer works.
 */
final class Layouts {

	/**
	 * The layouts, by key.
	 *
	 * @var array<string, LayoutInterface>
	 */
	private array $layouts = array();

	/**
	 * Add a layout, or replace one of the same name.
	 *
	 * @param LayoutInterface $layout The layout.
	 * @return void
	 */
	public function add( LayoutInterface $layout ): void {
		$this->layouts[ $layout->key() ] = $layout;
	}

	/**
	 * Whether a layout exists.
	 *
	 * @param string $key Layout name.
	 * @return bool
	 */
	public function has( string $key ): bool {
		return isset( $this->layouts[ $key ] );
	}

	/**
	 * Every layout name, for narrowing a request.
	 *
	 * @return list<string>
	 */
	public function keys(): array {
		return array_keys( $this->layouts );
	}

	/**
	 * The names, for a dropdown.
	 *
	 * @return array<string, string>
	 */
	public function labels(): array {
		$labels = array();

		foreach ( $this->layouts as $key => $layout ) {
			$labels[ $key ] = $layout->label();
		}

		return $labels;
	}

	/**
	 * Get a layout, falling back to the table.
	 *
	 * Falling back rather than failing is deliberate: the request that asks for a
	 * layout PRO used to provide is what a lapsed licence looks like, and the
	 * right answer to it is a plainer catalogue.
	 *
	 * @param string $key Layout name.
	 * @return LayoutInterface
	 *
	 * @throws PdfException If not even the table is registered, which would mean
	 *                      an add-on had unregistered it.
	 */
	public function get( string $key ): LayoutInterface {
		if ( isset( $this->layouts[ $key ] ) ) {
			return $this->layouts[ $key ];
		}

		if ( isset( $this->layouts[ CatalogRequest::LAYOUT_TABLE ] ) ) {
			return $this->layouts[ CatalogRequest::LAYOUT_TABLE ];
		}

		throw new PdfException( sprintf( 'No layout is registered under "%s", and the table is gone too.', $key ) );
	}
}
