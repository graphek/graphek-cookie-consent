/**
 * Browser tests for the consent log (src/frontend/consent-log.js) against the built bundle.
 *
 * Run with `npm run build && npm run test:browser`.
 */
import { expect, test } from '@playwright/test';

import { DATA, openPage } from './fixture.mjs';

const URL = 'https://site.test/wp-json/graphek-cookie-consent/v1/consent';

const data = structuredClone( DATA );

data.consentLog = { url: URL };
data.config.language.translations.en_US.preferencesModal.sections = [
	{ description: 'Intro' },
	{
		title: 'Your consent',
		description: 'ID <code class="graphek-cc-consent-id"></code>',
	},
];

/**
 * Answers the consent route with the given status and records the requests.
 *
 * @param {import('@playwright/test').Page} page   Page.
 * @param {{status: number}}                server Status to answer with; can be changed.
 * @return {Promise<Array<Object>>} Live list of received requests.
 */
async function logServer( page, server ) {
	const received = [];

	await page.route( URL, ( route ) => {
		const request = route.request();

		received.push( {
			body: request.postDataJSON(),
			cookie: request.headers().cookie,
		} );

		return route.fulfill( {
			status: server.status,
			contentType: 'application/json',
			body: '{}',
		} );
	} );

	return received;
}

const pending = ( page ) =>
	page.evaluate( () =>
		window.localStorage.getItem( 'graphek_cc_consent_log' )
	);

test( 'reports the first choice and changes, not page views', async ( {
	page,
} ) => {
	const received = await logServer( page, { status: 201 } );

	await openPage( page, '', '', data );
	await page.getByRole( 'button', { name: 'Accept all' } ).click();

	await expect.poll( () => received.length ).toBe( 1 );

	const cookie = await page.evaluate( () =>
		window.CookieConsent.getCookie()
	);

	expect( received[ 0 ].body ).toEqual( {
		action: 'first',
		consent_id: cookie.consentId,
		consent_time: cookie.lastConsentTimestamp,
		revision: 1,
		accept_type: 'all',
		language: 'en_US',
		categories: [ 'necessary', 'external' ],
		services: {
			necessary: [],
			external: [ 'youtube', 'maps', 'recaptcha' ],
		},
	} );
	// Sent without cookies: the route must not depend on a login session.
	expect( received[ 0 ].cookie ).toBeUndefined();

	await page.reload();
	await page.waitForFunction( () => window.CookieConsent );
	await page.evaluate( () => window.CookieConsent.acceptCategory( [] ) );

	await expect.poll( () => received.length ).toBe( 2 );
	expect( received[ 1 ].body ).toMatchObject( {
		action: 'change',
		consent_id: cookie.consentId,
		accept_type: 'necessary',
		categories: [ 'necessary' ],
	} );
	expect( received[ 1 ].body.consent_time ).not.toBe(
		cookie.lastConsentTimestamp
	);

	// A page view with stored consent is not reported.
	await page.reload();
	await page.waitForFunction( () => window.CookieConsent );
	await page.waitForTimeout( 300 );
	expect( received ).toHaveLength( 2 );
	expect( await pending( page ) ).toBeNull();
} );

test( 'retries after server errors on the next page view', async ( {
	page,
} ) => {
	const server = { status: 500 };
	const received = await logServer( page, server );

	await openPage( page, '', '', data );
	await page.getByRole( 'button', { name: 'Accept all' } ).click();
	await expect.poll( () => received.length ).toBe( 1 );
	await expect.poll( () => pending( page ) ).not.toBeNull();

	server.status = 201;
	await page.reload();

	await expect.poll( () => received.length ).toBe( 2 );
	expect( received[ 1 ].body ).toEqual( received[ 0 ].body );
	await expect.poll( () => pending( page ) ).toBeNull();
} );

