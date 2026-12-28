# Yoolab Maintenance Mode for YOOtheme Pro

Shows visitors a maintenance or coming-soon page designed in the YOOtheme Pro builder, on WordPress and
Joomla, while people with permission keep seeing the real site. Open source (MIT).

**Status:** in development, not released yet. The settings panel in the customizer is not built yet.

YOOtheme and YOOtheme Pro are trademarks of YOOtheme GmbH. This project is not affiliated with them;
it only uses YOOtheme Pro's public extension points and ships no YOOtheme code.

Changes: [`CHANGELOG.md`](CHANGELOG.md).

## Requirements

| | Minimum |
|---|---|
| YOOtheme Pro | 5.0.60 (older 5.0.x have critical security flaws) |
| WordPress | 6.4 |
| Joomla | 5.4.12 or 6.2.2 |
| PHP | 8.3 |

Without YOOtheme Pro active, the plugin does nothing and the site stays open.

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
allow-list below. The administrator, signing in, `robots.txt` and the favicon are never touched.

**Who sees the real site:** on WordPress, users with the `yoolab_maintenance_bypass` capability (granted to
Administrator and Editor on activation; give it to other roles with any role editor) or `manage_options`.
On Joomla, users allowed "Offline Access" (`core.login.offline`), Joomla's own permission.

**Turning it on:** on WordPress, the plugin's own switch. On Joomla, Joomla's own "Site Offline" switch
(System → Global Configuration); the plugin only replaces the plain offline screen.

**If the chosen page is deleted or unpublished**, the site stays open rather than showing a blank error,
and a warning is written to the PHP error log (at most once an hour).

## Requests that keep working

| CMS | Request | Why |
|---|---|---|
| WordPress | `admin-ajax.php?action=yootheme` | YOOtheme's routes: images, the Newsletter element, Bridged Forms. Each route checks its own permissions |
| WordPress | `?wc-api=…` | WooCommerce payment notifications: blocking them would lose paid orders |
| Joomla | `index.php?option=com_ajax&p=…` | YOOtheme's routes (same as above) |

Payment gateways that notify through the REST API instead of `wc-api` must be added by the site's
developer.

### Adding requests (developers)

A rule matches when the request came through `channel` (`page` or `api`) and its `param` is present and
non-empty; `equals` or `prefix` narrow it. Invalid rules are dropped and logged, never widened.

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

## Development

```bash
composer install
composer check            # pint, PHPStan (PHP 8.3 floor), Pest unit tests
bin/build.sh all 0.0.0-dev  # zips in dist/
```

The core (`modules/maintenancemode`) holds the decision and has no WordPress, Joomla or YOOtheme calls;
`modules/maintenancemode-wordpress` and `modules/maintenancemode-joomla` apply it.

## Licence

MIT, see [`LICENSE`](LICENSE) and [`NOTICE`](NOTICE).
