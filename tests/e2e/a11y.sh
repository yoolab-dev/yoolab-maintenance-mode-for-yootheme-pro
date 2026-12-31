#!/usr/bin/env bash
# The closed site and the plugin's settings for someone who works with the keyboard or a screen reader, in a real browser.
#   a11y.e2e.js: what a visitor gets. The chosen page at its own address is the measure; then the closed site in
#     maintenance mode (503), as coming soon (200), with the header and footer kept, with a page that has no builder
#     layout, and with the plugin itself broken (WordPress's error page with the plugin's sentence, Joomla's own offline screen).
#   panel.e2e.js: "Settings > Maintenance Mode" in YOOtheme's customizer: names, states, the keyboard, axe-core.
# axe-core comes with `npm ci`. PHP must report nothing about the plugin meanwhile.
#
# Usage: [BROWSER=chrome|firefox|webkit] tests/e2e/a11y.sh <wordpress|joomla|joomla54|wordpress-php86|joomla-php85>
#   needs `bin/build.sh all 0.0.0-dev`, or VERSION=<x.y.z>. PLAYWRIGHT_CLI must drive that browser; for Firefox and
#   WebKit "gate.sh record" sets it.
# Chrome gives up every request that still waits for a connection (net::ERR_NETWORK_CHANGED) when a network address appears
# or disappears on this machine, and one does whenever any Docker container starts or stops. A run that lost a request to
# the lab this way proves nothing, pass or fail: it says "VOID …" and run.sh repeats it. No other failure is repeated.
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
site="${1:?a11y: which site?}"
[[ -n "${base[$site]:-}" ]] || { echo "a11y: unknown site '$site'" >&2; exit 2; }
browser="${BROWSER:-chrome}"
cli="${PLAYWRIGHT_CLI:-playwright-cli}"
if [[ "$browser" != chrome && -z "${PLAYWRIGHT_CLI:-}" ]]; then
    echo "a11y: BROWSER=$browser needs PLAYWRIGHT_CLI, or this would test Chrome again" >&2
    exit 2
fi
axe="$root/node_modules/axe-core/axe.min.js"
[[ -f "$axe" ]] || { echo "a11y: $axe is missing, run: npm ci" >&2; exit 2; }
kind="$([[ $site == wordpress* ]] && echo wordpress || echo joomla)"
[[ "$kind" == wordpress ]] && folder="wp-content/plugins/$slug" || folder=plugins/system/maintenancemode
zip="$root/dist/$slug-$kind-${VERSION:-0.0.0-dev}.zip"
session="mm-a11y-$site-$$"
work="$(mktemp -d)"
mkdir "$work/.playwright" # own playwright-cli workspace: other projects' browsers are not touched
cp "$axe" "$work/" # the browser reads files under the runner's folder only
rules=modules/maintenancemode/src/Policy.php
broken=0

state() { # <on|off> [settings as JSON]: the site closed or open, with these settings
    local settings="${2:-}"
    [[ -n "$settings" ]] || settings='{}'
    if [[ "$kind" == wordpress ]]; then
        configure "$site" "$(jq -c --argjson on "$([[ $1 == on ]] && echo true || echo false)" '{enabled: $on} + .' <<<"$settings")"
    else
        configure "$site" "$settings"
        compose exec -T -u www-data "$site" php cli/joomla.php "site:$([[ $1 == on ]] && echo down || echo up)" -n >/dev/null
    fi
}
mend() { compose cp "$work/zip/$rules" "$site:/var/www/html/$folder/$rules" >/dev/null 2>&1; compose exec -T "$site" chown www-data: "$folder/$rules"; broken=0; }
# shellcheck disable=SC2329 # called by the trap
cleanup() {
    [[ "$broken" == 0 ]] || mend
    state off
    if [[ "$kind" == wordpress ]]; then sql "$site" "DELETE FROM #__posts WHERE post_name IN ('mm-a11y', 'mm-a11y-plain')"; else sql "$site" "DELETE FROM #__content WHERE alias IN ('mm-a11y', 'mm-a11y-plain')"; fi
    look_at_files "$site" usual
    (cd "$work" && "$cli" -s="$session" close >/dev/null 2>&1) || true
    rm -rf "${work:?}"
}
trap cleanup EXIT

