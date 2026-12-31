#!/usr/bin/env bash
# End-to-end checks on one of the lab's Joomla sites (tests/e2e/lab): installs the built zip, then asserts
# status, headers and body for every door, in both modes. Needs `bin/build.sh` first.
#
# Usage: [VERSION=<x.y.z>] tests/e2e/joomla.sh [joomla 8861 joomla6 | joomla54 8862 joomla54 | joomla-php85 8864 joomla85]
#   (default: Joomla 6; the last one is Joomla 6 on the newest PHP)
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/lab"

service="${1:-joomla}" port="${2:-8861}" database="${3:-joomla6}"
base="http://localhost:$port"
zip="yoolab-maintenance-mode-for-yootheme-pro-joomla-${VERSION:-0.0.0-dev}.zip"
jar="$(mktemp -d)"
look_at_files() { bash -c 'source ../lib.sh; look_at_files "$@"' lib "$service" "$1"; }
trap 'look_at_files usual; rm -rf "$jar"' EXIT
pass=0 fail=0

sql() { ./compose.sh exec -T db mariadb -uroot -plab-local "$database" -N -e "$1"; }
cli() { ./compose.sh exec -T -u www-data "$service" php cli/joomla.php "$@" -n; }
prefix="$(./compose.sh exec -T "$service" php -r 'include "configuration.php"; echo (new JConfig)->dbprefix;')"
t() { echo "${prefix}$1"; }

# offline <on|off>: Joomla's own switch, in configuration.php: PHP sees it at once because of look_at_files.
offline() {
    if [[ "$1" == on ]]; then cli site:down >/dev/null; else cli site:up >/dev/null; fi
}

# set_config <json|null> [key.path]: a YOOtheme theme config key (default yoolab_maintenance) in the default site style.
set_config() {
    local style params
    style="$(sql "SELECT id FROM $(t template_styles) WHERE template = 'yootheme' AND client_id = 0 AND home = '1' LIMIT 1")"
    params="$(sql "SELECT HEX(params) FROM $(t template_styles) WHERE id = $style")"
    # YOOtheme keeps its config as a JSON *string* inside the style params: edit it as such.
    params="$(python3 -I -c '
import json, sys
params = json.loads(bytes.fromhex(sys.argv[1]).decode() or "{}")
config = params.get("config") or "{}"
config = json.loads(config) if isinstance(config, str) else config
config = config if isinstance(config, dict) else {}  # PHP writes an empty one as []
value = json.loads(sys.argv[2])
*path, last = sys.argv[3].split(".")
node = config
for part in path:
    node[part] = node[part] if isinstance(node.get(part), dict) else {}  # the same here
    node = node[part]
if value is None:
    node.pop(last, None)
else:
    node[last] = value
params["config"] = json.dumps(config)
print(json.dumps(params).encode().hex())
' "$params" "$1" "${2:-yoolab_maintenance}")"
    sql "UPDATE $(t template_styles) SET params = UNHEX('$params') WHERE id = $style"
}

article() { # <title> <text>: id of a published, public article (created once)
    # YOOtheme keeps a builder layout in the article's second text (fulltext) and draws it from there only: in the first
    # text it would stay a comment that no visitor sees.
    local id first="$2" second=''
    [[ "$2" != '<!-- {'* ]] || { first=''; second="$2"; }
    id="$(sql "SELECT id FROM $(t content) WHERE title = '$1' LIMIT 1")"
    if [[ -z "$id" ]]; then
        sql "INSERT INTO $(t content) (title, alias, introtext, \`fulltext\`, state, catid, created, created_by, modified, publish_up, access, language, attribs, metadata, metakey, metadesc, images, urls, version)
             VALUES ('$1', LOWER(REPLACE('$1', ' ', '-')), '', '', 1, 2, NOW(), (SELECT MIN(id) FROM $(t users)), NOW(), NOW(), 1, '*', '{}', '{}', '', '', '{}', '{}', 1)"
        id="$(sql "SELECT id FROM $(t content) WHERE title = '$1' LIMIT 1")"
    fi
    sql "UPDATE $(t content) SET introtext = '$first', \`fulltext\` = '$second' WHERE id = $id" # an article of an older run too
    echo "$id"
}

