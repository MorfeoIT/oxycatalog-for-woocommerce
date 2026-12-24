<?php
/**
 * What time it is.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Infrastructure;

/**
 * The current time, asked for rather than taken.
 *
 * It exists so that no `time()` is scattered through the code. A job that has
 * been queued too long, one that has been running too long, a duration shown in
 * an archive — all of those are arithmetic on a clock, and arithmetic on a clock
 * is only checkable if the clock can be told what to say.
 */
interface ClockInterface {

	/**
	 * Seconds since the epoch, UTC.
	 *
	 * @return int
	 */
	public function now(): int;
}
