#!/usr/bin/env bash
# For a load test, which compares one site with the plugin off and on (the --off and --on commands of the load test):
#   off   the plugin is switched off, the site is open
#   on    the plugin is on, the site is open: what every visitor of an open site pays for the plugin
#   soon  the plugin is on and the site is closed as "coming soon" with the lab's page: an answer 200, which a load test
#         accepts (maintenance mode answers 503)
# On a site without the plugin it says so and ends with 2: the load test would compare a page with itself.
#
# Usage: tests/e2e/switch.sh <wordpress|joomla|joomla54|wordpress-php86|joomla-php85> <off|on|soon>
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
site="${1:-}" to="${2:-}"
[[ -n "$site" && -n "${base[$site]:-}" && "$to" =~ ^(off|on|soon)$ ]] || { sed -n '2,9p' "$0" | sed 's/^# \{0,1\}//' >&2; exit 2; }
switch "$site" "$([[ $to == off ]] && echo off || echo on)"
if [[ "$to" == soon ]]; then
    [[ -n "$(page_id "$site")" ]] || seed "$site"
    settings="{\"mode\":\"coming_soon\",\"page\":$(page_id "$site")}"
else
    settings='{}'
fi
if [[ "$site" == wordpress* ]]; then
    configure "$site" "$(jq -c --argjson on "$([[ $to == soon ]] && echo true || echo false)" '{enabled: $on} + .' <<<"$settings")"
else
    configure "$site" "$settings"
    # Joomla's own switch is in configuration.php: PHP sees the change within two seconds.
    compose exec -T -u www-data "$site" php cli/joomla.php "site:$([[ $to == soon ]] && echo down || echo up)" -n >/dev/null
    sleep 3
fi
echo "$site: the plugin is $([[ $to == off ]] && echo off || echo on), the site is $([[ $to == soon ]] && echo "closed as coming soon" || echo open)"