admin_login() { # <user> <password>: cookie jar signed in on the administrator
    local file="$jar/admin-$1" form token
    form="$(curl -sL -c "$file" -b "$file" "$base/administrator/index.php")"
    token="$(grep -oE 'name="[0-9a-f]{32}" value="1"' <<<"$form" | head -1 | cut -d'"' -f2)"
    curl -sL -o /dev/null -c "$file" -b "$file" --data-urlencode "username=$1" --data-urlencode "passwd=$2" \
        -d "option=com_login&task=login&$token=1" "$base/administrator/index.php"
    echo "$file"
}

login() { # <user> <password>: cookie jar signed in on the site (front end)
    local file="$jar/$1" form token
    form="$(curl -sL -c "$file" -b "$file" "$base/index.php?option=com_users&view=login")"
    token="$(grep -oE 'name="[0-9a-f]{32}" value="1"' <<<"$form" | head -1 | cut -d'"' -f2)"
    curl -sL -o /dev/null -c "$file" -b "$file" --data-urlencode "username=$1" --data-urlencode "password=$2" \
        -d "option=com_users&task=user.login&$token=1" "$base/index.php"
    echo "$file"
}

check() { # <name> <url> <expected status> [patterns, !negated]... ; COOKIES=<file>
    local name="$1" url="$2" want="$3"
    shift 3
    local out status ok=1
    out="$(curl -s -i ${COOKIES:+-b "$COOKIES"} "$base$url")"
    status="$(head -1 <<<"$out" | awk '{print $2}')"
    [[ "$status" == "$want" ]] || ok=0
    for pattern in "$@"; do
        if [[ "$pattern" == '!'* ]]; then grep -qiE -- "${pattern:1}" <<<"$out" && ok=0; else grep -qiE -- "$pattern" <<<"$out" || ok=0; fi
    done
    if ((ok)); then pass=$((pass + 1)); echo "PASS $name"; else fail=$((fail + 1)); echo "FAIL $name (status $status, want $want; patterns: $*)"; fi
}

look_at_files always
./compose.sh cp "../../../dist/$zip" "$service:/var/www/html/tmp/mm.zip" 2>/dev/null
./compose.sh exec -T "$service" chown www-data:www-data tmp/mm.zip
cli extension:install --path=tmp/mm.zip >/dev/null
./compose.sh exec -T "$service" rm -f tmp/mm.zip
sql "UPDATE $(t extensions) SET enabled = 1 WHERE type = 'plugin' AND folder = 'system' AND element = 'maintenancemode'"
echo "site: $(cli --version | tr -d '\n'), plugin enabled: $(sql "SELECT enabled FROM $(t extensions) WHERE element = 'maintenancemode'")"

page="$(article 'MM E2E Soon' '<!-- {"type":"layout","children":[{"type":"section","children":[{"type":"row","children":[{"type":"column","children":[{"type":"headline","props":{"content":"MM-E2E builder article"}}]}]}]}]} -->')"
other="$(article 'MM E2E Other' '<p>MM-E2E other article</p>')"
# A module in every position around the article, on every page.
sql "DELETE m, x FROM $(t modules) m LEFT JOIN $(t modules_menu) x ON x.moduleid = m.id WHERE m.title LIKE 'MM-E2E module%'"
for position in top bottom sidebar; do
    sql "INSERT INTO $(t modules) (title, note, content, ordering, position, published, module, access, showtitle, params, client_id, language)
         VALUES ('MM-E2E module $position', '', '<p>secret</p>', 1, '$position', 1, 'mod_custom', 1, 1, '{}', 0, '*');
         INSERT INTO $(t modules_menu) (moduleid, menuid) VALUES (LAST_INSERT_ID(), 0)"
