/**
 * Browser tests for the cookie of the previous banner (src/frontend/legacy-cookie.js) against
 * the built bundle.
 *
 * Run with `npm run build && npm run test:browser`.
 */
import { expect, test } from '@playwright/test';

import { consentCookie, DATA, inlineSource, openPage } from './fixture.mjs';

const URL = 'https://site.test';

const data = structuredClone( DATA );

data.config.categories.analytics = { enabled: false, readOnly: false };
data.config.categories.marketing = { enabled: false, readOnly: false };

const LEGACY = {
	name: 'cc_cookie',
	revision: 7,
	categories: {
		necessary: [ 'necessary' ],
		analytics: [ 'analytics' ],
		ads: [ 'marketing' ],
		external: [ 'external' ],
	},
	services: { external: [ 'youtube', 'maps', 'recaptcha' ] },
	cookie: 'graphek_cc',
	cookieRevision: 1,
};

const ALL = [ 'necessary', 'analytics', 'ads', 'external' ];

/**
 * Head as printed by LegacyCookie::print(), followed by a script that records what a tag
 * in the page would read.
 *
 * @param {Object} overrides Fields of the data to replace.
 */
const head = ( overrides = {} ) => `<script>
${ inlineSource( 'stored-consent', 'legacy-cookie' ) }
graphekCcLegacyCookie(${ JSON.stringify( { ...LEGACY, ...overrides } ) });
</script>
<script>
window.cookieInHead = document.cookie;
// Categories as a tag reads them, null without the cookie.
window.readCategories = () => {
	const match = document.cookie.match( /(?:^|; )cc_cookie=([^;]*)/ );
	return match && JSON.parse( decodeURIComponent( match[ 1 ] ) ).categories;
};
</script>`;

const legacyCookies = async ( context ) =>
	( await context.cookies( URL ) ).filter(
		( { name } ) => name === 'cc_cookie'
	);

const legacyContent = async ( context ) => {
	const cookies = await legacyCookies( context );

	return cookies.length === 1
		? JSON.parse( decodeURIComponent( cookies[ 0 ].value ) )
		: null;
};

test( 'writes each choice with the previous names and revision', async ( {
	page,
	context,
} ) => {
	await openPage( page, '', head(), data );
	expect( await legacyCookies( context ) ).toEqual( [] );

	await page.evaluate( () =>
		window.CookieConsent.acceptCategory( [ 'marketing' ] )
	);
	await expect
		.poll( async () => ( await legacyContent( context ) )?.categories )
		.toEqual( [ 'necessary', 'ads' ] );

	const own = await page.evaluate( () => window.CookieConsent.getCookie() );
	const legacy = await legacyContent( context );

	expect( legacy ).toEqual( {
		...own,
		categories: [ 'necessary', 'ads' ],
		services: { necessary: [], analytics: [], ads: [], external: [] },
		revision: 7,
	} );

	// Same lifetime and scope as the cookie of this banner.
	const [ cookie ] = await legacyCookies( context );
	const ownCookie = ( await context.cookies( URL ) ).find(
		( { name } ) => name === 'graphek_cc'
	);

	expect( cookie ).toEqual( {
		...ownCookie,
		name: 'cc_cookie',
		value: cookie.value,
		secure: true,
	} );

	// Withdrawal.
	await page.evaluate( () => window.CookieConsent.acceptCategory( [] ) );
	await expect
		.poll( async () => ( await legacyContent( context ) )?.categories )
		.toEqual( [ 'necessary' ] );
} );

test( 'a category counts once all its services are accepted', async ( {
	page,
	context,
} ) => {
	await openPage(
		page,
		'',
		head( {
			categories: { necessary: [ 'necessary' ], media: [ 'external' ] },
		} ),
		data
	);
	await page.evaluate( () =>
		window.CookieConsent.acceptService( 'youtube', 'external' )
	);

	await expect
		.poll( async () => await legacyContent( context ) )
		.toMatchObject( {
			categories: [ 'necessary' ],
			services: { necessary: [], media: [ 'youtube' ] },
		} );
	expect(
		await page.evaluate( () =>
			window.CookieConsent.acceptedCategory( 'external' )
		)
	).toBe( true );

	await page.evaluate( () =>
		window.CookieConsent.acceptService( 'all', 'external' )
	);
	await expect
		.poll( async () => ( await legacyContent( context ) )?.categories )
		.toEqual( [ 'necessary', 'media' ] );
} );

