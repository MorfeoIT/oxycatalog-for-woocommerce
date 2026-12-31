<?php
/**
 * Plugin Name:       OxyCatalog – PDF Product Catalog for WooCommerce
 * Plugin URI:        https://oxywp.com/plugins/oxycatalog-for-woocommerce/
 * Update URI:        https://oxywp.com/plugins/oxycatalog-for-woocommerce/
 * Description:       Build a printable PDF product catalogue from a WooCommerce shop, organised by category and subcategory: a table with thumbnails, section headings and PDF bookmarks.
 * Version:           0.1.1
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.2
 * WC tested up to:   11.4
 * Author:            Oxysoft
 * Author URI:        https://oxysoft.it/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       oxycatalog-for-woocommerce
 * Domain Path:       /languages
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog;

use Oxysoft\OxyCatalog\Infrastructure\Activator;
use Oxysoft\OxyCatalog\Infrastructure\WooCommerce;

defined( 'ABSPATH' ) || exit;

// Updates come from the product site, because this plugin is not in the
// WordPress.org directory. The file is left out of a build made for the
// directory, where updating from anywhere else is not allowed. It is loaded
// before everything else and whatever the requirements below say: a site
// this version cannot run on is exactly the one that needs the next.
if ( is_readable( __DIR__ . '/self-update.php' ) ) {
	require_once __DIR__ . '/self-update.php';
	SelfUpdate\register();
}

const VERSION     = '0.1.1';
const PLUGIN_FILE = __FILE__;
const MIN_PHP     = '8.1';
const MIN_WP      = '6.5';

/**
 * The oldest WooCommerce whose product and term APIs this plugin relies on.
 */
const MIN_WC = '8.2';

/**
 * Version of the extension contract, not of the plugin.
 *
 * OxyCatalog PRO, and any third-party add-on, needs to say "I require the
 * OxyCatalog API" without pinning itself to a release. What this number covers
 * is everything an add-on is invited to rely on: the `oxycatalog_*` actions and
 * filters, the interfaces under `Domain`, `Catalog` and `Pdf`, the service
 * container's identifiers, and the shape of the values passed to and returned
 * from all of them.
 *
 * Raise the major when something in that list is removed or changes meaning, so
 * that an add-on built against the old contract refuses to load rather than
 * producing a catalogue that is quietly wrong. Raise the minor when something is
 * added and everything already written keeps working.
 *
 * 1.1 added `oxycatalog_layouts`, `oxycatalog_document_head` and
 * `oxycatalog_document_body`, which is how PRO puts a cover, a contents page and
 * further layouts into a document without replacing anything.
 *
 * 1.2 added `oxycatalog_job_finished`, the only moment at which anything can be
 * done with a catalogue that has just been built, and `oxycatalog_thumbnail_mm`,
 * which is the only way to change a width the template writes inline.
 *
 * 1.3 added `PageFormat::height()` and `PageFormat::content_height()`. A layout
 * that wants a fixed number of rows on a page has to know how tall the page is,
 * and until now only the width was reachable: the height was sitting in a
 * private table with no way out.
 *
 * 1.4 added `oxycatalog_before_section`, applied by every layout just before a
 * section's heading. It exists because "start each category on a new page" was
 * built once inside one layout, and a shop printing with a different one got
 * nothing: a decision about how the whole document flows cannot live in a
 * single layout.
 */
const API_VERSION = '1.4';

/**
 * Absolute path to the plugin directory, with a trailing slash.
 *
 * @return string
 */
function plugin_dir(): string {
	return plugin_dir_path( __FILE__ );
}

/**
 * Public URL of the plugin directory, with a trailing slash.
 *
 * @return string
 */
function plugin_url(): string {
	return plugin_dir_url( __FILE__ );
}

/**
 * Load the bundled libraries.
 *
 * Chiefly the PDF engine, which turns a catalogue into a document without asking
 * anybody's server for anything. It is shipped inside the plugin rather than
 * fetched, because a shop with no outbound network still has to be able to print
 * its own catalogue.
 *
 * Missing only when the plugin was assembled by hand from the repository. The
 * PDF layer says so plainly in that case rather than failing halfway through a
 * document.
 *
 * @return void
 */
function load_libraries(): void {
	$autoloader = plugin_dir() . 'vendor/autoload.php';

	if ( is_readable( $autoloader ) ) {
		require_once $autoloader;
	}
}
load_libraries();

