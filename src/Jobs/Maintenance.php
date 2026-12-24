<?php
/**
 * The daily tidy-up.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Jobs;

use Oxysoft\OxyCatalog\Infrastructure\CatalogStore;
use Oxysoft\OxyCatalog\Infrastructure\ClockInterface;
use Oxysoft\OxyCatalog\Infrastructure\Container;

/**
 * Marks abandoned jobs, and deletes files nothing speaks for any more.
 *
 * The archive is bounded, so a file normally goes when its job falls off the
 * end of the list. Two things escape that, and both leave the largest files
 * this plugin creates lying in uploads for ever:
 *
 * a job whose row was lost between writing the file and writing the option — a
 * crash, a restored backup, an option cleared by hand; and a shop that nobody
 * opens the screen on, where a job abandoned in March still says "building" in
 * September because drawing the list is what notices.
 *
 * Once a day is plenty for both. Neither is urgent; both are the kind of thing
 * that is never done at all if it is only done by hand.
 */
final class Maintenance {

	/**
	 * The scheduled event.
	 */
	public const HOOK = 'oxycatalog_maintenance';

	/**
	 * The services.
	 *
	 * @var Container
	 */
	private Container $container;

	/**
	 * Wire it to what it tidies.
	 *
	 * @param Container $container The services.
	 */
	public function __construct( Container $container ) {
		$this->container = $container;
	}

	/**
	 * Listen for the event.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( self::HOOK, array( $this, 'run' ) );
	}

	/**
	 * Put it in the calendar, if it is not already.
	 *
	 * @return void
	 */
	public static function schedule(): void {
		if ( false === wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * Take it out of the calendar.
	 *
	 * @return void
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Tidy up.
	 *
	 * @return void
	 */
	public function run(): void {
		$jobs  = $this->container->get_typed( 'jobs.store', JobStore::class );
		$clock = $this->container->get_typed( 'clock', ClockInterface::class );

		$jobs->reap( $clock->now() );

		$keep = array();

		foreach ( $jobs->all() as $job ) {
			if ( '' !== $job->file ) {
				$keep[] = $job->file;
			}
		}

		$this->container->get_typed( 'catalog.store', CatalogStore::class )->sweep( $keep );
	}
}
