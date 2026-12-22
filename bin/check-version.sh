#!/bin/sh
# Checks that all version numbers of the plugin match and that the changelog has an entry.
# Usage: sh bin/check-version.sh [expected version, e.g. the release tag]
set -eu
cd "$(dirname "$0")/.."

version=$(sed -n 's/^ \* Version: *//p' graphek-cookie-consent.php)
status=0

check() {
	if [ "$2" != "$version" ]; then
		echo "$1: \"$2\" does not match the plugin header \"$version\"" >&2
		status=1
	fi
}

[ -n "$version" ] || { echo "No version in the plugin header" >&2; exit 1; }

check "GRAPHEK_CC_VERSION" "$(sed -n "s/^define( 'GRAPHEK_CC_VERSION', '\(.*\)' );/\1/p" graphek-cookie-consent.php)"
check "readme.txt, Stable tag" "$(sed -n 's/^Stable tag: *//p' readme.txt)"
check "package.json" "$(node -p "require('./package.json').version")"
check "package-lock.json" "$(node -p "require('./package-lock.json').version")"
check "package-lock.json, root package" "$(node -p "require('./package-lock.json').packages[''].version")"

if ! grep -qxF "= $version =" readme.txt; then
	echo "readme.txt: no changelog entry for $version" >&2
	status=1
fi

if [ $# -gt 0 ]; then
	check "Tag" "$1"
fi

[ "$status" -ne 0 ] || echo "Version $version"
exit "$status"
