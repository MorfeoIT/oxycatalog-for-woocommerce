# OxyCatalog – PDF Product Catalog for WooCommerce

[![CI](https://github.com/MorfeoIT/oxycatalog-for-woocommerce/actions/workflows/ci.yml/badge.svg)](https://github.com/MorfeoIT/oxycatalog-for-woocommerce/actions/workflows/ci.yml)

Builds a printable PDF catalogue from a WooCommerce shop, organised by category
and subcategory.

The free plugin ships one layout: a spreadsheet-like table with a thumbnail
column. Covers, a printed table of contents, the photo grid and the full-page
product sheet are PRO.

Admin-side only: whoever runs the shop picks the categories and downloads the
file. There is no public page and no customer-facing download.

![Choosing the categories, the columns and the page](.github/catalog.png)

Installable zip: [Releases](https://github.com/MorfeoIT/oxycatalog-for-woocommerce/releases/latest). WordPress 6.5+, WooCommerce 8.2+, PHP 8.1+.

## Status

`CHANGELOG.md` says what exists at any point.
The product page is
[oxywp.com/plugins/oxycatalog-for-woocommerce](https://oxywp.com/plugins/oxycatalog-for-woocommerce/).

## Requirements

| | |
|---|---|
| PHP | 8.1 |
| WordPress | 6.5 |
| WooCommerce | 8.2 |

## Development

```bash
composer install
composer check   # phpcs + phpstan + phpunit
```

The PDF engine is **mPDF**, vendored. `vendor/mpdf/mpdf/ttfonts/` comes to 88 MB
out of Composer and is trimmed to the DejaVu family at build time by
`scripts/build.sh`. Never ship the directory as Composer leaves it.

## Licence

GPL-2.0-or-later.