done
admin="$(login admin yootheme-local-123)"
backend="$(admin_login admin yootheme-local-123)"
style="$(sql "SELECT id FROM $(t template_styles) WHERE template = 'yootheme' AND client_id = 0 AND home = '1' LIMIT 1")"
set_config '{"type":"layout","children":[{"type":"section","children":[{"type":"row","children":[{"type":"column","children":[{"type":"headline","props":{"content":"MM-E2E footer"}}]}]}]}]}' footer.content

echo "== off (Site Offline off)"
offline off
set_config "{\"mode\":\"maintenance\",\"page\":$page,\"retry_after\":1800}"
# A fresh Joomla site renders no header or toolbar (no modules there): the footer is the marker here.
check "home open" /index.php 200 '!MM-E2E builder' 'MM-E2E footer'
COOKIES="$admin" check "preview while online: the article, 200, noindex" "/index.php?yoolab_maintenance_preview=1" 200 'MM-E2E builder article' 'x-robots-tag: noindex'
check "preview parameter ignored for visitors" "/index.php?yoolab_maintenance_preview=1" 200 '!MM-E2E builder'

echo "== customizer panel (administrator)"
panel="$(curl -s -b "$backend" "$base/administrator/index.php?option=com_ajax&templateStyle=$style&p=customizer&format=html" | python3 -I -c '
import base64, json, re, sys
match = re.search(r"yootheme\.customizer = JSON\.parse\(atob\(\"([^\"]+)\"\)\)", sys.stdin.read())
data = json.loads(base64.b64decode(match.group(1))) if match else {"panels": {}, "sections": {"settings": {"fields": {"settings": {"items": {}}}}}}
panel = data["panels"].get("yoolab-maintenance") or {}
fields = panel.get("fields", {})
print(data["sections"]["settings"]["fields"]["settings"]["items"].get("yoolab-maintenance"), len(fields), "yoolab_maintenance.enabled" in fields, "MM E2E Soon (#'"$page"')" in fields.get("yoolab_maintenance.page", {}).get("options", {}))
')"
if [[ "$panel" == "Maintenance Mode 6 False True" ]]; then pass=$((pass + 1)); echo "PASS panel: note + 5 fields, no switch (Joomla has its own), article in the picker"; else fail=$((fail + 1)); echo "FAIL panel ($panel)"; fi
check "article open" "/index.php?option=com_content&view=article&id=$other" 200 'MM-E2E other article'

echo "== maintenance (Site Offline on)"
offline on
check "home: article, 503, Retry-After, noindex" /index.php 503 'MM-E2E builder article' 'retry-after: 1800' 'x-robots-tag: noindex'
check "the builder drew the article: its headline is a line of the page, not a comment" /index.php 503 '^\s*MM-E2E builder article\s*$' '!"content":"MM-E2E builder article"'
check "header, toolbar and footer hidden by default" /index.php 503 'MM-E2E builder article' '!tm-toolbar' '!tm-header' '!MM-E2E footer'
check "other article: replaced" "/index.php?option=com_content&view=article&id=$other" 503 'MM-E2E builder article' '!MM-E2E other article'
check "other article as JSON: replaced" "/index.php?option=com_content&view=article&id=$other&format=json" 503 'MM-E2E builder article' '!MM-E2E other article'
# A menu item for a hidden article, with its own heading and description.
sql "DELETE FROM $(t menu) WHERE alias = 'mm-e2e-secret'"
sql "INSERT INTO $(t menu) (menutype, title, alias, path, link, type, published, parent_id, level, component_id, access, img, params, lft, rgt, home, language, client_id, template_style_id, note)
     SELECT 'mainmenu', 'MM-E2E secret menu', 'mm-e2e-secret', 'mm-e2e-secret', 'index.php?option=com_content&view=article&id=$other', 'component', 1, 1, 1, component_id, 1, '',
     '{\"show_page_heading\":\"1\",\"page_heading\":\"MM-E2E secret heading\",\"menu-meta_description\":\"MM-E2E secret description\",\"page_title\":\"MM-E2E secret title\"}', 900, 901, 0, '*', 0, 0, '' FROM $(t menu) WHERE home = 1 AND client_id = 0 LIMIT 1"
