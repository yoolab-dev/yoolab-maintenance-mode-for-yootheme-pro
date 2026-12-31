#!/usr/bin/env bash
# Real page-cache plugins on the lab's WordPress (tests/e2e/lab): pages cached before the site closes must not be
# served after it, the maintenance page must not be cached, and what an administrator browses must stay private.
# Settings are saved through YOOtheme's own customizer request, so the purge runs as on a real site.
#
# Installs the built zip first, like wordpress.sh, which must have run once on this lab (it creates the page).
#
# Usage: [VERSION=<x.y.z>] tests/e2e/caches.sh [plugin slug]...   (default: all)
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/lab"

base=http://localhost:8860
jar="$(mktemp -d)"
trap 'rm -rf "$jar"' EXIT
pass=0 fail=0
plugins=("$@")
((${#plugins[@]})) || plugins=(wp-super-cache w3-total-cache wp-fastest-cache cache-enabler wp-optimize breeze hummingbird-performance litespeed-cache)

# LiteSpeed Cache needs its own web server: the same address, answered by the lab's OpenLiteSpeed.
via=()
curl() { command curl "${via[@]}" "$@"; }
litespeed() { ./compose.sh --profile litespeed "$@"; }

wp() { docker exec -i maintenancemode-hardening-lab-wp-cli-1 php -d memory_limit=512M /usr/local/bin/wp "$@" 2>/dev/null; } # stays on: a new container per command takes a second
web() { ./compose.sh exec -T -u www-data wordpress "$@"; }
forget() { bash -c 'source ../lib.sh; look_at_files wordpress usual'; } # restarts the web server: PHP takes up to 2 s to see a file that WP-CLI changed
result() { if [[ "$1" == 1 ]]; then pass=$((pass + 1)); echo "PASS $2"; else fail=$((fail + 1)); echo "FAIL $2"; fi; }

# visit <path> [curl options]: what a browser would get (some caches skip requests without a browser's headers)
visit() {
    local path="$1"
    shift
    curl -s -i -A 'Mozilla/5.0 (X11; Linux x86_64) Chrome/141.0' -H 'Accept: text/html' "$@" "$base$path"
}

expect() { # <name> <path> <expected status> <pattern> [curl options]
    local name="$1" path="$2" want="$3" pattern="$4" out status
    shift 4
    out="$(visit "$path" "$@")"
    status="$(awk 'NR == 1 {print $2}' <<<"$out")"
    if [[ "$status" == "$want" ]] && grep -q -- "$pattern" <<<"$out"; then result 1 "$name"; else result 0 "$name (status $status, want $want with '$pattern')"; fi
}

curl -s -o /dev/null -c "$jar/admin" -b "wordpress_test_cookie=WP%20Cookie%20check" \
    -d 'log=admin&pwd=yootheme-local-123&testcookie=1' "$base/wp-login.php"

# save <json>: the settings, through the customizer's own save request
save() {
    local html
    html="$(curl -s -b "$jar/admin" "$base/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer")"
    SETTINGS="$1" python3 -I -c '
import base64, json, os, re, sys
html = sys.stdin.read()
blocks = [json.loads(base64.b64decode(b)) for b in re.findall(r"JSON\.parse\(atob\(\"([^\"]+)\"\)\)", html)]
config = next(b["config"] for b in blocks if isinstance(b.get("config"), dict) and "panels" in b)
config["yoolab_maintenance"] = json.loads(os.environ["SETTINGS"])
open(sys.argv[1], "w").write(json.dumps({"config": config}))
print(re.search(r"\"csrf\":\"([0-9a-f]+)\"", html).group(1))
' "$jar/body" <<<"$html" >"$jar/token"
    [[ "$(curl -s -b "$jar/admin" -H "X-XSRF-Token: $(<"$jar/token")" -H 'Content-Type: application/json' \
        --data-binary "@$jar/body" "$base/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer")" == *success* ]] \
        || { echo "caches: the customizer refused the save" >&2; exit 2; }
}

title() { wp db query "UPDATE wp_posts SET post_title = '$1' WHERE post_name = 'hello-world'" >/dev/null; }

# page_status <status>: the chosen page, through the REST API as the block editor does
page_status() {
    local nonce
    nonce="$(curl -s -b "$jar/admin" "$base/wp-admin/admin-ajax.php?action=rest-nonce")"
    curl -s -o /dev/null -f -b "$jar/admin" -H "X-WP-Nonce: $nonce" -d "status=$1" "$base/wp-json/wp/v2/pages/$page"
}

# Each plugin's own switch for its page cache.
enable() {
    # shellcheck disable=SC2016 # PHP code: its variables are not the shell's
    case "$1" in
        wp-super-cache) wp eval 'wpsc_init(); wp_cache_enable(); wp_super_cache_enable(); wp_cache_setting("wp_cache_mod_rewrite", 0);' ;;
        w3-total-cache) wp w3-total-cache option set pgcache.enabled true --type=boolean && wp w3-total-cache fix_environment apache ;;
        wp-fastest-cache)
            wp eval '
                $_POST = ["wpFastestCachePage" => "options", "wpFastestCacheStatus" => "on", "wpFastestCacheLanguage" => "eng"];
                update_option("WpFastestCache", json_encode(["wpFastestCacheStatus" => "on", "wpFastestCacheLanguage" => "eng"]));
                include_once WP_PLUGIN_DIR . "/wp-fastest-cache/inc/admin.php";
                (new WpFastestCacheAdmin())->modifyHtaccess($_POST);' ;;
        cache-enabler) : ;; # on as soon as it is active
        wp-optimize) wp eval 'WP_Optimize()->get_page_cache()->config->update(["enable_page_caching" => true]); WP_Optimize()->get_page_cache()->enable(true);' ;;
        breeze) : ;;
        litespeed-cache) wp litespeed-option set cache 1 ;;
        hummingbird-performance) wp eval '\Hummingbird\Core\Utils::get_module("page_cache")->toggle_service(true);' ;;
    esac
}

