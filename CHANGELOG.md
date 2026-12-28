# Changelog

All notable changes to this project are documented here. Versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- Maintenance mode: visitors get a page designed in the YOOtheme builder at every address, with HTTP 503,
  `Retry-After` and `noindex`; people with the bypass permission see the real site.
- Coming-soon mode: the same page with HTTP 200; only the home address may be indexed, and only when the
  owner allows it.
- Requests that must keep working while the site is closed (YOOtheme's own routes, which also carry the
  Newsletter element and Bridged Forms; WooCommerce payment notifications through `wc-api`) pass; every
  other API request gets 503. Developers can add more through the `yoolab_maintenance_allow` filter
  (WordPress) or the `onYoolabMaintenanceAllow` event (Joomla).
- Settings panel in the customizer (Settings → Maintenance Mode): switch (WordPress), mode, page, expected
  return, home indexing for coming soon, header and footer (hidden by default).
- Preview at `?yoolab_maintenance_preview=1` for people with the bypass permission, with the mode on or off.
- Page caches: the served page is never cached; on WordPress, changed settings empty the cache of LiteSpeed
  Cache, WP Rocket, W3 Total Cache, WP Super Cache and FlyingPress.
- Notices: admin bar status on WordPress; a back-end warning on both CMSs when the chosen page is missing.

### Fixed

- WordPress: a visitor could open any page of the closed site by adding an empty or unused parameter to its
  address (`?robots=`, `?favicon=`, `?rest_route=`, `?yootheme=0`, `?wc-api=1`), or read the sitemap with
  `?robots=1`. Such an address now shows the maintenance page, `robots.txt` and favicon requests get only
  that, and `wc-api` passes only while WooCommerce is active. If you closed a site with a development build,
  update: hidden pages may have been visible.
- With the header and footer hidden, the `top`, `bottom` and `sidebar` positions are hidden too: a list of recent posts
  there showed titles and links of the closed site.
- Joomla: `com_ajax` requests that name a module, plugin or template no longer pass by adding a `p` value.
