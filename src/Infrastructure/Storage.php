<?php
/**
 * Where generated catalogues live, and why they are hard to stumble on.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Infrastructure;

/**
 * The plugin's working directory inside uploads.
 *
 * A catalogue is not a secret in the way an invoice is, but it is not public
 * either: it can carry cost-side prices, unreleased products, or a reseller
 * price list. So it is served by PHP, behind the capability, and never linked.
 *
 * The directory name carries a random suffix, decided once per site and kept in
 * an option. That is the part that actually protects the files. The `.htaccess`
 * written next to them is a second lock for Apache only — where nginx sits in
 * front, it serves the file itself and never reads that file. Anyone tempted to
 * rely on it should check with curl first.
 */
final class Storage {

	/**
	 * The option holding this site's directory suffix.
	 */
	public const SUFFIX_OPTION = 'oxycatalog_storage_suffix';

	/**
	 * Create the working directory and its guards.
	 *
	 * Safe to call repeatedly: it is called on activation and again before every
	 * generation, because uploads directories get cleaned out by hosting panels
	 * and by people.
	 *
	 * @return string Absolute path to the directory, with a trailing slash.
	 */
	public static function prepare(): string {
		$path = self::path();

		if ( ! is_dir( $path ) ) {
			wp_mkdir_p( $path );
		}

		self::write_guard( $path . '.htaccess', "# OxyCatalog\nRequire all denied\n" );
		self::write_guard( $path . 'index.html', '' );

		return $path;
	}

	/**
	 * Absolute path to the working directory, with a trailing slash.
	 *
	 * @return string
	 */
	public static function path(): string {
		$uploads = wp_upload_dir();

		return trailingslashit( $uploads['basedir'] ) . 'oxycatalog-' . self::suffix() . '/';
	}

	/**
	 * The per-site random suffix, created the first time it is asked for.
	 *
	 * @return string
	 */
	public static function suffix(): string {
		$suffix = get_option( self::SUFFIX_OPTION, '' );

		if ( is_string( $suffix ) && 1 === preg_match( '/^[a-f0-9]{16}$/', $suffix ) ) {
			return $suffix;
		}

		$suffix = wp_generate_password( 16, false, false );
		$suffix = substr( hash( 'sha256', $suffix . wp_salt( 'nonce' ) ), 0, 16 );

		update_option( self::SUFFIX_OPTION, $suffix, false );

		return $suffix;
	}

	/**
	 * Write a guard file, but never overwrite one that is already there.
	 *
	 * @param string $path     Absolute path.
	 * @param string $contents What to write.
	 * @return void
	 */
	private static function write_guard( string $path, string $contents ): void {
		if ( file_exists( $path ) ) {
			return;
		}

		global $wp_filesystem;

		if ( ! $wp_filesystem instanceof \WP_Filesystem_Base ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		if ( $wp_filesystem instanceof \WP_Filesystem_Base ) {
			$wp_filesystem->put_contents( $path, $contents, FS_CHMOD_FILE );
		}
	}
}
