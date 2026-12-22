/**
 * Browser tests for reopening the settings: the optional floating button
 * (src/frontend/floating-button.js) and links in the page, against the built bundle.
 *
 * Run with `npm run build && npm run test:browser`.
 */
import { expect, test } from '@playwright/test';

import { DATA, openPage } from './fixture.mjs';

const WITH_BUTTON = {
	...DATA,
	floating: { position: 'right', label: 'Cookie settings' },
};

const button = ( page ) =>
	page.getByRole( 'button', { name: 'Cookie settings', exact: true } );

test( 'there is no floating button unless it is switched on', async ( {
	page,
} ) => {
	await openPage( page, '' );
	await page.click( '#cc-main button[data-role="all"]' );

	await expect( page.locator( '.graphek-cc-floating' ) ).toHaveCount( 0 );
} );

test( 'the button appears after the choice and reopens the settings', async ( {
	page,
} ) => {
	await openPage( page, '', '', WITH_BUTTON );

	// While the banner asks, the button would only compete with it.
	await expect(
		page.locator( '#cc-main button[data-role="all"]' )
	).toBeVisible();
	await expect( button( page ) ).toBeHidden();

	await page.click( '#cc-main button[data-role="necessary"]' );
	await expect( button( page ) ).toBeVisible();

	const box = await button( page ).boundingBox();
	const width = page.viewportSize().width;

	expect( box.width ).toBeGreaterThanOrEqual( 44 );
	expect( Math.round( width - ( box.x + box.width ) ) ).toBe( 16 );

	await button( page ).focus();
	await page.keyboard.press( 'Enter' );
	await expect( page.locator( '#cc-main .pm' ) ).toBeVisible();
	// The library moves the focus into the dialog after its animation (200 ms).
	await expect
		.poll( () =>
			page.evaluate( () => {
				const dialog = document.querySelector( '#cc-main .pm' );
				return dialog.contains( dialog.ownerDocument.activeElement );
			} )
		)
		.toBe( true );

	// Closing the dialog returns the focus to the button.
	await page.keyboard.press( 'Escape' );
	await expect( page.locator( '#cc-main .pm' ) ).toBeHidden();
	await expect( button( page ) ).toBeFocused();

	// Returning visitors with a stored choice see it right away.
	await page.reload();
	await expect( button( page ) ).toBeVisible();
} );

test( 'theme styles for buttons do not change the floating button', async ( {
	page,
} ) => {
	// Like the reset of Hello Elementor.
	const theme = `<style>[type=button],button{border:1px solid #c36;border-radius:3px;padding:.5rem 1rem;color:#c36;width:200px}
button:focus,button:hover{background-color:#c36;color:#fff}</style>`;

	await openPage( page, '', theme, WITH_BUTTON );
	await page.click( '#cc-main button[data-role="necessary"]' );
	await button( page ).focus();

	const style = await button( page ).evaluate( ( element ) => {
		const computed = window.getComputedStyle( element );

		return {
			width: computed.width,
			radius: computed.borderTopLeftRadius,
			background: computed.backgroundColor,
		};
	} );

	expect( style ).toEqual( {
		width: '44px',
		radius: '50%',
		background: 'rgb(255, 255, 255)',
	} );
} );

test( 'links in the footer reopen the settings, also those of CCM19', async ( {
	page,
} ) => {
	const links = [
		'cookie-settings',
		'CCM.openWidget',
		'ccm19-cookie-einstellungen',
	];

	await openPage(
		page,
		links
			.map(
				( anchor ) =>
					`<a href="/impressum/#${ anchor }">${ anchor }</a>`
			)
			.join( '' )
	);
	await page.click( '#cc-main button[data-role="necessary"]' );

	for ( const anchor of links ) {
		await page.getByRole( 'link', { name: anchor, exact: true } ).click();
		await expect( page.locator( '#cc-main .pm' ) ).toBeVisible();
		// The page stays: the link does not navigate.
		expect( new URL( page.url() ).pathname ).toBe( '/' );

		await page.keyboard.press( 'Escape' );
		await expect( page.locator( '#cc-main .pm' ) ).toBeHidden();
	}
} );
