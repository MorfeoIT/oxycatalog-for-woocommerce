<?php
/**
 * The entry in the WooCommerce menu.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Admin;

use Oxysoft\OxyCatalog\Security\Capabilities;

/**
 * Under WooCommerce, not at the top level.
 *
 * A shop's admin menu is already long, and a catalogue is a WooCommerce job.
 */
final class Menu {

	/**
	 * The page slug.
	 */
	public const SLUG = 'oxycatalog';

	/**
	 * The screen this page shows.
	 *
	 * @var Screen
	 */
	private Screen $screen;

	/**
	 * Say which screen this page shows.
	 *
	 * @param Screen $screen The screen.
	 */
	public function __construct( Screen $screen ) {
		$this->screen = $screen;
	}

	/**
	 * Hook the menu up.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
	}

	/**
	 * Add the submenu page.
	 *
	 * @return void
	 */
	public function add_page(): void {
		add_submenu_page(
			'woocommerce',
			__( 'PDF Catalogue', 'oxycatalog-for-woocommerce' ),
			__( 'PDF Catalogue', 'oxycatalog-for-woocommerce' ),
			Capabilities::GENERATE,
			self::SLUG,
			array( $this->screen, 'render' )
		);
	}

	/**
	 * Where the screen lives.
	 *
	 * @return string
	 */
	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	/**
	 * Whether the current user may open it.
	 *
	 * The menu decides who sees the link, not who can reach the URL, so the
	 * screen checks again for itself.
	 *
	 * @return bool
	 */
	public static function reachable(): bool {
		return Capabilities::current_user_may();
	}
}
