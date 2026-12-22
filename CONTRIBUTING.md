# Contributing

Bug reports and pull requests are welcome. For larger changes, please open an issue first.

## Setup

PHP 8.1+, Composer and Node (version in `.nvmrc`).

```bash
composer install
npm install
npm run build        # or: npm start (watch)
```

`npm run env:start` starts a WordPress with the plugin at http://localhost:8888 (admin/password). It uses [wp-env](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/) and needs Docker.

## Tests and linting

| Command | Purpose |
|---|---|
| `composer lint` | PHP_CodeSniffer: WordPress Coding Standards, PHPCompatibilityWP |
| `npm run lint:js`, `npm run lint:css` | ESLint, Stylelint |
| `npm run test:php` | PHPUnit integration tests in wp-env |
| `npm run test:js` | Unit tests of the admin code |
| `npm run test:browser` | Banner and blocking in the browser, without WordPress |
| `npm run test:lab` | Settings page on a WordPress site of your own; needs `GRAPHEK_CC_LAB_URL`, `WP_USERNAME` and `WP_PASSWORD`. The tests do not save settings. |

`vendor/bin/phpunit` runs the PHP tests without Docker. Set `WP_CORE_DIR` and the `WP_TESTS_DB_*` variables (see `tests/php/wp-tests-config.php`). The tests delete all tables in that database.

All of them except `test:lab` run for every pull request.

## Rules

- The plugin follows the [WordPress.org plugin guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/): escape output, sanitize input, no requests to other servers, no assets from a CDN, no tracking, no credit links.
- Prefixes: `graphek_cc_`, `GRAPHEK_CC_`, namespace `Graphek\CookieConsent`. Text domain `graphek-cookie-consent`, source strings in English.
- Consent is only evaluated in the browser, because pages may come from a cache. PHP does not read the consent cookie.
- Scripts are neutralized (`type="text/plain"`), never removed from the page.
- Optional categories are never pre-selected.
- Data in service templates (provider, cookies, hosts) needs an official source of the provider. Add it to [`docs/services.md`](docs/services.md) and leave out what the provider does not document.
- After changes to the abilities, the WP-CLI commands or the JavaScript API, update `docs-agents/AGENTS.md`. It ships with the plugin.
- After changes to strings, update `languages/`; `npm run i18n:json` creates the JSON files for the settings page (needs WP-CLI).

## Security

Please do not report security issues in public issues. Use "Report a vulnerability" in the Security tab of this repository.

## License

Contributions are licensed under GPL-2.0-or-later, like the plugin.
