# Graphek Cookie Consent – guide for AI agents

This file tells an AI agent how to work **with** this plugin on a WordPress site: block
scripts until consent, add services, react to the visitor's choice, check the result.
Working on the plugin's own code? Read `CONTRIBUTING.md` in the repository instead.

## What the plugin does

- Shows a cookie banner (library vanilla-cookieconsent 3, bundled). The plugin itself
  contacts no other server; templates with an ID add the script of the provider.
- Holds back scripts and iframes of configured **services** until the visitor accepts their
  **category**. Blocking happens in the page output (`type="text/plain"`) and is released in
  the browser, so it works with page caches. PHP never knows the visitor's choice.
- Holds back external stylesheets, preloads and connection hints (`<link>`, `@import` at the
  start of `<style>`) from the hosts of a service in the same way. The site's own stylesheets
  always load, unless you set `data-category` on them. Not covered: `@import` inside CSS files and `url(…)` in CSS.
- Replaces blocked iframes (YouTube, Maps, …) with a placeholder that loads them on demand.
- Sends the choice to Google tags (Google Consent Mode v2) and logs it as proof of consent.

## Rules for agents

1. **Prefer services over editing markup.** Add a service (from a template if one fits);
   the plugin then blocks its scripts, iframes and stylesheets everywhere, lists it in the banner and
   deletes its cookies on rejection (not those a player like YouTube or Vimeo sets on its own
   domain).
2. **Never pre-select optional categories** and never decide consent in PHP or with
   cookies read on the server. Use the JavaScript API in the browser.
3. **Do not delete tracking scripts to "block" them.** Neutralize them with
   `type="text/plain"` and `data-category`, so they still run after consent.
4. **Bump the consent revision** (`--bump-revision`, `bump_revision: true`) after adding a
   service or changing what data is collected, so every visitor is asked again.
5. **Verify** with a scan after every change: no external script or iframe should remain in
   `unblocked`. Items of services in a strictly necessary category are listed under
   `necessary`, not `unblocked`. `resources` lists external stylesheets, fonts, images and
   media that load before consent (`tag`: `stylesheet`, `font`, `image`, `media`,
   `connection`, `other`). Host them locally (fonts above all). If that is not possible and
   the item has a `template` (e.g. `google-fonts`, `adobe-fonts`), add that service, so they
   wait for consent; otherwise name the provider in the privacy policy. `settings_link: false` means the page offers no way to reopen the cookie
   settings: turn on `general.floating_button` or add `[graphek_cookie_settings]` or a link
   to `#cookie-settings` to the footer or menu.
6. Do not change texts that work as they are: empty text fields show translated defaults in
   every language. Multilingual fields are objects keyed by WordPress locale (`de_DE`).

## How to operate the plugin

Abilities and REST need a user with `manage_options`; WP-CLI runs with shell access.
Abilities and WP-CLI check input against the settings schema, reject what the settings page
would not accept and return the warnings the settings page shows as notices.

Partial changes: objects are merged key by key (an empty object changes nothing); lists
replace the stored list, so read the settings first and send the whole list. Entries of
`categories` and `services` are merged with the stored entry of the same `id`.

### Abilities (WordPress 6.9+, MCP)

Discoverable through the Abilities API, e.g. as MCP tools via the MCP Adapter plugin.
Category `graphek-cookie-consent`:

| Ability | Purpose |
|---|---|
| `graphek-cookie-consent/get-guide` | This guide. |
| `graphek-cookie-consent/get-settings` | Stored settings and warnings. |
| `graphek-cookie-consent/get-settings-schema` | JSON Schema of the settings. |
| `graphek-cookie-consent/update-settings` | Merge partial settings (`settings`, `bump_revision`). |
| `graphek-cookie-consent/list-templates` | Service templates and their parameters. |
| `graphek-cookie-consent/add-service` | Add a service (`template`, `service`). |
| `graphek-cookie-consent/update-service` | Change a service (`id`, `changes`). |
| `graphek-cookie-consent/remove-service` | Remove a service (`id`). |
| `graphek-cookie-consent/scan-page` | Blocked, unblocked and necessary items of a page (`url`), plus other external `resources` (stylesheets, fonts, images, media). |

### WP-CLI