in_browser() { # <script> <placeholder> <value> ...: $json is what the script answers
    local code lost name
    code="$(cat "$here/$1")"
    code="${code//SITE/"$site"}"
    code="${code//WANTED/"$browser"}"
    shift
    while (($#)); do
        name="$1"
        code="${code//$name/"$2"}"
        shift 2
    done
    (cd "$work" && "$cli" -s="$session" run-code "$code") >"$work/out.txt" 2>&1 || true
    if ! json="$(grep -m1 -E '^"[[{]' "$work/out.txt" | jq -r fromjson)" || [[ -z "$json" ]]; then
        echo "FAIL $site: no result"
        head -c 1500 "$work/out.txt"
        failed=1
        return 1
    fi
    lost="$(jq -r '.dropped | if length > 0 then "\(length) requests, the first \(.[0])" else empty end' <<<"$json")"
    [[ -z "$lost" ]] || echo "VOID $site: Chrome dropped $lost"
    jq -r --arg site "$site" '.notes[] | "note \($site) \(.)"' <<<"$json"
}
tell() { # <label>: a line for each check of $json that failed, a line with the count
    jq -r '.results[] | select(.pass | not) | "FAIL \(.name) \(.detail)"' <<<"$json"
    echo "$browser $site $1: $(jq '[.results[] | select(.pass)] | length' <<<"$json") of $(jq '.results | length' <<<"$json")"
    [[ "$(jq '.results | all(.pass)' <<<"$json")" == true ]] || failed=1
    passed=$((passed + $(jq '[.results[] | select(.pass)] | length' <<<"$json")))
}
view() { # <label> <views as JSON>: a11y.e2e.js on them, compared with what the measure saw
    in_browser a11y.e2e.js VIEWS_JSON "$2" BEFORE_JSON "$saw" || return 0
    tell "$1"
}

# The page of the owner's choice, as the builder stores it: a headline, a text with a link, a button. And a page without a layout.
drawn='<!-- {"type":"layout","children":[{"type":"section","children":[{"type":"row","children":[{"type":"column","children":[{"type":"headline","props":{"content":"We are back soon","title_element":"h1"}},{"type":"text","props":{"content":"<p>The site is being updated. <a href=\"mailto:hello@example.test\">Write to us</a> meanwhile.</p>"}},{"type":"button","children":[{"type":"button_item","props":{"content":"Status page","link":"https://example.test/status"}}]}]}]}]}]} -->'
written='<p>We are working on the site. <a href="mailto:hello@example.test">Write to us</a> meanwhile.</p>'
page() { # <alias> <title> <text>: the id of that published page, made anew
    if [[ "$kind" == wordpress ]]; then
        sql "$site" "DELETE FROM #__posts WHERE post_name = '$1'"
        wp_on "$site" post create --post_type=page --post_status=publish --post_title="$2" --post_name="$1" --post_content="$3" --porcelain
    else
        # YOOtheme keeps a layout in the article's second text and reads it from there; a plain text is the first.
        local first="$3" second=''
        [[ "$3" != '<!-- {'* ]] || { first=''; second="${3//\\/\\\\}"; }
        sql "$site" "DELETE FROM #__content WHERE alias = '$1';
            INSERT INTO #__content (title, alias, introtext, \`fulltext\`, state, catid, created, created_by, modified, publish_up, access, language, attribs, metadata, metakey, metadesc, images, urls, version)
            VALUES ('$2', '$1', '$first', '$second', 1, 2, NOW(), (SELECT MIN(id) FROM #__users), NOW(), NOW(), 1, '*', '{}', '{}', '', '', '{}', '{}', 1)"
        sql "$site" "SELECT id FROM #__content WHERE alias = '$1'"
    fi
}
address() { if [[ "$kind" == wordpress ]]; then echo "${base[$site]}/?page_id=$1"; else echo "${base[$site]}/index.php?option=com_content&view=article&id=$1"; fi; }

(cd "$work" && taskset -c "${YOOLAB_CORES:-0-7}" "$cli" -s="$session" open about:blank >/dev/null)
look_at_files "$site" always
since="$(log_mark "$site")"
install_zip "$site" "$zip"
switch "$site" on
unzip -q "$zip" -d "$work/zip-all"
mv "$work/zip-all/$([[ $kind == wordpress ]] && echo "$slug" || echo maintenancemode)" "$work/zip"
soon="$(page mm-a11y 'Back soon' "$drawn")"
text="$(page mm-a11y-plain 'Closed for a moment' "$written")"
home="${base[$site]}/"
saw=null

state off
view "the chosen pages while the site is open" "$(jq -nc --arg soon "$(address "$soon")" --arg text "$(address "$text")" '[
    {name: "open, the page from the builder at its own address", role: "measure", key: "builder", url: $soon, status: 200},
    {name: "open, the page without a layout at its own address", role: "measure", key: "plain", url: $text, status: 200}]')"
saw="$(jq -c .seen <<<"${json:-null}")"
if [[ "$saw" == null || "$saw" == '{}' ]]; then
    echo "FAIL $site: no measure, nothing to compare the closed site with"
    exit 1
fi
closed_view() { # <label> <settings> <key> <status> <retry or null> <hidden|shown>
    # Joomla's links to the previous and the next article lead into the closed site: the plugin takes them away.
    state on "$2"
    view "$1" "$(jq -nc --arg name "$1" --arg url "$home" --arg key "$3" --argjson status "$4" --argjson retry "$5" --arg chrome "$6" \
        '[{name: $name, role: "closed", key: $key, url: $url, status: $status, retry: $retry, noindex: true, chrome: $chrome, without: ["Previous page", "Next page"]}]')"
}
closed_view "maintenance" "{\"mode\":\"maintenance\",\"page\":$soon,\"retry_after\":1800}" builder 503 '"1800"' hidden
closed_view "coming soon" "{\"mode\":\"coming_soon\",\"page\":$soon}" builder 200 null hidden
closed_view "maintenance with header and footer" "{\"mode\":\"maintenance\",\"page\":$soon,\"retry_after\":1800,\"show_chrome\":true}" builder 503 '"1800"' shown
closed_view "maintenance with a page without a layout" "{\"mode\":\"maintenance\",\"page\":$text,\"retry_after\":1800}" plain 503 '"1800"' hidden
silent "$site" "in the browser, nothing broken" "$since"

# The plugin fails while it decides. WordPress: the plugin's own short answer, on WordPress's error page. Joomla: its own offline screen.
python3 -I - "$work/zip/$rules" >"$work/broken.php" <<'PY'
import re, sys
code = open(sys.argv[1]).read()
body = re.compile(r"\n    \{\n").search(code, code.index("public static function decide(")).end()
print(code[:body] + "        throw new \\Error('injected fault');\n" + code[body:], end="")
PY
broken=1
compose cp "$work/broken.php" "$site:/var/www/html/$folder/$rules" >/dev/null 2>&1
if [[ "$kind" == wordpress ]]; then
    view "the plugin is broken" "$(jq -nc --arg url "$home" '[{name: "closed and the plugin is broken", role: "broken", url: $url, status: 503, retry: "3600", noindex: true,
        says: "The site is closed for now.", whose: "WordPress'"'"'s error page", known: ["landmark-one-main", "page-has-heading-one", "region"]}]')"
else
    view "the plugin is broken" "$(jq -nc --arg url "$home" '[{name: "closed and the plugin is broken", role: "broken", url: $url, status: 503, whose: "Joomla'"'"'s own offline screen"}]')"
fi
mend
state off
since="$(log_mark "$site")"

# The settings, as the customizer stores them: every value of a select is a text.
stored="$(jq -nc --arg cms "$kind" --arg page "$soon" '{cms: $cms} + (if $cms == "wordpress" then {enabled: false} else {} end) + {mode: "coming_soon", page: $page, index: true, show_chrome: true, retry_after: "21600"}')"
state off "$(jq -c 'del(.cms, .enabled)' <<<"$stored")"
if [[ "$kind" == wordpress ]]; then
    login="$(jq -nc --arg url "${base[$site]}/wp-login.php" '{url: $url, user: "#user_login", name: "admin", password: "#user_pass", text: "yootheme-local-123", button: "#wp-submit"}')"
    customizer="${base[$site]}/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer"
else
    # A fresh Joomla starts a welcome tour on the first admin login, which leaves the customizer. YOOtheme's default style: its id differs between Joomla versions.
    sql "$site" "UPDATE #__guidedtours SET autostart = 0 WHERE autostart = 1"
    style="$(sql "$site" "SELECT id FROM #__template_styles WHERE template = 'yootheme' AND client_id = 0 ORDER BY home DESC, id LIMIT 1")"
    login="$(jq -nc --arg url "${base[$site]}/administrator/index.php" '{url: $url, user: "#mod-login-username", name: "admin", password: "#mod-login-password", text: "yootheme-local-123", button: "#btn-login-submit"}')"
    customizer="${base[$site]}/administrator/index.php?option=com_ajax&p=customizer&templateStyle=$style&format=html"
fi
if in_browser panel.e2e.js LOGIN_JSON "$login" CUSTOMIZER "$customizer" STORED_JSON "$stored"; then tell "the settings in the customizer"; fi
silent "$site" "in the customizer" "$since"
finish "$site in $browser"
