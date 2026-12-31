# End-to-end checks

Run against real WordPress and Joomla sites with YOOtheme Pro, so they run locally only (YOOtheme Pro is
commercial and never enters this repository or CI).

```bash
tests/e2e/lab/setup.sh                       # WordPress :8860, Joomla 6 :8861, Joomla 5.4 :8862
tests/e2e/run.sh                             # builds the zips, then all but the upgrade test, the three sites at the same time
# or one by one, after bin/build.sh all 0.0.0-dev:
tests/e2e/wordpress.sh                       # every door, both modes, bypass, developer filter, fail open
tests/e2e/caches.sh                          # eight real page-cache plugins, after wordpress.sh
tests/e2e/joomla.sh                          # Joomla 6
tests/e2e/joomla.sh joomla54 8862 joomla54   # Joomla 5.4
tests/e2e/faults.sh                          # breaks the plugin on purpose: a closed site stays closed
tests/e2e/upgrade.sh                         # published release -> this one -> a later one; refused one patch below each minimum
docker compose -f tests/e2e/lab/docker-compose.yml --profile litespeed down -v   # remove the lab
```

`setup.sh` needs `../yootheme/yootheme_{wp,j}_<version>.zip` next to the repository (default 5.0.60).
The scripts write the settings straight into YOOtheme's theme config. The WordPress script installs
WooCommerce from wordpress.org for the `wc-api` checks and leaves it switched off.

`caches.sh` installs the current free version of each cache plugin from wordpress.org, one at a time, saves the settings
through YOOtheme's own request and removes the plugin's files again. For LiteSpeed Cache it also starts OpenLiteSpeed (:8865) on the same files and database,
because that plugin stores pages only on a LiteSpeed server.

Gaps: fresh sites without real content, no HTTPS, no WP Rocket or FlyingPress, OpenLiteSpeed instead of LiteSpeed Enterprise, no CDN, no multisite, no real
payment gateway, the Joomla developer event is unit-tested only.
