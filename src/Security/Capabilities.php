<?php
/**
 * Who is allowed to build a catalogue.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Security;

/**
 * One capability, granted to the roles that already run the shop.
 *
 * A dedicated capability rather than a bare `manage_woocommerce` check, because
 * generating a catalogue is a job a shop may well want to hand to somebody who
 * is not allowed to change prices — and a membership plugin can only grant what
 * has a name.
 */
final class Capabilities {

	/**
	 * The capability that guards every screen and every download.
	 */
	public const GENERATE = 'oxycatalog_generate';

	/**
	 * The roles that get it on activation.
	 *
	 * @var list<string>
	 */
	private const ROLES = array( 'administrator', 'shop_manager' );

	/**
	 * Grant the capability to the shop's roles.
	 *
	 * Called on activation and again on `init`. The second call is not
	 * belt-and-braces: `shop_manager` is created by WooCommerce, and on the
	 * request that activates both plugins at once it does not exist yet at
	 * activation time. Without the retry the shop manager would be locked out
	 * until somebody thought to deactivate and reactivate.
	 *
	 * @return void
	 */
	public static function grant(): void {
		foreach ( self::ROLES as $role_name ) {
			$role = get_role( $role_name );

			if ( null === $role || $role->has_cap( self::GENERATE ) ) {
				continue;
			}

			$role->add_cap( self::GENERATE );
		}
	}

	/**
	 * Take it back. Used by uninstall, never by deactivation.
	 *
	 * @return void
	 */
	public static function revoke(): void {
		foreach ( self::ROLES as $role_name ) {
			$role = get_role( $role_name );

			if ( null === $role ) {
				continue;
			}

			$role->remove_cap( self::GENERATE );
		}
	}

	/**
	 * Whether the current user may build and download catalogues.
	 *
	 * @return bool
	 */
	public static function current_user_may(): bool {
		return current_user_can( self::GENERATE );
	}
}
