<?php
/**
 * A category's title.
 *
 * Copy this file to oxycatalog/pdf/heading.php in a theme to change it.
 *
 * The heading level follows the depth in the tree, and that is load-bearing: the
 * PDF's bookmarks are built from h1/h2/h3, so a template that printed every
 * title as an h1 would produce a flat outline for a nested catalogue.
 *
 * @package Oxysoft\OxyCatalog
 *
 * @var \Oxysoft\OxyCatalog\Domain\Section $section The section being opened.
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// Depth 0 is h1. Anything deeper than h4 keeps h4: the engine's bookmark map
// stops at h3, and six levels of heading on a printed page is not a hierarchy
// anybody can see.
$oxycatalog_level = min( 4, $section->depth + 1 );

printf(
	'<h%1$d>%2$s</h%1$d>',
	(int) $oxycatalog_level,
	esc_html( $section->title )
);
