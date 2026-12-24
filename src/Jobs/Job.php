<?php
/**
 * One catalogue that was asked for, and what became of it.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Jobs;

/**
 * A queued catalogue: what was asked for, where it got to, and when.
 *
 * Pure. It holds no clock of its own — every method that needs the time is
 * given it — which is what lets the awkward cases be checked in a unit test
 * instead of by waiting: a job abandoned halfway, a queue that never ran at all,
 * a shop whose clock is not UTC.
 *
 * **Knowing a job has failed is half the point.** A catalogue that fell over
 * mid-render leaves a row saying "running", and a row that says "running" for
 * ever is worse than one that says "failed": nobody retries it, nobody reports
 * it, and the shop concludes the plugin does not work. So a job carries the two
 * times it needs to be able to say, later and from the outside, that nothing is
 * coming.
 */
final class Job {

	/**
	 * Waiting for the queue to pick it up.
	 */
	public const QUEUED = 'queued';

	/**
	 * Being built right now.
	 */
	public const RUNNING = 'running';

	/**
	 * Finished; there is a file.
	 */
	public const DONE = 'done';

	/**
	 * It will not be finishing.
	 */
	public const FAILED = 'failed';

	/**
	 * How long a job may sit waiting before something is wrong, in seconds.
	 *
	 * Fifteen minutes. WordPress's cron only runs when somebody visits the site,
	 * so a quiet shop can legitimately take a few minutes to start a job — but a
	 * quarter of an hour means cron is disabled or broken, which is the single
	 * most common reason a background job never happens on WordPress.
	 */
	public const QUEUE_LIMIT = 900;

	/**
	 * How long a job may run before something is wrong, in seconds.
	 *
	 * Ten minutes, against a measured worst case of about seventy seconds for
	 * twenty thousand rows. Generous on purpose: a slow shared host is not a
	 * fault, and declaring a working job dead is worse than waiting.
	 */
	public const RUN_LIMIT = 600;

	/**
	 * Build a job.
	 *
	 * @param string               $id          Unique, and safe in a filename.
	 * @param string               $status      One of the four above.
	 * @param int                  $created_at  When it was asked for, as a Unix time.
	 * @param int                  $started_at  When the queue picked it up, 0 if it has not.
	 * @param int                  $finished_at When it ended, either way, 0 if it has not.
	 * @param string               $title       What the shop called it.
	 * @param int                  $rows        How many rows were expected.
	 * @param int                  $pages       How many pages came out.
	 * @param string               $file        Filename inside the store, '' if there is none.
	 * @param int                  $bytes       How big the file is.
	 * @param string               $error       Why it failed, for a log.
	 * @param array<string, mixed> $request     What was asked for, so it can be built again.
	 * @param array<string, mixed> $settings    The page settings that came with it.
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $status = self::QUEUED,
		public readonly int $created_at = 0,
		public readonly int $started_at = 0,
		public readonly int $finished_at = 0,
		public readonly string $title = '',
		public readonly int $rows = 0,
		public readonly int $pages = 0,
		public readonly string $file = '',
		public readonly int $bytes = 0,
		public readonly string $error = '',
		public readonly array $request = array(),
		public readonly array $settings = array()
	) {
	}

	/**
	 * The same job, picked up by the queue.
	 *
	 * @param int $now Unix time.
	 * @return self
	 */
	public function started( int $now ): self {
		return $this->with(
			array(
				'status'     => self::RUNNING,
				'started_at' => $now,
			)
		);
	}

	/**
	 * The same job, finished, with a file to show for it.
	 *
	 * @param string $file  Filename inside the store.
	 * @param int    $bytes How big it is.
	 * @param int    $pages How many pages came out.
	 * @param int    $now   Unix time.
	 * @return self
	 */
	public function done( string $file, int $bytes, int $pages, int $now ): self {
		return $this->with(
			array(
				'status'      => self::DONE,
				'finished_at' => $now,
				'file'        => $file,
				'bytes'       => $bytes,
				'pages'       => $pages,
			)
		);
	}

	/**
	 * The same job, given up on.
	 *
	 * @param string $error Why, for a log.
	 * @param int    $now   Unix time.
	 * @return self
	 */
	public function failed( string $error, int $now ): self {
		return $this->with(
			array(
				'status'      => self::FAILED,
				'finished_at' => $now,
				'error'       => $error,
			)
		);
	}

