<?php
/**
 * The one row of options.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Settings;

/**
 * Everything the plugin remembers between one catalogue and the next.
 *
 * One option, not fifteen: a catalogue's settings are read together and written
 * together, and fifteen rows would be fifteen autoloaded queries for a screen
 * most shops open once a month. Autoload is off for the same reason.
 */
final class Settings {

	/**
	 * The option name.
	 */
	public const OPTION = 'oxycatalog_settings';

	/**
	 * Defaults, and by extension the shape of the option.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(

			/*
			 * The layout. One value here, 'table', and it is the only one the
			 * free plugin ships. The key exists all the same, because PRO adds
			 * its layouts to the same list rather than to a parallel setting of
			 * its own — a shop that lets its licence lapse then falls back to the
			 * table instead of finding a screen that no longer works.
			 */
			'layout'             => 'table',
			'image_size'         => 'woocommerce_thumbnail',

			// Which fields appear on a row.
			'show_image'         => true,
			'show_sku'           => true,
			'show_price'         => true,
			'show_excerpt'       => true,
			'show_stock'         => false,

			// Which products get in.
			'include_children'   => true,
			'hide_empty'         => true,
			'exclude_outofstock' => false,

			// Navigation. Bookmarks, not a printed contents page: that is PRO.
			'bookmarks'          => true,

			// Page.
			'page_size'          => 'A4',
			'page_orientation'   => 'portrait',
			'margin_mm'          => 15,
		);
	}

	/**
	 * The stored settings, with defaults filled in for anything missing.
	 *
	 * Missing keys are normal, not a fault: they are what a site upgraded from an
	 * older version looks like.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return array_merge( self::defaults(), $stored );
	}

	/**
	 * One setting.
	 *
	 * @param string $key     Setting name.
	 * @param mixed  $default_value Returned when the setting has no default and no value.
	 * @return mixed
	 */
	public static function get( string $key, $default_value = null ) {
		$all = self::all();

		return array_key_exists( $key, $all ) ? $all[ $key ] : $default_value;
	}

	/**
	 * Write the defaults on activation, without touching what is already there.
	 *
	 * @return void
	 */
	public static function install_defaults(): void {
		add_option( self::OPTION, self::defaults(), '', false );
	}
}
