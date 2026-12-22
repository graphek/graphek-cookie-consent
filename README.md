![Graphek Cookie Consent. Free. Lightweight. On your own server.](.wordpress-org/banner-1544x500.png)

# Graphek Cookie Consent

A free, lightweight cookie consent banner for WordPress that runs on your own server. It holds back scripts, videos and maps until the visitor agrees, built for the consent rules of the GDPR (DSGVO) and the ePrivacy Directive.

![Consent banner on a website](.wordpress-org/screenshot-1.png)

- **Blocks until consent:** scripts, iframes and external stylesheets (e.g. web fonts) in the HTML of your pages, whether they come from the theme, a page builder or another plugin. Works with page caches.
- **Service templates:** Google Analytics, Google Tag Manager, Matomo, Meta Pixel, YouTube, Vimeo, Google Maps, reCAPTCHA and many more, plus your own.
- **Google Consent Mode v2:** basic or advanced.
- **Privacy check and consent log:** finds what loads without consent, and stores each choice on your site without IP addresses.
- **Lightweight:** about 17 KB JavaScript and 6 KB CSS (compressed), no jQuery, no requests to other servers.
- **Made for AI agents:** set it up through the WordPress Abilities API (MCP) or WP-CLI, see [`docs-agents/AGENTS.md`](docs-agents/AGENTS.md).
- **Free:** all features included, no Pro version, no account.

The banner is based on [CookieConsent](https://github.com/orestbida/cookieconsent) by Orest Bida.

## Installation

Download the ZIP of the [latest release](https://github.com/graphek/graphek-cookie-consent/releases/latest) and upload it under Plugins → Add New → Upload Plugin. Then open Settings → Cookie Consent. Requires WordPress 6.6 and PHP 8.1.

The source code in this repository has to be built first, see [CONTRIBUTING.md](CONTRIBUTING.md).

## Documentation

- [`readme.txt`](readme.txt): features, FAQ, external services and changelog
- [`docs-agents/AGENTS.md`](docs-agents/AGENTS.md): abilities, WP-CLI and JavaScript API
- [`docs/services.md`](docs/services.md): sources of the service templates

This plugin helps you implement a consent banner. It does not provide legal advice.

## License

[GPL-2.0-or-later](LICENSE). CookieConsent is licensed under the [MIT License](licenses/vanilla-cookieconsent.txt).

Made by [Graphek](https://graphek.de/).
