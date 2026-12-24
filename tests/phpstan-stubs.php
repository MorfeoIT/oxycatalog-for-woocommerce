<?php
/**
 * Signatures of things that exist at runtime but not in the stub packages.
 *
 * Action Scheduler ships inside WooCommerce rather than as a package of its own,
 * so php-stubs/woocommerce-stubs does not describe it. Declaring it here is
 * better than telling the analyser to look away: it gets the real signature and
 * still checks the call.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

/**
 * Queue an action to run as soon as possible.
 *
 * @param string              $hook  The action to run.
 * @param array<string,mixed> $args  Arguments passed to it.
 * @param string              $group A label to file it under.
 * @param bool                $unique Whether to refuse a duplicate.
 * @param int                 $priority Lower runs first.
 * @return int The action id, or 0 if it could not be scheduled.
 */
function as_enqueue_async_action( string $hook, array $args = array(), string $group = '', bool $unique = false, int $priority = 10 ): int {
	return 0;
}
