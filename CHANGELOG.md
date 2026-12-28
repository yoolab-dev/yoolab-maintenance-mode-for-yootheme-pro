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
