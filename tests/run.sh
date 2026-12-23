#!/usr/bin/env bash
# Builds a throwaway site from a cut, installs it on SQLite and runs the checks.
# Usage: tests/run.sh <cut-dir> [package...]
# The packages that they require come along.
set -euo pipefail

cut=$(realpath "${1:?Usage: tests/run.sh <cut-dir> [package...]}")
shift
here=$(cd "$(dirname "$0")" && pwd)
port=${PORT:-8099}
sqlite_version=v3.2.1

work=$(mktemp -d)
server=
cleanup() {
	status=$?
	if [ -n "$server" ]; then kill "$server" 2>/dev/null || true; fi
	# A page can answer correctly and still hide a warning, so the log has to be empty too.
	if [ -s "$LEAN_LOG" ]; then
		echo "PHP reported problems:"
		sort "$LEAN_LOG" | uniq -c | head -20
		status=1
	elif [ "$status" -eq 0 ]; then
		echo "  ok    no PHP warnings"
	fi
	rm -rf "${work:?}"
	exit "$status"
}

export LEAN_URL="http://127.0.0.1:$port"
export LEAN_LOG="$work/debug.log"
trap cleanup EXIT

site="$work/site"

# shellcheck disable=SC2016
packages=$(php -r '
	$requires = array_column( json_decode( file_get_contents( $argv[1] ), true )["packages"], "requires", "name" );
	$packages = array_slice( $argv, 2 );
	for ( $i = 0; $i < count( $packages ); $i++ ) {
		isset( $requires[ $packages[ $i ] ] ) || exit( 1 );
		$packages = array_values( array_unique( array_merge( $packages, $requires[ $packages[ $i ] ] ) ) );
	}
	echo implode( " ", $packages );
' "$cut/manifest.json" "$@") || { echo "There is no such package: $*"; exit 1; }

echo "== lean core${packages:+ with $packages}"
cp -R "$cut/core" "$site"
for package in $packages; do
	cp -R "$cut/packages/$package/." "$site/"
done

git -c advice.detachedHead=false clone --quiet --depth 1 --branch "$sqlite_version" \
	https://github.com/WordPress/sqlite-database-integration.git "$work/sqlite"
plugin="$site/wp-content/plugins/sqlite-database-integration"
mkdir -p "$plugin" "$site/wp-content/mu-plugins"
# -L because the plugin links to a sibling package.
cp -RL "$work/sqlite/packages/plugin-sqlite-database-integration/." "$plugin/"
cp "$plugin/db.copy" "$site/wp-content/db.php"
cp "$here/wp-config.php" "$site/"
cp "$here/mu-plugins/checks.php" "$site/wp-content/mu-plugins/"

php -S "127.0.0.1:$port" -t "$site" > "$work/server.log" 2>&1 &
server=$!
for _ in $(seq 50); do
	if (exec 3<>"/dev/tcp/127.0.0.1/$port") 2>/dev/null; then break; fi
	sleep 0.1
done

# The server is already running because the installer asks it which permalinks work.
php "$here/install.php" "$site" > "$work/credentials.json"
php "$here/content.php" "$site"
php "$here/check.php" "$LEAN_URL" "$work/credentials.json" "$site"

if [ -f "$site/wp-includes/ms-settings.php" ]; then
	php "$here/network.php" "$site"
	php "$here/check-network.php" "$site" "$work/credentials.json"
fi
