/**
 * Elementor adapter (src/frontend/elementor.js) against a stand-in for elementorFrontend.
 *
 * The stand-in mirrors the parts the adapter relies on: utils.youtube.onApiReady() (Elementor
 * BaseLoader) set during init, and delegated click handling of lightbox attributes.
 */
import { expect, test } from '@playwright/test';

import { openPage } from './fixture.mjs';

// Elementor's frontend script runs before the deferred bundle; utils come with init().
const ELEMENTOR = `<script>
window.apiCalls = 0;
window.players = [];
window.lightboxClicks = [];
window.elementorFrontend = {};
document.addEventListener( 'DOMContentLoaded', () => {
	elementorFrontend.utils = {
		youtube: { elements: {}, onApiReady( callback ) { window.apiCalls++; callback(); } },
	};
	// Handlers of two video widgets ask for the API.
	elementorFrontend.utils.youtube.onApiReady( () => window.players.push( 'first' ) );
	elementorFrontend.utils.youtube.onApiReady( () => window.players.push( 'second' ) );
	// Elementor's delegated lightbox handler reads the attribute at click time.
	document.addEventListener( 'click', ( event ) => {
		const element = event.target.closest( '[data-elementor-lightbox]' );
		if ( element ) {
			window.lightboxClicks.push( element.id );
		}
	} );
} );
</script>`;

const WIDGET = `<div id="widget" data-graphek-cc-placeholder="elementor-video" data-graphek-cc-category="external" data-graphek-cc-service="youtube"><div class="elementor-wrapper"><div class="elementor-video"></div></div></div>`;

const GATE = `<div id="overlay" data-graphek-cc-gate="data-elementor-lightbox" data-graphek-cc-data-elementor-lightbox='{"type":"video"}' data-graphek-cc-category="external" data-graphek-cc-service="youtube">Play</div>`;

const counts = ( page ) =>
	page.evaluate( () => ( {
		apiCalls: window.apiCalls,
		players: window.players,
		lightboxClicks: window.lightboxClicks,
	} ) );

const widgetPlaceholder = ( page ) =>
	page.frameLocator( '#widget iframe[data-graphek-cc-adapter]' );

test( 'holds back the video API and shows a placeholder', async ( {
	page,
} ) => {
	await openPage( page, WIDGET, ELEMENTOR );

	await expect(
		widgetPlaceholder( page ).getByRole( 'button', {
			name: 'Always allow YouTube',
		} )
	).toBeVisible();
	expect( await counts( page ) ).toEqual( {
		apiCalls: 0,
		players: [],
		lightboxClicks: [],
	} );
} );

test( 'consent releases the queued API calls in order', async ( { page } ) => {
	await openPage( page, WIDGET, ELEMENTOR );

	await page.evaluate( () => window.CookieConsent.acceptCategory( 'all' ) );

	await expect
		.poll( () => counts( page ) )
		.toEqual( {
			apiCalls: 2,
			players: [ 'first', 'second' ],
			lightboxClicks: [],
		} );
	await expect(
		page.locator( '#widget iframe[data-graphek-cc-adapter]' )
	).toHaveCount( 0 );
} );

test( 'load once releases the API without storing consent', async ( {
	page,
} ) => {
	await openPage( page, WIDGET, ELEMENTOR );

	await widgetPlaceholder( page )
		.getByRole( 'button', { name: 'Load content' } )
		.click();

	await expect.poll( () => counts( page ) ).toMatchObject( { apiCalls: 2 } );
	expect(
		await page.evaluate( () => window.CookieConsent.validConsent() )
	).toBe( false );
	// The stub does not replace div.elementor-video: the placeholder must not come back.
	await page.evaluate(
		() =>
			new Promise( ( resolve ) =>
				window.requestAnimationFrame( () =>
					window.requestAnimationFrame( resolve )
				)
			)
	);
	await expect(
		page.locator( '#widget iframe[data-graphek-cc-adapter]' )
	).toHaveCount( 0 );
} );

test( 'a lightbox click asks first and opens the lightbox after consent', async ( {
	page,
} ) => {
	await openPage( page, GATE, ELEMENTOR );

	await page.click( '#overlay' );

	const dialog = page.locator( 'dialog.graphek-cc-dialog' );

	await expect( dialog ).toBeVisible();
	expect( ( await counts( page ) ).lightboxClicks ).toEqual( [] );

	await page
		.frameLocator( 'dialog.graphek-cc-dialog iframe' )
		.getByRole( 'button', { name: 'Load content' } )
		.click();

	await expect( dialog ).toBeHidden();
	expect( ( await counts( page ) ).lightboxClicks ).toEqual( [ 'overlay' ] );
	// Loading once restores this trigger; there is still no stored consent.
	expect(
		await page.evaluate( () => window.CookieConsent.validConsent() )
	).toBe( false );
} );

