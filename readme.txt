=== Graphek Cookie Consent ===
Contributors: graphek
Tags: cookie consent, cookie banner, gdpr, dsgvo, privacy
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.8
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free, lightweight GDPR cookie consent banner on your own server. Blocks scripts until consent, no Pro version, ready for AI agents.

== Description ==

Graphek Cookie Consent adds an accessible, lightweight consent banner to your site and holds back the scripts, videos and maps of the services you add until the visitor agrees. It is built for the consent rules of the GDPR (DSGVO) and the ePrivacy Directive. It is completely free, runs on your own server and can be set up by hand or by your AI agent.

**Free, without a Pro version**

* All features are included. There is no paid version, no subscription, no account and no limit on page views or websites.
* No ads and no upsell notices in your dashboard, and no "powered by" link in the banner.

**Lightweight**

* One script of about 17 KB and one stylesheet of about 6 KB (compressed), without jQuery.
* Built on the proven open source library [CookieConsent](https://github.com/orestbida/cookieconsent) by Orest Bida (MIT).

**Runs on your own server**

* Banner, settings and consent log live on your site. The plugin loads nothing from external servers, sends no data to us or anyone else and does not track anyone.
* Only the services you add yourself, for example Google Analytics or YouTube, load from their providers, by default after consent.

**Made for AI agents**

* Your AI agent can do the setup: check a page for scripts that load without consent, add the matching services, adjust settings and texts and check the result.
* It works through the WordPress Abilities API (WordPress 6.9 and later, as MCP tools with the MCP Adapter plugin) or WP-CLI.
* An integration guide for agents (docs-agents/AGENTS.md) and a JSON Schema of the settings are included. Invalid input is rejected with a clear message, and warnings point out configuration problems.

**Block until consent**

* Scripts and iframes of the services you add are blocked automatically in the HTML of your pages, whether they come from your theme, a page builder or another plugin. Content that other scripts create or load later in the browser is not covered, see the FAQ.
* More than 40 service templates, for example Google Analytics, Google Tag Manager, Matomo, Meta Pixel, YouTube, Vimeo, Google Maps and reCAPTCHA. Add any other service yourself.
* Blocked videos and maps show a notice in their place: load this content once or always allow the service.
* Google Consent Mode v2: basic (default, Google tags stay blocked until consent) or advanced (the Google tags added by the plugin load before consent and send cookieless pings).
* Works with page caches: consent is evaluated in the browser.

**Check and document**

* The Privacy check reads the HTML of your pages as a new visitor gets it and lists scripts, embeds and fonts from other servers that load without consent.
* Proof of consent: each choice is stored on your site with a random consent ID. The log contains no IP address and no browser details.
* A shortcode adds a table of the services you configured and their cookies to your privacy policy.

**Fair to visitors**

* Optional categories are never pre-selected, and by default rejecting is as easy as accepting.
* Let visitors change their choice at any time: add a link or button, or turn on the floating button.
* Respects the Global Privacy Control signal (optional).

**Fits your site**

* Colors, corner radius, position and dark mode with a live preview.
* All texts can be edited. German and English are included; languages come from WPML, Polylang, TranslatePress or Weglot.
* For developers: JavaScript API, PHP filters and WP-CLI commands.

This plugin helps you implement a consent banner. It does not provide legal advice. Please check your configuration with your data protection officer or lawyer.

== Installation ==

1. Install and activate the plugin.
2. Go to Settings → Cookie Consent.
3. Select your privacy policy and legal notice pages and adjust the texts.
4. Add the services your site uses in the tab Services. Until then the banner is shown, but nothing is blocked.
5. Run the Privacy check to find scripts and embeds that still load without consent.

To let visitors change their choice later, use one of these:

* the shortcode `[graphek_cookie_settings]` (optional attributes `label` and `class`),
* a menu link to `#cookie-settings` (links to `#CCM.openWidget` and `#ccm19-cookie-einstellungen` left over from CCM19 work as well),
* any element with the class `cookie_settings` or the attribute `data-cc="show-preferencesModal"`,
* or the optional floating button (Settings → Cookie Consent → General → Banner, off by default), shown once the visitor has chosen.

== Frequently Asked Questions ==

= Is there a Pro version? =

No. The plugin is free and includes all features: no paid version, no subscription, no account and no limit on page views or websites.

= Does the plugin make my site GDPR compliant? =

No plugin can do that on its own. It gives you the tools the GDPR (in German: DSGVO) and the ePrivacy Directive (in Germany § 25 TDDDG) call for: the scripts and embeds of the services you add wait for consent, optional categories are never pre-selected, and by default rejecting is as easy as accepting and each choice is logged as proof. With a link or button to the cookie settings, visitors can withdraw their consent. Whether your site meets the rules also depends on the services you use, how you set them up, your privacy policy and your contracts with the providers.

= How do I block a script until consent is given? =

Change the script type to `text/plain` and add the category: `<script type="text/plain" data-category="analytics">…</script>`. The script runs as soon as the visitor accepts the category.

= Can I add my own JavaScript for a service? =

Yes. Each service has a field "Code after consent" for JavaScript without `<script>` tags. It runs once the visitor accepts the service. To load an external script, create it there with `document.createElement( 'script' )`. Only users who may add unfiltered HTML (administrators on single sites) can change it; the same applies to the Matomo URL, the Tag Manager container ID and the HubSpot hub ID.

= How can my own code react to the visitor's choice? =

Use the JavaScript API `window.graphekCookieConsent`, for example `consent.onAccept( 'analytics', callback )`, also for single services and Google Consent Mode types. The tab Developers on the settings page documents it together with the HTML attributes and the PHP filters, including `graphek_cc_settings` to add categories or services in code.

= Can AI agents configure the plugin? =

Yes. You can ask your agent, for example: "Check my home page for scripts that load without consent and add the matching services." On WordPress 6.9 and later the plugin registers abilities in the category `graphek-cookie-consent` (read and update settings, add services from templates, scan a page for unblocked scripts), which the MCP Adapter plugin offers as MCP tools. The same operations are available as WP-CLI commands (`wp graphek-cc`). Abilities need a user who may manage options, WP-CLI needs shell access; both validate like the settings page. The file `docs-agents/AGENTS.md` in the plugin folder (also returned by `wp graphek-cc guide`) explains agents how to work with the plugin.

= Does the plugin block scripts automatically? =

Yes, for the services you add under Settings > Cookie Consent > Services. More than 40 templates cover, for example, Google Analytics, Google Tag Manager, Google Ads, Matomo, etracker, Meta Pixel, Microsoft Advertising, YouTube, Vimeo, Google Maps, reCAPTCHA, Calendly, Facebook, Instagram, Brevo, Mailchimp, Trustpilot and OpenStreetMap; each service can be adjusted or added from scratch. Developers can add further rules with the `graphek_cc_blocking_rules` filter. The plugin processes the complete page output, including scripts from themes, page builders and "custom code" areas, and holds matching scripts back until consent. Scripts are not removed, only neutralized. Scripts delayed by WP Rocket or LiteSpeed Cache are recognized as well. Add the attribute `data-graphek-cc-ignore` to a script to exclude it. Stylesheets and fonts from the hosts of a service wait for consent as well, see below. Limit: HTML returned by admin-ajax.php or the REST API (for example popups or filters that fetch content on demand) does not pass through this processing, so scripts and iframes in it are not blocked. Pages fetched as a whole, as many "load more" buttons do, are processed. Scripts and iframes that a script of your theme or page builder creates in the browser, for example some map widgets and background videos, are not blocked either (Elementor videos are supported, see below). The Privacy check cannot see such content, so test it in the browser.

= Are videos, maps and other embeds blocked? =

Yes. Iframes of configured services (for example YouTube, Vimeo, Google Maps) are held back and show a notice in their place with two buttons: load this content once, or always allow the service. This also covers iframes that are part of the delivered page but shown later, for example in popups, sliders or templates. For Elementor, the video widget, background videos and video lightboxes are supported. To exclude an iframe, add the attribute `data-graphek-cc-ignore`.

= Can Google Fonts or Adobe Fonts wait for consent? =

Yes. Add the service Google Fonts or Adobe Fonts. Stylesheets, preloads and connection hints from its servers in the HTML of the page are then held back, and visitors see the fallback fonts of your theme until they accept. If the license allows it, hosting the fonts on your own server is the better solution: everyone sees them and no data goes to the provider. Limits: `@import` rules inside CSS files and font files named directly in your CSS are not held back, and `@import` in a style tag needs WordPress 6.7 or later.

= Which themes, page builders and cache plugins does it work with? =

The plugin works on the finished HTML of a page, so it does not depend on a certain theme or page builder. The banner and the blocking of scripts and iframes were tested with the themes Twenty Twenty-Five, Astra, GeneratePress, OceanWP, Kadence, Blocksy, Neve, Storefront and Hello Elementor, and with Autoptimize, LiteSpeed Cache, SiteGround Speed Optimizer, WP Fastest Cache and WP-Optimize with script optimization turned on. Elementor has additional support for its video widgets and forms.

The banner is excluded from delayed JavaScript in LiteSpeed Cache, WP Rocket, Perfmatters, FlyingPress and Cloudflare Rocket Loader. If it still appears only after the first mouse movement or key press, add `graphek-cookie-consent` to the exclusions of your optimization plugin. Do the same if it appears without styles because a function like "remove unused CSS" is on; for WP Rocket this is done automatically. In the editors of common page builders the banner stays hidden and nothing is blocked.

= What happens to forms protected by Google reCAPTCHA? =

The reCAPTCHA script only loads after consent. Until then, forms using reCAPTCHA (Contact Form 7, Elementor Pro forms and forms with the standard `g-recaptcha` field) show a notice with a button to allow the service, and sending is held back. After consent the form works without reloading the page.

= How can visitors withdraw their consent? =

Withdrawing must be as easy as consenting. Turn on the floating button under Settings > Cookie Consent > General: a small button at the bottom of every page reopens the settings. Or add a link to the footer or menu: the shortcode `[graphek_cookie_settings]`, a menu link to `#cookie-settings` or any element with the class `graphek-cc-settings-link`. The Privacy check warns about pages without such a link while the floating button is off.

After a withdrawal the page is loaded again, because scripts that are already running can only be stopped that way. Cookies of rejected services are deleted, then and on every later page load, also if they were set for the whole domain and other subdomains use them. This covers the cookies listed for the service, unless an accepted service lists the same name. Cookies marked HttpOnly or set on the domain of another provider can only be deleted by their server or by the visitor in the browser.

= How do I list the cookies in my privacy policy? =

Add the shortcode `[graphek_cookie_list]` to the privacy policy page. It shows a table of the services of each category with provider, purpose and cookies, including the consent cookie of the plugin, and below it a button that opens the cookie settings. The table follows your settings and the current language. `category="analytics,marketing"` limits it to some categories, `heading="h2"` changes the heading level and `settings="no"` hides the button.

= How do I find out what my site loads without consent? =

Use the tab Privacy check under Settings > Cookie Consent. It loads the home page, the privacy policy, the imprint, the latest post and recently changed pages like a new visitor and lists scripts and embedded content from other servers that run before consent. For each one you can add a service with one click. It also lists fonts, stylesheets, images and media from other servers, for example Google Fonts, which transfer the visitor's IP address and are best hosted on your own server. The check reads the HTML of the pages; what scripts load later is not seen.

= Does the plugin support Google Consent Mode v2? =

Yes. By default (basic mode) Google tags stay blocked until consent, and the plugin sets the consent state for Google (`ad_storage`, `ad_user_data`, `ad_personalization`, `analytics_storage`) before any tag runs and updates it after the visitor's choice. Which category grants which consent type is set in one table under General. In advanced mode, the Google Analytics, Tag Manager and Google Ads tags that the plugin adds from your IDs load before consent and send cookieless pings to Google; Google tags added by other code stay blocked; please check with your data protection officer whether this is permitted for your site.

= My Tag Manager container reads the cookie of my previous banner. Do I have to change it? =

Not if the previous banner was built with [CookieConsent](https://github.com/orestbida/cookieconsent) v3. Under Settings → Cookie Consent → General → Stored choice, turn on "Keep the cookie of the previous banner up to date" and enter its name (often `cc_cookie`), its revision and the names its categories had. The plugin then writes each choice to that cookie as well, and the events `cc:onConsent` and `cc:onChange` stay the same. A category counts as accepted there only if the visitor accepted all its services. Choices made in the previous banner do not count, visitors are asked again. Keep the option on as long as something reads the cookie: once it is off, the cookie is no longer updated. The cookie is listed next to the plugin's own in the cookie settings and in the table for the privacy policy.

= How can I prove that a visitor gave consent? =

The consent log (Settings → Cookie Consent → Consent log, on by default) stores each choice in a table on your site: a random consent ID, the time, the accepted categories and services, the banner version and language. It stores no IP address and no browser details, and sends nothing to third parties. Visitors see their consent ID in the cookie settings; search for it in the log or export the log as CSV. Entries are deleted after the retention period (default three years). A suggested text for your privacy policy is available under Settings → Privacy → Policy Guide.

The log is written by a public REST route (`graphek-cookie-consent/v1/consent`). It only accepts choices that match the current banner configuration and limits valid requests per client network (IPv4 address or IPv6 /64) in ten-minute windows; the client address is only used as a short-lived salted hash for this limit. Behind a reverse proxy, use the filter `graphek_cc_consent_log_client_address` to pass the visitor's address, and `graphek_cc_consent_log_rate_limit` to change the limit (default 60 requests per 10 minutes, 0 disables it).

= What happens to my data when I delete the plugin? =

You decide. When you deactivate the plugin, a dialog asks whether all its data should be deleted together with the plugin later. If you do not choose that, the settings and the consent log stay in the database, because you may still need the log as proof, and are there again if you reinstall the plugin; without the plugin, old entries are no longer deleted automatically after the retention period. You can change the choice under Settings → Cookie Consent → General → Data; on multisite each site sets it there. The notice WordPress shows when deleting a plugin always mentions its data, regardless of this choice.

= Can I adapt the banner to my design? =

Yes. Under Settings → Cookie Consent, the button "Preview and appearance" opens an editor where you set five colors (background, text, accent, text on accent, secondary button), the corner radius and whether the banner uses the font of your site; all further shades are derived from them. Optionally a second set of colors is used for visitors whose system is in dark mode. The colors also apply to the notices shown in place of blocked videos, maps and forms. A live preview shows the banner and the settings dialog on desktop and mobile size before you save, and warns about color pairs with too little contrast.

= Does it work with WPML, Polylang, TranslatePress or Weglot? =

Yes. The plugin takes the languages of your site from WPML, Polylang, TranslatePress or Weglot and shows the banner in the language of the visited page. Without a multilingual plugin, the site language is used. The default texts of the banner, the default categories and the service templates are translated like any other plugin string (translate.wordpress.org, Loco Translate); German is included. Under Settings → Cookie Consent you choose a language and change any text for it; texts you did not change follow the translation. Links to the privacy policy and legal notice point to the translated page with WPML and Polylang. Texts of a language you no longer offer are deleted the next time you save the settings, so do not save while your multilingual plugin is deactivated. Developers can change the list of languages with the filter `graphek_cc_languages`.

== External services ==

The plugin works without any external service: it does not contact other servers, and all of its own files are loaded from your site. The Privacy check requests only pages of your own site.

You can add services from templates. For the services in this list, the plugin adds the script of the provider to your pages if you enter your ID and leave adding the tag to the plugin. The script loads in the visitor's browser once the visitor accepts the service, on every page where the service is active. The provider then receives the visitor's IP address, browser details and the address of the visited page, and may set cookies. There are two exceptions, both off by default: in the advanced mode of Google Consent Mode the Google tags load before consent and send pings without cookies, and services you put into a strictly necessary category load without asking.

* Google Analytics, for visitor statistics, loaded from www.googletagmanager.com. [Terms](https://marketingplatform.google.com/about/analytics/terms/us/), [privacy policy](https://policies.google.com/privacy).
* Google Tag Manager, to load the tags you set up in your container, loaded from www.googletagmanager.com. [Terms](https://marketingplatform.google.com/about/analytics/tag-manager/use-policy/), [privacy policy](https://policies.google.com/privacy).
* Google Ads, to measure conversions and for remarketing, loaded from www.googletagmanager.com. [Terms](https://policies.google.com/terms), [privacy policy](https://policies.google.com/privacy).
* Meta Pixel, to measure and target ads, loaded from connect.facebook.net. [Terms](https://www.facebook.com/legal/terms/businesstools), [privacy policy](https://www.facebook.com/privacy/policy/).
* LinkedIn Insight Tag, to measure and target ads, loaded from snap.licdn.com. [Terms](https://www.linkedin.com/legal/user-agreement), [privacy policy](https://www.linkedin.com/legal/privacy-policy).
* HubSpot, for visitor statistics, forms and chat, loaded from js.hs-scripts.com. [Terms](https://legal.hubspot.com/terms-of-service), [privacy policy](https://legal.hubspot.com/privacy-policy).
* Matomo, for visitor statistics, loaded from the address of the Matomo installation you enter. If you use Matomo Cloud: [terms](https://matomo.org/matomo-cloud-terms-of-service/), [privacy policy](https://matomo.org/privacy-policy/).

All other templates, for example YouTube, Vimeo, Google Maps, reCAPTCHA, Calendly or Spotify, do not add anything to your site. They only hold back content that your site already embeds until the visitor accepts it. Cloudflare Turnstile, hCaptcha and Friendly Captcha are in the strictly necessary category by default, so they are listed in the banner but not held back. Code you enter yourself under "Code after consent" may load further services.

== Source code ==

The files in `build/` are generated from the readable source code in `src/`, which is part of the plugin, and from the CookieConsent library. To build them yourself, run `npm install` and `npm run build` in the plugin folder (Node.js required). The build uses @wordpress/scripts; its configuration is in `package.json` and `postcss.config.js`.

== Screenshots ==

1. The consent banner: accepting and rejecting are equally easy.
2. The settings dialog with categories, services and their cookies.
3. A blocked video: the visitor loads it once or always allows the service.
4. The tab Services: services from templates or your own, with their blocking rules.
5. Preview and appearance: colors, corner radius and dark mode with a live preview.
6. The Privacy check lists what your pages load from other servers before consent.
7. The consent log with search and CSV export.
8. The cookie table for the privacy policy, added with a shortcode.

== Changelog ==

= 0.1.8 =
* Google Analytics and Google Ads: the tracking code now contains `gtag('config')`. Some GA4 properties did not record any page views without it.

= 0.1.7 =
* Withdrawing consent now stops scripts that are already running: the page is loaded again, in other open tabs as soon as the visitor returns to them.
* Cookies of rejected services are deleted with the first choice as well and on every page load, so cookies that a script sets late do not stay. On subdomains this includes cookies set for the whole domain.
* Cookies that a rejected and an accepted service both list are kept.

= 0.1.6 =
* New option for sites that replace a banner built with CookieConsent v3: the plugin keeps the cookie of the previous banner up to date, with its category names, so Tag Manager containers and scripts that read it keep working without changes.

= 0.1.5 =
* Stylesheets, preloads and connection hints from the servers of a service now wait for consent as well, for example web fonts. The site's own stylesheets always load.
* New service templates: Google Fonts and Adobe Fonts.
* Privacy check: names the service that can hold back a stylesheet or font.

= 0.1.4 =
* 23 new service templates, for example Facebook, X and TikTok embeds, Microsoft Advertising, etracker, Mouseflow, Brevo, Mailchimp, ActiveCampaign, Trustpilot, Trusted Shops, Userlike, Intercom, Zendesk and Friendly Captcha.
* The template gallery shows the logos of the services, or initials where no suitable free icon is available.
* Host rules can contain `*` in the path, for any characters except a slash. If several services match a script, the most specific rule applies.
* Cookies that YouTube and Vimeo set on their own domains are listed, but no longer deleted by name on your site, where they could only hit cookies of other plugins.
* Preview and appearance: layouts and positions have readable, translated names.
* Readme: how the plugin helps with the GDPR (DSGVO).

= 0.1.3 =
* Settings page: the consent types for Google tags are shown in two columns and are easier to read.

= 0.1.2 =
* Readme: the description says more about price, size, hosting and the use with AI agents. No functional changes.

= 0.1.1 =
* Readme: external services and how to build the plugin from source are documented.
* The license text of the CookieConsent library and the build configuration are included.
* When you deactivate the plugin, a dialog asks whether deleting it later also deletes the settings and the consent log. By default both are kept; until now they were deleted without asking.
* When a site of a network is deleted, its consent log is deleted as well (if the plugin is active for the network or on the main site).
* The Matomo URL, the Tag Manager container ID and the HubSpot hub ID decide which JavaScript runs on the site, so only users who may add unfiltered HTML can change them, like the field "Code after consent".

= 0.1.0 =
First release.

* Consent banner and settings dialog with categories, services, custom colors and dark mode.
* Scripts and iframes of configured services are blocked until consent, with placeholders for videos and maps and a notice on forms with reCAPTCHA.
* Templates for common services, for example Google Analytics, Google Tag Manager, Matomo, Meta Pixel, YouTube and Google Maps.
* Google Consent Mode v2, basic and advanced.
* Consent log on your own site, with search and CSV export.
* Privacy check that finds scripts, embeds and fonts loading without consent.
* Shortcodes for the cookie table and the cookie settings, optional floating button.
* Languages from WPML, Polylang, TranslatePress and Weglot; German translation included.
* JavaScript API, PHP filters, WP-CLI commands and abilities for AI agents.

== Third-party libraries ==

* CookieConsent v3.3.1 by Orest Bida, MIT License, https://github.com/orestbida/cookieconsent (license text in `licenses/vanilla-cookieconsent.txt`)
* Brand icons in the template gallery: Simple Icons v16.41.0, CC0 1.0, https://github.com/simple-icons/simple-icons. The brands are trademarks of their owners; showing them does not mean that the owners endorse this plugin.
