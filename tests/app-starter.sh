#!/usr/bin/env bash
# Checks the app starter of a release: the table of functions, the check, and the app itself.
# Usage: tests/app-starter.sh <release-dir>
set -euo pipefail

release=$(realpath "${1:?Usage: tests/app-starter.sh <release-dir>}")
here=$(cd "$(dirname "$0")" && pwd)

work=$(mktemp -d)
trap 'rm -rf "${work:?}"' EXIT
unzip -q "$release/lean-app-starter.zip" -d "$work"
cd "$work/my-app"
npm ci --no-audit --no-fund
export LEAN_CORE="$release/lean-core.zip"

npm test

# The table has to match lean core, and the check has to refuse what it should.
cp "$here/app-starter/table.test.mjs" tests/
node --test tests/table.test.mjs
cat "$here/app-starter/refused.php" > src/refused.php
node tools/check.mjs > refused.txt && { echo 'The check let everything through.'; exit 1; }
grep -oP '^src/refused\.php:\K\d+' refused.txt | sort -nu > found.txt
grep -n '// Refused' src/refused.php | cut -d : -f 1 > expected.txt
diff expected.txt found.txt || { echo 'Lines that the check should refuse (<) or let through (>).'; cat refused.txt; exit 1; }
echo "The check refused all $(wc -l < expected.txt) mistakes and nothing else."