test( 'pauses retries after a rate limit answer', async ( { page } ) => {
	const server = { status: 429 };
	const received = await logServer( page, server );

	await openPage( page, '', '', data );
	await page.getByRole( 'button', { name: 'Accept all' } ).click();
	await expect.poll( () => received.length ).toBe( 1 );
	await expect
		.poll( () =>
			page.evaluate( () =>
				window.localStorage.getItem( 'graphek_cc_consent_log_retry' )
			)
		)
		.not.toBeNull();

	// Within the server's window: kept, not sent again.
	server.status = 201;
	await page.reload();
	await page.waitForFunction( () => window.CookieConsent );
	await page.evaluate( () => window.CookieConsent.acceptCategory( [] ) );
	await page.waitForTimeout( 300 );
	expect( received ).toHaveLength( 1 );
	expect( JSON.parse( await pending( page ) ) ).toHaveLength( 2 );

	// After the window: both pending events are sent.
	await page.evaluate( () =>
		window.localStorage.setItem( 'graphek_cc_consent_log_retry', '1' )
	);
	await page.reload();

	await expect.poll( () => received.length ).toBe( 3 );
	// The two retries are sent in parallel; their order is not fixed.
	expect(
		received
			.slice( 1 )
			.map( ( item ) => item.body.action )
			.sort()
	).toEqual( [ 'change', 'first' ] );
	await expect.poll( () => pending( page ) ).toBeNull();
} );

test( 'does not retry rejected events', async ( { page } ) => {
	const received = await logServer( page, { status: 400 } );

	await openPage( page, '', '', data );
	await page.getByRole( 'button', { name: 'Accept all' } ).click();
	await expect.poll( () => received.length ).toBe( 1 );
	await expect.poll( () => pending( page ) ).toBeNull();

	await page.reload();
	await page.waitForFunction( () => window.CookieConsent );
	await page.waitForTimeout( 300 );
	expect( received ).toHaveLength( 1 );
} );

test( 'shows the consent ID in the settings dialog after a choice', async ( {
	page,
} ) => {
	await logServer( page, { status: 201 } );
	await openPage( page, '', '', data );

	await page.evaluate( () => window.CookieConsent.showPreferences() );
	const section = page.locator( '.pm__section', {
		has: page.locator( '.graphek-cc-consent-id' ),
	} );
	await expect( section ).toBeHidden();

	await page.evaluate( () => {
		window.CookieConsent.hidePreferences();
		window.CookieConsent.acceptCategory( 'all' );
	} );
	await page.reload();
	await page.waitForFunction( () => window.CookieConsent );
	await page.evaluate( () => window.CookieConsent.showPreferences() );

	const consentId = await page.evaluate( () =>
		window.CookieConsent.getCookie( 'consentId' )
	);
	await expect( section ).toBeVisible();
	await expect( section.locator( 'code' ) ).toHaveText( consentId );
} );

test( 'fills in the consent ID while the settings dialog is open', async ( {
	page,
} ) => {
	await logServer( page, { status: 201 } );
	await openPage( page, '', '', data );

	await page.evaluate( () => window.CookieConsent.showPreferences() );
	const section = page.locator( '.pm__section', {
		has: page.locator( '.graphek-cc-consent-id' ),
	} );
	await expect( section ).toBeHidden();

	// The dialog stays open, so no cc:onModalShow follows the choice.
	await page.evaluate( () => window.CookieConsent.acceptCategory( 'all' ) );

	const consentId = await page.evaluate( () =>
		window.CookieConsent.getCookie( 'consentId' )
	);
	await expect( section ).toBeVisible();
	await expect( section.locator( 'code' ) ).toHaveText( consentId );
} );

test( 'sends nothing when the log is disabled', async ( { page } ) => {
	const received = await logServer( page, { status: 201 } );

	await openPage( page, '', '', { ...data, consentLog: null } );
	await page.getByRole( 'button', { name: 'Accept all' } ).click();
	await page.waitForTimeout( 300 );

	expect( received ).toHaveLength( 0 );
} );
