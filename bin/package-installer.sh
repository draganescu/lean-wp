#!/usr/bin/env bash
# Builds the installer and the plugin that installs plugins from GitHub.
# Usage: bin/package-installer.sh <version> <dir>
set -euo pipefail

version=${1:?Usage: bin/package-installer.sh <version> <dir>}
mkdir -p "${2:?Usage: bin/package-installer.sh <version> <dir>}"
out=$(realpath "$2")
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
echo "lean-installer.zip and lean-github-plugins.zip are in $out"
