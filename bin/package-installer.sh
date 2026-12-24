#!/usr/bin/env bash
# Adds the installer and the plugin that installs plugins from GitHub to the release that bin/pack.php made.
# Usage: bin/package-installer.sh <release-dir>
set -euo pipefail

out=$(realpath "${1:?Usage: bin/package-installer.sh <release-dir>}")
version=$(jq -re .version "$out/manifest.json")
here=$(cd "$(dirname "$0")/.." && pwd)

toolkit=v0.10.2
checksum=5c7a7c83f3c3c809ec447aca373697a2efe5c1d1af409f391b8493d5a003f44e

work=$(mktemp -d)
trap 'rm -rf "${work:?}"' EXIT

mkdir "$work/installer"
cp -R "$here/installer/index.php" "$here/installer/lean-setup" "$work/installer/"
curl --fail --silent --show-error --location --output "$work/installer/lean-setup/blueprints.phar" \
	"https://github.com/WordPress/php-toolkit/releases/download/$toolkit/blueprints.phar"
echo "$checksum  $work/installer/lean-setup/blueprints.phar" | sha256sum --check --quiet
rm -f "$out/lean-installer.zip" "$out/lean-github-plugins.zip"
(cd "$work/installer" && zip -qr "$out/lean-installer.zip" .)

cp -R "$here/installer/lean-github-plugins" "$work/"
sed -i "s/^\( \* Version: *\).*/\1$version/" "$work/lean-github-plugins/lean-github-plugins.php"
(cd "$work" && zip -qr "$out/lean-github-plugins.zip" lean-github-plugins)

describe() {
	jq -n --arg asset "$1" --arg sha256 "$(sha256sum "$out/$1" | cut -d ' ' -f 1)" --argjson bytes "$(stat -c %s "$out/$1")" '$ARGS.named'
}
jq --argjson installer "$(describe lean-installer.zip)" --argjson plugin "$(describe lean-github-plugins.zip)" '
	.version as $version | .installer = $installer
	| .items |= map(select(.name != "lean-github-plugins")) + [{
		name: "lean-github-plugins", kind: "plugin", title: "Plugins from GitHub", version: $version,
		main: "lean-github-plugins/lean-github-plugins.php", requires: []
	} + $plugin]
' "$out/manifest.json" > "$work/manifest.json"
cp "$work/manifest.json" "$out/manifest.json"
echo "Added lean-installer.zip and lean-github-plugins.zip to $out"
