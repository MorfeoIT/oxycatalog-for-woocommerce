<?php
/**
 * The screen a catalogue is asked for from.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Admin;

use Oxysoft\OxyCatalog\Admin\Downloads;
use Oxysoft\OxyCatalog\Catalog\CategorySource;
use Oxysoft\OxyCatalog\Catalog\Estimate;
use Oxysoft\OxyCatalog\Catalog\ProductCounter;
use Oxysoft\OxyCatalog\Domain\Category;
use Oxysoft\OxyCatalog\Domain\CategoryTree;
use Oxysoft\OxyCatalog\Infrastructure\CatalogStore;
use Oxysoft\OxyCatalog\Infrastructure\ClockInterface;
use Oxysoft\OxyCatalog\Infrastructure\Container;
use Oxysoft\OxyCatalog\Jobs\Job;
use Oxysoft\OxyCatalog\Jobs\JobStore;
use Oxysoft\OxyCatalog\Jobs\Queue;
use Oxysoft\OxyCatalog\Pdf\Layouts;
use Oxysoft\OxyCatalog\Pdf\PageFormat;
use Oxysoft\OxyCatalog\Security\Capabilities;
use Oxysoft\OxyCatalog\Settings\Settings;

use const Oxysoft\OxyCatalog\VERSION;

/**
 * Pick the categories, pick what goes in a row, get a PDF.
 *
 * The screen's one unusual job is **saying what a job will cost before anybody
 * waits for it**. That is not politeness: a catalogue of five thousand products
 * with photographs needs about 220 MB, and a shop on a 256 MB host that presses
 * the button without being told loses ten minutes and gets a white page. The
 * numbers come from Estimate, which was fitted to real measurements, and the
 * same coefficients are handed to the browser so the figure moves as boxes are
 * ticked instead of only after a reload.
 */
final class Screen {

	/**
	 * The services.
	 *
	 * @var Container
	 */
	private Container $container;

	/**
	 * Wire the screen to the services it draws from.
	 *
	 * @param Container $container The services.
	 */
	public function __construct( Container $container ) {
		$this->container = $container;
	}

