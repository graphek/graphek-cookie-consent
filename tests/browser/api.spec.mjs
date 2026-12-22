/**
 * Browser tests for the public JavaScript API (src/frontend/api.js) against the built
 * bundle.
 *
 * Run with `npm run build && npm run test:browser`.
 */
import { expect, test } from '@playwright/test';

import { DATA, openPage } from './fixture.mjs';

const data = structuredClone( DATA );

data.config.categories.analytics = { enabled: false, readOnly: false };
data.config.categories.marketing = { enabled: false, readOnly: false };
data.consentMode = {
	categories: { analytics: [ 'analytics_storage' ] },
	defaults: {
		analytics_storage: 'denied',
		security_storage: 'granted',
	},
};

// Code of the site that runs before the bundle and uses the queue.
const QUEUE = `<script>
window.log = [];
window.graphekCookieConsent = window.graphekCookieConsent || [];
window.graphekCookieConsent.push( ( consent ) => {
	consent.onAccept( 'analytics', () => log.push( 'accept analytics' ) );
	consent.onReject( 'analytics', () => log.push( 'reject analytics' ) );
	consent.onAccept( { service: 'youtube' }, () => log.push( 'accept youtube' ) );
	consent.onAccept( { consentType: 'analytics_storage' }, () => log.push( 'accept analytics_storage' ) );
	consent.onAccept( { consentType: 'security_storage' }, () => log.push( 'accept security_storage' ) );
	consent.onChange( ( state ) => log.push( 'change ' + state.decided ) );
} );
window.addEventListener( 'graphek-cc:ready', () => log.push( 'ready' ) );
</script>`;

const log = ( page ) => page.evaluate( () => window.log );

/**
 * Consent cookie as CookieConsent writes it.
 *
 * @param {string[]} categories Accepted categories.
 */
const consentCookie = ( categories ) => {
	const now = new Date();

	return {
		name: 'graphek_cc',
		value: encodeURIComponent(
			JSON.stringify( {
				categories,
				revision: 1,
				data: null,
				consentTimestamp: now.toISOString(),
				consentId: '0f2c5f8e-1111-4c2b-9d4a-1234567890ab',
				services: {
					necessary: [],
					external: categories.includes( 'external' )
						? [ 'youtube', 'maps', 'recaptcha' ]
						: [],
					analytics: [],
					marketing: [],
				},
				languageCode: 'en_US',
				lastConsentTimestamp: now.toISOString(),
				expirationTime: now.getTime() + 86400000,
			} )
		),
		url: 'https://site.test',
	};
};

test( 'runs queued code and reports nothing as decided before a choice', async ( {
	page,
} ) => {
	await openPage( page, '', QUEUE, data );
	await page.waitForFunction( () => window.log.includes( 'ready' ) );

	// Only the type of a strictly necessary category counts as granted before a choice.
	expect( await log( page ) ).toEqual( [
		'accept security_storage',
		'change false',
		'ready',
	] );
	expect(
		await page.evaluate( () => [
			window.graphekCookieConsent.isReady(),
			window.graphekCookieConsent.isAccepted( 'analytics' ),
			window.graphekCookieConsent.getState().decided,
		] )
	).toEqual( [ true, false, false ] );
} );

test( 'reports accepting and withdrawing', async ( { page } ) => {
	await openPage( page, '', QUEUE, data );
	await page.waitForFunction( () => window.log.includes( 'ready' ) );
	await page.evaluate( () => ( window.log = [] ) );

	await page.evaluate( () =>
		window.CookieConsent.acceptCategory( [ 'analytics' ] )
	);
	await expect
		.poll( () => log( page ) )
		.toEqual( [
			'accept analytics',
			'accept analytics_storage',
			'change true',
		] );

	await page.evaluate( () => ( window.log = [] ) );
	await page.evaluate( () => window.CookieConsent.acceptCategory( [] ) );
	await expect
		.poll( () => log( page ) )
		.toEqual( [ 'reject analytics', 'change true' ] );

	expect(
		await page.evaluate( () => window.graphekCookieConsent.getState() )
	).toEqual( {
		decided: true,
		categories: [ 'necessary' ],
		services: [],
		consentTypes: {
			analytics_storage: 'denied',
			security_storage: 'granted',
		},
	} );
} );

