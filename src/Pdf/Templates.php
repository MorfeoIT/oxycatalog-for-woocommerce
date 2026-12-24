<?php
/**
 * Finding and running the markup a catalogue is made of.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Pdf;

use function Oxysoft\OxyCatalog\plugin_dir;

/*
 * The exceptions in this file name template paths and layout identifiers written
 * by us, and are read in a log by whoever is fixing them — never printed to a
 * shop's customers. Escaping them would put HTML entities in a stack trace.
 */
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * Templates, overridable from the theme.
 *
 * A shop that wants its own catalogue markup copies a file into
 * `oxycatalog/pdf/` in its theme and edits it there, which survives an update.
 * That is the ordinary WooCommerce arrangement and it is in the free plugin on
 * purpose: PRO sells more layouts, not the ability to change one.
 *
 * The child theme is looked at first, then the parent, then the plugin. Nothing
 * outside those three is ever included, whatever a filter says: a template name
 * that resolved to an arbitrary path would be a way to run any file on the
 * server.
 */
final class Templates {

	/**
	 * Where a theme puts its overrides.
	 */
	public const THEME_DIRECTORY = 'oxycatalog';

	/**
	 * Find a template.
	 *
	 * @param string $file Path under templates/, e.g. 'pdf/table.php'.
	 * @return string Absolute path.
	 *
	 * @throws PdfException If the plugin's own copy is missing too.
	 */
	public static function locate( string $file ): string {
		$file = ltrim( str_replace( '\\', '/', $file ), '/' );

		// A template name arrives from the plugin's own code today, and from a
		// filter tomorrow. Anything that could climb out of the templates
		// directory is refused rather than sanitised, because a "cleaned" path
		// that still resolves somewhere unexpected is the worse outcome.
		if ( '' === $file || str_contains( $file, '..' ) || ! str_ends_with( $file, '.php' ) ) {
			throw new PdfException( sprintf( 'Refusing to load "%s" as a template.', $file ) );
		}

		$candidates = array(
			trailingslashit( get_stylesheet_directory() ) . self::THEME_DIRECTORY . '/' . $file,
			trailingslashit( get_template_directory() ) . self::THEME_DIRECTORY . '/' . $file,
			plugin_dir() . 'templates/' . $file,
		);

		foreach ( $candidates as $candidate ) {
			if ( is_readable( $candidate ) ) {
				return $candidate;
			}
		}

		throw new PdfException( sprintf( 'No template found for "%s".', $file ) );
	}

	/**
	 * Run a template and return what it printed.
	 *
	 * @param string               $file Path under templates/.
	 * @param array<string, mixed> $vars Made available to the template by name.
	 * @return string
	 *
	 * @throws PdfException If the template is missing or refuses to load.
	 */
	public static function render( string $file, array $vars = array() ): string {
		$path = self::locate( $file );

		ob_start();

		// The keys come from this plugin's own call sites, never from a request.
		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract
		extract( $vars, EXTR_SKIP );

		include $path;

		$html = ob_get_clean();

		return false === $html ? '' : $html;
	}
}
