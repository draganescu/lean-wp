#!/usr/bin/env bash
# Checks the app framework of a release: the empty app, the table of functions, the check, the patterns in
# AGENTS.md, and a whole app that is built with it.
# Usage: tests/framework.sh <release-dir>
set -euo pipefail

release=$(realpath "${1:?Usage: tests/framework.sh <release-dir>}")
here=$(cd "$(dirname "$0")" && pwd)/framework

work=$(mktemp -d)
trap 'rm -rf "${work:?}"' EXIT
unzip -q "$release/lean-framework.zip" -d "$work"
cd "$work/my-app"
npm ci --no-audit --no-fund
export LEAN_CORE="$release/lean-core.zip"

echo 'The empty app'
npm test

echo 'The table matches lean core'
cp "$here/table.test.mjs" tests/
node --test tests/table.test.mjs
rm tests/table.test.mjs

echo 'The check refuses what it should'
cp "$here/refused.php" src/refused.php
node tools/check.mjs > refused.txt && { echo 'The check let everything through.'; exit 1; }
grep -oP '^src/refused\.php:\K\d+' refused.txt | sort -nu > found.txt
grep -n '// Refused' src/refused.php | cut -d : -f 1 > expected.txt
diff expected.txt found.txt || { echo 'Lines that the check should refuse (<) or let through (>).'; cat refused.txt; exit 1; }
echo "It refused all $(wc -l < expected.txt) mistakes and nothing else."
rm src/refused.php

echo 'The patterns in AGENTS.md work'
patterns() { awk -v start="\`\`\`$1" '$0 == start { on = 1; next } $0 == "```" { on = 0 } on' AGENTS.md; }
{
	printf "<?php\nnamespace MyApp;\n\ndefined( 'ABSPATH' ) || exit;\n\n"
	# The first pattern belongs inside register_data().
	patterns php | sed "s/^register_post_\(type\|meta\)(.*;$/add_action( 'init', fn() => & );/; s/; );$/ );/"
} > src/actions.php
patterns js >> tests/app.test.mjs
npm test

echo 'A whole app'
rm -r app.php src views assets tests
cp -R "$here/events/." .
npm test
