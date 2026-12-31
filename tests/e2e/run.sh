#!/usr/bin/env bash
# Every suite but the upgrade test, from freshly built zips: the doors of each site (wordpress.sh, joomla.sh), the page-cache
# plugins (caches.sh) and the plugin's own faults (faults.sh). None of them needs a browser. The sites run at the same time.
#
# Usage: tests/e2e/run.sh [wordpress|joomla|joomla54|all]
# VERSION=0.2.0 tests the zips of that version already in dist/ instead of building 0.0.0-dev.
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
sites="${1:-all}"
[[ "$sites" != all ]] || sites="wordpress joomla joomla54"
[[ -n "${VERSION:-}" ]] || "$root/bin/build.sh" all 0.0.0-dev >/dev/null
export VERSION="${VERSION:-0.0.0-dev}"
if [[ "$sites" == *" "* ]]; then
    # shellcheck disable=SC2086 # one word per site
    side_by_side "$here/run.sh" $sites
    exit
fi
case "$sites" in
    wordpress)
        "$here/wordpress.sh" || failed=1
        "$here/caches.sh" || failed=1 ;;
    joomla) "$here/joomla.sh" || failed=1 ;;
    joomla54) "$here/joomla.sh" joomla54 8862 joomla54 || failed=1 ;;
    *) echo "run: unknown site '$sites'" >&2; exit 2 ;;
esac
"$here/faults.sh" "$sites" || failed=1
exit "$failed"