	/**
	 * Hook the screen up.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_' . Submission::ACTION, array( $this, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	/**
	 * Load the screen's stylesheet and script, on the screen only.
	 *
	 * @param string $hook Which admin page is being shown.
	 * @return void
	 */
	public function assets( string $hook ): void {
		if ( ! str_contains( $hook, Menu::SLUG ) ) {
			return;
		}

		wp_enqueue_style(
			'oxycatalog-admin',
			\Oxysoft\OxyCatalog\plugin_url() . 'assets/admin.css',
			array(),
			VERSION
		);

		wp_enqueue_script(
			'oxycatalog-admin',
			\Oxysoft\OxyCatalog\plugin_url() . 'assets/admin.js',
			array(),
			VERSION,
			true
		);

		wp_localize_script(
			'oxycatalog-admin',
			'oxycatalogModel',
			array(
				'estimate' => Estimate::model(),
				'memoryMb' => $this->memory_limit_mb(),
				// What this request already holds. The measured model describes
				// the PDF engine alone; WordPress was never in it.
				'inUseMb'  => $this->memory_in_use_mb(),
				'strings'  => array(
					/* translators: 1: number of rows, 2: number of pages, 3: seconds, 4: megabytes. */
					'summary' => __( 'About %1$s rows, %2$s pages, %3$s seconds, and it needs about %4$s MB.', 'oxycatalog-for-woocommerce' ),
					'nothing' => __( 'Nothing selected yet.', 'oxycatalog-for-woocommerce' ),
					'tooBig'  => __( 'This is more than this site allows. Untick some categories, or turn the picture column off.', 'oxycatalog-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * Draw the page.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! Capabilities::current_user_may() ) {
			wp_die( esc_html__( 'You are not allowed to build catalogues.', 'oxycatalog-for-woocommerce' ), 403 );
		}

		$settings = Settings::all();
		$tree     = $this->container->get_typed( 'catalog.categories', CategorySource::class )->tree();
		$counter  = $this->container->get_typed( 'catalog.counter', ProductCounter::class );
		$counts   = $counter->per_category( (bool) $settings['exclude_outofstock'] );
		$layouts  = $this->container->get_typed( 'pdf.layouts', Layouts::class );

		echo '<div class="wrap oxycatalog">';
		echo '<h1>' . esc_html__( 'PDF Catalogue', 'oxycatalog-for-woocommerce' ) . '</h1>';

		$this->notices();

		printf(
			'<form method="post" action="%s" id="oxycatalog-form">',
			esc_url( admin_url( 'admin-post.php' ) )
		);

		printf( '<input type="hidden" name="action" value="%s">', esc_attr( Submission::ACTION ) );
		wp_nonce_field( Submission::ACTION, Submission::NONCE );

		echo '<div class="oxycatalog-columns">';

		echo '<div class="oxycatalog-panel">';
		echo '<h2>' . esc_html__( 'Categories', 'oxycatalog-for-woocommerce' ) . '</h2>';

		if ( array() === $tree->roots ) {
			echo '<p>' . esc_html__( 'This shop has no product categories yet.', 'oxycatalog-for-woocommerce' ) . '</p>';
		} else {
			echo '<p class="description">' . esc_html__( 'Tick nothing to print the whole shop.', 'oxycatalog-for-woocommerce' ) . '</p>';

			/*
			 * type="button" non e' pignoleria: dentro un modulo un <button> senza
			 * tipo vale submit, e premere «spunta tutte» farebbe partire la
			 * generazione di un catalogo invece di spuntare le caselle.
			 *
			 * Restano fuori quando le categorie non ci sono: due bottoni che non
			 * hanno niente da spuntare sono solo una domanda in piu' per chi
			 * guarda la schermata.
			 */
			printf(
				'<p class="oxycatalog-tree-actions">' .
				'<button type="button" class="button" data-oxycatalog-tick="1">%1$s</button> ' .
				'<button type="button" class="button" data-oxycatalog-tick="0">%2$s</button></p>',
				esc_html__( 'Tick all', 'oxycatalog-for-woocommerce' ),
				esc_html__( 'Untick all', 'oxycatalog-for-woocommerce' )
			);

			echo '<ul class="oxycatalog-tree">';
			$this->branch( $tree->roots, $counts );
			echo '</ul>';
		}

		echo '</div>';

		echo '<div class="oxycatalog-panel">';
		$this->options( $settings, $layouts );
		$this->estimate_box();
		echo '</div>';

		echo '</div>';

		submit_button( __( 'Queue the catalogue', 'oxycatalog-for-woocommerce' ), 'primary large' );

		echo '</form>';

		$this->archive();

		echo '</div>';
	}

	/**
	 * The catalogues built so far.
	 *
	 * Drawing the list is also the moment abandoned jobs are noticed. There is no
	 * other: a worker whose process was killed had no chance to write anything
	 * anywhere, so somebody looking at the list afterwards is the only one left
	 * who can work out that nothing is coming.
	 *
	 * @return void
	 */
	private function archive(): void {
		$clock = $this->container->get_typed( 'clock', ClockInterface::class );
		$store = $this->container->get_typed( 'jobs.store', JobStore::class );

		$store->reap( $clock->now() );

		$jobs = $store->all();

		echo '<h2>' . esc_html__( 'Catalogues built', 'oxycatalog-for-woocommerce' ) . '</h2>';

		if ( ! Queue::available() ) {
			printf(
				'<div class="notice notice-warning inline"><p>%s</p></div>',
				esc_html__( 'The background queue is not available. Catalogues cannot be built until WooCommerce is active.', 'oxycatalog-for-woocommerce' )
			);
		}

		if ( array() === $jobs ) {
			echo '<p>' . esc_html__( 'Nothing yet. The first one will appear here when it is ready.', 'oxycatalog-for-woocommerce' ) . '</p>';

			return;
		}

		echo '<table class="widefat striped oxycatalog-archive"><thead><tr>';
		echo '<th>' . esc_html__( 'Catalogue', 'oxycatalog-for-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'Asked for', 'oxycatalog-for-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'State', 'oxycatalog-for-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'Size', 'oxycatalog-for-woocommerce' ) . '</th>';
		echo '<th></th>';
		echo '</tr></thead><tbody>';

		foreach ( $jobs as $job ) {
			$this->archive_row( $job, $clock->now() );
		}

		echo '</tbody></table>';
	}

	/**
	 * One line of the archive.
	 *
	 * @param Job $job The job.
	 * @param int $now Unix time.
	 * @return void
	 */
	private function archive_row( Job $job, int $now ): void {
		$states = array(
			Job::QUEUED  => __( 'Waiting', 'oxycatalog-for-woocommerce' ),
			Job::RUNNING => __( 'Building', 'oxycatalog-for-woocommerce' ),
			Job::DONE    => __( 'Ready', 'oxycatalog-for-woocommerce' ),
			Job::FAILED  => __( 'Failed', 'oxycatalog-for-woocommerce' ),
		);

		// The wording of a failure lives here, not on the job: the job answers
		// with a code so that its whole class can be checked without WordPress.
		$reasons = array(
			'queue_never_ran' => __( 'The queue never picked this up. WordPress cron only runs when somebody visits the site, and some installations switch it off.', 'oxycatalog-for-woocommerce' ),
			'died'            => __( 'The build stopped without finishing. Running out of memory is the usual cause: try fewer categories, or turn the picture column off.', 'oxycatalog-for-woocommerce' ),
			'empty'           => __( 'Nothing matched once the filters were applied.', 'oxycatalog-for-woocommerce' ),
		);

		printf( '<tr class="oxycatalog-job is-%s">', esc_attr( $job->status ) );

		printf( '<td><strong>%s</strong>', esc_html( $job->title ) );

		if ( $job->pages > 0 ) {
			printf(
				'<br><span class="oxycatalog-count">%s</span>',
				esc_html(
					sprintf(
						/* translators: 1: number of pages, 2: number of products. */
						__( '%1$s pages, %2$s products', 'oxycatalog-for-woocommerce' ),
						number_format_i18n( $job->pages ),
						number_format_i18n( $job->rows )
					)
				)
			);
		}

		echo '</td>';

		// wp_date() answers false when the site's timezone is unusable. An
		// unreadable date is worth an empty cell, not a fatal in the middle of a
		// list of catalogues that are otherwise perfectly fine.
		$when = $job->created_at > 0
			? wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), $job->created_at )
			: '';

		printf( '<td>%s</td>', esc_html( is_string( $when ) ? $when : '' ) );

		echo '<td>' . esc_html( $states[ $job->status ] ?? $job->status );

		if ( Job::FAILED === $job->status && isset( $reasons[ $job->error ] ) ) {
			printf( '<br><span class="oxycatalog-count">%s</span>', esc_html( $reasons[ $job->error ] ) );
		}

		if ( Job::RUNNING === $job->status ) {
			printf(
				' <span class="oxycatalog-count">%s</span>',
				esc_html(
					sprintf(
						/* translators: %s: how many seconds the build has been running. */
						__( '%s s so far', 'oxycatalog-for-woocommerce' ),
						number_format_i18n( $job->duration( $now ) )
					)
				)
			);
		}

		echo '</td>';

		$size = $job->bytes > 0 ? size_format( $job->bytes ) : false;

		printf( '<td>%s</td>', esc_html( is_string( $size ) ? $size : '—' ) );

		echo '<td>';

		if ( $job->is_downloadable() ) {
			printf(
				'<a class="button button-primary" href="%s">%s</a> ',
				esc_url( Downloads::url( $job->id ) ),
				esc_html__( 'Download', 'oxycatalog-for-woocommerce' )
			);
		}

		printf(
			'<a class="button-link oxycatalog-delete" href="%s">%s</a>',
			esc_url( Downloads::delete_url( $job->id ) ),
			esc_html__( 'Remove', 'oxycatalog-for-woocommerce' )
		);

		echo '</td></tr>';
	}

	/**
	 * One level of the category tree, and everything under it.
	 *
	 * @param list<Category>  $level  Categories at this level.
	 * @param array<int, int> $counts How many products each holds.
	 * @return void
	 */
	private function branch( array $level, array $counts ): void {
		foreach ( $level as $category ) {
			$own = $counts[ $category->id ] ?? 0;

			echo '<li>';
			printf(
				'<label><input type="checkbox" name="category_ids[]" value="%1$d" data-count="%2$d"> %3$s <span class="oxycatalog-count">%4$s</span></label>',
				(int) $category->id,
				(int) $own,
				esc_html( $category->name ),
				esc_html(
					sprintf(
						/* translators: %s: number of products filed directly in this category. */
						_n( '%s product', '%s products', $own, 'oxycatalog-for-woocommerce' ),
						number_format_i18n( $own )
					)
				)
			);

			if ( array() !== $category->children ) {
				echo '<ul>';
				$this->branch( $category->children, $counts );
				echo '</ul>';
			}

			echo '</li>';
		}
	}

	/**
	 * The options beside the tree.
	 *
	 * @param array<string, mixed> $settings What was chosen last time.
	 * @param Layouts              $layouts  The registered layouts.
	 * @return void
	 */
	private function options( array $settings, Layouts $layouts ): void {
		echo '<h2>' . esc_html__( 'What goes in', 'oxycatalog-for-woocommerce' ) . '</h2>';

		$this->checkbox( 'include_children', __( 'Include subcategories of what is ticked', 'oxycatalog-for-woocommerce' ), (bool) $settings['include_children'] );
		$this->checkbox( 'hide_empty', __( 'Leave out categories with nothing in them', 'oxycatalog-for-woocommerce' ), (bool) $settings['hide_empty'] );
		$this->checkbox( 'exclude_outofstock', __( 'Leave out products that are out of stock', 'oxycatalog-for-woocommerce' ), (bool) $settings['exclude_outofstock'] );

		echo '<h2>' . esc_html__( 'Columns', 'oxycatalog-for-woocommerce' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'The product name is always printed.', 'oxycatalog-for-woocommerce' ) . '</p>';

		$fields = array(
			'image'   => __( 'Picture', 'oxycatalog-for-woocommerce' ),
			'sku'     => __( 'SKU', 'oxycatalog-for-woocommerce' ),
			'price'   => __( 'Price', 'oxycatalog-for-woocommerce' ),
			'excerpt' => __( 'Short description', 'oxycatalog-for-woocommerce' ),
			'stock'   => __( 'Availability', 'oxycatalog-for-woocommerce' ),
		);

		foreach ( $fields as $key => $label ) {
			$this->checkbox( 'fields[' . $key . ']', $label, (bool) ( $settings[ 'show_' . $key ] ?? false ), 'image' === $key ? 'oxycatalog-images' : '' );
		}

		echo '<h2>' . esc_html__( 'The page', 'oxycatalog-for-woocommerce' ) . '</h2>';

		echo '<p><label>' . esc_html__( 'Title on the footer', 'oxycatalog-for-woocommerce' ) . '<br>';
		printf(
			'<input type="text" name="title" class="regular-text" value="" placeholder="%s"></label></p>',
			esc_attr( get_bloginfo( 'name' ) )
		);

		echo '<p><label>' . esc_html__( 'Paper', 'oxycatalog-for-woocommerce' ) . '<br><select name="page_size">';
		foreach ( array( 'A4', 'A5', 'Letter' ) as $size ) {
			printf(
				'<option value="%1$s" %2$s>%1$s</option>',
				esc_attr( $size ),
				selected( $settings['page_size'], $size, false )
			);
		}
		echo '</select></label></p>';

		echo '<p><label>' . esc_html__( 'Orientation', 'oxycatalog-for-woocommerce' ) . '<br><select name="page_orientation">';
		printf(
			'<option value="portrait" %s>%s</option>',
			selected( $settings['page_orientation'], 'portrait', false ),
			esc_html__( 'Portrait', 'oxycatalog-for-woocommerce' )
		);
		printf(
			'<option value="landscape" %s>%s</option>',
			selected( $settings['page_orientation'], 'landscape', false ),
			esc_html__( 'Landscape', 'oxycatalog-for-woocommerce' )
		);
		echo '</select></label></p>';

		echo '<p><label>' . esc_html__( 'Margin, in millimetres', 'oxycatalog-for-woocommerce' ) . '<br>';
		printf(
			'<input type="number" name="margin_mm" min="%1$s" max="50" step="1" value="%2$s" class="small-text"></label></p>',
			esc_attr( (string) PageFormat::MIN_MARGIN ),
			esc_attr( (string) $settings['margin_mm'] )
		);

		if ( count( $layouts->keys() ) > 1 ) {
			echo '<p><label>' . esc_html__( 'Layout', 'oxycatalog-for-woocommerce' ) . '<br><select name="layout">';
			foreach ( $layouts->labels() as $key => $label ) {
				printf(
					'<option value="%1$s" %2$s>%3$s</option>',
					esc_attr( $key ),
					selected( $settings['layout'], $key, false ),
					esc_html( $label )
				);
			}
			echo '</select></label></p>';
		} else {
			printf( '<input type="hidden" name="layout" value="%s">', esc_attr( (string) $settings['layout'] ) );
		}
	}

	/**
	 * One checkbox.
	 *
	 * @param string $name    Field name.
	 * @param string $label   What it says.
	 * @param bool   $checked   Whether it starts ticked.
	 * @param string $css_class An extra class, for the script to find it by.
	 * @return void
	 */
	private function checkbox( string $name, string $label, bool $checked, string $css_class = '' ): void {
		printf(
			'<p><label><input type="checkbox" name="%1$s" %2$s class="%3$s"> %4$s</label></p>',
			esc_attr( $name ),
			checked( $checked, true, false ),
			esc_attr( $css_class ),
			esc_html( $label )
		);
	}

	/**
	 * Where the running estimate appears.
	 *
	 * @return void
	 */
	private function estimate_box(): void {
		$limit = $this->memory_limit_mb();

		echo '<div class="oxycatalog-estimate" id="oxycatalog-estimate">';
		echo '<h2>' . esc_html__( 'Before you press the button', 'oxycatalog-for-woocommerce' ) . '</h2>';
		echo '<p class="oxycatalog-estimate-line">' . esc_html__( 'Nothing selected yet.', 'oxycatalog-for-woocommerce' ) . '</p>';

		echo '<p class="description">';
		echo esc_html(
			sprintf(
				/* translators: %s: the site's PHP memory limit, in megabytes. */
				__( 'This site allows PHP %s MB. The estimate comes from measured runs; a shop with very long descriptions will differ.', 'oxycatalog-for-woocommerce' ),
				number_format_i18n( $limit )
			)
		);
		echo '</p>';
		echo '</div>';
	}

	/**
	 * Anything to say about the last attempt.
	 *
	 * @return void
	 */
	private function notices(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading a message key this plugin put in its own redirect. It selects a fixed string and changes nothing.
		$notice = isset( $_GET['oxycatalog_notice'] ) ? sanitize_key( wp_unslash( (string) $_GET['oxycatalog_notice'] ) ) : '';

		$errors = array(
			'empty'    => __( 'Nothing matched. Every category you picked is empty once the filters are applied.', 'oxycatalog-for-woocommerce' ),
			'memory'   => __( 'That selection needs more memory than this site allows. Untick some categories, or turn the picture column off.', 'oxycatalog-for-woocommerce' ),
			'denied'   => __( 'That request could not be verified. Please try again.', 'oxycatalog-for-woocommerce' ),
			'gone'     => __( 'That catalogue is no longer on the server.', 'oxycatalog-for-woocommerce' ),
			'no_queue' => __( 'There is no background queue to build this on. WooCommerce provides it, so check that WooCommerce is active.', 'oxycatalog-for-woocommerce' ),
		);

		$good = array(
			'queued'  => __( 'Queued. It will appear below when it is ready; this page does not refresh by itself.', 'oxycatalog-for-woocommerce' ),
			'deleted' => __( 'Removed.', 'oxycatalog-for-woocommerce' ),
		);

		if ( isset( $good[ $notice ] ) ) {
			printf( '<div class="notice notice-success"><p>%s</p></div>', esc_html( $good[ $notice ] ) );

			return;
		}

		if ( ! isset( $errors[ $notice ] ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html( $errors[ $notice ] )
		);
	}

	/**
	 * Record the job and put it on the queue.
	 *
	 * Nothing is built here. A catalogue of five thousand products takes about
	 * twenty-two seconds and a couple of hundred megabytes, and a request
	 * somebody is sitting in front of has neither to spare — what they would see
	 * is a blank page. So this returns at once, and the queue builds it.
	 *
	 * @return void
	 */
	public function handle(): void {
		$layouts    = $this->container->get_typed( 'pdf.layouts', Layouts::class );
		$submission = Submission::from_post( $layouts->keys() );

		if ( null === $submission ) {
			$this->go_back( 'denied' );
		}

		$submission->remember();

		$request = $submission->request;

		$counter = $this->container->get_typed( 'catalog.counter', ProductCounter::class );
		$counter->forget();

		$tree     = $this->container->get_typed( 'catalog.categories', CategorySource::class )->tree();
		$selected = $this->selected_ids( $tree, $request->category_ids, $request->include_children );

		$estimate = Estimate::for_rows(
			$counter->printings( $selected, $request->exclude_outofstock ),
			$request->shows( 'image' )
		);

		if ( 0 === $estimate->rows ) {
			$this->go_back( 'empty' );
		}

		// Refused before anything is queued. The alternative is a job that runs
		// for several minutes and dies of an exhausted memory limit, which from
		// the outside looks exactly like the plugin not working.
		if ( $estimate->exceeds_memory( $this->memory_limit_mb(), $this->memory_in_use_mb() ) ) {
			$this->go_back( 'memory' );
		}

		if ( ! Queue::available() ) {
			$this->go_back( 'no_queue' );
		}

		$clock = $this->container->get_typed( 'clock', ClockInterface::class );
		$store = $this->container->get_typed( 'jobs.store', JobStore::class );

		$job = new Job(
			$this->new_id(),
			Job::QUEUED,
			$clock->now(),
			0,
			0,
			'' !== $request->title ? $request->title : (string) get_bloginfo( 'name' ),
			$estimate->rows,
			0,
			'',
			0,
			'',
			$request->to_array(),
			$submission->settings
		);

		$dropped = $store->save( $job );

		$this->container->get_typed( 'catalog.store', CatalogStore::class )->delete_many( $dropped );
		$this->container->get_typed( 'jobs.queue', Queue::class )->enqueue( $job );

		$this->go_back( 'queued' );
	}

	/**
	 * A new job id: short, unique, and safe in a filename.
	 *
	 * @return string
	 */
	private function new_id(): string {
		return substr( md5( uniqid( 'oxycatalog', true ) ), 0, 12 );
	}

	/**
	 * Which categories will get a section.
	 *
	 * @param CategoryTree $tree             The shop's categories.
	 * @param list<int>    $ids              What was ticked.
	 * @param bool         $include_children Whether descendants come along.
	 * @return list<int>
	 */
	private function selected_ids( CategoryTree $tree, array $ids, bool $include_children ): array {
		if ( array() === $ids ) {
			return array_map(
				static fn ( Category $category ): int => $category->id,
				$tree->in_document_order()
			);
		}

		return $tree->expand( $ids, $include_children );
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

	/**
	 * What this request is already holding, in megabytes.
	 *
	 * WordPress, WooCommerce, the admin and every other plugin. The PDF engine's
	 * measured appetite is on top of this, not instead of it.
	 *
	 * @return float
	 */
	private function memory_in_use_mb(): float {
		return round( memory_get_usage( true ) / 1048576, 1 );
	}

	/**
	 * What PHP will let this request use, in megabytes.
	 *
	 * @return float
	 */
	private function memory_limit_mb(): float {
		$limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );

		// -1, and therefore a negative byte count, means no limit at all.
		return $limit > 0 ? round( $limit / 1048576, 0 ) : 0.0;
	}
}
