<?php
/**
 * The plugin's one moving part at boot time.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog;

use Oxysoft\OxyCatalog\Admin\Downloads;
use Oxysoft\OxyCatalog\Admin\Menu;
use Oxysoft\OxyCatalog\Admin\Screen;
use Oxysoft\OxyCatalog\Catalog\CatalogBuilder;
use Oxysoft\OxyCatalog\Catalog\CategorySource;
use Oxysoft\OxyCatalog\Catalog\ProductCounter;
use Oxysoft\OxyCatalog\Infrastructure\CatalogStore;
use Oxysoft\OxyCatalog\Infrastructure\ClockInterface;
use Oxysoft\OxyCatalog\Infrastructure\Container;
use Oxysoft\OxyCatalog\Infrastructure\Storage;
use Oxysoft\OxyCatalog\Infrastructure\SystemClock;
use Oxysoft\OxyCatalog\Jobs\JobStore;
use Oxysoft\OxyCatalog\Jobs\Maintenance;
use Oxysoft\OxyCatalog\Jobs\Queue;
use Oxysoft\OxyCatalog\Pdf\CatalogPdf;
use Oxysoft\OxyCatalog\Pdf\ImageResolver;
use Oxysoft\OxyCatalog\Pdf\Layouts;
use Oxysoft\OxyCatalog\Pdf\MpdfRenderer;
use Oxysoft\OxyCatalog\Pdf\PdfRendererInterface;
use Oxysoft\OxyCatalog\Pdf\TableLayout;
use Oxysoft\OxyCatalog\Security\Capabilities;

/**
 * Builds the services and hangs the plugin off WordPress.
 *
 * Nothing here does work. It decides what exists and when it is asked to run,
 * which is the only thing a boot sequence should be responsible for.
 */
final class Plugin {

	/**
	 * The services.
	 *
	 * @var Container
	 */
	private Container $container;

	/**
	 * Build the container.
	 */
	public function __construct() {
		$this->container = new Container();
	}

	/**
	 * The services, for anything that needs one.
	 *
	 * @return Container
	 */
	public function container(): Container {
		return $this->container;
	}

	/**
	 * Start.
	 *
	 * @return void
	 */
	public function boot(): void {
		$this->register_services();

		// Late, so that WooCommerce has created shop_manager. On the request that
		// activates both plugins at once the role does not exist yet at
		// activation time, and without this the shop manager stays locked out.
		add_action( 'init', array( Capabilities::class, 'grant' ) );

		// Outside the is_admin() check on purpose: the queue runs from cron, and
		// a cron request is not an admin request. Registered there, the worker
		// would never be listening when the queue called.
		$this->container->get_typed( 'jobs.queue', Queue::class )->register();
		( new Maintenance( $this->container ) )->register();

		if ( is_admin() ) {
			$screen = new Screen( $this->container );

			$screen->register();
			( new Downloads( $this->container ) )->register();
			( new Menu( $screen ) )->register();
		}
	}

	/**
	 * Declare the services, then let add-ons replace them.
	 *
	 * The order matters and is the whole point: everything the free plugin needs
	 * is declared first, so that PRO always has something to replace and never
	 * has to reimplement it. A PRO that answers only for its own paid features
	 * would switch the free plugin off the moment it is installed without a
	 * licence.
	 *
	 * @return void
	 */
	private function register_services(): void {
		$this->container->set(
			'clock',
			static fn (): ClockInterface => new SystemClock()
		);

		$this->container->set(
			'catalog.store',
			static fn (): CatalogStore => new CatalogStore()
		);

		$this->container->set(
			'jobs.store',
			static fn (): JobStore => new JobStore()
		);

		$this->container->set(
			'jobs.queue',
			static fn ( Container $c ): Queue => new Queue( $c )
		);

		$this->container->set(
			'pdf.renderer',
			static fn (): MpdfRenderer => new MpdfRenderer( Storage::path() . 'tmp' )
		);

		$this->container->set(
			'pdf.images',
			static fn (): ImageResolver => new ImageResolver( Storage::path() . 'cache' )
		);

		$this->container->set(
			'pdf.layouts',
			static function (): Layouts {
				$layouts = new Layouts();
				$layouts->add( new TableLayout() );

				/**
				 * Fires when the layouts are collected, with the table already in.
				 *
				 * An add-on adds to this register; it does not replace it. That is
				 * the whole difference between a PRO that extends the free plugin
				 * and one that switches it off — a shop whose licence has lapsed
				 * must still find the table it has always had.
				 *
				 * @since 1.1
				 *
				 * @param Layouts $layouts The register.
				 */
				do_action( 'oxycatalog_layouts', $layouts );

				return $layouts;
			}
		);

		$this->container->set(
			'pdf.catalog',
			static fn ( Container $c ): CatalogPdf => new CatalogPdf(
				$c->get_typed( 'pdf.layouts', Layouts::class ),
				$c->get_typed( 'pdf.renderer', PdfRendererInterface::class )
			)
		);

		$this->container->set(
			'catalog.categories',
			static fn (): CategorySource => new CategorySource()
		);

		$this->container->set(
			'catalog.counter',
			static fn (): ProductCounter => new ProductCounter()
		);

		$this->container->set(
			'catalog.builder',
			static fn ( Container $c ): CatalogBuilder => new CatalogBuilder(
				$c->get_typed( 'catalog.categories', CategorySource::class ),
				$c->get_typed( 'pdf.images', ImageResolver::class )
			)
		);

		/**
		 * Fires once the plugin's own services are declared.
		 *
		 * Replace one by calling set() with the same identifier. Replacing a
		 * service that has already been built is refused, which is why this fires
		 * before anything asks the container for anything.
		 *
		 * @since 0.1.0
		 *
		 * @param Container $container The service container.
		 */
		do_action( 'oxycatalog_register_services', $this->container );
	}
}
