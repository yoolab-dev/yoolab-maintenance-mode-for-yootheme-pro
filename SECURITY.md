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
- **Fail closed:** a fault in the plugin, or a file of it that is missing or damaged, never opens a closed site. Not covered: the
  plugin switched off, or its main file lost (Joomla: `services/provider.php`). Then WordPress shows the real site, and Joomla
  its own offline screen.
- **Updates:** version, checksum and zip all come from this repository's releases over HTTPS. The checksum catches a
  damaged or swapped file, not a takeover of the repository itself. On WordPress the update file can only name a version:
  the plugin builds the download address, and it always points here.
- **Data:** the plugin sets no cookies and logs no user data (only the event name, the configured page id and what failed). Its
  only outbound request is WordPress's update check.
