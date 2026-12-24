<?php
/**
 * The catalogue's stylesheet.
 *
 * Copy this file to oxycatalog/pdf/styles.php in a theme to change it.
 *
 * Millimetres throughout rather than pixels: this is printed, and a shop that
 * wants a 2 mm gutter can say so without converting anything.
 *
 * @package Oxysoft\OxyCatalog
 *
 * @var \Oxysoft\OxyCatalog\Domain\CatalogRequest $request What was asked for.
 * @var \Oxysoft\OxyCatalog\Pdf\PageFormat        $page    The page being produced.
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

?>
<style>
body { font-family: dejavusanscondensed, sans-serif; font-size: 8.5pt; color: #1a1a1a; }

h1 { font-size: 15pt; font-weight: bold; margin: 6mm 0 2mm; padding-bottom: 1.2mm;
	border-bottom: 0.6mm solid #1a1a1a; }
h2 { font-size: 11.5pt; font-weight: bold; margin: 4mm 0 1.5mm; color: #333333; }
h3 { font-size: 10pt; font-weight: bold; margin: 3mm 0 1mm; color: #555555; }
h4 { font-size: 9pt; font-weight: bold; margin: 2.5mm 0 1mm; color: #666666; }

table.oxycatalog-products { width: 100%; border-collapse: collapse; margin: 0 0 1mm; }
table.oxycatalog-products th { background-color: #eeeeee; border-bottom: 0.3mm solid #999999;
	padding: 1.2mm 1.5mm; font-size: 8pt; font-weight: bold; }
table.oxycatalog-products td { border-bottom: 0.15mm solid #dddddd; padding: 1.2mm 1.5mm;
	vertical-align: middle; }

.oxycatalog-sku     { font-size: 8pt; color: #444444; }
.oxycatalog-name    { font-weight: bold; }
.oxycatalog-excerpt { font-size: 7.5pt; color: #555555; }
.oxycatalog-price   { font-weight: bold; white-space: nowrap; }
.oxycatalog-stock   { font-size: 7.5pt; color: #555555; }

.oxycatalog-footer { border-top: 0.2mm solid #bbbbbb; padding-top: 1.5mm;
	font-size: 7.5pt; color: #666666; }
</style>
