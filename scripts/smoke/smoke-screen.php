<?php
/**
 * Smoke test for the admin screen, outside WordPress.
 *
 * Runs the real Screen, the real CategorySource and the real ProductCounter
 * against shimmed WordPress functions. It proves the page renders, that every
 * function it calls exists, and that the markup closes — none of which anything
 * else in the suite touches, because the screen needs a WordPress to run in.
 */

declare(strict_types=1);

namespace {

$plugin = dirname( __DIR__, 2 );

require $plugin . '/vendor/autoload.php';

define( 'ABSPATH', $plugin . '/' );

$GLOBALS['oxy_options']    = array();
$GLOBALS['oxy_transients'] = array();
$GLOBALS['oxy_actions']    = array();

// --- WordPress, as far as this screen needs it ---------------------------

function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function __( $t, $d = '' ) { return $t; }
function esc_html__( $t, $d = '' ) { return esc_html( $t ); }
function _n( $s, $p, $n, $d = '' ) { return 1 === $n ? $s : $p; }
function number_format_i18n( $n ) { return number_format( (float) $n, 0, ',', '.' ); }
function get_bloginfo( $w = 'name' ) { return 'Ferramenta Rossi'; }
function admin_url( $p = '' ) { return 'https://shop.example/wp-admin/' . $p; }
function wp_nonce_field( $a, $n ) { printf( '<input type="hidden" name="%s" value="deadbeef">', esc_attr( $n ) ); }
function submit_button( $text, $class = '', $name = '' ) { printf( '<p class="submit"><button class="%s">%s</button></p>', esc_attr( $class ), esc_html( $text ) ); }
function selected( $a, $b, $echo = true ) { $r = (string) $a === (string) $b ? 'selected' : ''; if ( $echo ) { echo $r; } return $r; }
function checked( $a, $b = true, $echo = true ) { $r = $a == $b ? 'checked' : ''; if ( $echo ) { echo $r; } return $r; }
function sanitize_key( $k ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $k ) ); }
function sanitize_text_field( $t ) { return trim( strip_tags( (string) $t ) ); }
function wp_unslash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function current_user_can( $c ) { return true; }
function trailingslashit( $s ) { return rtrim( (string) $s, '/\\' ) . '/'; }
function add_action( $h, $c, $p = 10, $a = 1 ) { $GLOBALS['oxy_actions'][] = $h; }
function apply_filters( $h, $v, ...$a ) { return $v; }
function do_action( $h, ...$a ) {}
function wp_convert_hr_to_bytes( $v ) { return 256 * 1048576; }
function get_option( $k, $d = false ) { return $GLOBALS['oxy_options'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['oxy_options'][ $k ] = $v; return true; }
function add_option( $k, $v, $x = '', $a = null ) { if ( ! isset( $GLOBALS['oxy_options'][ $k ] ) ) { $GLOBALS['oxy_options'][ $k ] = $v; } return true; }
function get_transient( $k ) { return $GLOBALS['oxy_transients'][ $k ] ?? false; }
function set_transient( $k, $v, $t = 0 ) { $GLOBALS['oxy_transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['oxy_transients'][ $k ] ); return true; }
function is_wp_error( $t ) { return false; }
function get_term_meta( $id, $key, $single = false ) { return ''; }
function wp_nonce_url( $u, $a = -1 ) { return $u . '&_wpnonce=deadbeef'; }
function add_query_arg( $args, $url = '' ) {
	$parts = array();
	foreach ( (array) $args as $k => $v ) { $parts[] = rawurlencode( (string) $k ) . '=' . rawurlencode( (string) $v ); }
	return $url . ( str_contains( (string) $url, '?' ) ? '&' : '?' ) . implode( '&', $parts );
}
function wp_date( $format, $timestamp = null ) { return gmdate( 'Y-m-d H:i', (int) $timestamp ); }
function size_format( $bytes, $decimals = 0 ) { return number_format( $bytes / 1048576, 1 ) . ' MB'; }
function delete_option( $k ) { unset( $GLOBALS['oxy_options'][ $k ] ); return true; }

class WP_Term {
	public $term_id;
	public $name;
	public $slug;
	public $parent;
	public function __construct( $id, $name, $slug, $parent ) {
		$this->term_id = $id;
		$this->name    = $name;
		$this->slug    = $slug;
		$this->parent  = $parent;
	}
}

function get_terms( $args = array() ) {
	return array(
		new WP_Term( 10, 'Utensili a mano', 'utensili-a-mano', 0 ),
		new WP_Term( 11, 'Martelli', 'martelli', 10 ),
		new WP_Term( 12, 'Martelli da carpentiere', 'carpentiere', 11 ),
		new WP_Term( 13, 'Cacciaviti', 'cacciaviti', 10 ),
		new WP_Term( 20, 'Vernici e smalti', 'vernici', 0 ),
		new WP_Term( 21, 'Smalti', 'smalti', 20 ),
		new WP_Term( 30, 'Fuori catalogo <script>', 'fuori', 0 ),
	);
}

}

namespace Oxysoft\OxyCatalog {
	function plugin_url(): string { return 'https://shop.example/wp-content/plugins/oxycatalog-for-woocommerce/'; }
	const VERSION = '0.1.0';
}

namespace {

foreach ( array( 'Domain', 'Pdf', 'Catalog', 'Settings', 'Security', 'Infrastructure', 'Admin' ) as $dir ) {
	foreach ( glob( dirname( __DIR__, 2 ) . "/src/$dir/*.php" ) as $file ) {
		require_once $file;
	}
}

use Oxysoft\OxyCatalog\Admin\Screen;
use Oxysoft\OxyCatalog\Infrastructure\ClockInterface;
use Oxysoft\OxyCatalog\Infrastructure\SystemClock;
use Oxysoft\OxyCatalog\Jobs\Job;
use Oxysoft\OxyCatalog\Jobs\JobStore;
use Oxysoft\OxyCatalog\Catalog\CategorySource;
use Oxysoft\OxyCatalog\Catalog\ProductCounter;
use Oxysoft\OxyCatalog\Infrastructure\Container;
use Oxysoft\OxyCatalog\Pdf\Layouts;
use Oxysoft\OxyCatalog\Pdf\TableLayout;
use Oxysoft\OxyCatalog\Settings\Settings;

// Counts, seeded straight into the transient so the counter never reaches for
// a database that is not there.
$GLOBALS['oxy_transients']['oxycatalog_counts_all'] = array(
	11 => 34,
	12 => 18,
	13 => 25,
	21 => 12,
	30 => 4,
);

Settings::install_defaults();

$container = new Container();
$container->set( 'catalog.categories', static fn (): CategorySource => new CategorySource() );
$container->set( 'catalog.counter', static fn (): ProductCounter => new ProductCounter() );
$container->set(
	'pdf.layouts',
	static function (): Layouts {
		$l = new Layouts();
		$l->add( new TableLayout() );
		return $l;
	}
);

$container->set( 'clock', static fn (): ClockInterface => new SystemClock() );
$container->set( 'jobs.store', static fn (): JobStore => new JobStore() );

// Four jobs covering every state the archive has to draw, including the two
// that nobody was there to see fail.
$now  = time();
$jobs = $container->get_typed( 'jobs.store', JobStore::class );
$jobs->save( new Job( 'aaa111bbb222', Job::DONE, $now - 400, $now - 390, $now - 370, 'Catalogo generale', 850, 62, 'aaa111bbb222-catalogo.pdf', 9437184 ) );
$jobs->save( new Job( 'ccc333ddd444', Job::RUNNING, $now - 60, $now - 55, 0, 'Listino rivenditori', 4200 ) );
$jobs->save( new Job( 'eee555fff666', Job::QUEUED, $now - Job::QUEUE_LIMIT - 60, 0, 0, 'Catalogo primavera', 300 ) );
$jobs->save( new Job( 'ggg777hhh888', Job::RUNNING, $now - 5000, $now - Job::RUN_LIMIT - 100, 0, 'Catalogo con foto', 6000 ) );

$screen = new Screen( $container );
$screen->register();

ob_start();
$screen->render();
$html = ob_get_clean();

echo "hook registrati: " . implode( ', ', $GLOBALS['oxy_actions'] ) . "\n";
echo "lunghezza HTML: " . strlen( $html ) . " byte\n";

// The one input that is not ours: a category name somebody typed.
echo "nome di categoria con markup: ";
echo str_contains( $html, '&lt;script&gt;' ) ? "sfuggito correttamente\n" : "NON SFUGGITO\n";
echo "script grezzo presente: " . ( str_contains( $html, '<script>' ) ? "SI - DIFETTO\n" : "no\n" );

// Balance, as a cheap proof the markup closes.
foreach ( array( 'div', 'ul', 'li', 'form', 'label', 'select', 'p' ) as $tag ) {
	$open  = preg_match_all( '/<' . $tag . '[\s>]/', $html );
	$close = preg_match_all( '#</' . $tag . '>#', $html );
	printf( "  <%s> aperti %d, chiusi %d%s\n", $tag, $open, $close, $open === $close ? '' : '   <-- SBILANCIATO' );
}

echo "checkbox categoria: " . preg_match_all( '/name="category_ids\[\]"/', $html ) . "\n";
echo "conteggi mostrati: " . ( str_contains( $html, '34 products' ) ? "si\n" : "NO\n" );

file_put_contents( __DIR__ . '/screen.html', "<!doctype html><meta charset=utf-8><link rel=stylesheet href=admin.css>" . $html );
echo "\nHTML scritto in screen.html\n";

}
