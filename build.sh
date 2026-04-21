#!/usr/bin/env bash
set -e

PLUGIN_SLUG="bizgrowhub"
VERSION=$(grep "Version:" insight-hub.php | head -1 | awk '{print $NF}')
DIST_DIR="dist/${PLUGIN_SLUG}"

echo "Building v${VERSION}..."

# 1. Install production deps only
composer install --no-dev --optimize-autoloader --no-interaction

# 2. Run PHP-Scoper to prefix vendor namespaces
./vendor/bin/php-scoper add-prefix \
    --output-dir=dist/scoped \
    --force \
    --no-interaction

# 3. Dump scoped autoloader
composer dump-autoload \
    --working-dir=dist/scoped \
    --optimize \
    --no-interaction

# 4. Copy plugin files to dist dir (excluding dev files)
rm -rf "${DIST_DIR}"
mkdir -p "${DIST_DIR}"
rsync -a --exclude-from='.distignore' . "${DIST_DIR}/"

# 5. Replace vendor with scoped vendor (namespaced deps)
rm -rf "${DIST_DIR}/vendor"
cp -r dist/scoped/vendor "${DIST_DIR}/vendor"

# 6. ZIP it
cd dist
zip -r "${PLUGIN_SLUG}-${VERSION}.zip" "${PLUGIN_SLUG}/"

echo ""
echo "Built: dist/${PLUGIN_SLUG}-${VERSION}.zip"
echo "Size: $(du -sh ${PLUGIN_SLUG}-${VERSION}.zip | cut -f1)"