	/**
	 * Whether this job has stopped mattering without saying so.
	 *
	 * Two ways that happens, and they are different faults:
	 *
	 * A job still **queued** long after it was asked for means the queue never
	 * came — almost always because WordPress's cron is disabled, or because the
	 * shop gets no visitors to trigger it.
	 *
	 * A job still **running** long after it started means the process died: an
	 * exhausted memory limit or a killed request leaves no chance to write
	 * "failed" anywhere.
	 *
	 * Neither can be noticed from inside the job that failed. Somebody looking at
	 * the list later has to be able to work it out, which is what this is for.
	 *
	 * @param int $now Unix time.
	 * @return bool
	 */
	public function is_stale( int $now ): bool {
		if ( self::QUEUED === $this->status ) {
			return $this->created_at > 0 && ( $now - $this->created_at ) > self::QUEUE_LIMIT;
		}

		if ( self::RUNNING === $this->status ) {
			return $this->started_at > 0 && ( $now - $this->started_at ) > self::RUN_LIMIT;
		}

		return false;
	}

	/**
	 * Why a job gave up without a word: 'queue_never_ran' or 'died'.
	 *
	 * A code, not a sentence. The wording belongs to the screen, which is where
	 * translation lives; keeping it out of here is what lets this whole class be
	 * checked without WordPress loaded.
	 *
	 * @return string
	 */
	public function stale_reason(): string {
		return self::QUEUED === $this->status ? 'queue_never_ran' : 'died';
	}

	/**
	 * Whether there is a file to hand over.
	 *
	 * @return bool
	 */
	public function is_downloadable(): bool {
		return self::DONE === $this->status && '' !== $this->file;
	}

	/**
	 * Whether this job is still expected to do something.
	 *
	 * @return bool
	 */
	public function is_open(): bool {
		return in_array( $this->status, array( self::QUEUED, self::RUNNING ), true );
	}

	/**
	 * How long it took, or has taken so far, in seconds.
	 *
	 * @param int $now Unix time.
	 * @return int
	 */
	public function duration( int $now ): int {
		if ( 0 === $this->started_at ) {
			return 0;
		}

		$end = $this->finished_at > 0 ? $this->finished_at : $now;

		return max( 0, $end - $this->started_at );
	}

	/**
	 * A copy with some values changed.
	 *
	 * @param array<string, mixed> $changes What to change.
	 * @return self
	 */
	private function with( array $changes ): self {
		$values = array_merge( $this->to_array(), $changes );

		return self::from_array( $values );
	}

	/**
	 * As it is stored.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'id'          => $this->id,
			'status'      => $this->status,
			'created_at'  => $this->created_at,
			'started_at'  => $this->started_at,
			'finished_at' => $this->finished_at,
			'title'       => $this->title,
			'rows'        => $this->rows,
			'pages'       => $this->pages,
			'file'        => $this->file,
			'bytes'       => $this->bytes,
			'error'       => $this->error,
			'request'     => $this->request,
			'settings'    => $this->settings,
		);
	}

	/**
	 * Build from what was stored.
	 *
	 * Everything is narrowed, because what was stored is an option row, and an
	 * option row is something another plugin can write to.
	 *
	 * @param array<string, mixed> $data Stored values.
	 * @return self
	 */
	public static function from_array( array $data ): self {
		$string = static fn ( string $key ): string =>
			isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? (string) $data[ $key ] : '';

		$int = static fn ( string $key ): int =>
			isset( $data[ $key ] ) && is_numeric( $data[ $key ] ) ? max( 0, (int) $data[ $key ] ) : 0;

		$list = static fn ( string $key ): array =>
			isset( $data[ $key ] ) && is_array( $data[ $key ] ) ? $data[ $key ] : array();

		$status = $string( 'status' );

		if ( ! in_array( $status, array( self::QUEUED, self::RUNNING, self::DONE, self::FAILED ), true ) ) {
			// A status nobody recognises is a failure, not a fifth state: pretending
			// otherwise would leave a row that no screen knows how to draw.
			$status = self::FAILED;
		}

		return new self(
			$string( 'id' ),
			$status,
			$int( 'created_at' ),
			$int( 'started_at' ),
			$int( 'finished_at' ),
			$string( 'title' ),
			$int( 'rows' ),
			$int( 'pages' ),
			// The filename never leaves the store's own directory. Anything with a
			// separator in it is a path, not a name, and is dropped.
			basename( $string( 'file' ) ),
			$int( 'bytes' ),
			$string( 'error' ),
			$list( 'request' ),
			$list( 'settings' )
		);
	}
}
