#!/usr/bin/env bash
# End-to-end checks on one of the lab's WordPress sites (tests/e2e/lab): installs the built zip,
# then asserts status, headers and body for every door, in both modes. Needs `bin/build.sh` first.
#
# Usage: [VERSION=<x.y.z>] tests/e2e/wordpress.sh [wordpress|wordpress-php86]   (default: wordpress, http://localhost:8860)
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/lab"

site="${1:-wordpress}"
case "$site" in
    wordpress) base=http://localhost:8860 ;;
    wordpress-php86) base=http://localhost:8863 ;; # the newest PHP
    *) echo "wordpress.sh: unknown site '$site'" >&2; exit 2 ;;
esac
zip="yoolab-maintenance-mode-for-yootheme-pro-wordpress-${VERSION:-0.0.0-dev}.zip"
jar="$(mktemp -d)"
trap 'rm -rf "$jar"' EXIT
pass=0 fail=0

wp() { docker exec -i "maintenancemode-hardening-lab-wp-cli${site#wordpress}-1" php -d memory_limit=512M /usr/local/bin/wp "$@" 2>/dev/null; } # stays on: a new container per command takes a second

# set_config <json|null> [key]: writes a YOOtheme theme config key, yoolab_maintenance by default (null removes it).
set_config() {
    local encoded key="${2:-yoolab_maintenance}"
    encoded="$(printf '%s' "$1" | base64 -w0)"
    wp eval '
        $mods = get_option("theme_mods_yootheme", []);
        $config = json_decode($mods["config"] ?? "{}", true) ?: [];
        $value = json_decode(base64_decode("'"$encoded"'"), true);
        $path = explode(".", "'"$key"'");
        $last = array_pop($path);
        $node = &$config;
        foreach ($path as $part) { if (!isset($node[$part]) || !is_array($node[$part])) { $node[$part] = []; } $node = &$node[$part]; }
        if ($value === null) { unset($node[$last]); } else { $node[$last] = $value; }
        unset($node);
        $mods["config"] = json_encode($config);
        update_option("theme_mods_yootheme", $mods);
    ' >/dev/null
}

login() { # <user> <password>: cookie jar file for that user
    local file="$jar/$1"
    curl -s -o /dev/null -c "$file" -b "wordpress_test_cookie=WP%20Cookie%20check" \
        --data-urlencode "log=$1" --data-urlencode "pwd=$2" -d testcookie=1 "$base/wp-login.php"
    echo "$file"
}

# check <name> <url> <expected status> [grep for headers+body]... ; COOKIES=<file> to send a session,
# AUTH=<user:application-password> for REST (cookies alone are not a REST login without a nonce), POST=<body>
check() {
    local name="$1" url="$2" want="$3"
    shift 3
    local out status
    out="$(curl -s -g -i ${COOKIES:+-b "$COOKIES"} ${AUTH:+-u "$AUTH"} ${POST:+-d "$POST"} "$base$url" | tr -d '\0')"
    status="$(head -1 <<<"$out" | awk '{print $2}')"
    local ok=1
    [[ "$status" == "$want" ]] || ok=0
    for pattern in "$@"; do
        if [[ "$pattern" == '!'* ]]; then
            grep -qiE -- "${pattern:1}" <<<"$out" && ok=0
        else
            grep -qiE -- "$pattern" <<<"$out" || ok=0
        fi
    done
    if ((ok)); then
        pass=$((pass + 1)); echo "PASS $name"
    else
        fail=$((fail + 1)); echo "FAIL $name (status $status, want $want; patterns: $*)"
    fi
}

wp plugin install "/dist/$zip" --force --activate >/dev/null
# Pretty permalinks, as on a real site: /wp-json/ and /robots.txt are routed by WordPress then.
wp rewrite structure '/%postname%/' --hard >/dev/null
page="$(wp post list --post_type=page --title='We are back soon' --post_status=private --field=ID --format=ids)"
if [[ -z "$page" ]]; then
    layout='<!-- {"type":"layout","children":[{"type":"section","children":[{"type":"row","children":[{"type":"column","children":[{"type":"headline","props":{"content":"MM-E2E builder page"}}]}]}]}]} -->'
    page="$(wp post create --post_type=page --post_status=private --post_title='We are back soon' --post_content="$layout" --porcelain)"
