# End-to-end checks

Run against real WordPress and Joomla sites with YOOtheme Pro, so they run locally only (YOOtheme Pro is
commercial and never enters this repository or CI).

```bash
tests/e2e/lab/setup.sh                       # WordPress :8580, Joomla 6 :8590, Joomla 5.4 / PHP 8.3 :8591
bin/build.sh all 0.0.0-dev
tests/e2e/wordpress.sh                       # every door, both modes, bypass, developer filter, fail open
tests/e2e/joomla.sh                          # Joomla 6
tests/e2e/joomla.sh joomla54 8591 joomla54   # Joomla 5.4
docker compose -f tests/e2e/lab/docker-compose.yml down -v   # remove the lab
```

`setup.sh` needs `../yootheme/yootheme_{wp,j}_<version>.zip` next to the repository (default 5.0.60).
The scripts write the settings straight into YOOtheme's theme config, since the customizer panel does not
exist yet.

Gaps: fresh sites without real content, no HTTPS, no page cache, no WooCommerce (the `wc-api` check only
proves the request is not replaced), the Joomla developer event is unit-tested only.