Output is JSON. `wp help graphek-cc <command>` shows all options.

```sh
wp graphek-cc guide                     # this guide
wp graphek-cc get [general.consent_mode] # stored settings or one value
wp graphek-cc set layout.dark_mode true  # one value (JSON or string; '"2024"' for a text)
wp graphek-cc set services.0.enabled false # list entries by index
wp graphek-cc update '{"general":{"respect_gpc":true}}'  # merge partial settings
wp graphek-cc schema                    # JSON Schema
wp graphek-cc templates                 # service templates
wp graphek-cc services [--format=json]  # configured services
wp graphek-cc add google-analytics measurement_id=G-ABC123DEF4 --bump-revision
wp graphek-cc add custom --id=chat --category=marketing --data='{"name":"Chat","hosts":["chat.example.com"]}'
wp graphek-cc edit matomo site_id=3 --enabled
wp graphek-cc remove chat
wp graphek-cc bump-revision             # ask every visitor again
wp graphek-cc check                     # warnings; exit 1 if there are any
wp graphek-cc scan /contact/            # exit 1 if external scripts/iframes are unblocked, 2 on error
```

### REST

`GET|POST /wp-json/graphek-cookie-consent/v1/settings` reads and replaces the complete
settings (`{"settings": {...}, "bump_revision": false}`); a POST replaces, it does not merge,
and returns no warnings. Prefer the abilities or WP-CLI.

## Concepts

- **Categories**: default IDs `necessary` (strictly necessary, always on), `analytics`,
  `marketing`, `external` (embedded media). Category IDs appear in `data-category`.
- **Services**: a provider with blocking rules: `hosts` (host and subdomains, optionally with
  a path prefix; `*` in the path stands for any characters except a slash; if several services
  match, the longest host and path applies; services in a strictly necessary category do not
  take part in this), `paths` (script paths on this site), `inline` (text in inline scripts).
  Service IDs appear in `data-service`. Services in a strictly necessary category are listed
  but never blocked.
- **Service code**: `code` is JavaScript without `<script>` tags (an outer `<script>` wrapper
  without attributes is removed). Code starting with an HTML tag, e.g. `<script src>`, is
  rejected (`graphek_cc_invalid_code`, warning `invalid_code`); load external scripts with
  `document.createElement('script')`. The plugin prints it blocked in the footer and it runs
  once the visitor accepts the service; a withdrawal loads the page again without it. Only WP-CLI and
  users with the `unfiltered_html` capability may change it; others get
  `graphek_cc_code_not_allowed`, and the settings page keeps the stored code. Prefer a
  template's parameters where one exists.
- **Templates**: ready-made services, listed with `list-templates` / `wp graphek-cc templates`
  (e.g. `google-analytics`, `google-tag-manager`, `matomo`, `meta-pixel`, `linkedin-insight`,
  `hubspot`, `microsoft-clarity`, `hotjar`, `youtube`, `vimeo`, `google-maps`, `recaptcha`,
  `cloudflare-turnstile`, `hcaptcha`, `friendly-captcha`). Templates with parameters (e.g. `measurement_id`) also
  add the tracking code when the parameters are filled; leave them empty if the theme or
  another plugin already adds the code. `cloudflare-turnstile`, `hcaptcha` and
  `friendly-captcha` suggest the strictly necessary category (listed, never blocked). Parameters marked `loads_code`
  (`tracker_url` of `matomo`, `container_id` of `google-tag-manager`, `hub_id` of
  `hubspot`) decide whose JavaScript runs, so they need the same capability as service code
  (`graphek_cc_code_not_allowed`).
- **Consent log**: `general.consent_log` stores each choice for `general.consent_log_days`.
- **Deleting the plugin** keeps the settings and the log table unless `general.delete_data` is
  on. The dialog on the plugins screen sets it too; WP-CLI, bulk actions and multisite do not
  ask. Only turn it on if the site owner asked for it, the proof of consent is lost for good.
  With WP-CLI use `wp plugin uninstall graphek-cookie-consent --deactivate`:
  `wp plugin delete` skips the uninstall routine and always keeps the data.
