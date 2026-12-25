#!/usr/bin/env bash
# Builds a throwaway site from a cut, installs it and runs the checks.
# Usage: tests/run.sh <cut-or-dist-dir> [plugin-or-theme...]
#
# The directory is one from bin/cut.php or one from bin/pack.php. Names are the ones in manifest.json. What they
# require comes along. "all" stands for all of them, and a name with a minus takes away that one and what requires it.
#
# PORT sets the port. EXTRA is a list of directories, separated by spaces, with other plugins to activate and themes to add.
# If tests/ has a file with the name of such a plugin, it runs too.
# The site uses SQLite. With MYSQL_HOST, MYSQL_USER and MYSQL_PASSWORD it uses that server, in a database of its own.
# MYSQL_PORT is 3306 if it is not set.
# KNOWN is a regular expression for the problems that those plugins have on full WordPress too.
set -euo pipefail

cut=$(realpath "${1:?Usage: tests/run.sh <cut-or-dist-dir> [plugin-or-theme...]}")
shift
here=$(cd "$(dirname "$0")" && pwd)
port=${PORT:-8099}
# SQLite plugin 3.2.1
sqlite_commit=6f2eb496b557901d0da05dc8403e6a0e7fd3a944

work=$(mktemp -d)
server=
export LEAN_URL="http://127.0.0.1:$port"
export LEAN_LOG="$work/debug.log"
export LEAN_KNOWN=${KNOWN:-}
# Several of these can run at once on one server.
export LEAN_DATABASE="lean_test_$port"
database() {
	php -r '
		$server = new mysqli( getenv( "MYSQL_HOST" ), getenv( "MYSQL_USER" ), getenv( "MYSQL_PASSWORD" ), "", (int) ( getenv( "MYSQL_PORT" ) ?: 3306 ) );
		$server->query( "DROP DATABASE IF EXISTS " . getenv( "LEAN_DATABASE" ) );
		"create" === $argv[1] && $server->query( "CREATE DATABASE " . getenv( "LEAN_DATABASE" ) );
	' "$1"
}
cleanup() {
	status=$?
	if [ -n "$server" ]; then kill "$server" 2>/dev/null || true; fi
	# A page can answer correctly and still hide a warning, so the log has to be empty too.
	if [ -n "$LEAN_KNOWN" ] && [ -f "$LEAN_LOG" ]; then sed -i -E "\\~$LEAN_KNOWN~d" "$LEAN_LOG"; fi
	if [ -s "$LEAN_LOG" ]; then
		echo "PHP reported problems:"
		sort "$LEAN_LOG" | uniq -c | head -20
		status=1
	elif [ "$status" -eq 0 ]; then
		echo "  ok    no PHP warnings"
	fi
	rm -rf "${work:?}"
	if [ -n "${MYSQL_HOST:-}" ]; then database drop; fi
	exit "$status"
}
trap cleanup EXIT

if (exec 3<>"/dev/tcp/127.0.0.1/$port") 2>/dev/null; then
	echo "Port $port is in use. Set PORT to another one."
	exit 1
fi

if [ -f "$cut/lean-core.zip" ]; then
	mkdir -p "$work/cut/plugins" "$work/cut/themes"
	unzip -q "$cut/lean-core.zip" -d "$work/cut"
	mv "$work/cut/wordpress" "$work/cut/core"
	jq -r '.items[] | "\(.kind)s \(.asset)"' "$cut/manifest.json" | while read -r kind asset; do
		unzip -q "$cut/$asset" -d "$work/cut/$kind"
	done
	cp "$cut/manifest.json" "$work/cut/"
	cut="$work/cut"
fi

