<?php
/**
 * Building a catalogue away from the browser.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Jobs;

use Oxysoft\OxyCatalog\Catalog\CatalogBuilder;
use Oxysoft\OxyCatalog\Domain\CatalogRequest;
use Oxysoft\OxyCatalog\Infrastructure\CatalogStore;
use Oxysoft\OxyCatalog\Infrastructure\ClockInterface;
use Oxysoft\OxyCatalog\Infrastructure\Container;
use Oxysoft\OxyCatalog\Pdf\CatalogPdf;
use Oxysoft\OxyCatalog\Pdf\Layouts;
use Oxysoft\OxyCatalog\Pdf\PageFormat;
use Throwable;

/**
 * The queue, and the worker that empties it.
 *
 * A catalogue of five thousand products takes about twenty-two seconds and a
 * couple of hundred megabytes. Neither belongs in a request somebody is sitting
 * in front of: the browser gives up, the host gives up, and what the shop sees
 * is a blank page with no explanation. So the screen records the job and returns
 * at once, and this builds it afterwards.
 *
 * Action Scheduler does the scheduling. It arrives with WooCommerce, so it is
 * not a dependency the shop has to install — but it is checked for anyway,
 * because "it should be there" is how a plugin ends up silently doing nothing.
 *
 * **The worker is idempotent.** Action Scheduler retries an action whose process
 * died, and a retry that started building a second copy of a catalogue that is
 * already running would double the memory on a host that just proved it did not
 * have enough. A job that is not still open is left alone.
 */
final class Queue {

	/**
	 * The action Action Scheduler runs.
	 */
	public const HOOK = 'oxycatalog_build';

	/**
	 * The group it is filed under, so a shop can see them together.
	 */
	public const GROUP = 'oxycatalog';

	/**
	 * The services.
	 *
	 * @var Container
	 */
	private Container $container;

	/**
	 * Wire the worker to the services it needs.
	 *
	 * @param Container $container The services.
	 */
	public function __construct( Container $container ) {
		$this->container = $container;
	}

	/**
	 * Listen for the queue.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( self::HOOK, array( $this, 'run' ), 10, 1 );
	}

	/**
	 * Whether there is a queue to put anything on.
	 *
	 * @return bool
	 */
	public static function available(): bool {
		return function_exists( 'as_enqueue_async_action' );
	}

	/**
	 * Put a job on the queue.
	 *
	 * @param Job $job The job.
	 * @return bool Whether it was accepted.
	 */
	public function enqueue( Job $job ): bool {
		if ( ! self::available() ) {
			return false;
		}

		as_enqueue_async_action( self::HOOK, array( 'job_id' => $job->id ), self::GROUP );

		return true;
	}

	/**
	 * Build one catalogue.
	 *
	 * @param string $job_id Which job.
	 * @return void
	 */
	public function run( string $job_id ): void {
		$store = $this->container->get_typed( 'jobs.store', JobStore::class );
		$clock = $this->container->get_typed( 'clock', ClockInterface::class );

		$job = $store->find( $job_id );

		if ( null === $job || ! $job->is_open() ) {
			// Already done, already failed, or gone. A retry must not start it
			// again: see the note on the class.
			return;
		}

		$running = $job->started( $clock->now() );

		$store->save( $running );

		// Both of these are refused outright by plenty of hosting, and neither is
		// worth failing over: the screen already refused any job whose estimate
		// did not fit, so this is headroom rather than the plan.
		wp_raise_memory_limit( 'admin' );
		set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- A queue worker is exactly the case this exists for; it is ignored where disabled.

		try {
			$this->build( $running, $store, $clock );
		} catch ( Throwable $error ) {
			$store->save( $running->failed( $error->getMessage(), $clock->now() ) );

			error_log( 'OxyCatalog: job ' . $running->id . ' failed: ' . $error->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- The only place a background failure can be recorded; the screen shows a plain message instead.
		}
	}

	/**
	 * Do the work.
	 *
	 * @param Job            $job   The job.
	 * @param JobStore       $store Where jobs live.
	 * @param ClockInterface $clock What time it is.
	 * @return void
	 */
	private function build( Job $job, JobStore $store, ClockInterface $clock ): void {
		$layouts = $this->container->get_typed( 'pdf.layouts', Layouts::class );
		$request = CatalogRequest::from_array( $job->request, $layouts->keys() );
		$page    = PageFormat::from_settings( $job->settings );

		$builder = $this->container->get_typed( 'catalog.builder', CatalogBuilder::class );
		$catalog = $builder->build( $request, (string) ( $job->settings['image_size'] ?? 'woocommerce_thumbnail' ) );

		if ( $catalog->is_empty() ) {
			$store->save( $job->failed( 'empty', $clock->now() ) );

			return;
		}

		$service = $this->container->get_typed( 'pdf.catalog', CatalogPdf::class );
		$pdf     = $service->render( $catalog, $request, $page );

		$catalogue_store = $this->container->get_typed( 'catalog.store', CatalogStore::class );

		// The job id in front, so two catalogues of the same shop on the same day
		// cannot overwrite each other; the guard extension instead of .pdf, so
		// nginx hands the request to Apache and the deny beside the file is read.
		// Neither is what the browser sees: the download endpoint renames it.
		$filename = $job->id . '-' . preg_replace( '/\.pdf$/', '', $service->filename( $request, gmdate( 'Y-m-d-His', $clock->now() ) ) ) . CatalogStore::EXTENSION;

		$bytes = $catalogue_store->put( $filename, $pdf );

		$finished = $job->done(
			$filename,
			$bytes,
			$this->count_pages( $pdf ),
			$clock->now()
		);

		// Saving may push the oldest job off the end of the list. Its file has to
		// go with it, or the archive shrinks while the disk does not.
		$dropped = $store->save( $finished );

		$catalogue_store->delete_many( $dropped );

		/**
		 * Fires when a catalogue has been built and stored.
		 *
		 * The only moment anything can be done *with* a finished catalogue —
		 * emailed, copied somewhere, announced. It fires inside the queue worker,
		 * where there is no browser and no user: a listener that assumed either
		 * would be a listener that fails only in production.
		 *
		 * @since 1.2
		 *
		 * @param Job     $job     The finished job, with its file and page count.
		 * @param Catalog $catalog The catalogue that was printed.
		 */
		do_action( 'oxycatalog_job_finished', $finished, $catalog );
	}

	/**
	 * How many pages came out.
	 *
	 * Counted from the finished document rather than estimated, because this is
	 * the one moment the real answer is available and the archive should show
	 * what was actually produced.
	 *
	 * @param string $pdf The document.
	 * @return int
	 */
	private function count_pages( string $pdf ): int {
		$found = preg_match_all( '#/Type\s*/Page[^s]#', $pdf );

		return false === $found ? 0 : $found;
	}
}
