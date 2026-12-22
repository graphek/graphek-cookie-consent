/**
 * Serves a page with the built frontend bundle and records requests to third parties.
 */
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const ORIGIN = 'https://site.test';
const root = fileURLToPath( new URL( '../../', import.meta.url ) );

/**
 * Minimal data as rendered by Frontend::enqueue(): one optional category with one service.
 */
export const DATA = {
	config: {
		revision: 1,
		cookie: { name: 'graphek_cc', expiresAfterDays: 182 },
		hideFromBots: false,
		categories: {
			necessary: { enabled: true, readOnly: true },
			external: {
				enabled: false,
				readOnly: false,
				services: {
					youtube: { label: 'YouTube', cookies: [] },
					maps: { label: 'Maps', cookies: [] },
					recaptcha: { label: 'reCAPTCHA', cookies: [] },
				},
			},
		},
		language: {
			// Keys are WordPress locales, as built by ConfigBuilder.
			default: 'en_US',
			translations: {
				en_US: {
					consentModal: {
						title: 'Cookies',
						description: 'Text',
						acceptAllBtn: 'Accept all',
						acceptNecessaryBtn: 'Reject',
					},
					preferencesModal: { title: 'Settings', sections: [] },
				},
			},
		},
	},
	embeds: {
		services: {
			youtube: {
				name: 'YouTube',
				privacyUrl: 'https://policies.example/privacy',
			},
			maps: { name: 'Maps', privacyUrl: '' },
			recaptcha: {
				name: 'reCAPTCHA',
				privacyUrl: 'https://policies.example/recaptcha',
			},
		},
		categories: { necessary: 'Necessary', external: 'External media' },
		elementorApis: {
			youtube: { category: 'external', service: 'youtube' },
			vimeo: null,
		},
		recaptcha: { category: 'external', service: 'recaptcha' },
		texts: {
			notice: 'Content by {service}.',
			load: 'Load content',
			always: 'Always allow {service}',
			providerPrivacy: 'Privacy policy',
			close: 'Close',
			settings: 'Settings',
			recaptchaNotice: 'Protected by {service}.',
			recaptchaAllow: 'Allow {service}',
		},
	},
};

/**
 * Stand-in for Google's reCAPTCHA api.js: defines the API and, like the real script, runs
 * the callbacks queued in ___grecaptcha_cfg.fns.
 */
const RECAPTCHA_API = `window.grecaptcha = Object.assign( window.grecaptcha || {}, {
	ready( callback ) { callback(); },
	execute() { window.apiExecutes = ( window.apiExecutes || 0 ) + 1; return Promise.resolve( 'token' ); },
	render() { return 0; },
} );
( window.___grecaptcha_cfg?.fns || [] ).forEach( ( callback ) => callback() );`;

/**
 * Opens a page whose body contains the given markup.
 *
 * @param {import('@playwright/test').Page} page    Page.
 * @param {string}                          body    Body markup.
 * @param {string}                          head    Markup before the bundle in head.
 * @param {Object}                          data    Data for window.graphekCookieConsentData.
 * @param {string}                          address URL of the page.
 * @return {Promise<string[]>} Live list of requested third-party URLs.
 */
export async function openPage(
	page,
	body,
	head = '',
	data = DATA,
	address = ORIGIN + '/'
) {
	const external = [];
	const { origin } = new URL( address );

	await page.route( '**/*', ( route ) => {
		const url = route.request().url();

		if ( url === address ) {
			return route.fulfill( {
				contentType: 'text/html',
				body: `<!doctype html><html lang="en"><head>
<link rel="stylesheet" href="/frontend.css">
<script>window.graphekCookieConsentData = ${ JSON.stringify( data ) };</script>
${ head }
<script defer src="/frontend.js"></script>
</head><body style="font-family: 'Open Sans', serif">${ body }</body></html>`,
			} );
		}

		if ( url.startsWith( origin + '/frontend.' ) ) {
			const file = url.slice( origin.length + 1 );

			return route.fulfill( {
				contentType: file.endsWith( '.css' )
					? 'text/css'
					: 'application/javascript',
				body: readFileSync( root + 'build/' + file ),
			} );
		}

		// The site's own REST API: answered by routes the test registers before openPage().
		if ( url.startsWith( origin + '/wp-json/' ) ) {
			return route.fallback();
		}

		external.push( url );

		if ( url.includes( '/recaptcha/api.js' ) ) {
			return route.fulfill( {
				contentType: 'application/javascript',
				body: RECAPTCHA_API,
			} );
		}

		return route.fulfill( {
			contentType: 'text/html',
			body: '<p>third party</p>',
		} );
	} );

	await page.goto( address );
	await page.waitForFunction( () => window.CookieConsent );

	return external;
}

/**
 * State of all managed iframes.
 *
 * @param {import('@playwright/test').Page} page Page.
 */
export function iframes( page ) {
	return page.$$eval( 'iframe[data-graphek-cc-embed]', ( elements ) =>
		elements.map( ( element ) => ( {
			id: element.id,
			placeholder: element.hasAttribute( 'srcdoc' ),
			src: element.getAttribute( 'src' ),
			sandbox: element.getAttribute( 'sandbox' ),
		} ) )
	);
}

/**
 * Inline functions of the given files in src/frontend, as InlineScript::source() prints them.
 *
 * @param {...string} names File names without extension.
 * @return {string} JavaScript.
 */
export function inlineSource( ...names ) {
	return names
		.map( ( name ) => {
			const code = readFileSync(
				root + 'src/frontend/' + name + '.js',
				'utf8'
			);

			return code.slice( code.indexOf( 'function graphekCc' ) );
		} )
		.join( '\n' );
}

/**
 * Consent cookie as CookieConsent writes it.
 *
 * @param {Object} overrides Fields to replace.
 */
export function consentCookie( overrides = {} ) {
	const now = new Date();

	return {
		name: 'graphek_cc',
		value: encodeURIComponent(
			JSON.stringify( {
				categories: [ 'necessary', 'analytics' ],
				revision: 1,
				data: null,
				consentTimestamp: now.toISOString(),
				consentId: '0f2c5f8e-1111-4c2b-9d4a-1234567890ab',
				services: {
					necessary: [],
					external: [],
					analytics: [],
					marketing: [],
				},
				languageCode: 'en_US',
				lastConsentTimestamp: now.toISOString(),
				expirationTime: now.getTime() + 86400000,
				...overrides,
			} )
		),
		url: ORIGIN,
	};
}
