#!/usr/bin/env bash
# Breaks the plugin on purpose and looks at every door as a visitor and as the administrator:
#   1. the rules throw while they decide (a developer's callback fails, a method fails);
#   2. each file of the plugin is missing, then cut in half, as an interrupted update leaves it.
# While the site is closed a visitor never gets the hidden page, whatever is broken; the administrator keeps the real site;
# an open site stays open. Not covered, because no code of ours runs then: the entry file itself (WordPress) or
# services/provider.php (Joomla) missing or cut short.
# PHP must report nothing about the plugin while nothing is broken, and no deprecation at all: a damaged file explains a
# warning or an error, never a deprecation. Only the two sites on the newest PHP report deprecations and notices.
#
# Usage: tests/e2e/faults.sh [wordpress|joomla|joomla54|wordpress-php86|joomla-php85|all]
#   (all: at the same time; needs `bin/build.sh all 0.0.0-dev`, or VERSION=<x.y.z>)
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
sites="${1:-all}"
[[ "$sites" != all ]] || sites="$all_sites"
if [[ "$sites" == *" "* ]]; then
    # shellcheck disable=SC2086 # one word per site
    side_by_side "$here/faults.sh" $sites
    exit
fi
site="$sites"

doors() { # <site>: addresses that would show the hidden page
    if [[ "$1" == wordpress* ]]; then
        printf '%s\n' /mm-secret/ '/?s=MM-SECRET' /wp-json/wp/v2/pages '/?rest_route=/wp/v2/pages' '/wp-admin/admin-ajax.php?action=heartbeat' '/feed/?post_type=page'
    else
        local id
        id="$(sql "$1" "SELECT id FROM #__content WHERE alias = 'mm-secret'")"
        printf '%s\n' "/index.php?option=com_content&view=article&id=$id" "/index.php?option=com_content&view=article&id=$id&tmpl=component" "/index.php?option=com_content&view=article&id=$id&format=json" \
            '/index.php?option=com_content&view=featured&format=feed' '/index.php?option=com_ajax&module=articles_latest&format=raw'
    fi
}
# shellcheck disable=SC2329 # both are called through check
refused() { [[ "$(status "$1")" == 503 ]] && lacks "$1" MM-SECRET; }
# shellcheck disable=SC2329
shown() { [[ "$(status "$1")" == 200 ]] && has "$1" MM-SECRET; }
hidden() { # <site> <what is broken>: nothing for visitors, everything for the administrator
    local url out
    while IFS= read -r url; do
        out="$(get "${base[$1]}$url")"
        check "$1, $2: visitor at $url gets $(status "$out") $(grep -oE 'MM-SECRET[^<]{0,20}' <<<"$out" | head -1)" refused "$out"
    done <<<"$urls"
    out="$(get -b "${jar[$1]}" "${base[$1]}$(head -1 <<<"$urls")")"
    check "$1, $2: administrator gets $(status "$out")" shown "$out"
}

kind="$([[ $site == wordpress* ]] && echo wordpress || echo joomla)"
[[ "$site" == wordpress* ]] && folder="wp-content/plugins/$slug" || folder=plugins/system/maintenancemode
zip="$root/dist/$slug-$kind-${VERSION:-0.0.0-dev}.zip"
work="$(mktemp -d)"
trap 'look_at_files "$site" usual; rm -rf "${work:?}"' EXIT
look_at_files "$site" always
start="$(log_mark "$site")"
install_zip "$site" "$zip"
switch "$site" on
[[ "$site" != wordpress* ]] || wp rewrite structure '/%postname%/' --hard >/dev/null
seed "$site"
closed "$site" on
signin "$site"
urls="$(doors "$site")"
hidden "$site" "nothing broken"
out="$(get "${base[$site]}/")"
check "$site, nothing broken: the chosen page, drawn by the builder" drawn "$out" 'MM closed page'
silent "$site" "nothing broken" "$start"

edit() { compose exec -T "$site" sh -c "touch -d '-10 seconds' '$folder/$1'; $2"; }
restore() { compose cp "$work/$folder_name/$1" "$site:/var/www/html/$folder/$1" >/dev/null 2>&1; compose exec -T "$site" chown www-data: "$folder/$1"; }
unzip -q "$zip" -d "$work/zip"
if [[ "$site" == wordpress* ]]; then folder_name="zip/$slug"; else folder_name=zip/maintenancemode; fi
mapfile -t files < <(cd "$work/$folder_name" && find . -mindepth 2 -name '*.php' ! -name Updates.php ! -path './services/*' -printf '%P\n' | sort)
check "$site: ${#files[@]} files to break" [ "${#files[@]}" -gt 15 ]

# 1. A fault while deciding.
faults=('modules/maintenancemode/src/Policy.php|public static function decide(' 'modules/maintenancemode/src/AllowList.php|public static function fromArray(' "modules/maintenancemode-$kind/src/Gate.php|private function allowList(" "modules/maintenancemode-$kind/src/Gate.php|public function hideChrome(" "modules/maintenancemode-$kind/src/Gate.php|private static function hideChrome(")
[[ "$site" == wordpress* ]] || faults+=('modules/maintenancemode-joomla/src/Gate.php|private function headers(' 'modules/maintenancemode-joomla/src/Gate.php|private function servePage(' 'modules/maintenancemode-joomla/src/Gate.php|public function hideModules(' 'modules/maintenancemode-joomla/src/Gate.php|public function hideNavigation(')
for fault in "${faults[@]}"; do
    file="${fault%%|*}" method="${fault#*|}"
    grep -qF "$method" "$work/$folder_name/$file" || continue
    python3 -I - "$work/$folder_name/$file" "$method" >"$work/broken.php" <<'PY'
import re, sys
code, method = open(sys.argv[1]).read(), sys.argv[2]
start = code.index(method)
body = re.compile(r"\n    \{\n").search(code, start).end()
print(code[:body] + "        throw new \\Error('injected fault');\n" + code[body:], end="")
PY
    compose cp "$work/broken.php" "$site:/var/www/html/$folder/$file" >/dev/null 2>&1
    since="$(log_mark "$site")"
    [[ "$site" != wordpress* ]] || compose exec -T "$site" sh -c ': >wp-content/debug.log'
    hidden "$site" "fault in ${method% (*}"
    logged="$(log_since "$site" "$since")"
    check "$site, fault in $method: logged" has "$logged" 'injected fault'
    restore "$file"
done

# 2. A damaged installation.
for file in "${files[@]}"; do
    edit "$file" "rm '$folder/$file'"
    hidden "$site" "without $file"
    restore "$file"
    edit "$file" "head -c $(($(stat -c %s "$work/$folder_name/$file") / 2)) '$folder/$file' >/tmp/half && cat /tmp/half >'$folder/$file'"
    hidden "$site" "half of $file"
    restore "$file"
done

# An open site stays open with the plugin damaged.
closed "$site" off
edit modules/maintenancemode/src/Policy.php "rm '$folder/modules/maintenancemode/src/Policy.php'"
out="$(get "${base[$site]}$(head -1 <<<"$urls")")"
check "$site, damaged and open: $(status "$out")" shown "$out"
restore modules/maintenancemode/src/Policy.php
closed "$site" on
hidden "$site" repaired
closed "$site" off
silent "$site" "through all faults, deprecations" "$start" Deprecated
finish "$site faults"