# Lines of "kind name main-file", with requirements first.
# shellcheck disable=SC2016
items=$(php -r '
	$items = array_column( json_decode( file_get_contents( $argv[1] ), true )["items"], null, "name" );
	$names = array_slice( $argv, 2 );
	$minus = array_map( static fn( $name ) => substr( $name, 1 ), array_filter( $names, static fn( $name ) => "-" === $name[0] ) );
	$names = array_filter( $names, static fn( $name ) => "-" !== $name[0] );
	$names = in_array( "all", $names, true ) ? array_keys( $items ) : array_values( $names );
	foreach ( $items as $name => $item ) {
		if ( array_intersect( $item["requires"], $minus ) ) {
			$minus[] = $name;
		}
	}
	$names = array_values( array_diff( $names, $minus ) );
	for ( $i = 0; $i < count( $names ); $i++ ) {
		isset( $items[ $names[ $i ] ] ) || exit( 1 );
		$names = array_values( array_unique( array_merge( $names, $items[ $names[ $i ] ]["requires"] ) ) );
	}
	foreach ( $items as $name => $item ) {
		if ( in_array( $name, $names, true ) ) {
			echo $item["kind"], " ", $name, " ", $item["main"] ?? "-", "\n";
		}
	}
' "$cut/manifest.json" "$@") || { echo "One of these does not exist: $*"; exit 1; }

site="$work/site"
echo "== lean core${items:+ with $(cut -d' ' -f2 <<< "$items" | xargs)}"
cp -R "$cut/core" "$site"
plugins=()
while read -r kind name main; do
	if [ -z "$kind" ]; then continue; fi
	cp -R "$cut/${kind}s/$name" "$site/wp-content/${kind}s/"
	if [ "$kind" = plugin ]; then plugins+=("$main"); fi
done <<< "$items"

if [ -n "${MYSQL_HOST:-}" ]; then
	database create
else
	git init --quiet "$work/sqlite"
	git -C "$work/sqlite" fetch --quiet --depth 1 https://github.com/WordPress/sqlite-database-integration.git "$sqlite_commit"
	git -C "$work/sqlite" -c advice.detachedHead=false checkout --quiet FETCH_HEAD
	sqlite="$site/wp-content/plugins/sqlite-database-integration"
	mkdir -p "$sqlite"
	# -L because the plugin links to a sibling package.
	cp -RL "$work/sqlite/packages/plugin-sqlite-database-integration/." "$sqlite/"
	cp "$sqlite/db.copy" "$site/wp-content/db.php"
fi
mkdir -p "$site/wp-content/mu-plugins"
cp "$here/wp-config.php" "$site/"
cp "$here/mu-plugins/checks.php" "$site/wp-content/mu-plugins/"
cp -R "$here/theme" "$site/wp-content/themes/checks"

# PHP can take two seconds to notice that the command line changed a file. The checks do not wait for that.
# PHP's JIT compiler is off by default. With it, PHP 8.3 can crash when the files of WordPress change, also without
# any lean code.
php -d opcache.revalidate_freq=0 -d opcache.jit=disable -S "127.0.0.1:$port" -t "$site" "$here/router.php" > "$work/server.log" 2>&1 &
server=$!
for _ in $(seq 50); do
	if (exec 3<>"/dev/tcp/127.0.0.1/$port") 2>/dev/null; then break; fi
	sleep 0.1
done

# The server is already running because the installer asks it which permalinks work.
php "$here/install.php" "$site" > "$work/credentials.json"

if [ "${#plugins[@]}" -gt 0 ]; then
	php "$here/activate.php" "$site" on "${plugins[@]}"
fi
for extra in ${EXTRA:-}; do
	name=$(basename "$extra")
	if [ -f "$extra/style.css" ]; then
		cp -R "$extra" "$site/wp-content/themes/"
		continue
	fi
	cp -R "$extra" "$site/wp-content/plugins/$name"
	main=$(cd "$site/wp-content/plugins" && grep -lE '^[ *]*Plugin Name:' "$name"/*.php | head -1)
	echo "== $name"
	php "$here/activate.php" "$site" on "$main"
	if [ -f "$here/$name.php" ]; then php "$here/$name.php" "$site"; fi
done

php "$here/content.php" "$site"
php "$here/check.php" "$LEAN_URL" "$work/credentials.json" "$site"

copy_core_over() {
	rm -rf "$work/before"
	cp -R "$site" "$work/before"
	cp -R "$cut/core/." "$site/"
	curl -s -o /dev/null "$LEAN_URL/"
	if ! diff -rq -x wp-content "$work/before" "$site"; then
		echo "  FAIL  the plugins put their files back when lean core is copied over the site"
		exit 1
	fi
	echo "  ok    the plugins put their files back when lean core is copied over the site"
}

if [ -f "$site/wp-includes/ms-settings.php" ]; then
	php "$here/network.php" "$site"
	php "$here/check-network.php" "$site" "$work/credentials.json"
	copy_core_over
	rm "$site/lean-network"
else
	touch "$site/lean-network"
	status=$(curl -s -o "$work/network.txt" -w '%{http_code}' "$LEAN_URL/")
	rm "$site/lean-network"
	if [ "$status" != 503 ] || ! grep -q 'needs the lean-multisite plugin' "$work/network.txt"; then
		echo "  FAIL  a network says that it needs its plugin"
		exit 1
	fi
	echo "  ok    a network says that it needs its plugin"
fi

if [ "${#plugins[@]}" -gt 0 ]; then
	# Theme support stands for every part here. Its code clashes with its stand-ins, so half of it stops the site.
	if [[ " ${plugins[*]} " == *lean-theme-support* && " ${plugins[*]} " != *lean-block-themes* ]]; then
		part="$site/wp-content/plugins/lean-theme-support/files/wp-includes/view-transitions.php"
		mv "$part" "$work/part.php"
		cp -R "$cut/core/." "$site/"
		curl -s -o /dev/null "$LEAN_URL/"
		# PHP warns about the missing file, as it should.
		sed -i '/Failed to open stream/d' "$LEAN_LOG"
		status=$(curl -s -o /dev/null -w '%{http_code}' "$LEAN_URL/")
		mv "$work/part.php" "$part"
		if [ "$status" -ge 500 ]; then
			echo "  FAIL  the site goes on when a plugin cannot put its files back"
			exit 1
		fi
		echo "  ok    the site goes on when a plugin cannot put its files back"
		php -r '$_SERVER["HTTP_HOST"] = "127.0.0.1"; require $argv[1]; delete_transient( "lean_keep_theme-support" );' "$site/wp-load.php"
		curl -s -o /dev/null "$LEAN_URL/"
	fi
	copy_core_over

	php "$here/activate.php" "$site" off "${plugins[@]}"
	if ! diff -rq -x wp-content -x wp-config.php "$cut/core" "$site"; then
		echo "  FAIL  deactivating leaves lean core as it was"
		exit 1
	fi
	echo "  ok    deactivating leaves lean core as it was"
	php "$here/check.php" "$LEAN_URL" "$work/credentials.json" "$site" > "$work/after.log" || { cat "$work/after.log"; exit 1; }
	echo "  ok    and it passes the checks of lean core again"
fi
