/**
 * Placeholders of blocked iframes (src/frontend/embeds.js).
 *
 * The markup mimics the output of EmbedBlocker: URL attributes stashed as
 * data-graphek-cc-<attribute>, marker, category and service.
 */
import { expect, test } from '@playwright/test';

import { DATA, iframes, openPage } from './fixture.mjs';

const YOUTUBE = 'https://www.youtube.com/embed/abc';

const blocked = ( id, attributes = '' ) =>
	`<iframe id="${ id }" data-graphek-cc-embed data-category="external" ${ attributes }></iframe>`;

const youtube = ( id = 'yt' ) =>
	blocked(
		id,
		`data-service="youtube" data-graphek-cc-src="${ YOUTUBE }" width="560" height="315"`
	);

const placeholder = ( page, id ) => page.frameLocator( `#${ id }` );

const consentCookie = async ( page ) =>
	( await page.context().cookies() ).find(
		( cookie ) => cookie.name === 'graphek_cc'
	);

test( 'shows a placeholder and loads nothing without consent', async ( {
	page,
} ) => {
	const external = await openPage( page, youtube() );

	await expect( placeholder( page, 'yt' ).locator( 'p' ) ).toHaveText(
		'Content by YouTube. Privacy policy'
	);
	await expect( placeholder( page, 'yt' ).locator( 'a' ) ).toHaveAttribute(
		'href',
		'https://policies.example/privacy'
	);
	expect( await iframes( page ) ).toEqual( [
		{ id: 'yt', placeholder: true, src: null, sandbox: null },
	] );
	expect( external ).toEqual( [] );
} );

test( 'keeps the page font, including quoted font names', async ( {
	page,
} ) => {
	await openPage( page, youtube() );

	const font = await placeholder( page, 'yt' )
		.locator( 'body' )
		.evaluate( ( body ) => window.getComputedStyle( body ).fontFamily );

	expect( font ).toContain( '"Open Sans"' );
} );

test( 'escapes service names and texts', async ( { page } ) => {
	await openPage( page, '' );
	await page.evaluate( () => {
		window.graphekCookieConsentData.embeds.services.youtube.name =
			'<img src=x onerror=alert(1)>';
	} );
	// The module keeps a reference to this object and reads the name when the placeholder
	// is built, so the iframe is inserted afterwards.
	await page.evaluate( ( html ) => {
		document.body.insertAdjacentHTML( 'beforeend', html );
	}, youtube() );

	await expect( placeholder( page, 'yt' ).locator( 'p' ) ).toContainText(
		'<img src=x onerror=alert(1)>'
	);
	await expect( placeholder( page, 'yt' ).locator( 'img' ) ).toHaveCount( 0 );
} );

test( 'load once releases only this iframe and stores no consent', async ( {
	page,
} ) => {
	const external = await openPage(
		page,
		youtube( 'one' ) + youtube( 'two' )
	);

	await placeholder( page, 'one' )
		.getByRole( 'button', { name: 'Load content' } )
		.click();

	await expect( page.locator( '#one' ) ).toHaveAttribute( 'src', YOUTUBE );
	expect( ( await iframes( page ) )[ 1 ].placeholder ).toBe( true );
	expect( external ).toEqual( [ YOUTUBE ] );
	expect( await consentCookie( page ) ).toBeUndefined();

	// A later decision without this service does not block it again.
	await page.evaluate( () => window.CookieConsent.acceptCategory( [] ) );
	await expect( page.locator( '#one' ) ).toHaveAttribute( 'src', YOUTUBE );
} );

test( 'always allow accepts the service and survives a reload', async ( {
	page,
} ) => {
	const external = await openPage(
		page,
		youtube() +
			blocked(
				'map',
				'data-service="maps" data-graphek-cc-src="https://maps.example/embed"'
			)
	);

	await placeholder( page, 'yt' )
		.getByRole( 'button', { name: 'Always allow YouTube' } )
		.click();

	await expect( page.locator( '#yt' ) ).toHaveAttribute( 'src', YOUTUBE );
	expect(
		await page.evaluate(
			() =>
				window.CookieConsent.getUserPreferences().acceptedServices
					.external
		)
	).toEqual( [ 'youtube' ] );
	// The decision closes the banner.
	await expect( page.locator( '#cc-main .cm' ) ).toBeHidden();

	external.length = 0;
	await page.reload();
	await page.waitForFunction( () => window.CookieConsent );

	await expect( page.locator( '#yt' ) ).toHaveAttribute( 'src', YOUTUBE );
	expect( ( await iframes( page ) )[ 1 ].placeholder ).toBe( true );
	expect( external ).toEqual( [ YOUTUBE ] );
} );

test( 'withdrawing consent blocks the iframe again', async ( { page } ) => {
	await openPage( page, youtube() );
	await page.evaluate( () =>
		window.CookieConsent.acceptService( [ 'youtube' ], 'external' )
	);
	await expect( page.locator( '#yt' ) ).toHaveAttribute( 'src', YOUTUBE );

	await page.evaluate( () =>
		window.CookieConsent.acceptService( [], 'external' )
	);

	expect( await iframes( page ) ).toEqual( [
		{ id: 'yt', placeholder: true, src: null, sandbox: null },
	] );
	await expect( page.locator( '#yt' ) ).toHaveAttribute(
		'data-graphek-cc-src',
		YOUTUBE
	);
} );

