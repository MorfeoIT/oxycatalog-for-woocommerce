<?php
/**
 * End-to-end smoke: the real TableLayout, the real templates, the real engine.
 *
 * Only WordPress's own functions are shimmed. Everything the plugin owns runs
 * as written, so what this proves is what a shop will get.
 */

declare(strict_types=1);

namespace {

$plugin = dirname( __DIR__, 2 );

require $plugin . '/vendor/autoload.php';

define( 'ABSPATH', $plugin . '/' );

// --- WordPress, as far as these templates need it -------------------------

function trailingslashit( string $s ): string { return rtrim( $s, '/\\' ) . '/'; }
function get_stylesheet_directory(): string { return '/no/such/theme'; }
function get_template_directory(): string { return '/no/such/theme'; }
function get_bloginfo( string $what = 'name' ): string { return 'Ferramenta Rossi'; }
function esc_html( $t ): string { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $t ): string { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function __( string $t, string $d = '' ): string { return $t; }
function wp_mkdir_p( string $d ): bool { return is_dir( $d ) || mkdir( $d, 0777, true ); }
function wp_is_writable( string $d ): bool { return is_writable( $d ); }
function apply_filters( string $hook, $value, ...$args ) { return $value; }
function sanitize_key( string $k ): string { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', $k ) ); }
function sanitize_title( string $t ): string { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $t ) ), '-' ); }
function sanitize_file_name( string $f ): string { return preg_replace( '/[^A-Za-z0-9._-]/', '-', $f ); }

}

namespace Oxysoft\OxyCatalog {
	function plugin_dir(): string { return dirname( __DIR__, 2 ) . '/'; }
}

namespace {

foreach ( array( 'Domain', 'Pdf' ) as $dir ) {
	foreach ( glob( dirname( __DIR__, 2 ) . "/src/$dir/*.php" ) as $file ) {
		require_once $file;
	}
}

use Oxysoft\OxyCatalog\Domain\Catalog;
use Oxysoft\OxyCatalog\Domain\CatalogRequest;
use Oxysoft\OxyCatalog\Domain\ProductRow;
use Oxysoft\OxyCatalog\Domain\Section;
use Oxysoft\OxyCatalog\Pdf\CatalogPdf;
use Oxysoft\OxyCatalog\Pdf\Layouts;
use Oxysoft\OxyCatalog\Pdf\MpdfRenderer;
use Oxysoft\OxyCatalog\Pdf\PageFormat;
use Oxysoft\OxyCatalog\Pdf\TableLayout;

$thumbs = glob( __DIR__ . '/thumbs/*.jpg' );
$n      = 0;

/**
 * A section with $count products.
 */
function section( string $title, int $depth, int $count, array $thumbs, int &$n ): Section {
	$rows = array();

	for ( $i = 0; $i < $count; $i++ ) {
		++$n;
		$rows[] = new ProductRow(
			$n,
			'Martello da carpentiere ' . $n . ' — testa forgiata',
			'SKU-' . str_pad( (string) $n, 5, '0', STR_PAD_LEFT ),
			number_format( 9.9 + $n * 0.37, 2, ',', '.' ) . ' €',
			'Manico in hickory, testa forgiata a caldo. Peso 570 g. Àèìòù & <b>grassetto</b>.',
			0 === $n % 4 ? 'Esaurito' : 'Disponibile',
			$thumbs[ $n % count( $thumbs ) ],
			$n
		);
	}

	return new Section( 100 + $depth, $title, $depth, $rows, sanitize_title( $title ) );
}

$catalog = new Catalog(
	array(
		section( 'Utensili a mano', 0, 0, $thumbs, $n ),          // heading only
		section( 'Martelli', 1, 30, $thumbs, $n ),
		section( 'Martelli da carpentiere', 2, 18, $thumbs, $n ),
		section( 'Cacciaviti', 1, 25, $thumbs, $n ),
		section( 'Vernici e smalti', 0, 12, $thumbs, $n ),
	),
	'Catalogo generale 2027'
);

$request = CatalogRequest::from_array(
	array(
		'title'  => 'Catalogo generale 2027',
		'fields' => array( 'image' => true, 'sku' => true, 'price' => true, 'excerpt' => true, 'stock' => true ),
	)
);

$page     = PageFormat::from_settings( array( 'page_size' => 'A4', 'margin_mm' => 15 ) );
$layouts  = new Layouts();
$layouts->add( new TableLayout() );
$renderer = new MpdfRenderer( __DIR__ . '/mpdf-tmp' );
$service  = new CatalogPdf( $layouts, $renderer );

$fragments = 0;
$biggest   = 0;
foreach ( ( new TableLayout() )->body( $catalog, $request, $page ) as $fragment ) {
	++$fragments;
	$biggest = max( $biggest, strlen( $fragment ) );
}

$t0  = microtime( true );
$pdf = $service->render( $catalog, $request, $page );
$t   = microtime( true ) - $t0;

$file = __DIR__ . '/layout.pdf';
file_put_contents( $file, $pdf );

printf( "prodotti: %d, sezioni: %d\n", $catalog->row_count(), $catalog->section_count() );
printf( "pezzi consegnati al motore: %d, il piu' grande %d byte (tetto %d)\n", $fragments, $biggest, MpdfRenderer::fragment_limit() );
printf( "PDF: %.1f KB in %.2f s -> %s\n", strlen( $pdf ) / 1024, $t, $file );
printf( "nome file proposto: %s\n", $service->filename( $request, '2027-03-14-101500' ) );
printf( "avvisi del motore: %d\n", $renderer->warning_count() );
foreach ( $renderer->warnings() as $w ) {
	echo "  - $w\n";
}

}
