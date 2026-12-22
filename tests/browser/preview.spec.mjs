/**
 * Admin preview frame (src/preview/index.js), embedded like src/admin/components/Preview.js
 * does: a same-origin srcdoc frame that loads build/preview.js and gets rendered from the
 * admin page via window.graphekCcPreview().
 */
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

import { expect, test } from '@playwright/test';

import { DATA } from './fixture.mjs';

const ORIGIN = 'https://admin.test';
const root = fileURLToPath( new URL( '../../', import.meta.url ) );

const FRAME = `<!doctype html><html lang="en"><head><link rel="stylesheet" href="${ ORIGIN }/preview.css"><style id="graphek-cc-preview-theme"></style></head><body><div class="graphek-cc-preview-page"></div><script src="${ ORIGIN }/preview.js"></script></body></html>`;

const config = () => {
	const value = structuredClone( DATA.config );

	value.language.translations.en_US.consentModal.description =
		'Text <a href="https://policies.example/privacy">Privacy</a>';
	value.language.translations.en_US.preferencesModal.sections = [
		{ title: 'Intro', description: 'Choose.' },
		{
			title: 'Your consent',
			description: 'ID: <code class="graphek-cc-consent-id"></code>',
		},
	];

	return value;
};

async function openAdmin( page ) {
	await page.route( '**/*', ( route ) => {
		const url = route.request().url();

		if ( url === ORIGIN + '/' ) {
			return route.fulfill( {
				contentType: 'text/html',
				body: `<!doctype html><html><body><input id="color"><iframe id="preview" style="width:1280px;height:800px"></iframe></body></html>`,
			} );
		}

		if ( url.startsWith( ORIGIN + '/preview.' ) ) {
			const file = url.slice( ORIGIN.length + 1 );

			return route.fulfill( {
				contentType: file.endsWith( '.css' )
					? 'text/css'
					: 'application/javascript',
				body: readFileSync( root + 'build/' + file ),
			} );
		}

		return route.abort();
	} );

	await page.goto( ORIGIN + '/' );
	await page.evaluate(
		( html ) =>
			new Promise( ( resolve ) => {
				const frame = document.getElementById( 'preview' );

				frame.addEventListener( 'load', resolve, { once: true } );
				frame.srcdoc = html;
			} ),
		FRAME
	);

	return page.frameLocator( '#preview' );
}

const render = ( page, payload ) =>
	page.evaluate(
		( data ) =>
			document
				.getElementById( 'preview' )
				.contentWindow.graphekCcPreview( data ),
		payload
	);

test( 'renders the latest of quick successive updates once', async ( {
	page,
} ) => {
	const frame = await openAdmin( page );

	await render( page, {
		config: config(),
		css: '#cc-main{--cc-bg:#111111}',
		view: 'consent',
	} );
	await render( page, {
		config: config(),
		css: '#cc-main{--cc-bg:#fafafa}',
		view: 'preferences',
	} );

	await expect( frame.locator( '#cc-main .pm' ) ).toBeVisible();
	await expect( frame.locator( '#cc-main' ) ).toHaveCount( 1 );
	await expect(
		frame.locator( '#graphek-cc-preview-theme' )
	).toHaveJSProperty( 'textContent', '#cc-main{--cc-bg:#fafafa}' );
	expect(
		await frame
			.locator( '#cc-main .pm' )
			.evaluate(
				( element ) =>
					element.ownerDocument.defaultView.getComputedStyle(
						element
					).backgroundColor
			)
	).toBe( 'rgb(250, 250, 250)' );
} );

test( 'does not take the focus from the admin page', async ( { page } ) => {
	await openAdmin( page );
	await page.locator( '#color' ).focus();

	await render( page, { config: config(), css: '', view: 'consent' } );
	await render( page, { config: config(), css: '', view: 'preferences' } );
	await page.waitForTimeout( 300 );

	await expect( page.locator( '#color' ) ).toBeFocused();
} );

test( 'hides the consent ID and blocks links', async ( { page } ) => {
	const frame = await openAdmin( page );

	await render( page, { config: config(), css: '', view: 'consent' } );
	await frame.getByRole( 'link', { name: 'Privacy' } ).click();
	await expect( frame.locator( '#cc-main .cm' ) ).toBeVisible();

	await render( page, { config: config(), css: '', view: 'preferences' } );
	await expect( frame.locator( '#cc-main .pm' ) ).toBeVisible();
	await expect( frame.getByText( 'Choose.' ) ).toBeVisible();
	await expect( frame.locator( '.graphek-cc-consent-id' ) ).toBeHidden();
} );
