<?php
/**
 * What a catalogue will cost, before anybody waits for it.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Tests\Unit;

use Oxysoft\OxyCatalog\Catalog\Estimate;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Oxysoft\OxyCatalog\Catalog\Estimate
 */
final class EstimateTest extends TestCase {

	/**
	 * The four runs the model was fitted to, on 01/09/2026.
	 *
	 * These are the whole point of the class: if a change moves a prediction away
	 * from what was actually measured, the number on the screen has stopped being
	 * worth anything, and this is what says so.
	 *
	 * @return iterable<string, array{0: int, 1: bool, 2: int, 3: float, 4: float}>
	 */
	public static function measurements(): iterable {
		//                                rows,  images, pages, seconds, memory MB
		yield '2000 with pictures'  => array( 2000, true, 137, 8.3, 100.0 );
		yield '5000 with pictures'  => array( 5000, true, 342, 21.7, 216.0 );
		yield '5000 no pictures'    => array( 5000, false, 199, 16.9, 32.0 );
		yield '20000 no pictures'   => array( 20000, false, 796, 73.5, 60.0 );
	}

	/**
	 * @dataProvider measurements
	 *
	 * @param int   $rows    How many rows were printed.
	 * @param bool  $images  Whether the picture column was on.
	 * @param int   $pages   Pages that actually came out.
	 * @param float $seconds Seconds it actually took.
	 * @param float $memory  Peak megabytes actually used.
	 */
	public function test_it_predicts_the_runs_it_was_fitted_to( int $rows, bool $images, int $pages, float $seconds, float $memory ): void {
		$estimate = Estimate::for_rows( $rows, $images );

		// Within a tenth. Tighter would be pretending the model is exact; looser
		// would let a real drift through unnoticed.
		$this->assertEqualsWithDelta( $pages, $estimate->pages, $pages * 0.1, 'pages' );
		$this->assertEqualsWithDelta( $seconds, $estimate->seconds, $seconds * 0.1, 'seconds' );
		$this->assertEqualsWithDelta( $memory, $estimate->memory_mb, $memory * 0.1, 'memory' );
	}

	public function test_an_empty_selection_costs_nothing(): void {
		$estimate = Estimate::for_rows( 0, true );

		$this->assertSame( 0, $estimate->pages );
		$this->assertSame( 0.0, $estimate->seconds );
		$this->assertSame( 0.0, $estimate->memory_mb );
		$this->assertFalse( $estimate->exceeds_memory( 256.0 ) );
	}

	public function test_a_negative_count_is_treated_as_none(): void {
		$this->assertSame( 0, Estimate::for_rows( -5, true )->rows );
	}

	public function test_one_product_still_fills_a_page(): void {
		$this->assertSame( 1, Estimate::for_rows( 1, true )->pages );
	}

	public function test_pictures_are_what_costs_the_memory(): void {
		$with    = Estimate::for_rows( 5000, true );
		$without = Estimate::for_rows( 5000, false );

		// The finding the whole ceiling rests on: at the same number of products,
		// the pictures are almost the entire memory bill.
		$this->assertGreaterThan( $without->memory_mb * 5, $with->memory_mb );
		$this->assertGreaterThan( $without->file_mb * 5, $with->file_mb );
	}

	/**
	 * What a WordPress admin request is already holding when the button is
	 * pressed. WordPress, WooCommerce and a shop's usual plugins; conservative
	 * rather than generous, because being wrong in this direction only costs a
	 * refusal, and being wrong the other way costs a white page.
	 */
	private const WORDPRESS_IN_USE_MB = 60.0;

	public function test_five_thousand_with_pictures_will_not_fit_a_common_host(): void {
		// The case the warning exists for: 256 MB is an ordinary limit, and this
		// selection does not fit inside it once WordPress is counted.
		$this->assertTrue(
			Estimate::for_rows( 5000, true )->exceeds_memory( 256.0, self::WORDPRESS_IN_USE_MB )
		);
	}

	public function test_forgetting_wordpress_is_what_makes_the_estimate_lie(): void {
		// The mistake this parameter exists to prevent, kept as a test because it
		// was made: the four runs were measured in a bare command-line process, so
		// the model on its own says 216 MB and 256 MB looks like plenty. On a real
		// request WordPress is already there, and it is not.
		$estimate = Estimate::for_rows( 5000, true );

		$this->assertFalse( $estimate->exceeds_memory( 256.0 ), 'bare process: fits' );
		$this->assertTrue( $estimate->exceeds_memory( 256.0, self::WORDPRESS_IN_USE_MB ), 'inside WordPress: does not' );
	}

	public function test_the_same_shop_without_pictures_fits_easily(): void {
		$this->assertFalse( Estimate::for_rows( 5000, false )->exceeds_memory( 256.0, self::WORDPRESS_IN_USE_MB ) );
		$this->assertFalse( Estimate::for_rows( 20000, false )->exceeds_memory( 256.0, self::WORDPRESS_IN_USE_MB ) );
	}

	public function test_no_memory_limit_means_nothing_is_refused(): void {
		$this->assertFalse( Estimate::for_rows( 500000, true )->exceeds_memory( 0.0 ) );
	}

	public function test_a_long_job_is_known_to_be_too_long_for_a_request(): void {
		$this->assertTrue( Estimate::for_rows( 5000, true )->too_slow_for_a_request() );
		$this->assertFalse( Estimate::for_rows( 200, true )->too_slow_for_a_request() );
	}

	public function test_the_model_handed_to_the_browser_matches_the_one_used_here(): void {
		// The screen does the same sum while somebody ticks boxes. If these two
		// ever diverge, the page promises one thing and the file delivers another.
		$model = Estimate::model();
		$rows  = 3000;

		foreach ( array( 'withImages' => true, 'withoutImages' => false ) as $key => $images ) {
			$estimate = Estimate::for_rows( $rows, $images );
			$m        = $model[ $key ];

			$this->assertSame(
				(int) max( 1, ceil( $rows / $m['rowsPerPage'] ) ),
				$estimate->pages,
				$key . ': pages'
			);

			$this->assertEqualsWithDelta(
				( $rows * $m['msPerRow'] ) / 1000,
				$estimate->seconds,
				0.05,
				$key . ': seconds'
			);

			$this->assertEqualsWithDelta(
				$model['base']['memoryMb'] + ( $rows * $m['mbPerRow'] ),
				$estimate->memory_mb,
				0.05,
				$key . ': memory'
			);
		}
	}
}