fi
wp user get editor1 >/dev/null || wp user create editor1 editor1@example.test --role=editor --user_pass=editor-local-123 >/dev/null
wp user get sub1 >/dev/null || wp user create sub1 sub1@example.test --role=subscriber --user_pass=sub-local-123 >/dev/null
editor="$(login editor1 editor-local-123)"
subscriber="$(login sub1 sub-local-123)"
admin="$(login admin yootheme-local-123)"
wp user application-password delete admin --all >/dev/null || true
app="admin:$(wp user application-password create admin mm-e2e --porcelain)"
sub_app="sub1:$(wp user application-password create sub1 mm-e2e --porcelain)"

footer='{"type":"layout","children":[{"type":"section","children":[{"type":"row","children":[{"type":"column","children":[{"type":"headline","props":{"content":"MM-E2E footer"}}]}]}]}]}'
set_config "$footer" footer.content

echo "== customizer panel"
panel="$(curl -s -b "$admin" "$base/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer" | python3 -I -c '
import base64, json, re, sys
data = json.loads(base64.b64decode(re.search(r"yootheme\.customizer = JSON\.parse\(atob\(\"([^\"]+)\"\)\)", sys.stdin.read()).group(1)))
panel = data["panels"].get("yoolab-maintenance") or {}
print(data["sections"]["settings"]["fields"]["settings"]["items"].get("yoolab-maintenance"), len(panel.get("fields", {})), "We are back soon (private) (#'"$page"')" in panel.get("fields", {}).get("yoolab_maintenance.page", {}).get("options", {}))
')"
if [[ "$panel" == "Maintenance Mode 6 True" ]]; then pass=$((pass + 1)); echo "PASS panel listed under Settings, 6 fields, page in the picker"; else fail=$((fail + 1)); echo "FAIL panel ($panel)"; fi

# A widget in every position around the page; the plain page is the one YOOtheme prints the sidebar on.
plain="$(wp post list --post_type=page --title='MM-E2E plain' --post_status=private --field=ID --format=ids)"
[[ -n "$plain" ]] || plain="$(wp post create --post_type=page --post_status=private --post_title='MM-E2E plain' --post_content='<p>MM-E2E plain page</p>' --porcelain)"
for position in top bottom sidebar; do
    wp widget reset "$position" >/dev/null
    wp widget add text "$position" --title="MM-E2E" --text="MM-E2E widget $position" >/dev/null
done

echo "== off"
set_config "{\"enabled\":false,\"page\":$page}"
check "home open" / 200 '!MM-E2E builder' 'MM-E2E footer' 'tm-toolbar'
COOKIES="$admin" check "preview while off: the page, 200, noindex" '/?yoolab_maintenance_preview=1' 200 'MM-E2E builder page' 'x-robots-tag: noindex' '!retry-after'
check "preview parameter ignored for visitors" '/?yoolab_maintenance_preview=1' 200 '!MM-E2E builder'
check "REST open" /wp-json/wp/v2/posts 200

