#!/bin/sh
# Imports the bilingual catalog sheets (W4 #229): farida-import-catalog <folder> [--dry-run]
# Copy the folder into the container first, e.g. from the server:  docker cp catalog-import <container>:/tmp/
set -eu
trap 'chown -R www-data:www-data /var/www/html/wp-content/uploads 2>/dev/null || true' EXIT
# wp-cli would take --dry-run as its own option: pass it as a plain word.
args=""
for a in "$@"; do [ "$a" = "--dry-run" ] && a="dry-run"; args="$args $a"; done
# shellcheck disable=SC2086
wp --allow-root --path=/var/www/html eval-file /usr/src/farida-tools/import-catalog.php $args