check "address of a hidden menu item: nothing of that item" "/index.php/mm-e2e-secret" 503 'MM-E2E builder article' '!MM-E2E secret'
check "no links to the previous and next hidden article" /index.php 503 'MM-E2E builder article' '!uk-pagination-' '!mm-e2e-other'
check "a page number the article does not have" "/index.php/mm-e2e-secret?limitstart=1" 503 'MM-E2E builder article'
set_config true site.breadcrumbs
set_config "{\"mode\":\"maintenance\",\"page\":$other,\"retry_after\":1800}"
check "breadcrumbs name no hidden menu item" "/index.php/mm-e2e-secret" 503 'MM-E2E other article' '!MM-E2E secret'
set_config null site.breadcrumbs
sql "DELETE FROM $(t menu) WHERE alias = 'mm-e2e-secret'"
set_config "{\"mode\":\"maintenance\",\"page\":$page,\"retry_after\":1800}"
check "tmpl=component: replaced" "/index.php?option=com_content&view=article&id=$other&tmpl=component" 503 'MM-E2E builder article'
check "search: replaced" "/index.php?option=com_finder&view=search&q=other" 503 'MM-E2E builder article'
check "com_ajax (other plugin) refused" "/index.php?option=com_ajax&plugin=foo&group=system&format=json" 503 'yoolab_maintenance' 'retry-after: 1800'
check "com_ajax YOOtheme route reaches YOOtheme (its own 404)" "/index.php?option=com_ajax&p=no-such-route" 404 '!yoolab_maintenance'
check "com_ajax with a p YOOtheme does not take: module refused" "/index.php?option=com_ajax&p=!&module=articles_latest&format=raw" 503 'yoolab_maintenance'
check "com_ajax YOOtheme route next to a module: refused" "/index.php?option=com_ajax&p=no-such-route&module=articles_latest&format=raw" 503 'yoolab_maintenance'
check "com_ajax YOOtheme route next to a plugin: refused" "/index.php?option=com_ajax&p=no-such-route&plugin=foo&group=system&format=json" 503 'yoolab_maintenance'
check "login form keeps Joomla's offline screen" "/index.php/component/users/login" 503 '!MM-E2E builder' 'name="username"'
admin="$(login admin yootheme-local-123)"
COOKIES="$admin" check "administrator (core.login.offline) sees the real site" "/index.php?option=com_content&view=article&id=$other" 200 'MM-E2E other article'

check "modules around the article hidden by default" /index.php 503 'MM-E2E builder article' '!MM-E2E module'
set_config "{\"mode\":\"maintenance\",\"page\":$other}"
check "plain article: modules hidden, no sidebar column" /index.php 503 'MM-E2E other article' '!MM-E2E module' '!tm-sidebar'
set_config "{\"mode\":\"maintenance\",\"page\":$other,\"show_chrome\":true}"
check "plain article: modules kept when the owner asks" /index.php 503 'MM-E2E module top' 'MM-E2E module bottom' 'MM-E2E module sidebar'
set_config "{\"mode\":\"maintenance\",\"page\":$page,\"show_chrome\":true}"
check "header and footer kept when the owner asks" /index.php 503 'MM-E2E builder article' 'MM-E2E footer'