echo "== maintenance"
set_config "{\"enabled\":true,\"mode\":\"maintenance\",\"page\":$page,\"retry_after\":1800}"
check "home: page, 503, Retry-After, noindex" / 503 'MM-E2E builder page' 'retry-after: 1800' 'x-robots-tag: noindex' 'noindex' 'cache-control: .*no-cache'
check "header, toolbar and footer hidden by default" / 503 'MM-E2E builder page' '!tm-toolbar' '!tm-header' '!MM-E2E footer'
check "YOOtheme front-end route reaches YOOtheme" '/?yootheme=no-such-route' 404 '!MM-E2E builder' '!yoolab_maintenance'
COOKIES="$admin" check "toolbar reminder for the administrator" / 200 'Maintenance mode on'
check "post: page instead of the post" /hello-world/ 503 'MM-E2E builder page' '!Hello world'
check "unknown address" /no-such-page/ 503 'MM-E2E builder page'
check "feed" /feed/ 503 'MM-E2E builder page'
check "search" '/?s=hello' 503 'MM-E2E builder page'
check "page's own address" "/?page_id=$page" 503 'MM-E2E builder page'
check "REST refused" /wp-json/wp/v2/posts 503 'yoolab_maintenance' 'retry-after: 1800' '!Hello world'
check "REST via rest_route refused" '/?rest_route=/wp/v2/posts' 503 'yoolab_maintenance'
check "admin-ajax refused (nopriv action)" '/wp-admin/admin-ajax.php?action=heartbeat' 503 'yoolab_maintenance'
check "admin-ajax YOOtheme route reaches YOOtheme (its own 404)" '/wp-admin/admin-ajax.php?action=yootheme&p=no-such-route' 404 '!yoolab_maintenance'
# Nothing answers these requests, so WordPress would show the page they name.
for query in 'robots=' 'robots=0' 'robots[]=1' 'favicon=' 'favicon[]=1' 'rest_route=' 'rest_route=0' 'yootheme=' 'yootheme=0' 'wc-api=1'; do
    check "hidden post stays hidden with ?$query" "/hello-world/?$query" 503 'MM-E2E builder page' '!Hello world'
done
check "robots.txt asked on a post address: robots.txt only" '/hello-world?robots=1' 200 'user-agent' '!Hello world'
check "robots.txt asked with the sitemap: robots.txt only" '/?sitemap=posts&sitemap-subtype=post&robots=1' 200 'user-agent' '!hello-world'
# The real plugin: YOOtheme's own WooCommerce support fails with a stand-in. Together they exceed WP-CLI's
# 128 MB, so it is switched off without loading either.
wp plugin is-installed woocommerce || wp plugin install woocommerce >/dev/null
wp plugin activate woocommerce >/dev/null
product="$(wp post list --post_type=product --name=mm-e2e-shirt --field=ID --format=ids)"
if [[ -z "$product" ]]; then
    # shellcheck disable=SC2016 # PHP code: its variables are not the shell's
    product="$(wp eval '
        $size = new WC_Product_Attribute(); $size->set_name("Size"); $size->set_options(["S"]); $size->set_variation(true); $size->set_visible(true);
        $shirt = new WC_Product_Variable(); $shirt->set_name("MM-E2E shirt"); $shirt->set_slug("mm-e2e-shirt"); $shirt->set_attributes([$size]); $id = $shirt->save();
        $small = new WC_Product_Variation(); $small->set_parent_id($id); $small->set_attributes(["size" => "S"]); $small->set_regular_price("77"); $small->set_description("MM-E2E hidden variation"); $small->save();
        echo $id;')"
fi
POST="product_id=$product&attribute_size=S" check "WooCommerce: product data through wc-ajax refused" '/?wc-ajax=get_variation' 503 'MM-E2E builder page' '!hidden variation'
check "WooCommerce: wc-api reaches it (its own answer to an unknown gateway)" '/?wc-api=test_gateway' 400 '^-1' '!MM-E2E builder'
check "WooCommerce: empty wc-api does not open a page" '/hello-world/?wc-api=0' 503 'MM-E2E builder page' '!Hello world'
check "WooCommerce: REST and shop stay closed" '/?post_type=product' 503 'MM-E2E builder page'
wp plugin deactivate woocommerce --skip-plugins --skip-themes >/dev/null
# What WooCommerce before 9.9 does with ?wc-ajax=%20, and any plugin that calls a page address an AJAX request.
wp eval '@mkdir(WP_CONTENT_DIR . "/mu-plugins"); file_put_contents(WP_CONTENT_DIR . "/mu-plugins/mm-e2e-ajax.php", "<?php if (isset(\$_GET[\"mm-ajax\"])) { define(\"DOING_AJAX\", true); header(\"X-MM-Ajax: yes\"); }");'
check "a page another plugin calls an AJAX request stays hidden" '/hello-world/?mm-ajax=1' 503 'MM-E2E builder page' '!Hello world' 'x-mm-ajax: yes'
wp eval 'unlink(WP_CONTENT_DIR . "/mu-plugins/mm-e2e-ajax.php");'
for seo in all-in-one-seo-pack autodescription; do
    wp plugin is-installed "$seo" || wp plugin install "$seo" >/dev/null
    wp plugin activate "$seo" >/dev/null
    for path in /sitemap.xml /post-sitemap.xml /sitemap.rss; do
        check "$seo: $path closed" "$path" 503 'MM-E2E builder page' '!hello-world'
        for query in robots=1 favicon=1 yootheme=x; do check "$seo: $path?$query names no address" "$path?$query" "$(case $query in robots=1) echo 200 ;; favicon=1) echo 302 ;; *) echo 404 ;; esac)" '!hello-world'; done
    done
    wp plugin deactivate "$seo" --skip-themes >/dev/null
