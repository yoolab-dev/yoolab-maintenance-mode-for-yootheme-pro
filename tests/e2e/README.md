# End-to-end checks

Run against real WordPress and Joomla sites with YOOtheme Pro, so they run locally only (YOOtheme Pro is
commercial and never enters this repository or CI).

```bash
tests/e2e/lab/setup.sh                       # WordPress :8860, Joomla 6 :8861, Joomla 5.4 :8862; on the newest PHP: WordPress :8863, Joomla 6 :8864
npm ci                                       # axe-core, for the suite in the browser
tests/e2e/run.sh                             # builds the zips, then all but the upgrade test, the five sites at the same time
BROWSER=firefox PLAYWRIGHT_CLI=<a program that drives it> tests/e2e/run.sh   # the suite in the browser only; the same for webkit
# or one by one, after bin/build.sh all 0.0.0-dev:
tests/e2e/wordpress.sh                       # every door, both modes, bypass, developer filter, fail open
tests/e2e/wordpress.sh wordpress-php86       # the same on PHP 8.6
tests/e2e/caches.sh                          # eight real page-cache plugins, after wordpress.sh
tests/e2e/joomla.sh                          # Joomla 6
tests/e2e/joomla.sh joomla54 8862 joomla54   # Joomla 5.4
tests/e2e/joomla.sh joomla-php85 8864 joomla85   # Joomla 6 on PHP 8.5
tests/e2e/a11y.sh wordpress                  # the closed site and the settings in a browser, with the keyboard and axe-core (one site by its name)
tests/e2e/faults.sh                          # breaks the plugin on purpose: a closed site stays closed (all five, or one by its name)
tests/e2e/upgrade.sh                         # published release -> this one -> a later one; refused one patch below each minimum
tests/e2e/switch.sh wordpress off|on|soon    # for a load test: the plugin off, on with the site open, on with the site closed as coming soon (200)
docker compose -f tests/e2e/lab/docker-compose.yml --profile litespeed down -v   # remove the lab
```

**The newest PHP.** Two more sites run the newest PHP of the official images (WordPress on 8.6, Joomla 6 on 8.5), and
their PHP reports everything, deprecations and notices included. `run.sh` and `faults.sh` read each site's log and fail
when PHP said anything about this plugin; what it says about other code is printed as a note. The three other sites keep
their images' shorter list, as real sites do. `caches.sh` runs on the first WordPress only: its subject is eight other
plugins, and the LiteSpeed server has a PHP 8.4 of its own. `upgrade.sh` runs on the first three sites.

**In a browser.** `a11y.sh` is the only suite that needs one (Chrome through playwright-cli; Firefox and WebKit through a
program with the same `open`, `run-code` and `close` commands, named in `PLAYWRIGHT_CLI`). It first opens the chosen page
at its own address while the site is open: that is the measure, and what axe-core finds there is the theme's or the
content's and is only told. Then the closed site, on a desktop and on a phone: in maintenance mode, as coming soon, with
the header and footer kept, and with a page that has no builder layout. Each time the status, `Retry-After` and
`X-Robots-Tag`, the language, title, headings and main landmark of the measure, the walk with the Tab key (the elements of
the page, and nothing of the site while its header and footer are hidden), a focus that shows, and nothing more for
axe-core than in the measure. Then it breaks the plugin while the site is closed: the short answer on WordPress's error
page (three axe-core findings of that page are known and told, a fourth fails), Joomla's own offline screen (told). Last,
"Settings > Maintenance Mode" in YOOtheme's customizer: every control has a name that a screen reader says, shows what is
stored, comes and goes with the mode, and is reached with Tab in its order; axe-core finds nothing in the panel but the
colours of YOOtheme's customizer, which are told. A run in which Chrome dropped requests to the lab (it does when a
network address appears on this machine, as when a lab starts) proves nothing: it is marked `void|` and repeated, three
times at most.

**A load test** compares one site with the plugin off and on; `switch.sh` is what it runs in between. On a site without
the plugin it says so and ends with 2: until now the switch did nothing there without a word, and the test would have
compared a page with itself. Maintenance mode answers 503, which a load test counts as a failure: `soon` closes the site
as coming soon, an answer 200 with the same work behind it.

`setup.sh` needs `../yootheme/yootheme_{wp,j}_<version>.zip` next to the repository (default 5.0.60).
The scripts write the settings straight into YOOtheme's theme config. The WordPress script installs
WooCommerce from wordpress.org for the `wc-api` checks and leaves it switched off.

`caches.sh` installs the current free version of each cache plugin from wordpress.org, one at a time, saves the settings
through YOOtheme's own request and removes the plugin's files again. For LiteSpeed Cache it also starts OpenLiteSpeed (:8865) on the same files and database,
because that plugin stores pages only on a LiteSpeed server.

Gaps: no screen reader and no person judged the pages, axe-core finds only what a program can find; fresh sites without real content, no HTTPS, no WP Rocket or FlyingPress, OpenLiteSpeed instead of LiteSpeed Enterprise, no CDN, no multisite, no real
payment gateway, the Joomla developer event is unit-tested only.
