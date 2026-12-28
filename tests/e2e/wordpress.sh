#!/usr/bin/env bash
# End-to-end checks on the lab's WordPress (tests/e2e/lab, http://localhost:8580): installs the built zip,
# then asserts status, headers and body for every door, in both modes. Needs `bin/build.sh` first.
#
# Usage: tests/e2e/wordpress.sh
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/lab"

base=http://localhost:8580
zip=yoolab-maintenance-mode-for-yootheme-pro-wordpress-0.0.0-dev.zip
jar="$(mktemp -d)"
trap 'rm -rf "$jar"' EXIT
pass=0 fail=0

wp() { docker compose --profile tools run --rm -T wp-cli wp "$@" 2>/dev/null; }

# set_config <json|null>: writes YOOtheme's theme config key yoolab_maintenance (null removes it).
set_config() {
    local encoded
    encoded="$(printf '%s' "$1" | base64 -w0)"
    wp eval '
        $mods = get_option("theme_mods_yootheme", []);
        $config = json_decode($mods["config"] ?? "{}", true) ?: [];
        $value = json_decode(base64_decode("'"$encoded"'"), true);
        if ($value === null) { unset($config["yoolab_maintenance"]); } else { $config["yoolab_maintenance"] = $value; }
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
# AUTH=<user:application-password> for REST (cookies alone are not a REST login without a nonce)
check() {
    local name="$1" url="$2" want="$3"
    shift 3
    local out status
    out="$(curl -s -i ${COOKIES:+-b "$COOKIES"} ${AUTH:+-u "$AUTH"} "$base$url")"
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
post="$(wp post list --post_type=post --post_status=publish --field=ID --format=ids | awk '{print $1}')"
editor="$(login editor1 editor-local-123)"
subscriber="$(login sub1 sub-local-123)"
admin="$(login admin yootheme-local-123)"
wp user application-password delete admin --all >/dev/null || true
app="admin:$(wp user application-password create admin mm-e2e --porcelain)"
sub_app="sub1:$(wp user application-password create sub1 mm-e2e --porcelain)"

echo "== off"
set_config null
check "home open" / 200 '!MM-E2E'
check "REST open" /wp-json/wp/v2/posts 200

echo "== maintenance"
set_config "{\"enabled\":true,\"mode\":\"maintenance\",\"page\":$page,\"retry_after\":1800}"
check "home: page, 503, Retry-After, noindex" / 503 'MM-E2E builder page' 'retry-after: 1800' 'x-robots-tag: noindex' 'noindex' 'cache-control: .*no-cache'
check "post: page instead of the post" /hello-world/ 503 'MM-E2E builder page' '!Hello world'
check "unknown address" /no-such-page/ 503 'MM-E2E builder page'
check "feed" /feed/ 503 'MM-E2E builder page'
check "search" '/?s=hello' 503 'MM-E2E builder page'
check "page's own address" "/?page_id=$page" 503 'MM-E2E builder page'
check "REST refused" /wp-json/wp/v2/posts 503 'yoolab_maintenance' 'retry-after: 1800' '!Hello world'
check "REST via rest_route refused" '/?rest_route=/wp/v2/posts' 503 'yoolab_maintenance'
check "admin-ajax refused (nopriv action)" '/wp-admin/admin-ajax.php?action=heartbeat' 503 'yoolab_maintenance'
check "admin-ajax YOOtheme route reaches YOOtheme (its own 404)" '/wp-admin/admin-ajax.php?action=yootheme&p=no-such-route' 404 '!yoolab_maintenance'
check "wc-api passes" '/?wc-api=test_gateway' 200 '!MM-E2E'
check "robots.txt passes" /robots.txt 200 'user-agent'
check "login passes" /wp-login.php 200 'user_login'
COOKIES="$subscriber" check "subscriber gets the page" / 503 'MM-E2E builder page'
COOKIES="$editor" check "editor sees the real site" / 200 '!MM-E2E'
COOKIES="$admin" check "administrator sees the real site" / 200 '!MM-E2E'
AUTH="$app" check "administrator REST passes" /wp-json/wp/v2/posts 200
AUTH="$sub_app" check "subscriber REST refused" /wp-json/wp/v2/posts 503 'yoolab_maintenance'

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
check "missing page: site stays open" / 200 '!MM-E2E'
check "missing page: REST stays open" /wp-json/wp/v2/posts 200

wp user application-password delete admin --all >/dev/null || true
wp user application-password delete sub1 --all >/dev/null || true
set_config null
echo "e2e wordpress: $pass passed, $fail failed"
((fail == 0))