done
POST='comment_post_ID=1&author=mm&email=mm@example.test&comment=mm-e2e' check "comment on a hidden post refused, its address not named" /wp-comments-post.php 503 '!hello-world' 'retry-after: 1800'
for method in pingback.ping pingback.extensions.getPingbacks mt.getTrackbackPings; do
    POST="<methodCall><methodName>$method</methodName><params><param><value><int>1</int></value></param></params></methodCall>" check "XML-RPC $method refused" /xmlrpc.php 200 'requested method .* does not exist'
done
# An image nobody has asked for yet: YOOtheme makes it on its own route while the site is closed.
image="$(wp post list --post_type=page --title='MM-E2E image' --post_status=private --field=ID --format=ids)"
if [[ -z "$image" ]]; then
    ./compose.sh exec -T -u www-data "$site" cp wp-includes/images/w-logo-gray-white-bg.png wp-content/uploads/mm-e2e.png
    image="$(wp post create --post_type=page --post_status=private --post_title='MM-E2E image' --porcelain \
        --post_content='<!-- {"type":"layout","children":[{"type":"section","children":[{"type":"row","children":[{"type":"column","children":[{"type":"image","props":{"image":"wp-content/uploads/mm-e2e.png","image_width":"33"}}]}]}]}]} -->')"
fi
./compose.sh exec -T "$site" sh -c 'rm -rf wp-content/uploads/yootheme/cache wp-content/themes/yootheme/cache'
set_config "{\"enabled\":true,\"mode\":\"maintenance\",\"page\":$image,\"retry_after\":1800}"
source_url="$(curl -s "$base/" | grep -oE '(src|srcset)="[^" ]*mm-e2e[^" ]*' | head -1 | sed 's/^[a-z]*="//;s/&amp;/\&/g;s/&#038;/\&/g')"
check "image of the page, made while closed ($source_url)" "${source_url#"$base"}" 200 'content-type: image/'
set_config "{\"enabled\":true,\"mode\":\"maintenance\",\"page\":$page,\"retry_after\":1800}"
check "robots.txt passes" /robots.txt 200 'user-agent'
check "login passes" /wp-login.php 200 'user_login'
COOKIES="$subscriber" check "subscriber gets the page" / 503 'MM-E2E builder page'
COOKIES="$editor" check "editor sees the real site" / 200 '!MM-E2E builder'
COOKIES="$admin" check "administrator sees the real site" / 200 '!MM-E2E builder'
AUTH="$app" check "administrator REST passes" /wp-json/wp/v2/posts 200
AUTH="$sub_app" check "subscriber REST refused" /wp-json/wp/v2/posts 503 'yoolab_maintenance'

