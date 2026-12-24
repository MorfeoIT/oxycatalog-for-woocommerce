<?php
/**
 * The bundled PDF engine.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Pdf;

use Mpdf\HTMLParserMode;
use Mpdf\Mpdf;
use Throwable;

/*
 * The exceptions in this file name paths and library errors, and are read by
 * whoever is looking at a log or a refusal — never printed to a shop's
 * customers. Escaping them would put HTML entities in a stack trace.
 */
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
/**
 * The bundled engine, mPDF, configured to stay on this server.
 *
 * Four of the settings below are decisions rather than preferences, and they are
 * why this class exists instead of a one-line `new Mpdf()`.
 *
 * **`whitelistStreamWrappers` is `['file']` and nothing else.** mPDF ships with
 * `http` and `https` in that list, which means a document is allowed to fetch a
 * URL while it is being laid out. A catalogue is built partly from text somebody
 * else typed — product names, descriptions — so leaving the default in place
 * would turn "print the catalogue" into a way of making this server issue
 * requests on request. Everything a catalogue needs is read from disk.
 *
 * **`tempDir` is inside uploads.** mPDF defaults to a directory inside its own
 * vendor folder, which on plenty of hosting is not writable and which a
 * `composer install` wipes. It is also where the WebP conversion below writes,
 * so getting it wrong means a catalogue with no pictures and no explanation.
 *
 * **The font is DejaVu, and the automatic script detection stays off.** The
 * package ships only the DejaVu family — the other 88 MB of fonts are cut at
 * build time. `autoScriptToLang` and `autoLangToFont` default to off, and must
 * stay off: switched on, a product name in Chinese would send mPDF looking for a
 * font that is no longer in the package.
 *
 * **Image errors are not silent to us.** mPDF's own default is to skip a picture
 * it cannot read and carry on. That is the right behaviour for a catalogue — one
 * missing thumbnail should not lose the other eight hundred — but it must be
 * reported rather than merely tolerated, which is what the log below is for.
 */
final class MpdfRenderer implements PdfRendererInterface {

	/**
	 * Where mPDF may write while it works.
	 *
	 * @var string
	 */
	private string $temp_dir;

	/**
	 * Catches what the engine says while it works.
	 *
	 * @var CollectingLogger
	 */
	private CollectingLogger $logger;

	/**
	 * Point the engine at somewhere it may write.
	 *
	 * @param string $temp_dir Absolute path to a writable directory.
	 */
	public function __construct( string $temp_dir ) {
		$this->temp_dir = rtrim( $temp_dir, '/\\' );
		$this->logger   = new CollectingLogger();
	}

	/**
	 * The largest fragment that will be handed to the engine.
	 *
	 * The engine compares the length of what it is given against PHP's
	 * `pcre.backtrack_limit` and throws rather than truncating. Half of that
	 * limit is the ceiling here, because the engine rewrites the markup before it
	 * measures it and the string it checks is longer than the one handed over.
	 *
	 * @return int
	 */
	public static function fragment_limit(): int {
		$limit = (int) ini_get( 'pcre.backtrack_limit' );

		if ( $limit <= 0 ) {
			$limit = 1000000;
		}

		return (int) max( 50000, $limit / 2 );
	}

