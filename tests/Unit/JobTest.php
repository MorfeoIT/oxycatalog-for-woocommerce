<?php
/**
 * A queued catalogue, and how it is known to have failed.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Tests\Unit;

use Oxysoft\OxyCatalog\Jobs\Job;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Oxysoft\OxyCatalog\Jobs\Job
 */
final class JobTest extends TestCase {

	/**
	 * A fixed moment, so nothing here depends on when the suite runs.
	 */
	private const NOW = 1800000000;

	public function test_a_new_job_is_waiting_and_has_nothing_to_download(): void {
		$job = new Job( 'abc', Job::QUEUED, self::NOW );

		$this->assertTrue( $job->is_open() );
		$this->assertFalse( $job->is_downloadable() );
		$this->assertSame( 0, $job->duration( self::NOW + 60 ) );
	}

	public function test_it_walks_from_queued_to_ready(): void {
		$job = ( new Job( 'abc', Job::QUEUED, self::NOW ) )
			->started( self::NOW + 5 )
			->done( 'abc-catalogue.pdf', 2048, 12, self::NOW + 25 );

		$this->assertSame( Job::DONE, $job->status );
		$this->assertTrue( $job->is_downloadable() );
		$this->assertFalse( $job->is_open() );
		$this->assertSame( 20, $job->duration( self::NOW + 900 ) );
		$this->assertSame( 12, $job->pages );
	}

	public function test_a_finished_job_stops_counting(): void {
		$job = ( new Job( 'abc', Job::QUEUED, self::NOW ) )
			->started( self::NOW )
			->done( 'f.pdf', 1, 1, self::NOW + 10 );

		// However long ago it finished, it still took ten seconds.
		$this->assertSame( 10, $job->duration( self::NOW + 100000 ) );
	}

	public function test_a_running_job_counts_up(): void {
		$job = ( new Job( 'abc', Job::QUEUED, self::NOW ) )->started( self::NOW );

		$this->assertSame( 42, $job->duration( self::NOW + 42 ) );
	}

	public function test_a_failure_keeps_its_reason(): void {
		$job = ( new Job( 'abc', Job::QUEUED, self::NOW ) )
			->started( self::NOW )
			->failed( 'died', self::NOW + 3 );

		$this->assertSame( Job::FAILED, $job->status );
		$this->assertSame( 'died', $job->error );
		$this->assertFalse( $job->is_open() );
		$this->assertFalse( $job->is_downloadable() );
	}

	public function test_a_job_the_queue_never_collected_is_eventually_stale(): void {
		// The commonest way a background job silently never happens on
		// WordPress: cron is disabled, or the shop has no visitors to trigger it.
		$job = new Job( 'abc', Job::QUEUED, self::NOW );

		$this->assertFalse( $job->is_stale( self::NOW + Job::QUEUE_LIMIT ) );
		$this->assertTrue( $job->is_stale( self::NOW + Job::QUEUE_LIMIT + 1 ) );
		$this->assertSame( 'queue_never_ran', $job->stale_reason() );
	}

	public function test_a_job_whose_process_died_is_eventually_stale(): void {
		$job = ( new Job( 'abc', Job::QUEUED, self::NOW ) )->started( self::NOW );

		$this->assertFalse( $job->is_stale( self::NOW + Job::RUN_LIMIT ) );
		$this->assertTrue( $job->is_stale( self::NOW + Job::RUN_LIMIT + 1 ) );
		$this->assertSame( 'died', $job->stale_reason() );
	}

	public function test_a_finished_job_never_goes_stale(): void {
		// Whatever the clock says, a job that ended has ended. A row that turns
		// itself back into a failure years later would be worse than useless.
		$done = ( new Job( 'a', Job::QUEUED, self::NOW ) )->started( self::NOW )->done( 'f.pdf', 1, 1, self::NOW );
		$bad  = ( new Job( 'b', Job::QUEUED, self::NOW ) )->started( self::NOW )->failed( 'died', self::NOW );

		$this->assertFalse( $done->is_stale( self::NOW + 10000000 ) );
		$this->assertFalse( $bad->is_stale( self::NOW + 10000000 ) );
	}

	public function test_a_job_with_no_times_is_not_declared_dead(): void {
		// A row written by an older version, or by hand. Guessing that it failed
		// would throw away a catalogue somebody may still be waiting for.
		$this->assertFalse( ( new Job( 'abc', Job::QUEUED, 0 ) )->is_stale( self::NOW ) );
		$this->assertFalse( ( new Job( 'abc', Job::RUNNING, self::NOW, 0 ) )->is_stale( self::NOW ) );
	}

	public function test_it_survives_a_round_trip_through_storage(): void {
		$job = new Job(
			'abc123',
			Job::DONE,
			self::NOW,
			self::NOW + 1,
			self::NOW + 9,
			'Catalogo 2027',
			500,
			34,
			'abc123-catalogo.pdf',
			99000,
			'',
			array( 'category_ids' => array( 4, 7 ), 'layout' => 'table' ),
			array( 'page_size' => 'A4' )
		);

		$again = Job::from_array( $job->to_array() );

		$this->assertEquals( $job, $again );
	}

	public function test_a_status_nobody_recognises_becomes_a_failure(): void {
		// The row is an option, and an option is something another plugin can
		// write to. A fifth state would be a row no screen knows how to draw.
		$job = Job::from_array( array( 'id' => 'abc', 'status' => 'halfway' ) );

		$this->assertSame( Job::FAILED, $job->status );
	}

	public function test_a_filename_that_is_a_path_is_reduced_to_a_name(): void {
		// The file is served by an endpoint that looks it up here. A stored row
		// naming ../../wp-config.php has to be a name, not a way out of the
		// directory.
		$job = Job::from_array(
			array(
				'id'     => 'abc',
				'status' => Job::DONE,
				'file'   => '../../../wp-config.php',
			)
		);

		$this->assertSame( 'wp-config.php', $job->file );
		$this->assertStringNotContainsString( '..', $job->file );
	}

	public function test_nonsense_in_a_stored_row_does_not_produce_nonsense(): void {
		$job = Job::from_array(
			array(
				'id'         => 'abc',
				'status'     => Job::DONE,
				'created_at' => -50,
				'rows'       => 'many',
				'bytes'      => '2048',
				'request'    => 'not an array',
			)
		);

		$this->assertSame( 0, $job->created_at );
		$this->assertSame( 0, $job->rows );
		$this->assertSame( 2048, $job->bytes );
		$this->assertSame( array(), $job->request );
	}
}
