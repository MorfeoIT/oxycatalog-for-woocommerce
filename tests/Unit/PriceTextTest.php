<?php
/**
 * WooCommerce's price markup, reduced to what goes on paper.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Catalog;

/**
 * The one WordPress function the rule under test needs.
 *
 * Declared in the namespace of the code that calls it, not in the test's own:
 * PHP resolves an unqualified function call against the caller's namespace and
 * then the global one, so a shim anywhere else is never reached.
 *
 * WordPress's version differs from strip_tags() by also removing what is inside
 * script and style elements. Price markup has neither, and tag stripping is the
 * whole of what the rule depends on.
 *
 * @param string $text Markup.
 * @return string
 */
function wp_strip_all_tags( string $text ): string {
	return strip_tags( $text );
}

namespace Oxysoft\OxyCatalog\Tests\Unit;

use Oxysoft\OxyCatalog\Catalog\CatalogBuilder;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Oxysoft\OxyCatalog\Catalog\CatalogBuilder::plain_price
 */
final class PriceTextTest extends TestCase {

	public function test_a_plain_price_comes_through_unchanged(): void {
		$html = '<span class="woocommerce-Price-amount amount"><bdi><span class="woocommerce-Price-currencySymbol">&euro;</span>12,87</bdi></span>';

		$this->assertSame( '€12,87', CatalogBuilder::plain_price( $html ) );
	}

	public function test_the_spoken_price_of_a_variable_product_is_dropped(): void {
		// The defect this method exists for, taken from a real bench: stripping
		// tags keeps the screen-reader text, so every variable product printed
		// its price twice, the second time as an English sentence.
		$html = '<span class="woocommerce-Price-amount">39,00 €</span> &ndash; '
			. '<span class="woocommerce-Price-amount">71,00 €</span>'
			. '<span class="screen-reader-text">Price range: 39,00 € through 71,00 €</span>';

		$plain = CatalogBuilder::plain_price( $html );

		$this->assertSame( '39,00 € – 71,00 €', $plain );
		$this->assertStringNotContainsString( 'Price range', $plain );
	}

	public function test_it_does_not_care_where_the_class_sits_in_the_attribute(): void {
		$html = '9,90 €<span class="foo screen-reader-text bar" id="x">Price: 9,90 €</span>';

		$this->assertSame( '9,90 €', CatalogBuilder::plain_price( $html ) );
	}

	public function test_a_sale_price_keeps_both_numbers(): void {
		// Struck through and current, in that order. A catalogue that dropped the
		// old price would be hiding the discount the shop is advertising.
		$html = '<del><span class="woocommerce-Price-amount">20,00 €</span></del> '
			. '<ins><span class="woocommerce-Price-amount">15,00 €</span></ins>';

		$this->assertSame( '20,00 € 15,00 €', CatalogBuilder::plain_price( $html ) );
	}

	public function test_a_from_price_keeps_its_word(): void {
		$html = '<span class="from">A partire da: </span><span class="woocommerce-Price-amount">39,00 €</span>';

		$this->assertSame( 'A partire da: 39,00 €', CatalogBuilder::plain_price( $html ) );
	}

	public function test_an_empty_price_stays_empty(): void {
		$this->assertSame( '', CatalogBuilder::plain_price( '' ) );
		$this->assertSame( '', CatalogBuilder::plain_price( '<span class="screen-reader-text">Free</span>' ) );
	}

	public function test_runs_of_whitespace_collapse(): void {
		$html = "<span>12,00 €</span>\n\n   <span>IVA inclusa</span>";

		$this->assertSame( '12,00 € IVA inclusa', CatalogBuilder::plain_price( $html ) );
	}
}