test( 'reports a rejected first choice', async ( { page } ) => {
	await openPage( page, '', QUEUE, data );
	await page.waitForFunction( () => window.log.includes( 'ready' ) );
	await page.evaluate( () => ( window.log = [] ) );

	await page.evaluate( () => window.CookieConsent.acceptCategory( [] ) );

	await expect
		.poll( () => log( page ) )
		.toEqual( [ 'reject analytics', 'change true' ] );
} );

test( 'calls listeners for a stored choice, also when added later', async ( {
	page,
	context,
} ) => {
	await context.addCookies( [
		consentCookie( [ 'necessary', 'analytics', 'external' ] ),
	] );
	await openPage( page, '', QUEUE, data );
	await page.waitForFunction( () => window.log.includes( 'ready' ) );

	expect( await log( page ) ).toEqual( [
		'accept analytics',
		'accept youtube',
		'accept analytics_storage',
		'accept security_storage',
		'change true',
		'ready',
	] );

	// Added after the API is ready: called right away, but asynchronously.
	expect(
		await page.evaluate( async () => {
			const calls = [];

			window.graphekCookieConsent.onAccept( 'analytics', () =>
				calls.push( 'late' )
			);
			calls.push( 'sync' );
			await Promise.resolve();

			return calls;
		} )
	).toEqual( [ 'sync', 'late' ] );
} );

test( 'removes listeners and keeps others running after an error', async ( {
	page,
} ) => {
	const errors = [];

	page.on( 'pageerror', ( error ) => errors.push( error.message ) );

	await openPage( page, '', '', data );
	await page.waitForFunction( () =>
		window.graphekCookieConsent?.isReady?.()
	);

	await page.evaluate( () => {
		window.log = [];
		const api = window.graphekCookieConsent;
		const remove = api.onAccept( 'analytics', () =>
			window.log.push( 'removed' )
		);

		remove();
		api.onAccept( 'analytics', () => {
			throw new Error( 'faulty listener' );
		} );
		api.onAccept( 'analytics', () => window.log.push( 'second' ) );
		window.CookieConsent.acceptCategory( [ 'analytics' ] );
	} );

	await expect.poll( () => log( page ) ).toEqual( [ 'second' ] );
	await expect.poll( () => errors ).toEqual( [ 'faulty listener' ] );
} );

test( 'rejects invalid arguments', async ( { page } ) => {
	await openPage( page, '', '', data );

	expect(
		await page.evaluate( () => {
			try {
				window.graphekCookieConsent.onAccept( {}, () => {} );
				return 'no error';
			} catch ( error ) {
				return error.name + ': ' + error.message;
			}
		} )
	).toBe(
		'TypeError: graphekCookieConsent: expected a target and a callback.'
	);
} );

test( 'scripts released for a stored choice already see it', async ( {
	page,
	context,
} ) => {
	await context.addCookies( [
		consentCookie( [ 'necessary', 'analytics' ] ),
	] );
	await openPage(
		page,
		`<script type="text/plain" data-category="analytics">
window.duringRun = [
	window.graphekCookieConsent.isAccepted( 'analytics' ),
	window.graphekCookieConsent.getState().decided,
];
</script>`,
		'',
		data
	);

	await expect
		.poll( () => page.evaluate( () => window.duringRun ) )
		.toEqual( [ true, true ] );
} );

test( 'queued code that changes the choice notifies each listener once', async ( {
	page,
} ) => {
	await openPage(
		page,
		'',
		`<script>
window.log = [];
window.graphekCookieConsent = [ ( consent ) => {
	consent.onAccept( 'analytics', () => log.push( 'accept analytics' ) );
	consent.onChange( ( state ) => log.push( 'change ' + state.decided ) );
	window.CookieConsent.acceptCategory( [ 'analytics' ] );
} ];
window.addEventListener( 'graphek-cc:ready', () => log.push( 'ready' ) );
</script>`,
		data
	);

	await expect
		.poll( () => log( page ) )
		.toEqual( [ 'accept analytics', 'change true', 'ready' ] );
} );