test( 'uses the URL of lazy loaders when src is a dummy', async ( {
	page,
} ) => {
	await openPage(
		page,
		blocked(
			'rocket',
			`data-service="youtube" data-graphek-cc-src="about:blank" data-graphek-cc-data-lazy-src="${ YOUTUBE }"`
		) +
			blocked(
				'elementor',
				`data-service="youtube" data-graphek-cc-data-lazy-load="${ YOUTUBE }?x=1"`
			)
	);

	await page.evaluate( () => window.CookieConsent.acceptCategory( 'all' ) );

	await expect( page.locator( '#rocket' ) ).toHaveAttribute( 'src', YOUTUBE );
	await expect( page.locator( '#elementor' ) ).toHaveAttribute(
		'src',
		YOUTUBE + '?x=1'
	);
} );

test( 'restores sandbox before loading', async ( { page } ) => {
	await openPage(
		page,
		blocked(
			'sandboxed',
			`data-service="youtube" data-graphek-cc-src="${ YOUTUBE }" sandbox="allow-scripts"`
		)
	);

	expect( ( await iframes( page ) )[ 0 ].sandbox ).toBeNull();

	await page.evaluate( () => window.CookieConsent.acceptCategory( 'all' ) );

	expect( await iframes( page ) ).toEqual( [
		{
			id: 'sandboxed',
			placeholder: false,
			src: YOUTUBE,
			sandbox: 'allow-scripts',
		},
	] );
} );

test( 'handles iframes inserted later, e.g. from a template', async ( {
	page,
} ) => {
	const external = await openPage(
		page,
		`<template id="tpl">${ youtube( 'late' ) }</template>`
	);

	await page.evaluate( () =>
		document.body.append(
			document.getElementById( 'tpl' ).content.cloneNode( true )
		)
	);

	await expect( page.locator( '#late' ) ).toHaveAttribute( 'srcdoc', /.+/ );
	expect( external ).toEqual( [] );

	await page.evaluate( () => window.CookieConsent.acceptCategory( 'all' ) );
	await expect( page.locator( '#late' ) ).toHaveAttribute( 'src', YOUTUBE );
} );

test( 'unknown services follow their category', async ( { page } ) => {
	await openPage(
		page,
		blocked(
			'unknown',
			`data-service="not-configured" data-graphek-cc-src="${ YOUTUBE }"`
		)
	);

	// No "always allow" without a configured service.
	await expect(
		placeholder( page, 'unknown' ).locator( 'button' )
	).toHaveCount( 1 );

	await page.evaluate( () => window.CookieConsent.acceptCategory( 'all' ) );
	await expect( page.locator( '#unknown' ) ).toHaveAttribute(
		'src',
		YOUTUBE
	);
} );

const THEME = {
	light: {
		background: '#fafafa',
		text: '#111111',
		accent: '#c0392b',
		accentText: '#ffffff',
		secondary: '#eeeeee',
	},
	dark: {
		background: '#101010',
		text: '#f0f0f0',
		accent: '#e67e22',
		accentText: '#000000',
		secondary: '#222222',
	},
	radius: '2em',
};

const placeholderStyle = ( page ) =>
	placeholder( page, 'yt' )
		.locator( 'button' )
		.first()
		.evaluate( ( button ) => {
			const style = window.getComputedStyle( button );

			return {
				page: window.getComputedStyle( button.ownerDocument.body )
					.backgroundColor,
				button: style.backgroundColor,
				text: style.color,
				radius: style.borderTopLeftRadius,
			};
		} );

const withTheme = ( theme ) => {
	const data = structuredClone( DATA );

	data.embeds.theme = theme;

	return data;
};

test( 'uses the colors and radius of the consent box', async ( { page } ) => {
	await openPage( page, youtube(), '', withTheme( THEME ) );

	expect( await placeholderStyle( page ) ).toEqual( {
		page: 'rgb(250, 250, 250)',
		button: 'rgb(192, 57, 43)',
		text: 'rgb(255, 255, 255)',
		radius: '28px',
	} );
} );

test( 'uses the dark colors on dark systems', async ( { page } ) => {
	await page.emulateMedia( { colorScheme: 'dark' } );
	await openPage( page, youtube(), '', withTheme( THEME ) );

	expect( await placeholderStyle( page ) ).toMatchObject( {
		page: 'rgb(16, 16, 16)',
		button: 'rgb(230, 126, 34)',
		text: 'rgb(0, 0, 0)',
	} );
} );

test( 'stays light on dark systems without dark colors', async ( { page } ) => {
	await page.emulateMedia( { colorScheme: 'dark' } );
	await openPage(
		page,
		youtube(),
		'',
		withTheme( { ...THEME, dark: null } )
	);

	expect( await placeholderStyle( page ) ).toMatchObject( {
		page: 'rgb(250, 250, 250)',
	} );
} );

test( 'falls back to the default colors for missing or invalid values', async ( {
	page,
} ) => {
	await openPage(
		page,
		youtube(),
		'',
		withTheme( {
			light: { ...THEME.light, accent: 'red;}body{display:none' },
			dark: null,
			radius: '1rem;}',
		} )
	);

	expect( await placeholderStyle( page ) ).toEqual( {
		page: 'rgb(255, 255, 255)',
		button: 'rgb(48, 54, 60)',
		text: 'rgb(255, 255, 255)',
		radius: '6.4px',
	} );
} );
