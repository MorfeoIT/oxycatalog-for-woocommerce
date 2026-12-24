<?php
/**
 * Where the queued catalogues are remembered.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Jobs;

/**
 * The last few jobs, in one option row.
 *
 * **No table, on purpose.** A catalogue is a file plus the settings that made
 * it, and the list is capped at a couple of dozen: inventing a schema for that
 * would mean owning a migration path for the rest of the plugin's life, in
 * exchange for nothing a bounded list cannot do.
 *
 * The row is **not autoloaded**. It is read on one admin screen and by the queue,
 * and autoloading it would put every stored job into memory on every request the
 * shop ever serves.
 *
 * A job is read, changed and written back, which is a read-modify-write and
 * therefore a race: two queue workers finishing two catalogues in the same
 * instant could lose one of the two results. `save()` re-reads inside the write
 * rather than trusting what the caller last saw, which narrows the window to
 * about nothing without a lock the option API cannot give.
 */
final class JobStore {

	/**
	 * The option name.
	 */
	public const OPTION = 'oxycatalog_jobs';

	/**
	 * How many jobs to keep.
	 *
	 * Beyond this the oldest is forgotten and its file deleted. An archive that
	 * grows for ever is how a plugin quietly fills a shop's disk with fifty-megabyte
	 * PDFs nobody has opened since spring.
	 */
	public const KEEP = 20;

	/**
	 * Every job, newest first.
	 *
	 * @return list<Job>
	 */
	public function all(): array {
		$stored = get_option( self::OPTION, array() );

		if ( ! is_array( $stored ) ) {
			return array();
		}

		$jobs = array();

		foreach ( $stored as $row ) {
			if ( is_array( $row ) ) {
				$jobs[] = Job::from_array( $row );
			}
		}

		usort( $jobs, static fn ( Job $a, Job $b ): int => $b->created_at <=> $a->created_at );

		return $jobs;
	}

	/**
	 * One job.
	 *
	 * @param string $id Job id.
	 * @return Job|null
	 */
	public function find( string $id ): ?Job {
		foreach ( $this->all() as $job ) {
			if ( $job->id === $id ) {
				return $job;
			}
		}

		return null;
	}

	/**
	 * Write a job, adding it if it is new.
	 *
	 * @param Job $job The job.
	 * @return list<string> Filenames of jobs dropped to stay under the cap.
	 */
	public function save( Job $job ): array {
		// Re-read rather than trusting a list the caller may have been holding
		// since before another worker wrote to it.
		$jobs    = $this->all();
		$updated = array();
		$found   = false;

		foreach ( $jobs as $existing ) {
			if ( $existing->id === $job->id ) {
				$updated[] = $job;
				$found     = true;

				continue;
			}

			$updated[] = $existing;
		}

		if ( ! $found ) {
			array_unshift( $updated, $job );
		}

		usort( $updated, static fn ( Job $a, Job $b ): int => $b->created_at <=> $a->created_at );

		$dropped   = array();
		$remaining = count( $updated );

		while ( $remaining > self::KEEP ) {
			$oldest = array_pop( $updated );
			--$remaining;

			if ( ! $oldest instanceof Job ) {
				break;
			}

			if ( '' !== $oldest->file ) {
				$dropped[] = $oldest->file;
			}
		}

		$this->write( $updated );

		return $dropped;
	}

	/**
	 * Forget a job.
	 *
	 * @param string $id Job id.
	 * @return string The filename it held, or '' if none.
	 */
	public function forget( string $id ): string {
		$kept = array();
		$file = '';

		foreach ( $this->all() as $job ) {
			if ( $job->id === $id ) {
				$file = $job->file;

				continue;
			}

			$kept[] = $job;
		}

		$this->write( $kept );

		return $file;
	}

	/**
	 * Mark as failed anything that has stopped without saying so.
	 *
	 * Called when the list is drawn. There is no other moment it can happen: a
	 * job whose process was killed had no chance to write anything, so somebody
	 * looking at the list afterwards is the only one left who can notice.
	 *
	 * @param int $now Unix time.
	 * @return int How many were marked.
	 */
	public function reap( int $now ): int {
		$jobs    = $this->all();
		$updated = array();
		$marked  = 0;

		foreach ( $jobs as $job ) {
			if ( ! $job->is_stale( $now ) ) {
				$updated[] = $job;

				continue;
			}

			$updated[] = $job->failed( $job->stale_reason(), $now );
			++$marked;
		}

		if ( $marked > 0 ) {
			$this->write( $updated );
		}

		return $marked;
	}

	/**
	 * Remove everything.
	 *
	 * @return void
	 */
	public function clear(): void {
		delete_option( self::OPTION );
	}

	/**
	 * Put the list back.
	 *
	 * @param list<Job> $jobs The jobs.
	 * @return void
	 */
	private function write( array $jobs ): void {
		$rows = array_map( static fn ( Job $job ): array => $job->to_array(), $jobs );

		update_option( self::OPTION, $rows, false );
	}
}
