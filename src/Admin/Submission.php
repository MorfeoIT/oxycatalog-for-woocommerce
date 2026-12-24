<?php
/**
 * What the form sent, once it has been proved to be genuine.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Admin;

use Oxysoft\OxyCatalog\Domain\CatalogRequest;
use Oxysoft\OxyCatalog\Security\Capabilities;
use Oxysoft\OxyCatalog\Settings\Settings;

/**
 * The only place that reads the form.
 *
 * One class, because there is exactly one order in which this may happen: prove
 * who is asking, prove they meant to ask, and only then look at what they sent.
 * Spread across a screen and a handler, that order is something a future edit
 * can quietly break.
 *
 * Nothing here trusts a value. Category ids become positive integers, the layout
 * becomes one that exists, the fields become booleans, the title becomes text —
 * and every one of those narrowings happens in the Domain, which is why the
 * rules can be checked without a browser.
 */
final class Submission {

	/**
	 * The nonce's name.
	 */
	public const NONCE = 'oxycatalog_generate';

	/**
	 * The admin-post action.
	 */
	public const ACTION = 'oxycatalog_generate';

	/**
	 * What was asked for.
	 *
	 * @var CatalogRequest
	 */
	public readonly CatalogRequest $request;

	/**
	 * The page settings that came with it.
	 *
	 * @var array<string, mixed>
	 */
	public readonly array $settings;

	/**
	 * Hold a form that has already been proved genuine.
	 *
	 * @param CatalogRequest       $request  What was asked for.
	 * @param array<string, mixed> $settings The page settings.
	 */
	private function __construct( CatalogRequest $request, array $settings ) {
		$this->request  = $request;
		$this->settings = $settings;
	}

	/**
	 * Read the form, if it is genuine.
	 *
	 * @param list<string> $layouts Layout names that actually exist.
	 * @return self|null Null when the request is not one this screen sent.
	 */
	public static function from_post( array $layouts ): ?self {
		if ( ! Capabilities::current_user_may() ) {
			return null;
		}

		if ( ! isset( $_POST[ self::NONCE ] ) ) {
			return null;
		}

		$nonce = sanitize_text_field( wp_unslash( (string) $_POST[ self::NONCE ] ) );

		if ( ! wp_verify_nonce( $nonce, self::ACTION ) ) {
			return null;
		}

		// Everything past this point is a proven request from somebody entitled to
		// make it. It is still not trusted: proven is not the same as correct.
		$raw = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified immediately above; every value below is narrowed before use.

		if ( ! is_array( $raw ) ) {
			return null;
		}

		return new self(
			CatalogRequest::from_array( self::request_values( $raw ), $layouts ),
			self::page_values( $raw )
		);
	}

	/**
	 * The parts of the form that describe the catalogue.
	 *
	 * @param array<string, mixed> $raw What was posted, unslashed.
	 * @return array<string, mixed>
	 */
	private static function request_values( array $raw ): array {
		$ids = array();

		if ( isset( $raw['category_ids'] ) && is_array( $raw['category_ids'] ) ) {
			foreach ( $raw['category_ids'] as $id ) {
				$ids[] = absint( $id );
			}
		}

		$fields = array();

		if ( isset( $raw['fields'] ) && is_array( $raw['fields'] ) ) {
			foreach ( array_keys( $raw['fields'] ) as $name ) {
				$fields[ sanitize_key( (string) $name ) ] = true;
			}
		}

		return array(
			'category_ids'       => $ids,
			// An unticked checkbox sends nothing at all, so absent has to mean off.
			'include_children'   => isset( $raw['include_children'] ),
			'hide_empty'         => isset( $raw['hide_empty'] ),
			'exclude_outofstock' => isset( $raw['exclude_outofstock'] ),
			'fields'             => $fields,
			'layout'             => isset( $raw['layout'] ) ? sanitize_key( (string) $raw['layout'] ) : '',
			'title'              => isset( $raw['title'] ) ? sanitize_text_field( (string) $raw['title'] ) : '',
		);
	}

	/**
	 * The parts of the form that describe the paper.
	 *
	 * @param array<string, mixed> $raw What was posted, unslashed.
	 * @return array<string, mixed>
	 */
	private static function page_values( array $raw ): array {
		$defaults = Settings::defaults();

		return array(
			'page_size'        => isset( $raw['page_size'] )
				? sanitize_text_field( (string) $raw['page_size'] )
				: (string) $defaults['page_size'],
			'page_orientation' => isset( $raw['page_orientation'] ) && 'landscape' === $raw['page_orientation']
				? 'landscape'
				: 'portrait',
			'margin_mm'        => isset( $raw['margin_mm'] ) && is_numeric( $raw['margin_mm'] )
				? (float) $raw['margin_mm']
				: (float) $defaults['margin_mm'],
			'image_size'       => isset( $raw['image_size'] )
				? sanitize_key( (string) $raw['image_size'] )
				: (string) $defaults['image_size'],
		);
	}

	/**
	 * Remember these choices, so the screen opens where it was left.
	 *
	 * @return void
	 */
	public function remember(): void {
		$stored = Settings::all();

		$stored['layout']             = $this->request->layout;
		$stored['include_children']   = $this->request->include_children;
		$stored['hide_empty']         = $this->request->hide_empty;
		$stored['exclude_outofstock'] = $this->request->exclude_outofstock;

		foreach ( array( 'image', 'sku', 'price', 'excerpt', 'stock' ) as $field ) {
			$stored[ 'show_' . $field ] = $this->request->shows( $field );
		}

		foreach ( $this->settings as $key => $value ) {
			$stored[ $key ] = $value;
		}

		update_option( Settings::OPTION, $stored, false );
	}
}
