<?php
/**
 * Handing a finished catalogue over, and throwing one away.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Admin;

use Oxysoft\OxyCatalog\Infrastructure\CatalogStore;
use Oxysoft\OxyCatalog\Infrastructure\Container;
use Oxysoft\OxyCatalog\Jobs\JobStore;
use Oxysoft\OxyCatalog\Pdf\PdfException;
use Oxysoft\OxyCatalog\Security\Capabilities;

/**
 * The only way a stored catalogue leaves the server.
 *
 * The files sit in uploads, in a directory with a random per-site suffix, and
 * they are never linked. That suffix is what stops them being guessed; this is
 * what makes reaching them deliberate. Three things are checked every time, and
 * none of them is redundant:
 *
 * the **capability**, because a shop assistant who can edit products has no
 * business with a reseller price list; the **nonce**, because without one a link
 * on another site could make an administrator's browser fetch and cache a
 * catalogue; and the **job**, because the filename comes from a stored option
 * row and asking for a file by name is how a download endpoint becomes a way to
 * read `wp-config.php`.
 *
 * Only the job id travels in the URL. The filename is looked up, never accepted.
 */
final class Downloads {

	/**
	 * The admin-post action that serves a file.
	 */
	public const DOWNLOAD = 'oxycatalog_download';

	/**
	 * The admin-post action that deletes one.
	 */
	public const DELETE = 'oxycatalog_delete';

	/**
	 * The services.
	 *
	 * @var Container
	 */
	private Container $container;

	/**
	 * Wire it to the store it serves from.
	 *
	 * @param Container $container The services.
	 */
	public function __construct( Container $container ) {
		$this->container = $container;
	}

	/**
	 * Listen for both actions.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::DOWNLOAD, array( $this, 'download' ) );
		add_action( 'admin_post_' . self::DELETE, array( $this, 'delete' ) );
	}

	/**
	 * The link that fetches one catalogue.
	 *
	 * @param string $job_id Which job.
	 * @return string
	 */
	public static function url( string $job_id ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::DOWNLOAD,
					'job'    => $job_id,
				),
				admin_url( 'admin-post.php' )
			),
			self::DOWNLOAD . '_' . $job_id
		);
	}

	/**
	 * The link that throws one away.
	 *
	 * @param string $job_id Which job.
	 * @return string
	 */
	public static function delete_url( string $job_id ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::DELETE,
					'job'    => $job_id,
				),
				admin_url( 'admin-post.php' )
			),
			self::DELETE . '_' . $job_id
		);
	}

	/**
	 * Send a catalogue.
	 *
	 * @return void
	 */
	public function download(): void {
		$job_id = $this->authorise( self::DOWNLOAD );

		$job = $this->container->get_typed( 'jobs.store', JobStore::class )->find( $job_id );

		if ( null === $job || ! $job->is_downloadable() ) {
			$this->go_back( 'gone' );
		}

		$store = $this->container->get_typed( 'catalog.store', CatalogStore::class );

		try {
			$pdf = $store->get( $job->file );
		} catch ( PdfException $error ) {
			// The row says there is a file and there is not: somebody emptied
			// uploads, or a backup was restored over it.
			$this->go_back( 'gone' );
		}

		nocache_headers();

		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . $this->offered_name( $job->file ) . '"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		header( 'X-Content-Type-Options: nosniff' );

		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PDF, sent with its own content type. Escaping it would corrupt the file.

		exit;
	}

	/**
	 * Throw a catalogue away.
	 *
	 * @return void
	 */
	public function delete(): void {
		$job_id = $this->authorise( self::DELETE );

		$jobs = $this->container->get_typed( 'jobs.store', JobStore::class );
		$file = $jobs->forget( $job_id );

		if ( '' !== $file ) {
			$this->container->get_typed( 'catalog.store', CatalogStore::class )->delete( $file );
		}

		$this->go_back( 'deleted' );
	}

	/**
	 * Prove the request may happen, and say which job it is about.
	 *
	 * @param string $action Which of the two actions.
	 * @return string The job id.
	 */
	private function authorise( string $action ): string {
		if ( ! Capabilities::current_user_may() ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'oxycatalog-for-woocommerce' ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only to build the nonce name; the nonce itself is checked immediately below, and nothing happens before it is.
		$job_id = isset( $_GET['job'] ) ? sanitize_key( wp_unslash( (string) $_GET['job'] ) ) : '';

		check_admin_referer( $action . '_' . $job_id );

		if ( '' === $job_id ) {
			$this->go_back( 'gone' );
		}

		return $job_id;
	}

	/**
	 * What to call the file in the browser's download.
	 *
	 * Two things are undone here, and both exist for the disk rather than for the
	 * person downloading. The job id in front keeps two catalogues of the same
	 * shop on the same day from overwriting each other. The `.oxypdf` extension
	 * is what stops nginx serving the file itself — see CatalogStore.
	 *
	 * Neither belongs in somebody's downloads folder.
	 *
	 * @param string $stored The name on disk.
	 * @return string
	 */
	private function offered_name( string $stored ): string {
		$name = (string) preg_replace( '/^[a-z0-9]{1,16}-/', '', basename( $stored ) );
		$name = (string) preg_replace( '/' . preg_quote( CatalogStore::EXTENSION, '/' ) . '$/', '', $name );

		return '' !== $name ? $name . '.pdf' : 'catalogue.pdf';
	}

	/**
	 * Return to the screen with something to say.
	 *
	 * @param string $notice Which message.
	 * @return never
	 */
	private function go_back( string $notice ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'              => Menu::SLUG,
					'oxycatalog_notice' => $notice,
				),
				admin_url( 'admin.php' )
			)
		);

		exit;
	}
}
