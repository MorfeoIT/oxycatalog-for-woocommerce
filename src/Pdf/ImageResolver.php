<?php
/**
 * Finding a picture the PDF engine can actually read.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Pdf;

/**
 * Product images, resolved to a path on disk.
 *
 * Three things have to be true of what comes back, and none of them is free.
 *
 * **It is a path, never a URL.** The engine is configured to read local files
 * only, so a URL would silently print nothing; and pointing it at the network
 * would be the very thing that configuration exists to prevent.
 *
 * **It is a scaled copy, not the original.** A shop's product photographs are
 * three thousand pixels across. Five thousand of those would exhaust any memory
 * limit before the first page came out. WordPress has already made the small
 * ones; this asks for those.
 *
 * **It is a format the engine understands.** mPDF converts WebP itself, given
 * GD, and cannot read AVIF at all — which WordPress has accepted since 6.5. So
 * an AVIF is converted here, once, and the result is kept: a catalogue rebuilt
 * next week must not convert eight hundred pictures again.
 */
final class ImageResolver {

	/**
	 * Where converted copies are kept.
	 *
	 * @var string
	 */
	private string $cache_dir;

	/**
	 * How many pictures had to be converted, and how many could not be read.
	 *
	 * @var array{converted: int, unreadable: int}
	 */
	private array $tally = array(
		'converted'  => 0,
		'unreadable' => 0,
	);

	/**
	 * Say where converted copies may be kept.
	 *
	 * @param string $cache_dir Absolute path to a writable directory.
	 */
	public function __construct( string $cache_dir ) {
		$this->cache_dir = trailingslashit( $cache_dir );
	}

	/**
	 * The picture for a product, ready to be printed.
	 *
	 * @param int    $attachment_id The image.
	 * @param string $size          A registered image size.
	 * @return string Absolute path, or '' when there is nothing printable.
	 */
	public function path( int $attachment_id, string $size ): string {
		if ( $attachment_id <= 0 ) {
			return '';
		}

		$original = get_attached_file( $attachment_id );

		if ( ! is_string( $original ) || '' === $original || ! is_readable( $original ) ) {
			++$this->tally['unreadable'];

			return '';
		}

		$scaled = $this->scaled_copy( $attachment_id, $size, $original );

		$extension = strtolower( (string) pathinfo( $scaled, PATHINFO_EXTENSION ) );

		if ( 'avif' !== $extension ) {
			return $scaled;
		}

		return $this->as_jpeg( $attachment_id, $size, $scaled );
	}

	/**
	 * The intermediate size WordPress already made, or the original.
	 *
	 * @param int    $attachment_id The image.
	 * @param string $size          A registered image size.
	 * @param string $original      Path to the full-size file.
	 * @return string
	 */
	private function scaled_copy( int $attachment_id, string $size, string $original ): string {
		$meta = wp_get_attachment_metadata( $attachment_id );

		if ( ! is_array( $meta ) || ! isset( $meta['sizes'][ $size ]['file'] ) ) {
			// No copy at that size. The original is right rather than wrong — it is
			// simply heavier, which is a shop's own uploads to answer for.
			return $original;
		}

		$candidate = trailingslashit( dirname( $original ) ) . (string) $meta['sizes'][ $size ]['file'];

		return is_readable( $candidate ) ? $candidate : $original;
	}

	/**
	 * Convert to JPEG, once, and keep the result.
	 *
	 * @param int    $attachment_id The image.
	 * @param string $size          A registered image size.
	 * @param string $source        Path to the AVIF.
	 * @return string Absolute path to the JPEG, or '' if it could not be made.
	 */
	private function as_jpeg( int $attachment_id, string $size, string $source ): string {
		$cached = sprintf( '%simg-%d-%s.jpg', $this->cache_dir, $attachment_id, sanitize_key( $size ) );

		// Newer than the source, so that replacing a product photograph is enough
		// to change the catalogue: a cache nobody can invalidate is a cache that
		// prints last year's picture for ever.
		if ( is_readable( $cached ) && filemtime( $cached ) >= filemtime( $source ) ) {
			return $cached;
		}

		if ( ! function_exists( 'imagecreatefromavif' ) ) {
			++$this->tally['unreadable'];

			return '';
		}

		if ( ! is_dir( $this->cache_dir ) ) {
			wp_mkdir_p( $this->cache_dir );
		}

		$image = @imagecreatefromavif( $source ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A corrupt upload must cost one picture, not the catalogue.

		if ( false === $image ) {
			++$this->tally['unreadable'];

			return '';
		}

		$written = imagejpeg( $image, $cached, 82 );

		imagedestroy( $image );

		if ( ! $written ) {
			++$this->tally['unreadable'];

			return '';
		}

		++$this->tally['converted'];

		return $cached;
	}

	/**
	 * What happened to the pictures.
	 *
	 * @return array{converted: int, unreadable: int}
	 */
	public function tally(): array {
		return $this->tally;
	}
}