echo "== coming soon"
set_config "{\"mode\":\"coming_soon\",\"page\":$page}"
check "home: article, 200, noindex, no Retry-After" /index.php 200 'MM-E2E builder article' 'x-robots-tag: noindex' '!retry-after'
check "com_ajax refused, no Retry-After" "/index.php?option=com_ajax&plugin=foo&group=system&format=json" 503 'yoolab_maintenance' '!retry-after'
set_config "{\"mode\":\"coming_soon\",\"page\":$page,\"index\":true}"
check "indexing allowed: home indexable" /index.php 200 'MM-E2E builder article' '!x-robots-tag'
check "indexing allowed: other address noindex" "/index.php?option=com_content&view=article&id=$other" 200 'MM-E2E builder article' 'x-robots-tag: noindex'

echo "== Joomla page cache on"
sql "UPDATE $(t extensions) SET enabled = 1 WHERE type = 'plugin' AND folder = 'system' AND element = 'cache'"
set_config "{\"mode\":\"maintenance\",\"page\":$page}"
offline off
curl -s -o /dev/null "$base/index.php"; curl -s -o /dev/null "$base/index.php"
check "open site served (and cached)" /index.php 200 '!MM-E2E builder'
offline on
check "closed: the article, not the cached page" /index.php 503 'MM-E2E builder article'
check "closed again: still the article" /index.php 503 'MM-E2E builder article'
offline off
check "reopened: the real page, the article was never cached" /index.php 200 '!MM-E2E builder'
sql "UPDATE $(t extensions) SET enabled = 0 WHERE type = 'plugin' AND folder = 'system' AND element = 'cache'"
./compose.sh exec -T "$service" sh -c 'rm -rf cache/page' >/dev/null
offline on

echo "== fail open"
set_config '{"mode":"maintenance","page":999999}'
check "missing article: Joomla's own offline screen" /index.php 503 '!MM-E2E builder'
sql "UPDATE $(t content) SET state = 0 WHERE id = $page"
set_config "{\"mode\":\"maintenance\",\"page\":$page}"
check "unpublished article: Joomla's own offline screen" /index.php 503 '!MM-E2E builder'
COOKIES="$backend" check "unpublished article: administrators are warned" "/administrator/index.php" 200 'visitors cannot open the chosen article'
sql "UPDATE $(t content) SET state = 1, publish_up = NOW() + INTERVAL 1 DAY WHERE id = $page"
check "article not published yet: Joomla's own offline screen" /index.php 503 '!MM-E2E builder' 'name="username"'
sql "UPDATE $(t content) SET publish_up = NOW() - INTERVAL 2 DAY, publish_down = NOW() - INTERVAL 1 DAY WHERE id = $page"
check "article no longer published: Joomla's own offline screen" /index.php 503 '!MM-E2E builder' 'name="username"'
sql "UPDATE $(t content) SET publish_down = NULL WHERE id = $page; UPDATE $(t categories) SET published = 0 WHERE id = 2"
check "category unpublished: Joomla's own offline screen" /index.php 503 '!MM-E2E builder' 'name="username"'
COOKIES="$backend" check "category unpublished: administrators are warned" "/administrator/index.php" 200 'visitors cannot open the chosen article'
sql "UPDATE $(t categories) SET published = 1, access = 2 WHERE id = 2"
check "category for registered users: Joomla's own offline screen" /index.php 503 '!MM-E2E builder' 'name="username"'
sql "UPDATE $(t categories) SET access = 1 WHERE id = 2"
check "category public again: the article" /index.php 503 'MM-E2E builder article'
COOKIES="$backend" check "category public again: no warning" "/administrator/index.php" 200 '!visitors cannot open the chosen article'

offline off
sql "DELETE m, x FROM $(t modules) m LEFT JOIN $(t modules_menu) x ON x.moduleid = m.id WHERE m.title LIKE 'MM-E2E module%'"
set_config null
set_config null footer.content
check "back online" /index.php 200 '!MM-E2E builder'
echo "e2e $service: $pass passed, $fail failed"
((fail == 0))
