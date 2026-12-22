#!/bin/sh
# Builds the JSON translations of the admin script (build/admin.js) from languages/*.po.
# The .po files reference the source files in src/admin, WordPress looks the JSON up by
# the path of the enqueued script, hence the map. WP-CLI: WP_CLI=/path/to/executable/wp.
# Needs WP-CLI i18n-command without --purge default (WP-CLI 2.x purges JS strings from the .po
# files unless --no-purge is passed; tested with WP-CLI 3.0.1).
set -eu
cd "$(dirname "$0")/.."
wp="${WP_CLI:-wp}"
command -v "$wp" >/dev/null || { echo "WP-CLI not found: $wp" >&2; exit 1; }
map=$(find src/admin -name '*.js' | sort | sed 's|.*|"&":"build/admin.js"|' | paste -sd, -)
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
"$wp" i18n make-json languages "$tmp" --use-map="{$map}"
set -- "$tmp"/*.json
[ -e "$1" ] || { echo "No JSON files generated" >&2; exit 1; }
rm -f languages/*.json
mv "$@" languages/