clean() { # leftovers a plugin keeps after deactivation
    wp plugin deactivate "$1" --skip-themes >/dev/null || true
    web sh -c 'rm -rf wp-content/cache wp-content/wphb-cache wp-content/litespeed wp-content/.litespeed_conf.dat wp-content/wpo-cache wp-content/advanced-cache.php wp-content/wp-cache-config.php wp-content/w3tc-config wp-content/object-cache.php wp-content/db.php'
    web sed -i '/WP_CACHE\b/d;/WPCACHEHOME/d' wp-config.php
    web cp .htaccess.e2e .htaccess
    [[ "$1" != litespeed-cache ]] || litespeed stop litespeed >/dev/null 2>&1
    forget
}

wp plugin install "/dist/yoolab-maintenance-mode-for-yootheme-pro-wordpress-${VERSION:-0.0.0-dev}.zip" --force --activate >/dev/null
page="$(wp post list --post_type=page --title='We are back soon' --post_status=private --field=ID --format=ids)"
[[ -n "$page" ]] || { echo "caches: run tests/e2e/wordpress.sh first" >&2; exit 2; }
web cp .htaccess .htaccess.e2e
trap 'web cp .htaccess.e2e .htaccess; rm -rf "$jar"' EXIT

for plugin in "${plugins[@]}"; do
    via=()
    if [[ "$plugin" == litespeed-cache ]]; then
        litespeed up -d --wait litespeed >/dev/null 2>&1
        via=(--connect-to localhost:8860:localhost:8865)
    fi
    wp plugin is-installed "$plugin" || wp plugin install "$plugin" >/dev/null
    save "{\"enabled\":false,\"page\":$page}"
    title 'Secret one'
    wp plugin activate "$plugin" >/dev/null
    enable "$plugin" >/dev/null || true
    forget
    # OpenLiteSpeed reads .htaccess, where the plugin switches the cache on, only when it starts.
    [[ "$plugin" != litespeed-cache ]] || litespeed restart litespeed >/dev/null 2>&1
    echo "== $plugin $(wp plugin get "$plugin" --field=version --skip-plugins)"

    visit /hello-world/ >/dev/null; sleep 1; visit /hello-world/ >/dev/null
    title 'Secret two'
    if [[ "$(visit /hello-world/)" != *'Secret one'* ]]; then
        result 0 "the cache serves a stored page (otherwise nothing below proves anything)"
        clean "$plugin"
        continue
    fi
    result 1 "the cache serves a stored page"
    # W3 Total Cache keeps answering with a page it stored less than 30 seconds ago, purged or not.
    [[ "$plugin" != w3-total-cache ]] || sleep 31

    save "{\"enabled\":true,\"mode\":\"maintenance\",\"page\":$page}"
    expect "closed: the stored page is gone" /hello-world/ 503 'MM-E2E builder page'
    save "{\"enabled\":true,\"mode\":\"coming_soon\",\"page\":$page}"
    expect "coming soon, first visit" /hello-world/ 200 'MM-E2E builder page'
    expect "an administrator still sees the real page" /hello-world/ 200 'Secret two' -b "$jar/admin"
    expect "coming soon after the administrator's visit" /hello-world/ 200 'MM-E2E builder page'
    save "{\"enabled\":false,\"page\":$page}"
    expect "reopened: the maintenance page was not stored" /hello-world/ 200 'Secret two'

    # Reactivating the plugin with the mode on closes the site without a save.
    save "{\"enabled\":true,\"mode\":\"maintenance\",\"page\":$page}"
    wp plugin deactivate yoolab-maintenance-mode-for-yootheme-pro >/dev/null
    visit /hello-world/ >/dev/null; sleep 1; visit /hello-world/ >/dev/null
    nonce="$(curl -s -b "$jar/admin" "$base/wp-admin/plugins.php" | grep -oE 'action=activate&amp;plugin=yoolab-maintenance-mode[^"]*' | head -1 | sed 's/&amp;/\&/g')"
    curl -s -o /dev/null -b "$jar/admin" "$base/wp-admin/plugins.php?$nonce"
    [[ "$plugin" != w3-total-cache ]] || sleep 31
    expect "reactivated with the mode on: closed" /hello-world/ 503 'MM-E2E builder page'

    # So does bringing back the chosen page (the site is open while it is missing).
    page_status draft
    visit /hello-world/ >/dev/null; sleep 1; visit /hello-world/ >/dev/null
    expect "chosen page missing: open" /hello-world/ 200 'Secret two'
    [[ "$plugin" != w3-total-cache ]] || sleep 31
    page_status private
    expect "chosen page brought back: closed" /hello-world/ 503 'MM-E2E builder page'
    save "{\"enabled\":false,\"page\":$page}"
    clean "$plugin"
done

via=()
title 'Hello world!'
save null
echo "e2e caches: $pass passed, $fail failed"
((fail == 0))
