# Changelog

All notable changes to this project are documented here. Versions follow [Semantic Versioning](https://semver.org/).

## [0.1.0] - 2026-12-28

First release, for WordPress and Joomla. Tested with YOOtheme Pro 5.0.60 on WordPress 7.2, Joomla 6.2.2 and Joomla 5.4.12
(PHP 8.3).

### Added

- Maintenance mode: visitors get a page designed in the YOOtheme builder at every address, with HTTP 503,
  `Retry-After` and `noindex`; people with the bypass permission see the real site.
- Coming-soon mode: the same page with HTTP 200; only the home address may be indexed, and only when the
  owner allows it.
- REST, `admin-ajax.php` and Joomla's `com_ajax` answer 503 while the site is closed. Requests that must keep
  working pass: YOOtheme's own routes (they also carry the Newsletter element and Bridged Forms) and WooCommerce
  payment notifications through `wc-api`. Developers can add more through the `yoolab_maintenance_allow` filter
  (WordPress) or the `onYoolabMaintenanceAllow` event (Joomla).
- Settings panel in the customizer (Settings → Maintenance Mode): switch (WordPress), mode, page, expected
  return, home indexing for coming soon, header and footer. Header, footer and the `top`, `bottom` and `sidebar`
  positions are hidden by default, so no menu, title or link of the closed site shows.
- Preview at `?yoolab_maintenance_preview=1` for people with the bypass permission, with the mode on or off.
- Page caches: the served page is never stored. On WordPress the cache is emptied whenever the site closes or opens;
  tested with WP Super Cache, W3 Total Cache, WP Fastest Cache, Cache Enabler, WP-Optimize, Breeze and Hummingbird.
  LiteSpeed Cache, WP Rocket and FlyingPress are emptied through the call each plugin publishes. Empty any other cache,
  or a CDN that stores HTML, yourself.
- Notices: admin bar status on WordPress; a back-end warning on both CMSs when the chosen page is missing.
