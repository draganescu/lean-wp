#!/usr/bin/env bash
# Adds the plugins in sign-in/ to the release that bin/pack.php made.
# Usage: bin/package-sign-in.sh <release-dir>
set -euo pipefail

out=$(realpath "${1:?Usage: bin/package-sign-in.sh <release-dir>}")
version=$(jq -re .version "$out/manifest.json")
here=$(cd "$(dirname "$0")/.." && pwd)

# The OAuth server from https://github.com/WordPress/mcp-adapter/pull/437, which is not merged yet.
# The checksum is of its files, because GitHub may compress the same files in another way.
commit=472dea2d005d73959520018fc929e8d7898c9b23
checksum=900f1419e42dd6d3ffaf3d64007da114422d4347304570f69bc62be49f4d0f58

work=$(mktemp -d)
trap 'rm -rf "${work:?}"' EXIT

mkdir "$work/source"
curl --fail --silent --show-error --location --retry 3 "https://github.com/WordPress/mcp-adapter/archive/$commit.tar.gz" |
	tar --extract --gzip --strip-components 1 --directory "$work/source"
cp -R "$here/sign-in/." "$work/"
cp -R "$work/source/oauth" "$work/source/LICENSE.md" "$work/lean-oauth/"
found=$(cd "$work/lean-oauth" && find oauth LICENSE.md -type f -print0 | LC_ALL=C sort -z | xargs -0 sha256sum | sha256sum | cut -d ' ' -f 1)
if [ "$found" != "$checksum" ]; then
	echo "The OAuth server has the checksum $found, not $checksum."
	exit 1
fi

add() {
	local name=$1 title=$2 requires=$3
	sed -i "s/^\( \* Version: *\).*/\1$version/" "$work/$name/$name.php"
	rm -f "${out:?}/${name:?}.zip"
	(cd "$work" && zip -qr "$out/$name.zip" "$name")
	jq --arg name "$name" --arg title "$title" --argjson requires "$requires" \
		--arg sha256 "$(sha256sum "$out/$name.zip" | cut -d ' ' -f 1)" --argjson bytes "$(stat -c %s "$out/$name.zip")" '
		.version as $version | .items |= map(select(.name != $name)) + [{
			name: $name, kind: "plugin", title: $title, version: $version, main: "\($name)/\($name).php",
			requires: $requires, asset: "\($name).zip", sha256: $sha256, bytes: $bytes
		}]
	' "$out/manifest.json" > "$work/manifest.json"
	cp "$work/manifest.json" "$out/manifest.json"
}
add lean-oauth "Local OAuth" '["lean-local-sign-in", "lean-rest-api"]'
add lean-wpcom-sign-in "WordPress.com sign-in" '["lean-local-sign-in"]'
echo "Added lean-oauth.zip and lean-wpcom-sign-in.zip to $out"
