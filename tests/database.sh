#!/usr/bin/env bash
# Runs the installer's database.sh in a fresh container, then signs in to the database that it made.
# Usage: tests/database.sh <image>
set -euo pipefail

docker run --rm -v "$(cd "$(dirname "$0")/.." && pwd)/installer/lean-setup:/source:ro" "$1" sh -euc '
	mkdir /setup
	cp /source/database.sh /setup/
	chown 1234:1234 /setup
	sh /setup/database.sh
	test "$(stat -c "%u:%g %a" /setup/database.php)" = "1234:1234 640"

	value() {
		sed -n "s/.*'\''$1'\'' => '\''\([^'\'']*\)'\''.*/\1/p" /setup/database.php
	}
	host=$(value host)
	mariadb --user="$(value user)" --password="$(value password)" --socket="${host#localhost:}" "$(value name)" -e "CREATE TABLE a (id INT); DROP TABLE a"
	if mariadb --user="$(value user)" --password=wrong --socket="${host#localhost:}" -e "SELECT 1" 2> /dev/null; then
		echo "The database needs no password." >&2
		exit 1
	fi
	if sh /setup/database.sh 2> /dev/null; then
		echo "A second run replaced the database." >&2
		exit 1
	fi
'