test( 'withdrawing consent closes restored lightbox triggers again', async ( {
	page,
} ) => {
	await openPage( page, GATE, ELEMENTOR );

	await page.evaluate( () =>
		window.CookieConsent.acceptService( [ 'youtube' ], 'external' )
	);
	await page.click( '#overlay' );
	expect( ( await counts( page ) ).lightboxClicks ).toEqual( [ 'overlay' ] );

	await page.evaluate( () =>
		window.CookieConsent.acceptService( [], 'external' )
	);
	await page.click( '#overlay' );

	await expect( page.locator( 'dialog.graphek-cc-dialog' ) ).toBeVisible();
	expect( ( await counts( page ) ).lightboxClicks ).toEqual( [ 'overlay' ] );
} );

test( 'restores only known gate attributes and Elementor action links', async ( {
	page,
} ) => {
	// Markup an author without unfiltered_html can save: data-* passes kses.
	await openPage(
		page,
		`<a id="forged" data-graphek-cc-gate="onmouseover href data-elementor-lightbox" data-graphek-cc-onmouseover="window.pwned = 1" data-graphek-cc-href="javascript:window.pwned = 2" data-graphek-cc-data-elementor-lightbox="{}" data-graphek-cc-category="external" data-graphek-cc-service="youtube" href="#">x</a>`,
		ELEMENTOR
	);

	await page.evaluate( () =>
		window.CookieConsent.acceptService( [ 'youtube' ], 'external' )
	);

	const forged = page.locator( '#forged' );

	await expect( forged ).toHaveAttribute( 'data-elementor-lightbox', '{}' );
	await expect( forged ).not.toHaveAttribute( 'onmouseover', /./ );
	await expect( forged ).toHaveAttribute( 'href', '#' );
	await forged.hover();
	await forged.click();
	expect( await page.evaluate( () => window.pwned ) ).toBeUndefined();
} );

test( 'withdrawing consent keeps stashed action links focusable', async ( {
	page,
} ) => {
	await openPage(
		page,
		`<a id="action" href="#" data-graphek-cc-gate="href" data-graphek-cc-href="#elementor-action:action=lightbox&amp;settings=e30=" data-graphek-cc-category="external" data-graphek-cc-service="youtube">x</a>`,
		ELEMENTOR
	);

	await page.evaluate( () =>
		window.CookieConsent.acceptService( [ 'youtube' ], 'external' )
	);
	await expect( page.locator( '#action' ) ).toHaveAttribute(
		'href',
		'#elementor-action:action=lightbox&settings=e30='
	);

	await page.evaluate( () =>
		window.CookieConsent.acceptService( [], 'external' )
	);
	await expect( page.locator( '#action' ) ).toHaveAttribute( 'href', '#' );
	await expect( page.locator( '#action' ) ).toHaveAttribute(
		'data-graphek-cc-gate',
		'href'
	);
} );

test( 'a slideshow opens with all videos of its group', async ( { page } ) => {
	const slide = ( id, group ) =>
		`<a id="${ id }" href="#" data-elementor-lightbox-slideshow="${ group }" data-graphek-cc-gate="data-elementor-lightbox-video" data-graphek-cc-data-elementor-lightbox-video="https://www.youtube.com/embed/${ id }" data-graphek-cc-category="external" data-graphek-cc-service="youtube">${ id }</a>`;

	await openPage(
		page,
		slide( 'a', 'g1' ) + slide( 'b', 'g1' ) + slide( 'c', 'g2' ),
		ELEMENTOR
	);

	await page.click( '#a' );
	await page
		.frameLocator( 'dialog.graphek-cc-dialog iframe' )
		.getByRole( 'button', { name: 'Load content' } )
		.click();

	for ( const id of [ 'a', 'b' ] ) {
		await expect( page.locator( '#' + id ) ).toHaveAttribute(
			'data-elementor-lightbox-video',
			'https://www.youtube.com/embed/' + id
		);
	}
	await expect( page.locator( '#c' ) ).toHaveAttribute(
		'data-graphek-cc-gate',
		'data-elementor-lightbox-video'
	);
	// The slideshow plays through the API, so loading once releases it as well.
	await expect.poll( () => counts( page ) ).toMatchObject( { apiCalls: 2 } );
} );

test( 'video widgets inserted later get a placeholder', async ( { page } ) => {
	await openPage( page, '', ELEMENTOR );

	await page.evaluate( ( html ) => {
		document.body.insertAdjacentHTML( 'beforeend', html );
	}, WIDGET );

	await expect(
		page.locator( '#widget iframe[data-graphek-cc-adapter]' )
	).toHaveCount( 1 );
} );
