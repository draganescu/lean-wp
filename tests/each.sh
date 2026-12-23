#!/usr/bin/env bash
# Runs the checks once for every plugin.
# Usage: tests/each.sh <cut-or-dist-dir> alone|without
#
# "alone" adds one plugin and what it requires to lean core. "without" adds everything but one plugin and what
# requires it. JOBS sets how many run at once.
set -euo pipefail

dir=${1:?Usage: tests/each.sh <cut-or-dist-dir> alone|without}
case ${2:?Usage: tests/each.sh <cut-or-dist-dir> alone|without} in
	alone) sign='' ;;
	without) sign='all -' ;;
	*) echo "Choose alone or without."; exit 1 ;;
esac
here=$(cd "$(dirname "$0")" && pwd)
logs=$(mktemp -d)
trap 'rm -rf "${logs:?}"' EXIT

# shellcheck disable=SC2016
jq -r '.items[] | select(.kind == "plugin") | .name' "$dir/manifest.json" | cat -n |
	xargs -P "${JOBS:-4}" -L 1 bash -c '
		set -- "$@"
		if PORT=$((8100 + $5)) "$1/run.sh" "$2" $4"$6" > "$3/$6" 2>&1; then
			echo "ok    $4$6"
		else
			echo "FAIL  $4$6"
			grep -v "^  ok" "$3/$6"
			exit 1
		fi
	' - "$here" "$dir" "$logs" "$sign"
