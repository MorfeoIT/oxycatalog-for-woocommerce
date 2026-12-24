<?php
/**
 * What repeats on every page.
 *
 * Copy this file to oxycatalog/pdf/furniture.php in a theme to change it.
 *
 * This has to be the first fragment written: mPDF needs a footer defined before
 * the page it is meant to appear on, and a definition that arrives later applies
 * from there onwards, leaving the opening pages bare.
 *
 * @package Oxysoft\OxyCatalog
 *
 * @var string                             $title What the shop calls this catalogue.
 * @var \Oxysoft\OxyCatalog\Pdf\PageFormat $page  The page being produced.
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

$oxycatalog_heading = '' !== $title ? $title : get_bloginfo( 'name' );

?>
<htmlpagefooter name="oxycatalog">
	<table class="oxycatalog-footer" width="100%">
		<tr>
			<td width="50%"><?php echo esc_html( $oxycatalog_heading ); ?></td>
			<td width="50%" style="text-align: right;">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: current page number, 2: total number of pages. */
						__( 'Page %1$s of %2$s', 'oxycatalog-for-woocommerce' ),
						'{PAGENO}',
						'{nbpg}'
					)
				);
				?>
			</td>
		</tr>
	</table>
</htmlpagefooter>
<sethtmlpagefooter name="oxycatalog" value="on" />
