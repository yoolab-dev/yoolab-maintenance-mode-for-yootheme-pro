#!/usr/bin/env bash
# Every suite but the upgrade test, from freshly built zips: the doors of each site (wordpress.sh, joomla.sh), the page-cache
# plugins (caches.sh), the closed site and the settings in a real browser (a11y.sh; axe-core comes with `npm ci`) and the
# plugin's own faults (faults.sh). Only a11y.sh needs a browser: the others run in Chrome's run only. The sites run at the
# same time. PHP must report nothing about the plugin meanwhile; on the two sites with the newest PHP that includes
# deprecations and notices. caches.sh runs on the first WordPress only: its subject is eight other plugins, and LiteSpeed's
# server has its own PHP 8.4. What the plugin itself does for them runs on the newest PHP in wordpress.sh and in the unit tests.
#
# Usage: [BROWSER=chrome|firefox|webkit] tests/e2e/run.sh [wordpress|joomla|joomla54|wordpress-php86|joomla-php85|all]
# PLAYWRIGHT_CLI must drive that browser; for Firefox and WebKit "gate.sh record" sets it.
# VERSION=0.2.0 tests the zips of that version already in dist/ instead of building 0.0.0-dev.
# ONLY=browser leaves out the suites that need no browser, in Chrome's run too.
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
sites="${1:-all}"
[[ "$sites" != all ]] || sites="$all_sites"
browser="${BROWSER:-chrome}"
if [[ "$browser" != chrome && -z "${PLAYWRIGHT_CLI:-}" ]]; then
    echo "run: BROWSER=$browser needs PLAYWRIGHT_CLI, or this would test Chrome again" >&2
    exit 2
fi
[[ -f "$root/node_modules/axe-core/axe.min.js" ]] || { echo "run: axe-core is missing, run: npm ci" >&2; exit 2; }
[[ -n "${VERSION:-}" ]] || "$root/bin/build.sh" all 0.0.0-dev >/dev/null
export VERSION="${VERSION:-0.0.0-dev}"
if [[ "$sites" == *" "* ]]; then
    # shellcheck disable=SC2086 # one word per site
    side_by_side "$here/run.sh" $sites
    exit
fi
[[ -n "${base[$sites]:-}" ]] || { echo "run: unknown site '$sites'" >&2; exit 2; }
in_browser() { # <site>: a11y.sh
    # A run in which Chrome dropped requests to the lab is void (a11y.sh says why): it is repeated, three times at most,
    # and its lines are shown marked, so that they are not read as results. No other failure is repeated.
    local try out code
    out="$(mktemp)"
    for try in 1 2 3; do
        code=0
        "$here/a11y.sh" "$1" >"$out" 2>&1 || code=$?
        if ! grep -q '^VOID ' "$out"; then
            cat "$out"
            break
        fi
        sed 's/^/void| /' "$out"
        code=75
        echo "$1: the run in the browser was void, $([[ $try == 3 ]] && echo "three times: too many containers start and stop on this machine" || echo "it runs again")"
    done
    rm -f "$out"
    [[ $code == 0 ]] || { failed=1; echo "FAIL $1: in the browser"; }
}
runs "$sites"
[[ "$browser" == chrome && "${ONLY:-}" != browser ]] && doors=1 || doors=0
if [[ "$doors" == 1 ]]; then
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
fi
in_browser "$sites"
[[ "$doors" == 0 ]] || "$here/faults.sh" "$sites" || failed=1
exit "$failed"
