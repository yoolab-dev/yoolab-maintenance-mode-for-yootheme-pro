# Yoolab Maintenance Mode for YOOtheme Pro

Shows visitors a maintenance or coming-soon page designed in the YOOtheme Pro builder, on WordPress and
Joomla, while people with permission keep seeing the real site. Open source (MIT).

**Website:** [yoolab.dev/plugins/maintenance-mode](https://yoolab.dev/plugins/maintenance-mode/) · **Guide:** [yoolab.dev/docs/maintenance-mode](https://yoolab.dev/docs/maintenance-mode/)

**Status:** 0.2.1. Tested with YOOtheme Pro 5.0.60 on WordPress 7.2, Joomla 6.2.2 and Joomla 5.4.12.

YOOtheme and YOOtheme Pro are trademarks of YOOtheme GmbH. This project is not affiliated with them;
it only uses YOOtheme Pro's public extension points and ships no YOOtheme code.

Changes: [`CHANGELOG.md`](CHANGELOG.md).

## Requirements

| | Minimum |
|---|---|
| YOOtheme Pro | 5.0.60 (older 5.0.x have critical security flaws) |
| WordPress | 7.2 |
| Joomla | 5.4.12 or 6.2.2 |
| PHP | 8.4 |

Without YOOtheme Pro active, the plugin does nothing and the site stays open.

## Settings

Everything is set in the YOOtheme customizer: **Settings → Maintenance Mode**.

**Languages:** English, Brazilian Portuguese, Spanish and German, in the language of the signed-in user.

| Setting | What it does |
|---|---|
| Close the site to visitors | WordPress only. On Joomla, use Joomla's own "Site Offline" switch |
| Mode | Maintenance or coming soon (below) |
| Page / Article | What visitors see. Design it with the YOOtheme builder; on WordPress it may stay private, since it is shown only through this mode |
| Expected return | Maintenance only: sent as `Retry-After` (15 minutes to 1 week) |
| Search engines | Coming soon only: let search engines index the home address |
| Show the header and footer | Off by default, together with the `top`, `bottom` and `sidebar` positions, so visitors see no menu, title or link of the closed site |

**Preview:** people with the bypass permission open `/?yoolab_maintenance_preview=1` (link in the panel
and, on WordPress, in the admin bar) to see the page as visitors will, with the mode on or off.

**While the mode is on**, WordPress shows "Maintenance mode on" / "Coming soon mode on" in the admin bar.
Both CMSs warn administrators in the back end when visitors cannot get the chosen page.

### Page caches

A page cache answers visitors before WordPress starts, so a page it stored while the site was open could still be read after
the site closes. The plugin therefore never lets the maintenance page be stored, and empties the cache whenever the site
closes or opens: when changed settings are saved, when the plugin is activated with the mode on, and when the chosen page is
restored.

| Cache | |
|---|---|
| WP Super Cache, W3 Total Cache, WP Fastest Cache, Cache Enabler, WP-Optimize, Breeze, Hummingbird, LiteSpeed Cache (on OpenLiteSpeed) | emptied automatically, tested with the real plugins |
| WP Rocket, FlyingPress | emptied automatically through the call each plugin publishes, not tested with the real plugin |
| Joomla's page cache | never answers while the site is closed |
| Any other cache plugin, your host's cache, a CDN that stores HTML (for example Cloudflare with a "cache everything" rule) | **empty it yourself** after closing the site |

W3 Total Cache may still show a page it stored less than 30 seconds before. After closing the site, open it in a private
browser window to check.

## Two modes

| | Maintenance | Coming soon |
|---|---|---|
| When | the site is live and paused for a short time | the site is not launched yet |
| HTTP status | 503 with `Retry-After` | 200 |
| Search engines | `noindex` | `noindex`, except the home address when the owner allows indexing |

A 503 tells search engines to come back later and keep the site in their index. Kept for weeks it makes
them start dropping pages, which is why a site that is not launched yet uses coming-soon mode instead.

In both modes every front-end address shows the chosen page, and other content cannot be read through
the APIs: REST, `admin-ajax.php` and Joomla's `com_ajax` answer 503 unless the request is on the
allow-list below. Sitemaps, feeds and WooCommerce's `?wc-ajax=` addresses give the page as well, and comments on hidden posts are
refused. The administrator, signing in, `robots.txt` and the favicon are never touched.

**Who sees the real site:** on WordPress, users with the `yoolab_maintenance_bypass` capability (granted to
Administrator and Editor on activation; give it to other roles with any role editor) or `manage_options`.
On Joomla, users allowed "Offline Access" (`core.login.offline`), Joomla's own permission.

**Turning it on:** on WordPress, the plugin's own switch. On Joomla, Joomla's own "Site Offline" switch
(System → Global Configuration); the plugin only replaces the plain offline screen.

**If visitors cannot open the chosen page**, a warning is written to the PHP error log (at most once an hour). On WordPress
(page deleted or a draft) the site stays open rather than showing a blank error. On Joomla visitors get Joomla's own offline
screen when the article or its category is unpublished or not public, when the article is outside its publishing dates, and,
on a site in several languages, when the article is in another language than the visitor's (set its language to "All").

**If the plugin itself fails** (a file lost in an interrupted update, a developer's rule that breaks) while the site is closed,
the site stays closed: visitors get a plain "The site is closed for now." on WordPress and Joomla's own offline screen on
Joomla. The PHP error log says why; installing the plugin again usually repairs it.

## Requests that keep working

| CMS | Request | Why |
|---|---|---|
| WordPress | `admin-ajax.php?action=yootheme`, `?yootheme=…` | YOOtheme's routes: images, the Newsletter element, Bridged Forms. Each route checks its own permissions |
| WordPress | `?wc-api=…`, only while WooCommerce is active | WooCommerce payment notifications: blocking them would lose paid orders |
| Joomla | `index.php?option=com_ajax&p=…`, without `module`, `plugin` or `template` | YOOtheme's routes (same as above) |

Payment gateways that notify through the REST API or `?wc-ajax=` instead of `wc-api` must be added by the site's
developer (for `wc-ajax`: channel `page`, param `wc-ajax`).

### Adding requests (developers)

A rule matches when the request came through `channel` (`page` or `api`) and its `param` is present and
non-empty; `equals` or `prefix` narrow it. Invalid rules are dropped and logged, never widened. On Joomla,
`com_ajax` runs one handler per request (`module` first, then `plugin`, then `template`), and only that one is
compared with the rules.

WordPress:

```php
add_filter('yoolab_maintenance_allow', function (array $rules): array {
    $rules[] = ['channel' => 'api', 'param' => 'rest_route', 'prefix' => '/my-gateway/v1/webhook', 'reason' => 'My gateway'];

    return $rules;
});
```

Joomla, in a system plugin:

```php
public static function getSubscribedEvents(): array
{
    return ['onYoolabMaintenanceAllow' => 'allow'];
}

public function allow(\Joomla\Event\Event $event): void
{
    $rules = $event->getArgument('rules');
    $rules[] = ['channel' => 'api', 'param' => 'plugin', 'equals' => 'mygateway', 'reason' => 'My gateway'];
    $event->setArgument('rules', $rules);
}
```

## Updates

New releases show up where the CMS lists updates. For that, the site asks this repository on GitHub for a small file with
the newest version. GitHub sees the server's IP address, as with any request; on WordPress the site's address is not sent.
The downloaded zip must match the checksum in that file. Versions up to 0.1.1 for WordPress do not look for updates: install
the next one by hand, once. WordPress in a network (multisite): activate the plugin for the network, or the network admin
sees no notice.

## Development

```bash
composer install && npm ci  # npm: axe-core for the suite in the browser, nothing of it is shipped
composer check            # pint, PHPStan (level 10, against WordPress's and Joomla's own code), Pest unit tests
composer mutate           # do the unit tests notice when the core is wrong? (needs Docker, or PHP with pcov)
bin/build.sh all 0.0.0-dev  # zips in dist/
tests/e2e/run.sh          # every suite on the five sites of the local lab, see tests/e2e/README.md
```

The core (`modules/maintenancemode`) holds the decision and has no WordPress, Joomla or YOOtheme calls;
`modules/maintenancemode-wordpress` and `modules/maintenancemode-joomla` apply it.

**Mutation testing.** `composer mutate` changes the core and the update notice one detail at a time (`>` becomes `>=`, a
call is removed) and runs the unit tests against each of some 550 changes. The score is the share the tests noticed: 95 %
today, and a run below the minimum in `tests/mutation/settings` fails. When it falls, a change came without a test that
would notice it going wrong; the run names each change that got through. How to read it, and which ones are known to
stay: [`tests/mutation/README.md`](tests/mutation/README.md). It runs before every push of plugin code, and CI runs it
in its own job.

**Unit tests.** A deprecation, a notice or a warning fails them, on every PHP. CI runs them on PHP 8.4 and, in the job
`newest-php`, on the newest PHP.

**The lab** ([`tests/e2e/`](tests/e2e/README.md), local only: YOOtheme Pro is commercial). `wordpress`, `joomla` (6.2) and
`joomla54` (5.4) run PHP 8.4, the plugin's minimum; `wordpress-php86` and `joomla-php85` run the newest PHP that each CMS
has an image for, set to report everything. The suites fail when PHP logs anything that names the plugin: on the last two
that includes deprecations and notices. The test with eight real page-cache plugins runs on the first WordPress only, the
upgrade test on the first three sites.

**Keyboard and screen reader.** What a visitor meets is the closed site: the page you chose, drawn by the theme.
`tests/e2e/a11y.sh` opens it in Chrome, Firefox and WebKit, on a desktop and on a phone, in both modes: the language,
title, headings and main landmark are those of the page at its own address, Tab reaches the page's own elements and
nothing of the hidden site, the focus shows wherever it shows there, and axe-core finds nothing that it does not find on the page at its own
address (what it finds there is the theme's or the content's, and is printed as a note). It also looks at the short answer
a visitor gets when the plugin itself fails, and at the settings panel in YOOtheme's customizer: names, states, Tab
order. It does not judge YOOtheme's customizer around the panel, nor its colours (the plugin sets none). No screen reader
and no person took part: axe-core finds only what a program can find.

**A void run.** Chrome gives up the requests that still wait for a connection when a network address appears or
disappears on the machine. A run in the browser that lost a request to the lab this way proves nothing: `run.sh` shows its
lines marked `void|` and runs it again, three times at most. No other failure is repeated.

**Three browsers.** `BROWSER=firefox` and `BROWSER=webkit` need `PLAYWRIGHT_CLI` set to a program that drives that
browser with playwright-cli's commands.

## Licence

MIT, see [`LICENSE`](LICENSE) and [`NOTICE`](NOTICE).