- **Consent revision**: raising it invalidates every stored choice.
- **Cookie of the previous banner**: if tags or scripts you cannot change (e.g. a Tag Manager
  container of an agency) read the cookie of a previous CookieConsent v3 banner, turn on
  `general.legacy_cookie`. Each choice is then also written to that cookie, before
  listeners of `cc:onFirstConsent`, `cc:onConsent` and `cc:onChange` registered in or after
  `wp_head` and before external scripts released by the choice run; inline scripts released by
  it (`type="text/plain"`) may still read the previous state.
  - `name` is the cookie name (library default `cc_cookie`), `revision` the value the readers
    expect (library default 0), `categories` maps category IDs to the previous names where they
    differ (an empty name removes an entry). Look all three up in the old configuration or in
    the cookie itself.
  - Those readers only know categories, so a category counts there only if all its services are
    accepted. Tags a container can only switch together should therefore be one service here.
    Several categories with the same previous name count once all of them are accepted.
  - After adding or enabling a service, raise the consent revision. Returning visitors have not
    accepted the new service, so its category no longer counts there, and the banner only asks
    them again for a new revision.
  - Without a current choice the cookie is deleted on this host and its parent domains (path
    `/`), so choices made in the previous banner do not count.
  - The option stays off if `name` equals `general.cookie_name`. After turning it off, a cookie
    already written stays in the browser until it expires and is no longer updated: only turn
    it off once nothing reads the cookie any more.

  ```sh
  wp graphek-cc update '{"general":{"legacy_cookie":{"enabled":true,"revision":1,"categories":{"marketing":"ads"}}}}'
  ```
- **Google Consent Mode**: `general.consent_mode` is `off`, `basic` (Google tags load after
  consent) or `advanced` (they load before consent, cookieless). Each category grants consent
  types (`consent_signals`, e.g. `analytics_storage`); give each type to one category (the
  settings page edits them as one table type → category). A type in several categories is
  granted as soon as one of them is accepted. The settings page only shows
  these settings while a Google tag service is configured; the stored values apply
  regardless.

## Typical tasks

**A tracking script in the theme runs without consent.**
Find a template that matches its host (`list-templates`, field `hosts`) and add it. If none
fits, add a custom service with the host, or mark the tag directly:

```html
<script type="text/plain" data-category="analytics" data-src="https://stats.example.com/t.js"></script>
```

**Add Google Analytics, Tag Manager, Ads, Matomo or the Meta Pixel.**
`add-service` with the template and its parameter. Check the warnings: with Consent Mode on,
the category must grant the template's consent types. Without `category`, a service takes the
template's suggested category if it is of the same kind (optional or strictly necessary),
else the first category of that kind; if there is no optional category,
adding fails (`graphek_cc_no_optional_category`) unless you name a category. A template that
needs consent (any template not suggesting `necessary`) cannot be added to or moved into a
strictly necessary category (`graphek_cc_necessary_category`); custom services can. A stored
assignment of that kind stays as it is (warning `necessary_category`) as long as you omit
`category` when changing the service.

**Run code once a category, service or Consent Mode type is accepted.**
Use the JavaScript API (works before or after the banner script loads):

```js
window.graphekCookieConsent = window.graphekCookieConsent || [];
window.graphekCookieConsent.push( ( consent ) => {
	consent.onAccept( 'analytics', () => { /* load analytics */ } );
	consent.onReject( 'analytics', () => { /* clean up */ } );
	consent.onAccept( { service: 'youtube' }, () => {} );
	consent.onAccept( { consentType: 'ad_storage' }, () => {} );
	consent.onChange( ( state ) => {} );
} );
```

- `onAccept` runs (asynchronously) as soon as the target is accepted, and again after each change
  to accepted. `onReject` runs when the visitor decides against it (also on withdrawal); before
  the first choice neither runs. Both return a function that removes the listener.
- `isAccepted( target )`, `getState()` → `{ decided, categories, services, consentTypes }`,
  `showSettings()`, `isReady()`.
- Events on `window`: `graphek-cc:ready` (detail: API), `graphek-cc:change` (detail: state).
- Consent types exist only while Google Consent Mode is on.
- After every withdrawal the page is loaded again, to stop scripts that already ran. Listeners
  run before that, but asynchronous work they start may be cut off. On the new page `onReject`
  runs again. A page shown again from the back/forward cache or in another tab is loaded again
  as well if the choice was withdrawn in the meantime.
