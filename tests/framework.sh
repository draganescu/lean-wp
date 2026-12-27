#!/usr/bin/env bash
# Checks the app framework of a release: the empty app, an app made of the patterns in AGENTS.md and GUIDE.md, and the check.
# Usage: tests/framework.sh <release-dir>
set -euo pipefail

release=$(realpath "${1:?Usage: tests/framework.sh <release-dir>}")
work=$(mktemp -d)
php -S 127.0.0.1:8891 -t "$release" 2> /dev/null &
trap 'kill %1; rm -rf "${work:?}"' EXIT
# Playground keeps a copy for each address.
LEAN_CORE="http://127.0.0.1:8891/lean-core.zip?$(sha256sum "$release/lean-core.zip" | cut -c 1-64)"
export LEAN_CORE

here=$(cd "$(dirname "$0")" && pwd)
unzip -q "$release/lean-framework.zip" -d "$work"
cd "$work/my-app"
npm ci --no-audit --no-fund
npm test

patterns() { awk -v start="\`\`\`$1" '$0 == start { on = 1; next } $0 == "```" { on = 0 } on' GUIDE.md AGENTS.md; }
mkdir src
{ echo '<?php namespace MyApp;'; patterns php; } > src/patterns.php
echo "require __DIR__ . '/src/patterns.php';" >> app.php
patterns js >> tests/app.test.mjs
npm test
npm run test:wordpress

# A call that would do nothing names its part.
echo "<?php add_action( 'rest_api_init', fn() => register_rest_route( 'a', 'b', array() ) );" > src/rest.php
node tools/start.mjs > silent.txt 2>&1 && { echo 'A silent call was let through.'; exit 1; }
grep -F 'src/rest.php calls register_rest_route(), which does nothing without lean-rest-api' silent.txt
rm src/rest.php

# A part named in package.json is there, with what it requires.
grep -F '"lean": []' package.json
sed -i 's/"lean": \[\]/"lean": [ "lean-local-sign-in", "lean-rest-api" ]/' package.json
cat > parts.mjs <<'JS'
import { start } from './tools/playground.mjs';
const site = await start();
for ( const path of [ '/wp-login.php', '/wp-json/' ] ) {
	const { status } = await site.get( path );
	console.log( path, status );
	if ( status !== 200 ) process.exit( 1 );
}
process.exit();
JS
node parts.mjs

# Pages and forms refuse forged, forbidden and wrong requests, on both.
cp "$here/kit-app.php" src/
cp "$here/kit.mjs" .
cp app.php app.bak
echo "require __DIR__ . '/src/kit-app.php';" >> app.php
node kit.mjs
NORMAL_WORDPRESS=1 node kit.mjs
mv app.bak app.php
rm src/kit-app.php

# The check has to notice a function that lean core lacks, one that does not exist, a wrong type, and PHP that is newer than the app says.
echo '<?php function newer(): true { return true; } if ( 0 ) { wp_dashboard_setup(); made_up(); strlen( 5 ); }' > src/refused.php
npm test > refused.txt && { echo 'The check let everything through.'; exit 1; }
for name in wp_dashboard_setup made_up; do
	grep -F "src/refused.php:1: this WordPress has no $name()" refused.txt
done
grep -F 'function strlen expects string, int given' refused.txt
grep -F 'Function newer() has invalid return type true' refused.txt
