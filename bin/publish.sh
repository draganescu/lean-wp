#!/usr/bin/env bash
# Publishes the files that bin/pack.php made as a GitHub release. A release with the same version is replaced.
# Usage: bin/publish.sh <dist-dir> <owner/repo> <commit>
#
# Needs gh and a token that may write to the repository, in GH_TOKEN.
set -euo pipefail

usage='Usage: bin/publish.sh <dist-dir> <owner/repo> <commit>'
dist=${1:?$usage}
repo=${2:?$usage}
commit=${3:?$usage}

version=$(jq -re .version "$dist/manifest.json")
wordpress=$(jq -re .wordpress "$dist/manifest.json")
if ! [[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
	echo "\"$version\" is not a version with three numbers."
	exit 1
fi
(cd "$dist" && jq -r '(.core, .installer, .app_starter, .items[]) | "\(.sha256)  \(.asset)"' manifest.json | sha256sum --check --quiet)

notes=$(jq -r '
	"Cut from WordPress \(.wordpress). To set up a new site with your AI agent, put the contents of `lean-installer.zip` in an empty web folder and open it.\n",
	"To build an app with an AI agent, unpack `lean-app-starter.zip` and let the agent read `AGENTS.md` in it.\n",
	"To do it by hand, install `lean-core.zip`, then add the plugins and themes you want, in this order.\n",
	"| File | What it is | Requires |",
	"| --- | --- | --- |",
	(.items[] | "| `\(.asset)` | \(.title) \(.version) | \(.requires | map("`\(.)`") | join(", ")) |"),
	"\n`manifest.json` lists all files with their SHA-256 checksums."
' "$dist/manifest.json")

old=$(gh api "repos/$repo/releases?per_page=100" --jq ".[] | select(.tag_name == \"$version\") | .id")

# Everything is uploaded to a draft first, so the old release stays until the new one is complete.
new=$(gh api "repos/$repo/releases" \
	-f tag_name="$version" -f target_commitish="$commit" -f name="Lean WordPress $version" -f body="$notes" \
	-F draft=true --jq .id)
for file in "$dist"/*; do
	case $file in
		*.json) type=application/json ;;
		*) type=application/zip ;;
	esac
	gh api --method POST -H "Content-Type: $type" --input "$file" --silent \
		"https://uploads.github.com/repos/$repo/releases/$new/assets?name=$(basename "$file")"
done

for id in $old; do
	gh api --method DELETE "repos/$repo/releases/$id"
done
if gh api "repos/$repo/git/ref/tags/$version" --silent 2>/dev/null; then
	gh api --method DELETE "repos/$repo/git/refs/tags/$version"
fi
url=$(gh api --method PATCH "repos/$repo/releases/$new" -F draft=false -f make_latest=true --jq .html_url)
echo "Published lean core $version, cut from WordPress $wordpress${old:+, in place of the last one}: $url"