test( 'code pushed by a script released during start-up runs once, when ready', async ( {
	page,
	context,
} ) => {
	await context.addCookies( [
		consentCookie( [ 'necessary', 'analytics' ] ),
	] );
	await openPage(
		page,
		`<script type="text/plain" data-category="analytics">
window.readyWhenReleased = window.graphekCookieConsent.isReady();
window.pushed = [];
window.graphekCookieConsent.push( ( consent ) =>
	window.pushed.push( consent.isReady() )
);
</script>`,
		'',
		data
	);

	await page.waitForFunction( () =>
		window.graphekCookieConsent?.isReady?.()
	);
	// Released by run(), before start(): push() had to queue the function.
	expect(
		await page.evaluate( () => [ window.readyWhenReleased, window.pushed ] )
	).toEqual( [ false, [ true ] ] );
} );

test( 'stops callbacks that keep switching the choice', async ( { page } ) => {
	const errors = [];

	page.on( 'console', ( message ) => {
		if ( 'error' === message.type() ) {
			errors.push( message.text() );
		}
	} );

	await openPage( page, '', '', data );
	await page.waitForFunction( () =>
		window.graphekCookieConsent?.isReady?.()
	);

	await page.evaluate( () => {
		const api = window.graphekCookieConsent;

		window.calls = 0;
		api.onAccept( 'analytics', () => {
			window.calls++;
			window.CookieConsent.acceptCategory( [] );
		} );
		api.onReject( 'analytics', () => {
			window.calls++;
			window.CookieConsent.acceptCategory( [ 'analytics' ] );
		} );
		window.CookieConsent.acceptCategory( [ 'analytics' ] );
	} );

	await expect
		.poll( () => errors )
		.toContain(
			'graphekCookieConsent: the choice was changed by callbacks too often.'
		);
	expect( await page.evaluate( () => window.calls ) ).toBeLessThanOrEqual(
		10
	);
} );

test( 'a callback that changes the choice does not hand out stale states', async ( {
	page,
} ) => {
	await openPage( page, '', '', data );
	await page.waitForFunction( () =>
		window.graphekCookieConsent?.isReady?.()
	);

	await page.evaluate( () => {
		window.log = [];
		const api = window.graphekCookieConsent;

		api.onAccept( 'analytics', () => {
			window.log.push( 'accept analytics' );
			window.CookieConsent.acceptCategory( [ 'analytics', 'marketing' ] );
		} );
		api.onAccept( 'marketing', () =>
			window.log.push( 'accept marketing' )
		);
		api.onChange( ( state ) =>
			window.log.push( 'change ' + state.categories.sort().join( ',' ) )
		);
		window.addEventListener( 'graphek-cc:change', ( event ) =>
			window.log.push(
				'event ' + event.detail.categories.sort().join( ',' )
			)
		);
		window.log = [];
		window.CookieConsent.acceptCategory( [ 'analytics' ] );
	} );

	await expect
		.poll( () => log( page ) )
		.toEqual( [
			'accept analytics',
			'change analytics,necessary',
			'event analytics,necessary',
			'accept marketing',
			'change analytics,marketing,necessary',
			'event analytics,marketing,necessary',
		] );
} );

test( 'warns about unknown categories and consent types without Consent Mode', async ( {
	page,
} ) => {
	const warnings = [];

	page.on( 'console', ( message ) => {
		if ( 'warning' === message.type() ) {
			warnings.push( message.text() );
		}
	} );

	const withoutConsentMode = structuredClone( data );

	delete withoutConsentMode.consentMode;
	await openPage( page, '', '', withoutConsentMode );

	await page.evaluate( () => {
		window.graphekCookieConsent.onAccept( 'analytcs', () => {} );
		window.graphekCookieConsent.onAccept(
			{ consentType: 'ad_storage' },
			() => {}
		);
	} );

	expect( warnings ).toEqual( [
		'graphekCookieConsent: unknown category "analytcs".',
		'graphekCookieConsent: Google Consent Mode is off, consent types are never granted.',
	] );
} );

/**
 * Data with services that set cookies, as rendered by Frontend::enqueue().
 *
 * @param {boolean} post Whether the page answers a POST request.
 */
