<?php
/**
 * The shape of a page.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Tests\Unit;

use Oxysoft\OxyCatalog\Pdf\PageFormat;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Oxysoft\OxyCatalog\Pdf\PageFormat
 */
final class PageFormatTest extends TestCase {

	public function test_a4_portrait_leaves_the_room_a_table_gets(): void {
		$page = new PageFormat( 'A4', false, 15.0 );

		$this->assertSame( 210.0, $page->width() );
		$this->assertSame( 180.0, $page->content_width() );
		$this->assertSame( 'A4', $page->engine_format() );
	}

	public function test_a4_portrait_leaves_the_height_a_fixed_grid_divides(): void {
		$page = new PageFormat( 'A4', false, 15.0, 18.0 );

		$this->assertSame( 297.0, $page->height() );

		// 297 meno il margine di testa e quello di piede, che non sono lo stesso
		// numero: il piede porta la numerazione.
		$this->assertSame( 264.0, $page->content_height() );
	}

	public function test_landscape_swaps_the_height_too(): void {
		$page = new PageFormat( 'A4', true, 15.0, 18.0 );

		$this->assertSame( 210.0, $page->height() );
		$this->assertSame( 177.0, $page->content_height() );
	}

	public function test_the_bottom_margin_is_not_the_top_one_counted_twice(): void {
		// Contando due volte il margine di testa l'ultima riga di ogni pagina
		// finirebbe sotto il piè di pagina, e su una griglia a righe fisse quello
		// non e' un difetto estetico: e' un prodotto che sparisce.
		$page = new PageFormat( 'A4', false, 15.0, 25.0 );

		$this->assertSame( 257.0, $page->content_height() );
		$this->assertNotSame( $page->content_height(), $page->height() - ( 2 * 15.0 ) );
	}

	public function test_landscape_turns_the_paper_and_the_engine_name(): void {
		$page = new PageFormat( 'A4', true, 15.0 );

		$this->assertSame( 297.0, $page->width() );
		$this->assertSame( 267.0, $page->content_width() );
		$this->assertSame( 'A4-L', $page->engine_format() );
	}

	public function test_a_paper_size_nobody_offers_becomes_a4(): void {
		$page = PageFormat::from_settings( array( 'page_size' => 'B2' ) );

		$this->assertSame( 'A4', $page->size );
	}

	public function test_a_margin_that_would_be_cropped_is_refused(): void {
		// Below this most office printers crop the page, and a catalogue that
		// comes out missing its outer column is worse than one with a wider
		// margin than the shop wanted.
		$page = PageFormat::from_settings( array( 'margin_mm' => 0 ) );

		$this->assertSame( PageFormat::MIN_MARGIN, $page->margin );
	}

	public function test_an_absurd_margin_is_capped(): void {
		$page = PageFormat::from_settings( array( 'margin_mm' => 500 ) );

		$this->assertSame( 50.0, $page->margin );
		$this->assertGreaterThan( 0.0, $page->content_width() );
	}

	public function test_a_margin_that_is_not_a_number_falls_back(): void {
		$page = PageFormat::from_settings( array( 'margin_mm' => 'wide' ) );

		$this->assertSame( 15.0, $page->margin );
	}

	public function test_the_bottom_margin_leaves_room_for_the_page_number(): void {
		$page = PageFormat::from_settings( array( 'margin_mm' => 20 ) );

		$this->assertGreaterThan( $page->margin, $page->bottom );
	}

	public function test_settings_that_are_simply_missing_give_a4_portrait(): void {
		$page = PageFormat::from_settings( array() );

		$this->assertSame( 'A4', $page->size );
		$this->assertFalse( $page->landscape );
		$this->assertSame( 180.0, $page->content_width() );
	}
}
