/**
 * Browser tests for Google Consent Mode updates (src/frontend/consent-mode.js) against the
 * built bundle.
 *
 * Run with `npm run build && npm run test:browser`.
 */
import { readFileSync } from 'node:fs';

import { expect, test } from '@playwright/test';

import { DATA, openPage } from './fixture.mjs';

const data = structuredClone( DATA );

data.config.categories.analytics = {
	enabled: false,
	readOnly: false,
};
data.config.categories.marketing = {
	enabled: false,
	readOnly: false,
};
data.consentMode = {
	categories: {
		analytics: [ 'analytics_storage' ],
		marketing: [ 'ad_storage', 'ad_user_data', 'ad_personalization' ],
	},
	defaults: {
		ad_storage: 'denied',
		ad_user_data: 'denied',
		ad_personalization: 'denied',
		analytics_storage: 'denied',
	},
};

// As printed by ConsentMode::print(), with the same stored-consent script.
const SOURCE = readFileSync(
	new URL( '../../src/frontend/consent-mode-stored.js', import.meta.url ),
	'utf8'
);
const STORED = SOURCE.slice(
	SOURCE.indexOf( 'function graphekCcStoredConsent' )
);
const HEAD = `<script>
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('consent', 'default', ${ JSON.stringify( {
	...data.consentMode.defaults,
	wait_for_update: 500,
} ) });
${ STORED }
graphekCcStoredConsent(${ JSON.stringify( {
	cookie: 'graphek_cc',
	revision: 1,
	...data.consentMode,
} ) });
</script>`;

/**
 * Consent cookie as CookieConsent writes it.
 *
 * @param {Object} overrides Fields to replace.
 */
const consentCookie = ( overrides = {} ) => {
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
		url: 'https://site.test',
	};
};

const consentCommands = ( page ) =>
	page.evaluate( () =>
		window.dataLayer
			.map( ( entry ) => Array.from( entry ) )
			.filter( ( entry ) => entry[ 0 ] === 'consent' )
	);

const DENIED = {
	ad_storage: 'denied',
	ad_user_data: 'denied',
	ad_personalization: 'denied',
	analytics_storage: 'denied',
};

test( 'sends no update before a decision', async ( { page } ) => {
	await openPage( page, '', HEAD, data );

	expect( await consentCommands( page ) ).toEqual( [
		[ 'consent', 'default', { ...DENIED, wait_for_update: 500 } ],
	] );
} );

test( 'grants the types of accepted categories', async ( { page } ) => {
	await openPage( page, '', HEAD, data );

	await page.evaluate( () =>
		window.CookieConsent.acceptCategory( [ 'analytics' ] )
	);

	await expect
		.poll( () => consentCommands( page ) )
		.toEqual( [
			[ 'consent', 'default', { ...DENIED, wait_for_update: 500 } ],
			[
				'consent',
				'update',
				{ ...DENIED, analytics_storage: 'granted' },
			],
		] );
} );

test( 'sends the stored choice after a reload and withdrawals', async ( {
	page,
} ) => {
	await openPage( page, '', HEAD, data );
	await page.evaluate( () => window.CookieConsent.acceptCategory( 'all' ) );
	await expect
		.poll( async () => ( await consentCommands( page ) ).length )
		.toBe( 2 );

	await page.reload();
	await page.waitForFunction( () => window.CookieConsent );

	const granted = {
		ad_storage: 'granted',
		ad_user_data: 'granted',
		ad_personalization: 'granted',
		analytics_storage: 'granted',
	};

	await expect
		.poll( () => consentCommands( page ) )
		.toEqual( [
			[ 'consent', 'default', { ...DENIED, wait_for_update: 500 } ],
			[ 'consent', 'update', granted ],
		] );

	// A change that does not touch the types sends nothing.
	await page.evaluate( () =>
		window.CookieConsent.acceptCategory( [ 'analytics', 'marketing' ] )
	);
	await page.evaluate( () =>
		window.CookieConsent.acceptCategory( [ 'analytics' ] )
	);

	await expect
		.poll( () => consentCommands( page ) )
		.toEqual( [
			[ 'consent', 'default', { ...DENIED, wait_for_update: 500 } ],
			[ 'consent', 'update', granted ],
			[
				'consent',
				'update',
				{ ...DENIED, analytics_storage: 'granted' },
			],
		] );
} );

test( 'does nothing when Consent Mode is off', async ( { page } ) => {
	await openPage( page, '', '', { ...data, consentMode: null } );
	await page.evaluate( () => window.CookieConsent.acceptCategory( 'all' ) );
	await page.waitForTimeout( 100 );

	expect( await page.evaluate( () => window.dataLayer ) ).toBeUndefined();
} );

test( 'stored consent is sent right after the default, once', async ( {
	page,
	context,
} ) => {
	await context.addCookies( [ consentCookie() ] );
	await openPage( page, '', HEAD, data );
	await page.waitForTimeout( 200 );

	expect( await consentCommands( page ) ).toEqual( [
		[ 'consent', 'default', { ...DENIED, wait_for_update: 500 } ],
		[ 'consent', 'update', { ...DENIED, analytics_storage: 'granted' } ],
	] );
	// CookieConsent accepted the same cookie.
	expect(
		await page.evaluate( () =>
			window.CookieConsent.acceptedCategory( 'analytics' )
		)
	).toBe( true );
} );

for ( const [ label, overrides ] of [
	[ 'another revision', { revision: 2 } ],
	[ 'a cookie without consent ID', { consentId: '' } ],
	[ 'a cookie without last consent time', { lastConsentTimestamp: null } ],
] ) {
	test( `sends nothing early for ${ label }`, async ( { page, context } ) => {
		await context.addCookies( [ consentCookie( overrides ) ] );
		await openPage( page, '', HEAD, data );
		await page.waitForTimeout( 200 );

		expect( await consentCommands( page ) ).toEqual( [
			[ 'consent', 'default', { ...DENIED, wait_for_update: 500 } ],
		] );
	} );
}

test( 'ignores a broken cookie without errors', async ( { page, context } ) => {
	const errors = [];

	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	await context.addCookies( [
		{ name: 'graphek_cc', value: '%7Bbroken', url: 'https://site.test' },
	] );
	await openPage( page, '', HEAD, data );

	expect( await consentCommands( page ) ).toHaveLength( 1 );
	expect( errors ).toEqual( [] );
} );