const withdrawalData = ( post = false ) => {
	const result = structuredClone( data );

	result.withdrawal = { post };
	result.config.categories.analytics.services = {
		statistics: {
			label: 'Statistics',
			cookies: [ { name: '_ga' }, { name: '_ga_*' } ],
		},
	};
	result.config.categories.marketing.services = {
		pixel: {
			label: 'Pixel',
			cookies: [ { name: '_fbp' }, { name: '_ga' } ],
		},
	};

	return result;
};

// Counts page loads across reloads; survives in the tab only.
const COUNT_LOADS = `<script>
sessionStorage.loads = Number( sessionStorage.loads || 0 ) + 1;
window.addEventListener( 'cc:onChange', () => { sessionStorage.seen = document.readyState; } );
</script>`;

const loads = ( page ) =>
	page.evaluate( () => Number( window.sessionStorage.loads ) );

const siteCookies = async ( context ) =>
	( await context.cookies( 'https://site.test' ) )
		.map( ( { name } ) => name )
		.filter( ( name ) => name !== 'graphek_cc' )
		.sort();

const setCookies = ( page, ...names ) =>
	page.evaluate( ( list ) => {
		for ( const name of list ) {
			document.cookie = name + '=1; path=/';
		}
	}, names );

const accept = ( page, ...categories ) =>
	page.evaluate(
		( list ) => window.CookieConsent.acceptCategory( list ),
		categories
	);

test( 'loads the page again only after a withdrawal', async ( { page } ) => {
	await openPage( page, '', COUNT_LOADS, withdrawalData() );

	await accept( page, 'analytics' );
	await accept( page, 'analytics', 'marketing' );
	await page.waitForTimeout( 300 );
	expect( await loads( page ) ).toBe( 1 );

	// Withdrawn together with a new acceptance.
	await accept( page, 'analytics' );
	await expect.poll( () => loads( page ).catch( () => 0 ) ).toBe( 2 );
	await page.waitForFunction( () =>
		window.graphekCookieConsent?.isReady?.()
	);
	expect(
		await page.evaluate( () =>
			window.graphekCookieConsent.getState().categories.sort()
		)
	).toEqual( [ 'analytics', 'necessary' ] );
	// Listeners of the site still ran.
	expect( await page.evaluate( () => window.sessionStorage.seen ) ).toBe(
		'complete'
	);

	await page.waitForTimeout( 300 );
	expect( await loads( page ) ).toBe( 2 );
} );

test( 'loads the page again when a single service is withdrawn', async ( {
	page,
} ) => {
	const services = withdrawalData();

	services.config.categories.marketing.services.other = {
		label: 'Other',
		cookies: [],
	};
	await openPage( page, '', COUNT_LOADS, services );

	await accept( page, 'marketing' );
	await page.evaluate( () =>
		window.CookieConsent.acceptService( [ 'other' ], 'marketing' )
	);
	await expect.poll( () => loads( page ).catch( () => 0 ) ).toBe( 2 );
} );

test( 'never sends a form again after a withdrawal', async ( { page } ) => {
	await openPage( page, '', COUNT_LOADS, withdrawalData( true ) );
	await page.evaluate( () => {
		window.location.hash = 'section';
	} );
	await accept( page, 'marketing' );

	const [ request ] = await Promise.all( [
		page.waitForRequest( ( r ) => r.isNavigationRequest() ),
		accept( page ),
	] );

	expect( request.method() ).toBe( 'GET' );
	await expect.poll( () => loads( page ).catch( () => 0 ) ).toBe( 2 );
	expect( page.url() ).toBe( 'https://site.test/' );
} );

test( 'stays on the site if the path looks like another host', async ( {
	page,
} ) => {
	const address = 'https://site.test//evil.example/page?a=1';

	await openPage( page, '', COUNT_LOADS, withdrawalData( true ), address );
	await accept( page, 'marketing' );
	await accept( page );

	await expect.poll( () => loads( page ).catch( () => 0 ) ).toBe( 2 );
	expect( page.url() ).toBe( address );
} );

test( 'deletes cookies set on a parent domain', async ( { page, context } ) => {
	const services = withdrawalData();

	delete services.withdrawal;
	await openPage( page, '', '', services, 'https://shop.site.test/' );
	await accept( page, 'marketing' );
	await page.evaluate( () => {
		document.cookie = '_fbp=1; Path=/; Domain=site.test';
		document.cookie = 'other=1; Path=/; Domain=site.test';
	} );
	expect( await siteCookies( context ) ).toEqual( [ '_fbp', 'other' ] );
	await accept( page );

	expect( await siteCookies( context ) ).toEqual( [ 'other' ] );
} );

