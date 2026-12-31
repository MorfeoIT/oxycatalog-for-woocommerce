<?php
/**
 * Removal. Only ever reached when the site owner deletes the plugin.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/src/Security/Capabilities.php';
require_once __DIR__ . '/src/Infrastructure/Storage.php';

use Oxysoft\OxyCatalog\Infrastructure\Storage;
use Oxysoft\OxyCatalog\Security\Capabilities;

Capabilities::revoke();

// The generated catalogues go too. They are derived files: everything needed to
// build them again is in the shop, and leaving hundreds of megabytes of PDFs in
// uploads after a deletion is not tidiness, it is a surprise.
$oxycatalog_directory = Storage::path();
$oxycatalog_uploads   = wp_upload_dir();

// A belt on the braces before a recursive delete: refuse unless the path really
// is the plugin's own directory inside uploads.
if ( is_dir( $oxycatalog_directory ) && 0 === strpos( $oxycatalog_directory, trailingslashit( $oxycatalog_uploads['basedir'] ) . 'oxycatalog-' ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	WP_Filesystem();

	global $wp_filesystem;

	if ( $wp_filesystem instanceof WP_Filesystem_Base ) {
		$wp_filesystem->delete( $oxycatalog_directory, true );
	}
}

delete_option( 'oxycatalog_settings' );
delete_option( 'oxycatalog_storage_suffix' );
delete_option( 'oxycatalog_version' );
delete_option( 'oxycatalog_jobs' );

// The archive's tidy-up has nothing left to tidy.
wp_clear_scheduled_hook( 'oxycatalog_maintenance' );

delete_transient( 'oxycatalog_counts_all' );
delete_transient( 'oxycatalog_counts_instock' );

// What the update check remembers of the product site's last answer. It
// expires by itself; it is removed here so that nothing of the plugin is left.
delete_transient( 'oxycatalog_self_update' );