/**
 * Minimal PSR-4 autoloader.
 *
 * The plugin's own classes load through this rather than through Composer's, so
 * that the two are interchangeable and a mistake in the bundled autoloader can
 * never take the plugin down with it.
 *
 * @param string $class_name Fully qualified class name.
 * @return void
 */
function autoload( string $class_name ): void {
	$prefix = __NAMESPACE__ . '\\';

	if ( 0 !== strpos( $class_name, $prefix ) ) {
		return;
	}

	$relative = substr( $class_name, strlen( $prefix ) );
	$path     = plugin_dir() . 'src/' . str_replace( '\\', '/', $relative ) . '.php';

	if ( is_readable( $path ) ) {
		require_once $path;
	}
}
spl_autoload_register( __NAMESPACE__ . '\\autoload' );

/**
 * Whether PHP and WordPress are new enough.
 *
 * WooCommerce is checked separately: it can be deactivated on a running site at
 * any moment, and that is a different message from an environment that was never
 * suitable.
 *
 * @return bool
 */
function requirements_met(): bool {
	return version_compare( PHP_VERSION, MIN_PHP, '>=' )
		&& version_compare( (string) get_bloginfo( 'version' ), MIN_WP, '>=' );
}

/**
 * Explain, once, why the plugin is not running.
 *
 * Only people who can activate plugins see it: telling a shop assistant that the
 * catalogue plugin failed to start is information they cannot act on.
 *
 * @return void
 */
function requirements_notice(): void {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html(
			sprintf(
				/* translators: 1: required PHP version, 2: required WordPress version. */
				__( 'OxyCatalog needs PHP %1$s or later and WordPress %2$s or later. It has not been started.', 'oxycatalog-for-woocommerce' ),
				MIN_PHP,
				MIN_WP
			)
		)
	);
}

/**
 * Load the bundled Italian, and anything else shipped beside it.
 *
 * Serviva, e per un anno intero questa funzione non c'era. Il ragionamento di
 * prima diceva che WordPress carica da se' le traduzioni dei plugin dalla 4.6:
 * e' vero per quelle che WordPress scarica dalla directory in
 * wp-content/languages/plugins/, non per la cartella languages/ che il plugin
 * si porta dietro. Quella viene registrata da sola solo dalla **6.7** in poi.
 *
 * Su un WordPress precedente — e questo plugin ne dichiara di piu' vecchi — il
 * .mo che sta nel pacchetto non lo apriva nessuno, e il plugin restava tutto in
 * inglese senza dirlo. Trovato provandolo su un WordPress vero abbastanza
 * vecchio, non leggendo il codice.
 *
 * Su `init` e non prima: dalla 6.7 caricare le traduzioni troppo presto produce
 * l'avviso "loaded too early", ed e' quello il timore che aveva portato a
 * togliere la chiamata invece che a spostarla.
 *
 * @return void
 */
function load_translations(): void {
	load_plugin_textdomain(
		'oxycatalog-for-woocommerce',
		false,
		dirname( plugin_basename( PLUGIN_FILE ) ) . '/languages'
	);
}

/**
 * Boot the plugin.
 *
 * @return void
 */
function bootstrap(): void {
	if ( ! requirements_met() ) {
		add_action( 'admin_notices', __NAMESPACE__ . '\\requirements_notice' );

		return;
	}

	if ( ! WooCommerce::is_usable() ) {
		add_action( 'admin_notices', array( WooCommerce::class, 'missing_notice' ) );

		return;
	}

	( new Plugin() )->boot();
}
// Priority 20: WooCommerce loads on plugins_loaded at the default priority, and
// asking whether it is there has to happen after it has had the chance to be.
add_action( 'plugins_loaded', __NAMESPACE__ . '\\bootstrap', 20 );

// Declared at file load time, not inside a hook of ours: WooCommerce fires this
// while it boots, which is earlier than anything the plugin does afterwards.
add_action( 'before_woocommerce_init', array( WooCommerce::class, 'declare_compatibility' ) );

add_action( 'init', __NAMESPACE__ . '\load_translations' );

register_activation_hook( __FILE__, array( Activator::class, 'activate' ) );

// No deactivation hook. Switching the plugin off removes nothing: the generated
// catalogues stay where they are, and the settings survive, so that turning it
// back on does not mean setting it up again. Removal is uninstall.php's job.
