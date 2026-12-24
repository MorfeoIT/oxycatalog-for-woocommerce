<?php
/**
 * What happens the moment the plugin is switched on.
 *
 * @package Oxysoft\OxyCatalog;
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Infrastructure;

use Oxysoft\OxyCatalog\Jobs\Maintenance;
use Oxysoft\OxyCatalog\Security\Capabilities;
use Oxysoft\OxyCatalog\Settings\Settings;

use const Oxysoft\OxyCatalog\VERSION;

/**
 * Activation.
 *
 * Deliberately small. There are no tables: a catalogue is a file plus the
 * options that produced it, and inventing a schema for that would mean owning a
 * migration path for the rest of the plugin's life.
 */
final class Activator {

	/**
	 * The option that remembers which version last ran.
	 */
	public const VERSION_OPTION = 'oxycatalog_version';

	/**
	 * Prepare the site.
	 *
	 * @return void
	 */
	public static function activate(): void {
		Capabilities::grant();
		Settings::install_defaults();
		Storage::prepare();
		Maintenance::schedule();

		update_option( self::VERSION_OPTION, VERSION, false );
	}
}
