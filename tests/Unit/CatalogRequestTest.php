<?php
/**
 * What a form is allowed to ask for.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Tests\Unit;

use Oxysoft\OxyCatalog\Domain\CatalogRequest;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Oxysoft\OxyCatalog\Domain\CatalogRequest
 */
final class CatalogRequestTest extends TestCase {

	public function test_it_keeps_only_category_ids_that_could_be_real(): void {
		$request = CatalogRequest::from_array(
			array( 'category_ids' => array( '12', 0, -3, 'seven', 12, 8, null ) )
		);

		$this->assertSame( array( 12, 8 ), $request->category_ids );
	}

	public function test_no_categories_means_the_whole_shop(): void {
		$this->assertTrue( CatalogRequest::from_array( array() )->is_whole_shop() );
		$this->assertFalse(
			CatalogRequest::from_array( array( 'category_ids' => array( 4 ) ) )->is_whole_shop()
		);
	}

	public function test_an_unknown_layout_falls_back_to_the_table(): void {
		// What a shop looks like the day a PRO licence lapses: the setting still
		// says 'grid' and the layout is gone. A plainer catalogue is the right
		// answer; a screen that refuses to work is not.
		$request = CatalogRequest::from_array( array( 'layout' => 'grid' ) );

		$this->assertSame( CatalogRequest::LAYOUT_TABLE, $request->layout );
	}

	public function test_a_layout_an_add_on_has_registered_is_accepted(): void {
		$request = CatalogRequest::from_array(
			array( 'layout' => 'grid' ),
			array( CatalogRequest::LAYOUT_TABLE, 'grid' )
		);

		$this->assertSame( 'grid', $request->layout );
	}

	public function test_a_field_nobody_has_heard_of_is_off(): void {
		$request = new CatalogRequest( fields: array( 'invented' => true ) );

		$this->assertFalse( $request->shows( 'invented' ) );
	}

	public function test_fields_come_from_the_form_when_the_form_sent_any(): void {
		$request = CatalogRequest::from_array(
			array( 'fields' => array( 'sku' => '1', 'stock' => '1' ) )
		);

		$this->assertTrue( $request->shows( 'sku' ) );
		$this->assertTrue( $request->shows( 'stock' ) );
		// Present in the defaults, absent from what was posted: an unticked box
		// sends nothing, so absent has to mean off.
		$this->assertFalse( $request->shows( 'price' ) );
		$this->assertFalse( $request->shows( 'image' ) );
	}

	public function test_the_defaults_survive_a_form_that_sent_no_fields_at_all(): void {
		$request = CatalogRequest::from_array( array( 'layout' => 'table' ) );

		$this->assertTrue( $request->shows( 'image' ) );
		$this->assertTrue( $request->shows( 'price' ) );
		$this->assertFalse( $request->shows( 'stock' ) );
	}

	public function test_the_flags_default_the_way_the_screen_does(): void {
		$request = CatalogRequest::from_array( array() );

		$this->assertTrue( $request->include_children );
		$this->assertTrue( $request->hide_empty );
		$this->assertFalse( $request->exclude_outofstock );
		$this->assertSame( '', $request->title );
	}

	public function test_the_flags_can_be_turned_off(): void {
		$request = CatalogRequest::from_array(
			array(
				'include_children'   => false,
				'hide_empty'         => '0',
				'exclude_outofstock' => '1',
				'title'              => '  Spring 2027  ',
			)
		);

		$this->assertFalse( $request->include_children );
		$this->assertFalse( $request->hide_empty );
		$this->assertTrue( $request->exclude_outofstock );
		$this->assertSame( 'Spring 2027', $request->title );
	}
}
