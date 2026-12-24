#!/usr/bin/env bash
# Adds the app starter to the release that bin/pack.php made.
# Usage: bin/package-app-starter.sh <release-dir>
set -euo pipefail

out=$(realpath "${1:?Usage: bin/package-app-starter.sh <release-dir>}")
here=$(cd "$(dirname "$0")/.." && pwd)
asset=lean-app-starter.zip

work=$(mktemp -d)
trap 'rm -rf "${work:?}"' EXIT

# Only what git knows, so that installed packages and test data stay out.
mkdir "$work/my-app"
(cd "$here/app-starter" && git ls-files -z | xargs -0 cp --parents -t "$work/my-app")
rm -f "$out/$asset"
(cd "$work" && zip -qr "$out/$asset" my-app)

jq --arg asset "$asset" --arg sha256 "$(sha256sum "$out/$asset" | cut -d ' ' -f 1)" --argjson bytes "$(stat -c %s "$out/$asset")" \
	'.app_starter = { $asset, $sha256, $bytes }' "$out/manifest.json" > "$work/manifest.json"
cp "$work/manifest.json" "$out/manifest.json"
echo "Added $asset to $out"
