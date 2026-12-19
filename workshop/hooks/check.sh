#!/usr/bin/env bash
set -eu
cd "$(dirname "$0")/../.."
echo '編集後の検証: composer check' >&2
mkdir -p storage
log=$(mktemp storage/.workshop-check.XXXXXX)
trap 'rm -f "$log"' EXIT
status=0
composer check </dev/null >"$log" 2>&1 || status=2
cat "$log" >&2
mv "$log" storage/workshop-check.log
exit "$status"
