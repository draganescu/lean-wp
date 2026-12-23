#!/usr/bin/env bash
# Downloads a WordPress release from its GitHub mirror.
# Usage: bin/fetch.sh <version> <dir>
set -euo pipefail

version=${1:?Usage: bin/fetch.sh <version> <dir>}
dir=${2:?Usage: bin/fetch.sh <version> <dir>}

git -c advice.detachedHead=false clone --quiet --depth 1 --branch "$version" \
	https://github.com/WordPress/WordPress.git "$dir"
echo "WordPress $version is in $dir"
