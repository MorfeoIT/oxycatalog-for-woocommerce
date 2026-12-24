<?php
/**
 * What OxyCatalog needs from WooCommerce, and what it promises back.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Infrastructure;

use Automattic\WooCommerce\Utilities\FeaturesUtil;

use const Oxysoft\OxyCatalog\MIN_WC;
use const Oxysoft\OxyCatalog\PLUGIN_FILE;

/**
 * The one place that knows WooCommerce exists at all.
 *
 * Everything else reads products and categories through WooCommerce's own CRUD
 * and the term API. Nothing queries wp_posts or wp_postmeta for product data,
 * and nothing may start to: a shop that changes how it stores products would
 * silently get a catalogue missing half of them.
 */
final class WooCommerce {

	/**
	 * Whether WooCommerce is present and new enough.
	 *
	 * @return bool
	 */
	public static function is_usable(): bool {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return false;
		}

		return version_compare( self::version(), MIN_WC, '>=' );
	}

	/**
	 * The running WooCommerce version, or 0 when there is none.
	 *
	 * @return string
	 */
	public static function version(): string {
		return defined( 'WC_VERSION' ) ? (string) constant( 'WC_VERSION' ) : '0';
	}

	/**
	 * Whether the queue that runs long jobs is available.
	 *
	 * Action Scheduler arrives with WooCommerce, so this is all but always true.
	 * It is asked anyway because building a catalogue of a few hundred products
	 * inside one admin request is how a plugin earns a white page, and refusing
	 * up front is better than timing out at 80%.
	 *
	 * @return bool
	 */
	public static function queue_available(): bool {
		return function_exists( 'as_enqueue_async_action' ) && function_exists( 'WC' );
	}

	/**
	 * Tell WooCommerce which of its features this plugin is built for.
	 *
	 * OxyCatalog never touches an order, so HPOS cannot affect it — but without
	 * the declaration WooCommerce warns the shop owner that the plugin is
	 * incompatible and, on some settings, refuses to let them turn HPOS on.
	 *
	 * @return void
	 */
	public static function declare_compatibility(): void {
		if ( ! class_exists( FeaturesUtil::class ) ) {
			return;
		}

		FeaturesUtil::declare_compatibility( 'custom_order_tables', PLUGIN_FILE, true );
		FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PLUGIN_FILE, true );
	}

	/**
	 * Say why nothing happened.
	 *
	 * @return void
	 */
	public static function missing_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$message = class_exists( 'WooCommerce' )
			? sprintf(
				/* translators: 1: required WooCommerce version, 2: the WooCommerce version running on this site. */
				__( 'OxyCatalog needs WooCommerce %1$s or later. This site runs %2$s, so OxyCatalog has not been started.', 'oxycatalog-for-woocommerce' ),
				MIN_WC,
				self::version()
			)
			: __( 'OxyCatalog needs WooCommerce, which is not active. There are no products to build a catalogue from until it is.', 'oxycatalog-for-woocommerce' );

		printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $message ) );
	}
}
