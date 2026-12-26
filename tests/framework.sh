#!/usr/bin/env bash
# Checks the app framework of a release: the empty app, an app made of the patterns in AGENTS.md, and the check.
# Usage: tests/framework.sh <release-dir>
set -euo pipefail

release=$(realpath "${1:?Usage: tests/framework.sh <release-dir>}")
work=$(mktemp -d)
php -S 127.0.0.1:8891 -t "$release" 2> /dev/null &
trap 'kill %1; rm -rf "${work:?}"' EXIT
# Playground keeps a copy for each address.
LEAN_CORE="http://127.0.0.1:8891/lean-core.zip?$(sha256sum "$release/lean-core.zip" | cut -c 1-64)"
export LEAN_CORE

unzip -q "$release/lean-framework.zip" -d "$work"
cd "$work/my-app"
npm ci --no-audit --no-fund
npm test

patterns() { awk -v start="\`\`\`$1" '$0 == start { on = 1; next } $0 == "```" { on = 0 } on' AGENTS.md; }
mkdir src
{ echo '<?php namespace MyApp;'; patterns php; } > src/patterns.php
echo "require __DIR__ . '/src/patterns.php';" >> app.php
patterns js >> tests/app.test.mjs
npm test
npm run test:wordpress

# The check has to notice a function that lean core lacks, one that does not exist, and a wrong type.
echo '<?php if ( 0 ) { wp_dashboard_setup(); made_up(); strlen( 5 ); }' > src/refused.php
npm test > refused.txt && { echo 'The check let everything through.'; exit 1; }
for name in wp_dashboard_setup made_up; do
	grep -F "src/refused.php:1: this WordPress has no $name()" refused.txt
done
grep -F 'function strlen expects string, int given' refused.txt
