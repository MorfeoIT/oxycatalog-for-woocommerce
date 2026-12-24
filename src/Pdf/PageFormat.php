<?php
/**
 * The shape of a page.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Pdf;

/**
 * Paper size, orientation and margins, in millimetres.
 *
 * Pure: it holds numbers and refuses impossible ones. Keeping it out of the
 * renderer means the arithmetic that decides how much room a table actually has
 * can be checked without starting a PDF engine.
 */
final class PageFormat {

	/**
	 * Paper sizes the plugin offers, and their width and height in millimetres.
	 *
	 * @var array<string, array{0: float, 1: float}>
	 */
	private const SIZES = array(
		'A4'     => array( 210.0, 297.0 ),
		'A5'     => array( 148.0, 210.0 ),
		'Letter' => array( 215.9, 279.4 ),
	);

	/**
	 * The smallest margin worth allowing.
	 *
	 * Below this, most office printers crop the page, and a catalogue that comes
	 * out of the printer missing its outer column is worse than one with a wider
	 * margin than the shop wanted.
	 */
	public const MIN_MARGIN = 5.0;

	/**
	 * Build a page format.
	 *
	 * @param string $size        One of the sizes above; anything else becomes A4.
	 * @param bool   $landscape   Whether the page is turned on its side.
	 * @param float  $margin      Left, right and top margin, in millimetres.
	 * @param float  $bottom      Bottom margin, which holds the page number.
	 */
	public function __construct(
		public readonly string $size = 'A4',
		public readonly bool $landscape = false,
		public readonly float $margin = 15.0,
		public readonly float $bottom = 18.0
	) {
	}

	/**
	 * Build from settings, narrowing whatever they hold.
	 *
	 * @param array<string, mixed> $settings Stored settings.
	 * @return self
	 */
	public static function from_settings( array $settings ): self {
		$size = isset( $settings['page_size'] ) && is_string( $settings['page_size'] )
			? $settings['page_size']
			: 'A4';

		if ( ! isset( self::SIZES[ $size ] ) ) {
			$size = 'A4';
		}

		$margin = isset( $settings['margin_mm'] ) && is_numeric( $settings['margin_mm'] )
			? (float) $settings['margin_mm']
			: 15.0;

		$margin = max( self::MIN_MARGIN, min( 50.0, $margin ) );

		$orientation = isset( $settings['page_orientation'] ) && is_string( $settings['page_orientation'] )
			? $settings['page_orientation']
			: 'portrait';

		return new self(
			$size,
			'landscape' === $orientation,
			$margin,
			max( self::MIN_MARGIN, $margin + 3.0 )
		);
	}

	/**
	 * The paper size as the PDF engine names it.
	 *
	 * @return string
	 */
	public function engine_format(): string {
		return $this->landscape ? $this->size . '-L' : $this->size;
	}

	/**
	 * How wide the page is, in millimetres.
	 *
	 * @return float
	 */
	public function width(): float {
		$dimensions = self::SIZES[ $this->size ] ?? self::SIZES['A4'];

		return $this->landscape ? $dimensions[1] : $dimensions[0];
	}

	/**
	 * How tall the sheet is, in millimetres.
	 *
	 * @return float
	 */
	public function height(): float {
		$dimensions = self::SIZES[ $this->size ] ?? self::SIZES['A4'];

		return $this->landscape ? $dimensions[0] : $dimensions[1];
	}

	/**
	 * How much room there is between the margins.
	 *
	 * This is the number a layout divides between its columns, and the reason
	 * this class is not just a bag of settings.
	 *
	 * @return float
	 */
	public function content_width(): float {
		return $this->width() - ( 2 * $this->margin );
	}

	/**
	 * How much room there is between the top and bottom margins.
	 *
	 * The counterpart of content_width(), and it exists for the same reason: a
	 * layout that puts a fixed number of rows on a page has to divide the height
	 * between them, and until this existed the height was in a private table
	 * with no way out.
	 *
	 * The two margins are not the same number. The bottom one is larger because
	 * it carries the page furniture, and using the top margin twice would push
	 * the last row of every page underneath the footer.
	 *
	 * @return float
	 */
	public function content_height(): float {
		return $this->height() - $this->margin - $this->bottom;
	}
}
