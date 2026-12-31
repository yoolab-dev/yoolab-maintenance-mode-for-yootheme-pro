# shellcheck shell=bash disable=SC2034,SC2016
# Shared by the suites. Start the lab first: tests/e2e/lab/setup.sh
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
root="$(cd "$here/../.." && pwd)"
slug=yoolab-maintenance-mode-for-yootheme-pro
lab=maintenancemode-hardening-lab
declare -A base=([wordpress]=http://localhost:8860 [joomla]=http://localhost:8861 [joomla54]=http://localhost:8862)
declare -A database=([wordpress]=wordpress [joomla]=joomla6 [joomla54]=joomla54)
failed=0
passed=0

compose() { "$here/lab/compose.sh" "$@"; }
wp() { docker exec -i "$lab-wp-cli-1" php -d memory_limit=512M /usr/local/bin/wp "$@" 2>/dev/null; } # stays on: a new container per command takes a second
prefix() { if [[ "$1" == wordpress ]]; then echo wp_; else compose exec -T "$1" php -r 'include "configuration.php"; echo (new JConfig)->dbprefix;'; fi; }
sql() { compose exec -T db mariadb -uroot -plab-local "${database[$1]}" -N <<<"${2//#__/$(prefix "$1")}"; } # <site> <statement>; #__ is the site's prefix
check() { # <name> <command...>: one line per check
    local name="$1"
    shift
    if "$@"; then passed=$((passed + 1)); else echo "FAIL $name"; failed=1; fi
}
has() { [[ "$1" == *"$2"* ]]; }
lacks() { [[ "$1" != *"$2"* ]]; }
finish() { echo "$1: $passed passed, $([[ $failed == 0 ]] && echo "none failed" || echo "with failures")"; exit "$failed"; }
install_zip() { # <site> <zip on this machine>, through the CMS's own installer; $said is what the installer answered
    local status=0
    said=
    if [[ "$1" == wordpress ]]; then
        compose cp "$2" wordpress:/var/www/html/plugin-test.zip >/dev/null 2>&1
        said="$(docker exec -i "$lab-wp-cli-1" php -d memory_limit=512M /usr/local/bin/wp plugin install /var/www/html/plugin-test.zip --force --activate 2>&1)" || status=$?
        compose exec -T wordpress rm -f plugin-test.zip
    else
        compose cp "$2" "$1:/var/www/html/tmp/plugin.zip" >/dev/null 2>&1
        compose exec -T "$1" chown -R www-data: tmp
        said="$(compose exec -T -u www-data "$1" php cli/joomla.php extension:install --path=tmp/plugin.zip -n 2>&1)" || status=$?
    fi
    return "$status"
}
switch() { # <site> <on|off>; Joomla in the database, because 5.4 has no extension:enable command
    if [[ "$1" == wordpress ]]; then
        wp plugin "$([[ $2 == on ]] && echo activate || echo deactivate)" "$slug" >/dev/null || true
    else
        sql "$1" "UPDATE #__extensions SET enabled = $([[ $2 == on ]] && echo 1 || echo 0) WHERE element = 'maintenancemode' AND folder = 'system'"
        compose exec -T "$1" sh -c 'rm -rf cache/com_plugins administrator/cache/com_plugins'
    fi
}
log_mark() { # <site>: writes a line of its own into the site's log, and prints it
    local line="e2e-$EPOCHSECONDS-$RANDOM$RANDOM$RANDOM"
    # shellcheck disable=SC2016 # sh expands it
    docker exec "$lab-$1-1" sh -c 'echo "$1" >/proc/1/fd/2' sh "$line"
    echo "$line"
}
log_since() { # <site> <that line>: what the web server and PHP logged after it. Docker collects the output with a delay: a second line, written now, shows that nothing is missing
    local end from="${2#e2e-}" text
    end="$(log_mark "$1")"
    for _ in $(seq 200); do
        if text="$(docker logs --since "${from%%-*}" "$lab-$1-1" 2>&1 | awk -v from="$2" -v to="$end" \
            'index($0, to) { end = 1 } start && !end { print } index($0, from) { start = 1 } END { exit !(start && end) }')"; then
            echo "$text"
            [[ "$1" != wordpress ]] || docker exec "$lab-wordpress-1" sh -c 'cat wp-content/debug.log 2>/dev/null || true' # a file of its own: empty it first
            return
        fi
        sleep 0.05
    done
    echo "FAIL $1: the log does not show the lines written into it" >&2
    return 1
}
look_at_files() { # <site> <always|usual>: PHP looks at changed files every 2 s; a script that changes them all the time lets it look at every request.
    # Everything else runs with that default, as real sites do: it counts in the load test and in an update.
    # shellcheck disable=SC2016 # sh expands it
    docker exec "$lab-$1-1" sh -c '
        old="$(cat /proc/1/task/1/children)" ini=/usr/local/etc/php/conf.d/zz-e2e.ini
        if [ "$1" = always ]; then echo opcache.revalidate_freq=0 >"$ini"; else rm -f "$ini"; fi
        apache2ctl graceful 2>/dev/null
        for process in $old; do # done when the last process with the old setting is gone
            n=0
            while [ -d "/proc/$process" ] && [ "$n" -lt 200 ]; do n=$((n + 1)); sleep 0.05; done
        done' sh "$2"
}
side_by_side() { # <script> <sites...>: one job per site, each with its own container, database and browser; the output comes site by site
    local script="$1" out site status=0
    local -A jobs=()
    shift
    out="$(mktemp -d)"
    # Cut off: stops every process of each job, then waits until the site is cleaned up.
    trap 'kill -- "${jobs[@]/#/-}" 2>/dev/null; while kill -0 -- "${jobs[@]/#/-}" 2>/dev/null; do sleep 0.2; done; exit 1' INT TERM
    for site in "$@"; do
        setsid "$script" "$site" </dev/null >"$out/$site" 2>&1 &
        jobs[$site]=$!
    done
    for site in "$@"; do
        wait "${jobs[$site]}" || status=1
        cat "$out/$site"
    done
    rm -rf "${out:?}"
    return "$status"
}

layout='<!-- {"type":"layout","children":[{"type":"section","children":[{"type":"row","children":[{"type":"column","children":[{"type":"headline","props":{"content":"MM closed page"}}]}]}]}]} -->'
page_id() { # <site>
    if [[ "$1" == wordpress ]]; then sql "$1" "SELECT ID FROM #__posts WHERE post_name = 'mm-closed' AND post_type = 'page' LIMIT 1"; else sql "$1" "SELECT id FROM #__content WHERE alias = 'mm-closed' LIMIT 1"; fi
}
seed() { # <site>: the closed page, a hidden page that says MM-SECRET
    local name text
    for name in mm-closed mm-secret; do
        text="$layout"
        [[ "$name" == mm-closed ]] || text='<p>MM-SECRET text</p>'
        if [[ "$1" == wordpress ]]; then
            sql "$1" "DELETE FROM #__posts WHERE post_name = '$name'"
            wp post create --post_type=page --post_status=publish --post_title="$name" --post_name="$name" --post_content="$text" >/dev/null
        else
            sql "$1" "DELETE FROM #__content WHERE alias = '$name';
                INSERT INTO #__content (title, alias, introtext, \`fulltext\`, state, catid, created, created_by, modified, publish_up, access, language, attribs, metadata, metakey, metadesc, images, urls, version)
                VALUES ('$name', '$name', '$text', '', 1, 2, NOW(), (SELECT MIN(id) FROM #__users), NOW(), NOW(), 1, '*', '{}', '{}', '', '', '{}', '{}', 1)"
        fi
    done
}
configure() { # <site> <settings as JSON>: written where YOOtheme keeps them
    if [[ "$1" == wordpress ]]; then
        # shellcheck disable=SC2016 # PHP code
        wp eval '$c = json_decode((string) get_theme_mod("config", "{}"), true) ?: []; $c["yoolab_maintenance"] = json_decode(base64_decode("'"$(base64 -w0 <<<"$2")"'"), true); set_theme_mod("config", json_encode($c));' >/dev/null
    else
        # shellcheck disable=SC2016 # PHP code
        compose exec -T "$1" php -r 'include "configuration.php"; $j = new JConfig; $db = new mysqli($j->host, $j->user, $j->password, $j->db); $t = $j->dbprefix . "template_styles";
            $row = $db->query("SELECT id, params FROM $t WHERE template = \"yootheme\" AND client_id = 0 AND home = \"1\" LIMIT 1")->fetch_assoc();
            $params = json_decode($row["params"], true) ?: []; $config = json_decode($params["config"] ?? "{}", true) ?: [];
            $config["yoolab_maintenance"] = json_decode($argv[1], true); $params["config"] = json_encode($config); $json = json_encode($params);
            $s = $db->prepare("UPDATE $t SET params = ? WHERE id = ?"); $s->bind_param("si", $json, $row["id"]); $s->execute();' "$2"
    fi
}
closed() { # <site> <on|off>: the switch: ours on WordPress, Joomla's own there. That one is in configuration.php, so PHP sees it at once only after look_at_files
    if [[ "$1" == wordpress ]]; then
        configure "$1" "{\"enabled\":$([[ $2 == on ]] && echo true || echo false),\"mode\":\"maintenance\",\"page\":$(page_id "$1"),\"retry_after\":1800}"
    else
        configure "$1" "{\"mode\":\"maintenance\",\"page\":$(page_id "$1"),\"retry_after\":1800}"
        compose exec -T -u www-data "$1" php cli/joomla.php "site:$([[ $2 == on ]] && echo down || echo up)" -n >/dev/null
    fi
}
declare -A jar=()
signin() { # <site>: the administrator's cookies, front end and back end
    local file form
    file="$(mktemp)"
    if [[ "$1" == wordpress ]]; then
        curl -s -o /dev/null -c "$file" -b "wordpress_test_cookie=WP%20Cookie%20check" --data-urlencode log=admin --data-urlencode pwd=yootheme-local-123 -d testcookie=1 "${base[$1]}/wp-login.php"
    else
        form="$(curl -sL -c "$file" "${base[$1]}/index.php?option=com_users&view=login" | grep -oE 'name="[0-9a-f]{32}"' | head -1 | cut -d'"' -f2)"
        curl -sL -o /dev/null -c "$file" -b "$file" --data-urlencode username=admin --data-urlencode password=yootheme-local-123 -d "option=com_users&task=user.login&$form=1" "${base[$1]}/index.php"
    fi
    jar[$1]="$file"
}
get() { curl -s -g -i "$@" | tr -d '\0'; } # headers and body
status() { head -1 <<<"$1" | awk '{ print $2 }'; }