- Cookies listed for a service (path `/`, on the host and all parent domains) are deleted when
  it is rejected and on every page load while it is rejected, unless an accepted service lists
  the same name. JavaScript cannot delete HttpOnly cookies (e.g. `FPID` of a server-side Tag Manager).
- `window.CookieConsent` is the library API; prefer the API above, it stays stable.

**Add a link that opens the cookie settings.**
Shortcode `[graphek_cookie_settings]`, any link ending in `#cookie-settings` (works in menus;
links ending in `#CCM.openWidget` or `#ccm19-cookie-einstellungen` from CCM19 work as well),
or any element with the class `graphek-cc-settings-link`. Sites without such a link can switch
on a floating button instead (`general.floating_button`, side in `general.floating_position`:
`left` or `right`); it is off by default and appears once the visitor has chosen.

**List the cookies in the privacy policy.**
Shortcode `[graphek_cookie_list]` renders a table of the services of each category,
including the consent cookie, followed by the button that opens the cookie settings.
Attributes: `category` (comma-separated IDs), `heading` (`h2`–`h6`, default `h3`),
`settings="no"` hides the button. Texts follow the current language.

**Embedded media.** Iframes of services are blocked automatically and replaced by a
placeholder. Exclude an element from automatic blocking with `data-graphek-cc-ignore`.

**External stylesheets and fonts.** Add a service with their host. To hold back a single
`<link>` or `<style>` with `@import`, set `data-category` (and `data-service`) on it. Visitors
see the fallback fonts of the CSS until they accept, so check the page without consent.

**Run a script only on withdrawal.** `data-category="!analytics"`. Use inline code: the page is
loaded again right after the withdrawal, which can cut off an external script.

**Define categories or services in code** (not stored, not shown on the settings page):

```php
add_filter( 'graphek_cc_settings', function ( array $settings ): array {
	$settings['categories'][] = array(
		'id'    => 'chat',
		'label' => array( 'de_DE' => 'Chat', 'en_US' => 'Chat' ),
	);
	$settings['services'][] = array(
		'id'       => 'chat',
		'enabled'  => true,
		'category' => 'chat',
		'name'     => 'Chat',
		'hosts'    => array( 'chat.example.com' ),
	);

	return $settings;
} );
```

The filter must return the same result on every request (also REST and cron): the consent
log is validated against it. Locales the site does not offer are dropped.

## PHP filters

| Filter | Changes |
|---|---|
| `graphek_cc_settings` | Settings in effect (sanitized, never stored). |
| `graphek_cc_enabled` | Whether banner and blocking run on the request. |
| `graphek_cc_config` | Configuration passed to the library. |
| `graphek_cc_blocking_rules` | Rules for blocking scripts, iframes and external stylesheets. |
| `graphek_cc_process_output` | Whether the page output is processed. |
| `graphek_cc_service_templates` | Service templates. Set `loads_code` on parameters that decide whose JavaScript runs, and `own_domain` on templates whose cookies are set on the domain of the provider (listed, not deleted on the site). |
| `graphek_cc_languages` | Languages the texts are maintained in (default: WPML, Polylang, TranslatePress, Weglot or the site language). |
| `graphek_cc_consent_log_rate_limit` | Consent log requests per client in ten minutes; 0 disables. |
| `graphek_cc_consent_log_client_address` | Client address for the rate limit (reverse proxies). |

## Limits

- Markup loaded later via AJAX/REST is not processed on the server; scripts with
  `type="text/plain"` and `data-category` in it are still released after consent.
- Scripts and iframes that other scripts create in the browser (some map widgets, background
  videos) are not blocked, except for Elementor's video widgets, background videos and video
  lightboxes. Check the network requests.
- In page builder editors (logged-in users) there is no banner and nothing is blocked.
- The banner is excluded from delayed JavaScript in common performance plugins
  (`includes/Frontend/Optimizers.php`). If it still waits for the first interaction, exclude
  `graphek-cookie-consent` there.
- A scan loads the page as an anonymous visitor; a page cache may serve an older version.
  It reads the HTML only: what scripts load later is not seen. The settings page has the
  same check for several pages (tab "Privacy check").
- Settings → Privacy → Policy Guide contains a suggested privacy policy text for the
  consent log.
