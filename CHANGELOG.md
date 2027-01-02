# Changelog

All notable changes to this project are documented here. Versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- **Brazilian Portuguese, Spanish and German.** On a site whose administrator uses one of them, *Settings → Maintenance
  Mode* in the customizer, the admin bar and the notices (WordPress), and the warnings and the installer's messages
  (Joomla) are now in that language. Other regions, such as European Portuguese, Mexican Spanish, Austrian or formal
  German, get the same texts; only Joomla's own list of plugins and its installer need the exact language. Other
  languages stay in English, and so does the log.
- **The short message "The site is closed for now."**, which programs and visitors get where your page cannot be shown, is in
  the language of the site for the same three languages. Your own page is never translated.

## [0.2.1] - 2026-12-31

### Changed

- **WordPress 7.2 or newer is now required**, the latest version today (it was 6.7). A site on an older WordPress keeps the
  version it has and gets no more updates of this plugin, security fixes included, until it updates WordPress. WordPress
  does not install this version on an older one, and says which version the site runs and which one is needed. Joomla
  stays as it was: 5.4.12 on Joomla 5 and 6.2.2 on Joomla 6. PHP 8.4 stays.
- **The update is no longer offered to a site on Joomla 6.0 or 6.1**, lines Joomla no longer maintains; such a site was
  offered it and then refused by the installer. The update file now names Joomla 5.4 and Joomla 6.2 or newer only. The
  installer is as before: it asks for the latest patch of the site's own Joomla line and says which version the site runs
  and which one it needs. A site on 6.0 or 6.1 keeps the plugin it has and gets no more updates, security fixes included,
  until it updates Joomla.
- The code is now checked against WordPress's and Joomla's own code, on both Joomla lines, and for functions they have
  deprecated; it was checked against signatures written by hand. Where a CMS promises less than those signatures did, the
  code now checks what it gets. Nothing changes on your site.
- Development: the unit tests are now tested themselves. `composer mutate` puts some 550 small faults into the core (who is let
  through, which answer a mode gives, what happens when settings are missing or damaged) and the update notice, one at a
  time, and fails when the tests notice fewer than 95 % of them. Nothing changes on your site.
- Development: a deprecation or a notice now fails the unit tests on every PHP. The test lab has two more sites, a
  WordPress on PHP 8.6 and a Joomla on PHP 8.5, where every suite fails when PHP reports anything about the plugin. The
  upgrade test proves on real sites that a site one patch below the minimum is refused. The lab's images get their updates
  like every other dependency. Nothing changes on your site.
- Development: the closed site and the settings are now tested in Chrome, Firefox and WebKit, with the keyboard and with
  axe-core: the page a visitor gets in both modes, with the header and footer hidden and kept, and what a visitor gets
  when the plugin itself fails. Nothing changes on your site.

### Fixed

- **Settings: a screen reader now says the name of each list.** *Mode*, *Page* (*Article* on Joomla) and *Expected return*
  were announced as "combo box" only: YOOtheme's customizer gives a list no name of its own. Each one now carries the
  label written above it.

## [0.2.0] - 2026-12-30

**This version needs PHP 8.4 or newer.** On Joomla, look under *System → System Information*; on WordPress, under
*Tools → Site Health → Info → Server*. With PHP 8.3, ask your host to switch the site to 8.4 first. Until then your site
stays on 0.1.1, which keeps working but gets no more updates, security fixes included.

### Changed

- **WordPress 6.7 or newer is required** (it was 6.4).
- **PHP 8.4 or newer is required** (it was 8.3). Neither CMS installs this version on an older PHP.
- **Author:** Yoolab (https://yoolab.dev, hello@yoolab.dev) in the plugin headers and the licence. Nothing changes on your site.

### Added

- **Notice of new versions on WordPress.** The plugins screen shows new releases, with WordPress's own "update now" and
  automatic updates (off until you turn them on). The downloaded file must match the checksum of the release, or nothing
  is installed. Versions up to 0.1.1 do not look for updates on WordPress: install this one by hand, once. Joomla already
  shows new releases under *System → Update → Extensions*.
- Each release comes with a list of what is inside it (SBOM, CycloneDX format).

### Fixed

- **A fault never opens a closed site.** After an interrupted update, or when another plugin's rule fails, visitors now get a
  plain "The site is closed for now." (WordPress) or Joomla's own offline screen instead of an error page or the real site.
  People with permission go on as usual, administrators of WordPress see a notice, and the PHP error log names the reason.
  Running out of memory or time cannot be caught this way.
- WordPress: when one page-cache plugin fails to empty its cache, the others are emptied all the same.
- **Joomla: visitors got an error page instead of the offline screen** when the chosen article was outside its publishing dates,
  when its category was unpublished or not public, or, on a site in several languages, when it was in another language. They
  now get Joomla's own offline screen, and administrators see a warning that says why.
- **WordPress networks (multisite):** activated for the whole network, only the main site's editors could see the closed site.
  Now the editors of every site can, sites made later included, and uninstalling cleans every site.
- **Joomla shows when an update fixes a vulnerability**, also to a site that skipped the release with the fix.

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