check "widgets around the page hidden by default" / 503 'MM-E2E builder page' '!MM-E2E widget'
set_config "{\"enabled\":true,\"mode\":\"maintenance\",\"page\":$plain}"
check "plain page: widgets hidden, no sidebar column" / 503 'MM-E2E plain page' '!MM-E2E widget' '!tm-sidebar'
set_config "{\"enabled\":true,\"mode\":\"maintenance\",\"page\":$plain,\"show_chrome\":true}"
check "plain page: widgets kept when the owner asks" / 503 'MM-E2E widget top' 'MM-E2E widget bottom' 'MM-E2E widget sidebar'
set_config "{\"enabled\":true,\"mode\":\"maintenance\",\"page\":$page,\"show_chrome\":true}"
check "header and footer kept when the owner asks" / 503 'MM-E2E builder page' 'tm-toolbar' 'MM-E2E footer'

echo "== coming soon"
set_config "{\"enabled\":true,\"mode\":\"coming_soon\",\"page\":$page}"
check "home: page, 200, noindex, no Retry-After" / 200 'MM-E2E builder page' 'x-robots-tag: noindex' '!retry-after'
check "REST refused, no Retry-After" /wp-json/wp/v2/posts 503 'yoolab_maintenance' '!retry-after'
set_config "{\"enabled\":true,\"mode\":\"coming_soon\",\"page\":$page,\"index\":true}"
check "indexing allowed: home indexable" / 200 'MM-E2E builder page' '!x-robots-tag' '!noindex'
check "indexing allowed: other address noindex" /hello-world/ 200 'MM-E2E builder page' 'x-robots-tag: noindex'

echo "== developer filter"
wp eval '@mkdir(WP_CONTENT_DIR . "/mu-plugins"); file_put_contents(WP_CONTENT_DIR . "/mu-plugins/mm-e2e-allow.php", "<?php add_filter(\"yoolab_maintenance_allow\", function (\$r) { \$r[] = [\"channel\" => \"api\", \"param\" => \"rest_route\", \"prefix\" => \"/wp/v2/types\"]; \$r[] = [\"channel\" => \"everything\"]; return \$r; });");'
check "added rule passes" /wp-json/wp/v2/types 200
check "other REST still refused" /wp-json/wp/v2/posts 503
wp eval 'unlink(WP_CONTENT_DIR . "/mu-plugins/mm-e2e-allow.php");'

echo "== fail open"
set_config '{"enabled":true,"mode":"maintenance","page":999999}'
check "missing page: site stays open" / 200 '!MM-E2E builder'
check "missing page: REST stays open" /wp-json/wp/v2/posts 200
COOKIES="$admin" check "missing page: administrators are warned" /wp-admin/ 200 'chosen page is missing'

echo "== page caches purged after a settings change"
purge="$(wp eval '
    function rocket_clean_domain() { echo "rocket-purged "; }
    $listener = YOOtheme\app(MaintenanceMode\Listener\SaveListener::class);
    $listener->handle(["yoolab_maintenance" => ["enabled" => false]]);
    do_action("shutdown");
' 2>&1 || true)"
if [[ "$purge" == *rocket-purged* ]]; then pass=$((pass + 1)); echo "PASS changed settings purge WP Rocket at shutdown"; else fail=$((fail + 1)); echo "FAIL purge ($purge)"; fi
same="$(wp eval '
    function rocket_clean_domain() { echo "rocket-purged "; }
    YOOtheme\app(MaintenanceMode\Listener\SaveListener::class)->handle(["yoolab_maintenance" => json_decode(json_decode(get_theme_mod("config"), true)["yoolab_maintenance"] ?? "null", true) ?? json_decode(get_theme_mod("config"), true)["yoolab_maintenance"]]);
    do_action("shutdown");
' 2>&1 || true)"
if [[ "$same" != *rocket-purged* ]]; then pass=$((pass + 1)); echo "PASS unchanged settings purge nothing"; else fail=$((fail + 1)); echo "FAIL unchanged settings purged"; fi

wp user application-password delete admin --all >/dev/null || true
wp user application-password delete sub1 --all >/dev/null || true
for position in top bottom sidebar; do wp widget reset "$position" >/dev/null; done
set_config null
set_config null footer.content
echo "e2e $site: $pass passed, $fail failed"
((fail == 0))
