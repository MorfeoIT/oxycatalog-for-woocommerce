<?php
/**
 * The real clock.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Infrastructure;

/**
 * WordPress's idea of now, in UTC.
 *
 * `time()` and not `current_time()`: everything stored is a Unix timestamp, and
 * a shop's local time only matters when something is shown to a person. Mixing
 * the two is how a job queued at half past midnight on New Year's Eve looks like
 * it finished before it started.
 */
final class SystemClock implements ClockInterface {

	/**
	 * Seconds since the epoch, UTC.
	 *
	 * @return int
	 */
	public function now(): int {
		return time();
	}
}