test( 'deletes cookies of rejected services on every page load', async ( {
	page,
	context,
} ) => {
	await openPage( page, '', '', withdrawalData() );

	// Without a choice nothing is deleted.
	await setCookies( page, '_fbp', '_ga', '_ga_ABC', 'other' );
	await page.reload();
	await page.waitForFunction( () =>
		window.graphekCookieConsent?.isReady?.()
	);
	expect( await siteCookies( context ) ).toEqual( [
		'_fbp',
		'_ga',
		'_ga_ABC',
		'other',
	] );

	// A script that still runs sets its cookies after the choice.
	await accept( page, 'analytics' );
	await setCookies( page, '_fbp', '_ga', '_ga_ABC' );
	await page.reload();
	// _ga is listed by the rejected pixel too, but belongs to an accepted service.
	await expect
		.poll( () => siteCookies( context ) )
		.toEqual( [ '_ga', '_ga_ABC', 'other' ] );
} );

for ( const [ name, event ] of [
	[
		'coming back from the back/forward cache',
		() =>
			window.dispatchEvent(
				new window.PageTransitionEvent( 'pageshow', {
					persisted: true,
				} )
			),
	],
	[
		'its tab is shown again',
		() => document.dispatchEvent( new window.Event( 'visibilitychange' ) ),
	],
] ) {
	test( `takes over a withdrawal made elsewhere when ${ name }`, async ( {
		page,
		context,
	} ) => {
		await openPage( page, '', COUNT_LOADS, withdrawalData() );
		await accept( page, 'analytics', 'marketing' );

		// Same choice: nothing happens.
		await page.evaluate( event );
		await page.waitForTimeout( 200 );
		expect( await loads( page ) ).toBe( 1 );

		const [ stored ] = await context.cookies( 'https://site.test' );
		const choice = JSON.parse( decodeURIComponent( stored.value ) );

		// No cookie at all is no withdrawal.
		await context.clearCookies();
		await page.evaluate( event );
		await page.waitForTimeout( 200 );
		expect( await loads( page ) ).toBe( 1 );

		choice.categories = [ 'necessary', 'analytics' ];
		choice.services.marketing = [];
		await context.addCookies( [
			{
				...stored,
				value: encodeURIComponent( JSON.stringify( choice ) ),
			},
		] );
		await page.evaluate( event );
		await expect.poll( () => loads( page ).catch( () => 0 ) ).toBe( 2 );
		await page.waitForFunction( () =>
			window.graphekCookieConsent?.isReady?.()
		);
		await page.evaluate( event );
		await page.waitForTimeout( 200 );
		expect( await loads( page ) ).toBe( 2 );
	} );
}

test( 'deletes cookies with the first rejection', async ( {
	page,
	context,
} ) => {
	await openPage( page, '', COUNT_LOADS, withdrawalData() );
	await setCookies( page, '_fbp', '_ga', '_ga_ABC', 'other' );
	await accept( page );

	expect( await siteCookies( context ) ).toEqual( [ 'other' ] );
	await page.waitForTimeout( 200 );
	expect( await loads( page ) ).toBe( 1 );
} );

test( 'a withdrawal keeps cookies an accepted service shares', async ( {
	page,
	context,
} ) => {
	const services = withdrawalData();

	// Without a new page load, which would delete them as well.
	delete services.withdrawal;
	await openPage( page, '', '', services );
	await accept( page, 'analytics', 'marketing' );
	await setCookies( page, '_fbp', '_ga' );
	await accept( page, 'analytics' );

	expect( await siteCookies( context ) ).toEqual( [ '_ga' ] );
} );

test( 'keeps cookies if a filter turned off deleting them', async ( {
	page,
	context,
} ) => {
	const services = withdrawalData();

	services.config.autoClearCookies = false;
	await openPage( page, '', '', services );
	await setCookies( page, '_fbp' );
	await accept( page );

	expect( await siteCookies( context ) ).toEqual( [ '_fbp' ] );
} );
