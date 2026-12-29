# Security policy

Please report vulnerabilities **privately**, never in a public issue.

- Use the repository's private vulnerability reporting: "Security" tab, then "Report a vulnerability".
- No GitHub account? Write to security@yoolab.dev.
- Include the affected version, the CMS (WordPress / Joomla), the YOOtheme Pro version, and the
  steps to reproduce.

You will get an acknowledgement within 7 days. Fixes are released as patch versions and credited
unless you ask otherwise.

## Supported versions

Only the latest release gets security fixes. Update before you report, if you can.

## Scope notes

- **What the plugin promises:** while the mode is on, a visitor without the bypass sees only the chosen
  page. A way to read other content (a front-end address, REST, `admin-ajax.php`, `wc-ajax`, `com_ajax`) without the
  bypass is in scope.
- **Allowed on purpose:** YOOtheme's own routes (they check their own permissions; a public YOOtheme route
  is YOOtheme's scope), WooCommerce `wc-api` notifications while WooCommerce is active, and whatever a site's
  developer adds through the documented filter/event. On `xmlrpc.php` the methods that ask for no password about
  posts are switched off; the others require credentials. `wp-admin/admin-post.php` belongs to the administrator and is not handled:
  what another plugin offers visitors there stays reachable.
- **Bypass:** WordPress capability `yoolab_maintenance_bypass` or `manage_options`; Joomla `core.login.offline`.
- **Preview:** `?yoolab_maintenance_preview=1` shows the chosen page only to people who already have the
  bypass (they can see the real site anyway); for everyone else the parameter is ignored.
- **Fail open:** a missing or unpublished page leaves the site open. That is a design choice (a blank site
  is worse), not a bypass.
- **Data:** the plugin sets no cookies, makes no external requests and logs no user data (only the event
  name and the configured page id).
