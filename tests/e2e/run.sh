#!/usr/bin/env bash
# Every suite but the upgrade test, from freshly built zips: the doors of each site (wordpress.sh, joomla.sh), the page-cache
# plugins (caches.sh) and the plugin's own faults (faults.sh). None of them needs a browser. The sites run at the same time.
# PHP must report nothing about the plugin meanwhile; on the two sites with the newest PHP that includes deprecations and
# notices. caches.sh runs on the first WordPress only: its subject is eight other plugins, and LiteSpeed's server has its
# own PHP 8.4. What the plugin itself does for them runs on the newest PHP in wordpress.sh and in the unit tests.
#
# Usage: tests/e2e/run.sh [wordpress|joomla|joomla54|wordpress-php86|joomla-php85|all]
# VERSION=0.2.0 tests the zips of that version already in dist/ instead of building 0.0.0-dev.
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
sites="${1:-all}"
[[ "$sites" != all ]] || sites="$all_sites"
[[ -n "${VERSION:-}" ]] || "$root/bin/build.sh" all 0.0.0-dev >/dev/null
export VERSION="${VERSION:-0.0.0-dev}"
if [[ "$sites" == *" "* ]]; then
    # shellcheck disable=SC2086 # one word per site
    side_by_side "$here/run.sh" $sites
    exit
fi
[[ -n "${base[$sites]:-}" ]] || { echo "run: unknown site '$sites'" >&2; exit 2; }
runs "$sites"
since="$(log_mark "$sites")"
case "$sites" in
    wordpress)
        "$here/wordpress.sh" || failed=1
        "$here/caches.sh" || failed=1 ;;
    wordpress-php86) "$here/wordpress.sh" wordpress-php86 || failed=1 ;;
    joomla) "$here/joomla.sh" || failed=1 ;;
    joomla54) "$here/joomla.sh" joomla54 8862 joomla54 || failed=1 ;;
    joomla-php85) "$here/joomla.sh" joomla-php85 8864 joomla85 || failed=1 ;;
esac
silent "$sites" "at the doors" "$since"
"$here/faults.sh" "$sites" || failed=1
exit "$failed"
