<?php
/**
 * Where finished catalogues are kept.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Infrastructure;

use Oxysoft\OxyCatalog\Pdf\PdfException;

/*
 * The exceptions here name paths written by this plugin, and are read in a log
 * by whoever is fixing them. Escaping them would put HTML entities in a trace.
 */
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * The finished files, inside the plugin's own directory in uploads.
 *
 * A catalogue is not a secret in the way an invoice is, but it is not public
 * either: it can carry a reseller price list, cost-side figures, or products the
 * shop has not announced. So it is served by PHP, behind the capability, and
 * never linked. The directory's random per-site suffix is what actually keeps it
 * from being guessed; see Storage.
 *
 * **Every name that arrives here is run through basename().** A filename comes
 * from a stored option row, and an option row is a thing another plugin can
 * write to; a job that named its file `../../wp-config.php` must be a name, not
 * a way out of the directory.
 *
 * **The stored files do not end in `.pdf`, and that is deliberate.** Measured on
 * a real Hestia host on 01/09/2026: nginx sits in front of Apache with a
 * `location` block that serves some sixty static extensions itself — `pdf` among
 * them — so Apache never sees the request and the `.htaccess` next to the files
 * is never read. A file with an extension nginx does not recognise falls through
 * to Apache, where the deny does apply. The same test, same directory:
 *
 * | name          | answer |
 * |---------------|--------|
 * | `prova.pdf`   | 200    |
 * | `prova.bin`   | 200    |
 * | `prova.dat`   | 403    |
 * | `prova.oxypdf`| 403    |
 * | `prova`       | 403    |
 *
 * So the guard extension is what makes the second lock engage on the commonest
 * stack there is. It is a second lock: the unguessable directory name is still
 * the one doing the real work, because on a host with no Apache at all there is
 * no `.htaccess` to read either.
 */
final class CatalogStore {

	/**
	 * What stored catalogues are called on disk.
	 *
	 * Not `.pdf`. See the note above the class — this is the whole point of it.
	 * The browser is still offered a `.pdf`; the download endpoint renames it on
	 * the way out.
	 */
	public const EXTENSION = '.oxypdf';

	/**
	 * Keep a finished catalogue.
	 *
	 * @param string $filename What to call it.
	 * @param string $pdf      The document.
	 * @return int How many bytes were written.
	 *
	 * @throws PdfException If it could not be written.
	 */
	public function put( string $filename, string $pdf ): int {
		$path = $this->path( $filename );

		Storage::prepare();

		$written = file_put_contents( $path, $pdf ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- WP_Filesystem loads a credentials form on some setups; this runs in a queue worker where there is nobody to fill it in.

		if ( false === $written ) {
			throw new PdfException( sprintf( 'The catalogue could not be written to %s.', $path ) );
		}

		return (int) $written;
	}

	/**
	 * Whether a catalogue is still there.
	 *
	 * @param string $filename The name it was stored under.
	 * @return bool
	 */
	public function has( string $filename ): bool {
		if ( '' === $filename ) {
			return false;
		}

		return is_readable( $this->path( $filename ) );
	}

	/**
	 * Read one back.
	 *
	 * @param string $filename The name it was stored under.
	 * @return string
	 *
	 * @throws PdfException If it is not there or cannot be read.
	 */
	public function get( string $filename ): string {
		$path = $this->path( $filename );

		if ( ! is_readable( $path ) ) {
			throw new PdfException( sprintf( 'There is no catalogue at %s.', $path ) );
		}

		$contents = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file this plugin wrote; wp_remote_get is for URLs.

		if ( false === $contents ) {
			throw new PdfException( sprintf( 'The catalogue at %s could not be read.', $path ) );
		}

		return $contents;
	}

	/**
	 * How big one is.
	 *
	 * @param string $filename The name it was stored under.
	 * @return int
	 */
	public function size( string $filename ): int {
		if ( ! $this->has( $filename ) ) {
			return 0;
		}

		$size = filesize( $this->path( $filename ) );

		return false === $size ? 0 : $size;
	}

	/**
	 * Throw one away.
	 *
	 * @param string $filename The name it was stored under.
	 * @return void
	 */
	public function delete( string $filename ): void {
		if ( '' === $filename || ! $this->has( $filename ) ) {
			return;
		}

		wp_delete_file( $this->path( $filename ) );
	}

	/**
	 * Throw away several.
	 *
	 * @param list<string> $filenames The names.
	 * @return void
	 */
	public function delete_many( array $filenames ): void {
		foreach ( $filenames as $filename ) {
			$this->delete( $filename );
		}
	}

	/**
	 * Delete any file the list of jobs no longer mentions.
	 *
	 * The archive is bounded, so files are removed when a job falls off the end.
	 * That leaves one gap: a file written by a job whose row was lost — a crash
	 * between writing the file and writing the option, an option cleared by hand.
	 * Nothing else would ever remove those, and they are the largest files the
	 * plugin creates.
	 *
	 * @param list<string> $keep Filenames still spoken for.
	 * @return int How many were deleted.
	 */
	public function sweep( array $keep ): int {
		$directory = Storage::path();

		if ( ! is_dir( $directory ) ) {
			return 0;
		}

		$found = glob( $directory . '*' . self::EXTENSION );

		if ( ! is_array( $found ) ) {
			return 0;
		}

		$spoken_for = array_flip( array_map( 'basename', $keep ) );
		$deleted    = 0;

		foreach ( $found as $path ) {
			if ( isset( $spoken_for[ basename( $path ) ] ) ) {
				continue;
			}

			wp_delete_file( $path );
			++$deleted;
		}

		return $deleted;
	}

	/**
	 * The full path of a stored catalogue.
	 *
	 * @param string $filename The name it was stored under.
	 * @return string
	 */
	private function path( string $filename ): string {
		return Storage::path() . basename( $filename );
	}
}
