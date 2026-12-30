# Changelog

All notable changes to this project are documented here. Versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Changed

- **Author:** Yoolab (https://yoolab.dev, hello@yoolab.dev) in the plugin headers and the licence. Nothing changes on your site.

## [0.1.1] - 2026-12-29

### Security

Everyone who uses 0.1.0 should update. While the site was closed, some addresses still answered visitors with parts of the
real site. Drafts, private posts and the administrator were never open.

- **WordPress with WooCommerce before 9.9: any page could be read** by adding a certain parameter to its address. The same
  was possible with any other plugin that treats page addresses as AJAX requests.
- **WordPress with WooCommerce, any version: product data could be read** (price, description and image of product
  variations), and the cart answered, through the shop's own AJAX address (`?wc-ajax=`).
- **WordPress with All in One SEO or The SEO Framework: their sitemaps stayed readable** and list the address of every
  published page. Other plugins that answer an address themselves could do the same.
- **WordPress: a comment sent straight to a hidden post was accepted**, and the answer named that post's address. Pingbacks and
  trackbacks of a hidden post could be read through `xmlrpc.php`.
- **WordPress: REST answers that a cache plugin keeps** are now refused too, like all others.
- **Joomla: the address of a hidden menu item showed that item's heading and description** around the maintenance article, and
  the article linked to the previous and next article.

### Fixed

- Joomla: an address with a page number (`?start=1`) gave an error page with status 404 instead of the maintenance article.

### Changed

- WooCommerce's `?wc-ajax=` addresses are closed like every other. If a payment provider needs one while the site is closed,
  add a rule (README, "Adding requests").

WordPress: 0.1.0 does not look for updates, so download the new zip, upload it under *Plugins → Add Plugin → Upload Plugin* and
choose to replace the current version. Joomla: *System → Update → Extensions*. Your page and settings stay as they are. If a CDN
or your host stores pages, empty that cache too.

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
  tested with WP Super Cache, W3 Total Cache, WP Fastest Cache, Cache Enabler, WP-Optimize, Breeze, Hummingbird
  and LiteSpeed Cache. WP Rocket and FlyingPress are emptied through the call each plugin publishes. Empty any other
  cache, or a CDN that stores HTML, yourself.
- Notices: admin bar status on WordPress; a back-end warning on both CMSs when the chosen page is missing.
