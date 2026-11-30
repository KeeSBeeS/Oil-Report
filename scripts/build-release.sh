#!/usr/bin/env bash
#
# Builds a ready-to-run Oil Analysis release zip.
#
# The hosting has no SSH, so nothing can be installed on the server: the zip
# must already contain the production Composer dependencies (vendor/).
#
# Usage: scripts/build-release.sh <version>      e.g. scripts/build-release.sh v1.1.0
# Output: dist/oil-report-<version>.zip and dist/oil-report-<version>.zip.sha256

set -euo pipefail

VERSION="${1:?Usage: $0 <version>}"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DIST="$ROOT/dist"
NAME="oil-report-$VERSION"
STAGE="$DIST/stage/$NAME"
ZIP="$NAME.zip"

cd "$ROOT"
rm -rf "$DIST"
mkdir -p "$STAGE"

echo "==> Copying application files"
# Everything the app needs at runtime. Settings, stored files, tests and dev
# tooling are left out on purpose: the server keeps settings and stored
# files in OAR_HOME/shared.
cp -R app cron database installer public_html "$STAGE/"
cp composer.json composer.lock "$STAGE/"
rm -f "$STAGE/app/config.php"

echo "==> Installing production Composer dependencies"
composer install --working-dir="$STAGE" --no-dev --prefer-dist \
    --optimize-autoloader --no-interaction --no-progress --no-scripts

# Packages installed from source carry their git history; never ship it.
find "$STAGE/vendor" -name .git -prune -exec rm -rf {} +

# Package test suites and sample files (pdfparser alone ships ~38 MB of
# sample PDFs) are never loaded at runtime.
find "$STAGE/vendor" -mindepth 3 -maxdepth 3 -type d \
    \( -name tests -o -name Tests -o -name samples -o -name docs -o -name doc \) -prune -exec rm -rf {} +

# mPDF ships about 90 MB of fonts. The report only uses DejaVu
# (app/Views/reports/document.php), so keep just those: the zip stays small
# enough for the Update Manager on shared hosting.
if [ -d "$STAGE/vendor/mpdf/mpdf/ttfonts" ]; then
    find "$STAGE/vendor/mpdf/mpdf/ttfonts" -type f ! -name 'DejaVu*' -delete
fi

echo "${VERSION#v}" > "$STAGE/VERSION"

echo "==> Creating $ZIP"
(cd "$DIST/stage" && zip -qr "$DIST/$ZIP" "$NAME")
(cd "$DIST" && sha256sum "$ZIP" > "$ZIP.sha256")
rm -rf "$DIST/stage"

echo "==> Done: dist/$ZIP"
cat "$DIST/$ZIP.sha256"
