#!/usr/bin/env bash
#
# Builds the distributable zip.
#
# Run this on Linux, not on Windows. PowerShell's Compress-Archive writes path
# separators with a backslash, and WordPress then unpacks a single file called
# "oxycatalog-for-woocommerce\src\Plugin.php" instead of a directory.
#
# Two things here are not tidiness.
#
# The font list. Composer installs 88 MB of fonts into vendor/mpdf/mpdf/ttfonts,
# and the plugin uses the DejaVu family. Cutting them by hand works until the day
# somebody runs `composer install` and does not, and a 95 MB plugin arrives at
# review. So the cut lives here, where it happens every time.
#
# The checks at the end. A package is not finished because it was written; it is
# finished when it has been opened and looked at.

set -euo pipefail

SLUG="oxycatalog-for-woocommerce"
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BUILD="${ROOT}/build"
STAGE="${BUILD}/${SLUG}"

# The only fonts that ship. Everything else in ttfonts/ is deleted.
#
# The cost of this list, and it is a real one: no Chinese, Japanese, Korean,
# Arabic, Hebrew, Thai or Devanagari in product names. On an Italian catalogue
# nobody notices. If that stops being true, the answer is PRO's custom fonts,
# not quietly adding 88 MB back.
KEEP_FONTS=( 'DejaVuSansCondensed*.ttf' 'DejaVuSansMono*.ttf' 'DejaVuSerif*.ttf' )

echo "==> Cleaning ${BUILD}"
rm -rf "${BUILD}"
mkdir -p "${STAGE}"

echo "==> Installing runtime dependencies"
( cd "${ROOT}" && composer install --no-dev --optimize-autoloader --quiet )

# The .pot has to be rebuilt before the package, or it describes yesterday's
# code. It is also the one step here that legitimately cannot run everywhere:
# WP-CLI refuses to run as root, and a build machine is often root. So a failure
# is loud and remembered, never silent, and never fatal — a package that is
# right in every other respect should still get built.
POT_STALE=0

echo "==> Refreshing the translation template"
if ! command -v wp > /dev/null 2>&1; then
	echo "    !! WP-CLI is not installed." >&2
	POT_STALE=1
elif [ "$(id -u)" = "0" ]; then
	echo "    !! Running as root. WP-CLI refuses, and passing --allow-root would" >&2
	echo "       hand the site's own code full control of this machine." >&2
	POT_STALE=1
elif ! ( cd "${ROOT}" && wp i18n make-pot . "languages/${SLUG}.pot" --exclude=vendor,build,tests,scripts ); then
	echo "    !! WP-CLI could not build the template." >&2
	POT_STALE=1
fi

if [ "${POT_STALE}" = "1" ]; then
	echo "    !! languages/${SLUG}.pot was NOT refreshed and describes older code." >&2
fi

# composer.json goes in the package too. Not by oversight: the plugin directory's
# own review flags a vendor/ directory with no composer.json beside it, because
# that is what left-over development tooling looks like. Shipping it is how the
# bundling is declared rather than merely present.
echo "==> Staging runtime files"
for item in "${SLUG}.php" self-update.php uninstall.php readme.txt LICENSE composer.json src templates languages assets vendor; do
	if [ -e "${ROOT}/${item}" ]; then
		cp -R "${ROOT}/${item}" "${STAGE}/"
	fi
done

echo "==> Cutting the fonts"
FONTS="${STAGE}/vendor/mpdf/mpdf/ttfonts"
if [ -d "${FONTS}" ]; then
	before=$(du -sm "${FONTS}" | cut -f1)

	keep_expr=()
	for pattern in "${KEEP_FONTS[@]}"; do
		keep_expr+=( -name "${pattern}" -o )
	done
	# Drop the trailing -o.
	unset 'keep_expr[${#keep_expr[@]}-1]'

	find "${FONTS}" -type f ! \( "${keep_expr[@]}" \) -delete

	after=$(du -sm "${FONTS}" | cut -f1)
	echo "    ttfonts: ${before} MB -> ${after} MB"
fi

echo "==> Removing what a shop never runs"
find "${STAGE}/vendor" -type d \( -name tests -o -name Tests -o -name docs -o -name .github \) -prune -exec rm -rf {} + 2>/dev/null || true
find "${STAGE}/vendor" -type f \( -name '*.md' -o -name 'phpunit.xml*' -o -name '.gitignore' -o -name '*.neon' -o -name '*.dist' \) -delete 2>/dev/null || true

echo "==> Zipping"
( cd "${BUILD}" && zip -rq "${SLUG}.zip" "${SLUG}" )

ZIP="${BUILD}/${SLUG}.zip"

echo "==> Checking the package"

# The listing is taken once and then searched with here-strings, not piped
# into grep. `set -o pipefail` and `grep -q` do not get on: grep stops reading
# at the first match, unzip takes a SIGPIPE, and pipefail reports the whole
# pipeline as failed — so a check "fails" precisely when it finds what it was
# looking for. The backslash check below passed only because it never matched.
LISTING="$(unzip -l "${ZIP}")"

# Backslashes in the paths mean it was built on Windows and WordPress will
# unpack one file with a very long name.
if grep -q '\\' <<< "${LISTING}"; then
	echo "    FAIL: the archive contains backslashes in its paths. Build on Linux." >&2
	exit 1
fi

# The plugin file has to be one directory down, or WordPress will not find it.
if ! grep -q " ${SLUG}/${SLUG}.php$" <<< "${LISTING}"; then
	echo "    FAIL: ${SLUG}/${SLUG}.php is not in the archive." >&2
	exit 1
fi

# The file that tells a site a newer version exists. This plugin is not in the
# WordPress.org directory: a package without it is a version nobody is ever
# offered an update from.
if ! grep -q " ${SLUG}/self-update.php$" <<< "${LISTING}"; then
	echo "    FAIL: ${SLUG}/self-update.php is not in the archive." >&2
	exit 1
fi

# The fonts that were meant to go.
if grep -qE 'ttfonts/(Sun-Ext|UnBatang|Jomolhari|XB )' <<< "${LISTING}"; then
	echo "    FAIL: fonts that should have been cut are still in the archive." >&2
	exit 1
fi

# Nothing from development.
if grep -qE " ${SLUG}/(tests|scripts|docs|\.git)/" <<< "${LISTING}"; then
	echo "    FAIL: development files are in the archive." >&2
	exit 1
fi

SIZE_MB=$(du -m "${ZIP}" | cut -f1)

if [ "${SIZE_MB}" -gt 12 ]; then
	echo "    FAIL: ${SIZE_MB} MB. Something is shipping that should not be." >&2
	exit 1
fi

echo "    ${ZIP} — ${SIZE_MB} MB, $(tail -1 <<< "${LISTING}" | awk '{print $2}') files"
echo "==> Done"

if [ "${POT_STALE}" = "1" ]; then
	echo
	echo "!! This package carries a translation template that was not rebuilt." >&2
	echo "!! Do not release it. Build again as an ordinary user with WP-CLI." >&2
fi

echo
echo "Remember, every time: rewrite sha256_${SLUG} in the shop's settings, or"
echo "the plugin downloads a file that does not match its hash and throws it away."