	/**
	 * Lay out a document.
	 *
	 * @param string           $head Styles and page footers.
	 * @param iterable<string> $body Fragments, written in order.
	 * @param PageFormat       $page Paper size, orientation and margins.
	 * @return string
	 *
	 * @throws PdfException If the engine is missing, cannot write, or fails.
	 */
	public function render( string $head, iterable $body, PageFormat $page ): string {
		if ( ! class_exists( Mpdf::class ) ) {
			throw new PdfException(
				'The PDF engine is missing. The plugin was installed without its bundled libraries.'
			);
		}

		$this->ensure_temp_dir();

		$config = array(
			'mode'                    => 'utf-8',
			'format'                  => $page->engine_format(),
			'margin_left'             => $page->margin,
			'margin_right'            => $page->margin,
			'margin_top'              => $page->margin,
			'margin_bottom'           => $page->bottom,
			'margin_header'           => max( 0.0, $page->margin / 3 ),
			'margin_footer'           => max( 0.0, $page->bottom / 3 ),
			'tempDir'                 => $this->temp_dir,
			'default_font'            => 'dejavusanscondensed',
			'default_font_size'       => 8.5,

			// The one that matters. See the note above the class.
			'whitelistStreamWrappers' => array( 'file' ),
		);

		/**
		 * Filters the configuration handed to the PDF engine.
		 *
		 * Putting 'http' or 'https' back into whitelistStreamWrappers lets a
		 * document fetch URLs while it renders, on a page built partly from what
		 * somebody else typed into a product. Do not.
		 *
		 * @since 0.1.0
		 *
		 * @param array<string, mixed> $config The engine's configuration.
		 * @param PageFormat           $page   The page being produced.
		 */
		$config = apply_filters( 'oxycatalog_pdf_engine_config', $config, $page );

		$this->logger->reset();

		try {
			$mpdf = new Mpdf( $config );
			$mpdf->setLogger( $this->logger );

			// Not decoration: without them a reader has no way through two hundred
			// pages of catalogue. The printed contents page is PRO; these are not,
			// because they cost nothing and do not print.
			$mpdf->h2bookmarks = array(
				'H1' => 0,
				'H2' => 1,
				'H3' => 2,
			);

			// Headings are *collected* for a contents page here, and never printed
			// as one: the engine lays a contents page out only where it meets a
			// <tocpagebreak>, and nothing in the free plugin emits one. Collecting
			// costs an array of headings, and it is what lets an add-on print that
			// page by adding a fragment — rather than replacing the whole engine to
			// reach a property there is no other way to set.
			$mpdf->h2toc = array(
				'H1' => 0,
				'H2' => 1,
				'H3' => 2,
			);

			$mpdf->WriteHTML( $head, HTMLParserMode::HEADER_CSS );

			$limit = self::fragment_limit();
			$index = 0;

			foreach ( $body as $fragment ) {
				++$index;

				if ( strlen( $fragment ) > $limit ) {
					// Refused here rather than by the engine, because the engine's
					// own message names a PHP setting and not the thing to fix. The
					// layout is what has to hand over smaller pieces.
					throw new PdfException(
						sprintf(
							'Fragment %d is %d bytes, over the %d the engine will accept. The layout must split it further; PHP\'s pcre.backtrack_limit is what sets the ceiling.',
							$index,
							strlen( $fragment ),
							$limit
						)
					);
				}

				$mpdf->WriteHTML( $fragment, HTMLParserMode::HTML_BODY );
			}

			$pdf = $mpdf->Output( '', 'S' );
		} catch ( PdfException $refused ) {
			throw $refused;
		} catch ( Throwable $error ) {
			throw new PdfException(
				sprintf( 'The PDF engine failed: %s', $error->getMessage() ),
				0,
				$error
			);
		}

		if ( '' === $pdf ) {
			throw new PdfException( 'The PDF engine produced an empty document.' );
		}

		return $pdf;
	}

	/**
	 * Whether this server can read the image formats a shop is likely to hold.
	 *
	 * The engine converts WebP with GD and cannot read AVIF at all. WordPress has
	 * accepted both since 6.5, so a shop can be full of pictures the engine
	 * silently skips. Asking up front means the screen can say so before somebody
	 * waits ten minutes for a catalogue with no photographs in it.
	 *
	 * @return array{webp: bool, avif: bool}
	 */
	public static function image_support(): array {
		return array(
			'webp' => function_exists( 'imagewebp' ) && function_exists( 'imagecreatefromwebp' ),
			'avif' => function_exists( 'imagecreatefromavif' ),
		);
	}

	/**
	 * Anything the engine complained about while rendering the last document.
	 *
	 * Mostly pictures it could not read. Empty is the normal answer.
	 *
	 * @return list<string>
	 */
	public function warnings(): array {
		return $this->logger->messages();
	}

	/**
	 * How many complaints there were, including any past the kept limit.
	 *
	 * @return int
	 */
	public function warning_count(): int {
		return $this->logger->count();
	}

	/**
	 * Make sure there is somewhere to write.
	 *
	 * @return void
	 *
	 * @throws PdfException If the directory cannot be created or written to.
	 */
	private function ensure_temp_dir(): void {
		if ( ! is_dir( $this->temp_dir ) ) {
			wp_mkdir_p( $this->temp_dir );
		}

		if ( ! is_dir( $this->temp_dir ) || ! wp_is_writable( $this->temp_dir ) ) {
			throw new PdfException(
				sprintf( 'The PDF engine has nowhere to write: %s is not a writable directory.', $this->temp_dir )
			);
		}
	}
}
