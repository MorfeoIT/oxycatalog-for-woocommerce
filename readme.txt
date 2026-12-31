=== OxyCatalog – PDF Product Catalog for WooCommerce ===
Contributors: oxysoft
Tags: woocommerce, catalog, pdf, price list, products
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn a WooCommerce shop into a printable PDF catalogue, organised by category and subcategory, with thumbnails and prices.

== Description ==

Pick the categories, pick what goes in a row, and get a PDF: a spreadsheet-like
table with a thumbnail, the SKU, the price and the short description, under the
heading of each category and subcategory.

Everything happens in the admin. There is no public page and no customer-facing
download: only somebody who runs the shop can build a catalogue or open one.

= What it does =

* **The shop's own hierarchy.** Categories, subcategories, and as deep as your
  shop actually goes. The order is the one you dragged your categories into, not
  the alphabet.
* **A table with thumbnails.** About fourteen rows to an A4 page: a price list
  you can hand to somebody, not a photo album.
* **PDF bookmarks** for every section, so a two-hundred-page catalogue can be
  navigated.
* **It tells you what it will cost before you press the button.** How many rows,
  how many pages, roughly how long, and how much memory — and it refuses a job
  that will not fit rather than letting you wait ten minutes for a blank page.
  The figures come from measured runs, not from guesswork.
* **Built in the background** on WooCommerce's own queue, so a big catalogue does
  not die in a browser timeout. The last twenty stay in an archive you can
  download from or clear out.
* **Prices exactly as your shop shows them**, currency, separators, tax setting
  and price ranges included. A catalogue that worked its own prices out would
  sooner or later disagree with the shop.

= What it deliberately does not do =

* No public catalogue page and no customer download. This is a back-office tool.
* No per-customer price lists. Role prices and per-user discounts depend on other
  plugins, and this does not read them.
* No cover page and no printed contents page. Those, along with the grid of
  photographs and the full-page product sheet, are in OxyCatalog PRO.

= Honest limits =

A catalogue's cost is its pictures, not its products. Measured on A4 with 14 mm
thumbnails and one distinct photograph per product:

* 2,000 products with pictures: about 8 seconds, about 100 MB, a 20 MB file
* 5,000 products with pictures: about 22 seconds, about 216 MB, a 50 MB file
* 20,000 products without pictures: about 74 seconds, about 60 MB, a 2.5 MB file

On a host that allows PHP 256 MB, that puts the ceiling somewhere around five
thousand products with photographs — and no practical ceiling at all without
them. The screen works this out for your own shop and your own memory limit, and
says so before it starts.

= Fonts =

The bundled PDF engine ships with the DejaVu family only. Accented Latin, Greek,
Cyrillic and the currency symbols are all there; Chinese, Japanese, Korean,
Arabic, Hebrew, Thai and Devanagari are not, and product names in those scripts
will not print.

= Third-party libraries =

The PDF is produced by [mPDF](https://mpdf.github.io/) (GPL-2.0-or-later),
bundled inside the plugin. Nothing is fetched at run time: the engine is
configured to read local files only and never to open a network connection while
it lays a document out.

== Installation ==

1. Install and activate WooCommerce 8.2 or later.
2. Install and activate this plugin.
3. Go to **WooCommerce → PDF Catalogue**.

Generated catalogues are kept in `wp-content/uploads/`, in a directory whose name
carries a random suffix unique to your site, and are served only through the
admin, behind a capability check. They are never linked from anywhere public.

== Frequently Asked Questions ==

= Who can build a catalogue? =

Anybody with the `oxycatalog_generate` capability, which is given to
administrators and shop managers on activation. A membership plugin can grant it
to anyone else.

= Why is a product printed twice? =

Because it is filed in two categories, and each category gets its own section.
That is what a paper catalogue is for: a reader looks under one heading, not
both.

= Why is a category with no products still in my catalogue? =

Because something underneath it has products. A category used purely as a heading
is what a well-organised shop looks like, and dropping it would leave its
subcategories with no title above them. A category with nothing under it at all
is removed.

= My catalogue says "waiting" and never starts. =

WordPress's own cron only runs when somebody visits the site, and some
installations switch it off entirely. After fifteen minutes the plugin gives up
on the job and says so rather than leaving it waiting for ever.

= Can I change how the table looks? =

Yes. Copy any file from the plugin's `templates/pdf/` directory into
`oxycatalog/pdf/` in your theme and edit it there; your copy survives updates.

== External services ==

This plugin is not in the WordPress.org directory, so it asks the site it is distributed from, oxywp.com, whether a newer version exists.

* What is requested: one small file, https://oxywp.com/downloads/oxycatalog-for-woocommerce.json, when WordPress checks for updates (about twice a day) and when you open the Updates screen. When you choose to update, the new package is downloaded from the same site and compared with its published checksum before it is installed.
* What is sent: the plugin's name and version, in the User-Agent of the request. Nothing about your site: no address, no email, no usage data. As with any request, the server sees the IP address it comes from.
* How to switch it off: add `define( 'OXYWP_DISABLE_UPDATE_CHECKS', true );` to wp-config.php. The plugin then asks nothing at all, and new versions are installed by hand.

oxywp.com is run by Oxysoft. Privacy policy: https://oxywp.com/privacy.html

== Changelog ==

= 0.1.1 =
* Updates arrive on their own. This plugin is not in the WordPress.org directory, so until now a site was never told that a new version existed: from this one on WordPress shows it on the Plugins screen like any other update, and the package is checked against its published checksum before it is installed. "External services" below says exactly what is asked and how to switch it off.
* The PDF engine is updated to mPDF 8.4.0 and FPDI 2.6.12, which close the security advisories published against the versions shipped until now.
* Tested with WordPress 7.2 and WooCommerce 11.4.

= 0.1.0 =
* First release.
