<?php
/**
 * A table of products.
 *
 * Copy this file to oxycatalog/pdf/table.php in a theme to change it.
 *
 * One section can produce several of these, one after another: fragments handed
 * to the PDF engine have a size ceiling and a table has to be complete inside
 * one of them. Consecutive tables repeat the header row, which is what a table
 * breaking across pages does anyway.
 *
 * @package Oxysoft\OxyCatalog
 *
 * @var list<\Oxysoft\OxyCatalog\Domain\ProductRow> $rows         The products in this table.
 * @var list<\Oxysoft\OxyCatalog\Pdf\Column>        $columns      Which columns, and how wide.
 * @var \Oxysoft\OxyCatalog\Domain\CatalogRequest   $request      What was asked for.
 * @var float                                       $thumbnail_mm How wide a picture is.
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

$oxycatalog_labels = array(
	'image'   => '',
	'sku'     => __( 'SKU', 'oxycatalog-for-woocommerce' ),
	'name'    => __( 'Product', 'oxycatalog-for-woocommerce' ),
	'excerpt' => __( 'Description', 'oxycatalog-for-woocommerce' ),
	'price'   => __( 'Price', 'oxycatalog-for-woocommerce' ),
	'stock'   => __( 'Availability', 'oxycatalog-for-woocommerce' ),
);

?>
<table class="oxycatalog-products">
	<colgroup>
		<?php foreach ( $columns as $oxycatalog_column ) : ?>
			<col style="width: <?php echo esc_attr( (string) $oxycatalog_column->width ); ?>%;">
		<?php endforeach; ?>
	</colgroup>
	<thead>
		<tr>
			<?php foreach ( $columns as $oxycatalog_column ) : ?>
				<th style="text-align: <?php echo esc_attr( $oxycatalog_column->align ); ?>;">
					<?php echo esc_html( $oxycatalog_labels[ $oxycatalog_column->key ] ?? '' ); ?>
				</th>
			<?php endforeach; ?>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( $rows as $oxycatalog_row ) : ?>
			<tr>
				<?php foreach ( $columns as $oxycatalog_column ) : ?>
					<td style="text-align: <?php echo esc_attr( $oxycatalog_column->align ); ?>;">
						<?php
						switch ( $oxycatalog_column->key ) {
							case 'image':
								/*
								 * A path on disk, not a URL, and esc_attr rather than
								 * esc_url for exactly that reason: esc_url would mangle
								 * a Windows path and quietly drop every picture. The
								 * engine is configured to read local files only, so a
								 * URL here would print nothing anyway.
								 */
								if ( $oxycatalog_row->has_image() ) {
									printf(
										'<img src="%1$s" style="width: %2$smm;" alt="">',
										esc_attr( $oxycatalog_row->image_path ),
										esc_attr( (string) $thumbnail_mm )
									);
								}
								break;

							case 'sku':
								printf( '<span class="oxycatalog-sku">%s</span>', esc_html( $oxycatalog_row->sku ) );
								break;

							case 'name':
								printf( '<span class="oxycatalog-name">%s</span>', esc_html( $oxycatalog_row->name ) );
								break;

							case 'excerpt':
								printf( '<span class="oxycatalog-excerpt">%s</span>', esc_html( $oxycatalog_row->excerpt ) );
								break;

							case 'price':
								/*
								 * Already formatted by WooCommerce, with the shop's
								 * currency and tax setting applied, then stripped of
								 * markup. Escaped all the same: a catalogue must never
								 * be a way to get markup of somebody's choosing into a
								 * document built from products they can edit.
								 */
								printf( '<span class="oxycatalog-price">%s</span>', esc_html( $oxycatalog_row->price ) );
								break;

							case 'stock':
								printf( '<span class="oxycatalog-stock">%s</span>', esc_html( $oxycatalog_row->stock ) );
								break;
						}
						?>
					</td>
				<?php endforeach; ?>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>