test( 'is up to date for listeners and scripts loaded after consent', async ( {
	page,
} ) => {
	await openPage(
		page,
		`<script type="text/plain" data-category="marketing" data-src="https://tags.example/container.js"></script>`,
		head(),
		data
	);
	// After openPage(), whose catch-all route would answer otherwise.
	await page.route( 'https://tags.example/container.js', ( route ) =>
		route.fulfill( {
			contentType: 'application/javascript',
			body: 'window.seenByContainer = window.readCategories();',
		} )
	);
	// Registered after the listener in head, like that of a container.
	await page.evaluate( () => {
		window.addEventListener( 'cc:onConsent', () => {
			window.seenByListener = window.readCategories();
		} );
		window.CookieConsent.acceptCategory( 'all' );
	} );
	await page.waitForFunction(
		() => window.seenByListener && window.seenByContainer
	);

	expect(
		await page.evaluate( () => [
			window.seenByListener,
			window.seenByContainer,
		] )
	).toEqual( [ ALL, ALL ] );
} );

test( 'deletes a choice made in the previous banner before any script', async ( {
	page,
	context,
} ) => {
	const old = {
		...consentCookie( { categories: [ 'necessary', 'analytics', 'ads' ] } ),
		name: 'cc_cookie',
	};

	// Host only, and on the domain as CookieConsent sets it.
	await context.addCookies( [
		old,
		{ ...old, url: undefined, domain: '.site.test', path: '/' },
	] );
	expect( await legacyCookies( context ) ).toHaveLength( 2 );

	await openPage( page, '', head(), data );

	expect( await page.evaluate( () => window.cookieInHead ) ).toBe( '' );
	expect( await legacyCookies( context ) ).toEqual( [] );
} );

test( 'deletes the cookie of a parent domain', async ( { page, context } ) => {
	const { value } = consentCookie( { categories: [ 'necessary', 'ads' ] } );

	await context.addCookies( [
		{ name: 'cc_cookie', value, domain: '.site.test', path: '/' },
	] );
	await page.route( 'https://shop.site.test/', ( route ) =>
		route.fulfill( { contentType: 'text/html', body: head() } )
	);
	await page.goto( 'https://shop.site.test/' );

	expect( await page.evaluate( () => window.cookieInHead ) ).toBe( '' );
	expect( await legacyCookies( context ) ).toEqual( [] );
} );

test( 'listeners registered before the bundle see the new state', async ( {
	page,
} ) => {
	const listeners = `<script>
window.seen = {};
for ( const type of [ 'cc:onFirstConsent', 'cc:onConsent', 'cc:onChange' ] ) {
	window.addEventListener( type, () => {
		window.seen[ type ] = window.readCategories();
	} );
}
</script>`;

	await openPage( page, '', head() + listeners, data );
	await page.evaluate( () => window.CookieConsent.acceptCategory( 'all' ) );
	await expect
		.poll( () => page.evaluate( () => window.seen ) )
		.toEqual( { 'cc:onFirstConsent': ALL, 'cc:onConsent': ALL } );

	await page.evaluate( () => window.CookieConsent.acceptCategory( [] ) );
	await expect
		.poll( () => page.evaluate( () => window.seen[ 'cc:onChange' ] ) )
		.toEqual( [ 'necessary' ] );
} );

test( 'restores the cookie for returning visitors in head', async ( {
	page,
	context,
} ) => {
	await context.addCookies( [ consentCookie() ] );
	await openPage( page, '', head(), data );

	expect(
		decodeURIComponent( await page.evaluate( () => window.cookieInHead ) )
	).toContain( 'cc_cookie={"categories":["necessary","analytics"]' );
	expect( ( await legacyContent( context ) ).revision ).toBe( 7 );
} );

test( 'a choice for an older revision does not count', async ( {
	page,
	context,
} ) => {
	await context.addCookies( [ consentCookie() ] );
	await openPage( page, '', head( { cookieRevision: 2 } ), {
		...data,
		config: { ...data.config, revision: 2 },
	} );

	expect( await legacyCookies( context ) ).toEqual( [] );
} );

test( 'a shared previous name needs all of its categories', async ( {
	page,
	context,
} ) => {
	const shared = head( {
		categories: {
			necessary: [ 'necessary' ],
			ads: [ 'marketing', 'external' ],
		},
	} );

	await openPage( page, '', shared, data );
	await page.evaluate( () =>
		window.CookieConsent.acceptCategory( [ 'marketing' ] )
	);
	await expect
		.poll( async () => ( await legacyContent( context ) )?.categories )
		.toEqual( [ 'necessary' ] );

	await page.evaluate( () =>
		window.CookieConsent.acceptCategory( [ 'marketing', 'external' ] )
	);
	await expect
		.poll( async () => ( await legacyContent( context ) )?.categories )
		.toEqual( [ 'necessary', 'ads' ] );
} );

test( 'does nothing when the option is off', async ( { page, context } ) => {
	await openPage( page, '', '', data );
	await page.evaluate( () => window.CookieConsent.acceptCategory( 'all' ) );
	await page.waitForTimeout( 100 );

	expect( await legacyCookies( context ) ).toEqual( [] );
} );
