/**
 * Template gallery on the services tab (src/admin/components/ServiceGallery.js).
 * Adding only changes the unsaved state; the tests never save.
 */
import { expect, test } from '@playwright/test';

import { openWithAnalyticsCategory } from './helpers.mjs';

const ADD = /^(Add service|Dienst hinzufügen)$/;

async function openServices( page ) {
	await openWithAnalyticsCategory( page );
	await page.getByRole( 'button', { name: ADD } ).first().click();

	const dialog = page.locator( 'dialog.graphek-cc-gallery' );

	await expect( dialog ).toHaveJSProperty( 'open', true );

	return dialog;
}

test( 'opens as a modal with the search focused and closes with Esc', async ( {
	page,
} ) => {
	const dialog = await openServices( page );

	await expect( dialog.getByRole( 'searchbox' ) ).toBeFocused();
	expect(
		await dialog.evaluate( ( element ) => element.matches( ':modal' ) )
	).toBe( true );

	await page.keyboard.press( 'Escape' );

	await expect( dialog ).toHaveJSProperty( 'open', false );
	await expect(
		page.getByRole( 'button', { name: ADD } ).first()
	).toBeFocused();
} );

test( 'search filters the tiles and announces the count inside the dialog', async ( {
	page,
} ) => {
	const dialog = await openServices( page );

	await dialog.getByRole( 'searchbox' ).fill( 'spotify' );

	await expect(
		dialog.locator( '.graphek-cc-gallery__grid button' )
	).toHaveCount( 1 );
	await expect( dialog.locator( '[role="status"]' ) ).toHaveText( /^1 / );

	await dialog.getByRole( 'searchbox' ).fill( 'no-such-service-xyz' );

	await expect( dialog.locator( '.graphek-cc-gallery__grid' ) ).toHaveCount(
		0
	);
	await expect(
		dialog.locator( '.graphek-cc-gallery__tile--custom' )
	).toBeVisible();
} );

test( 'a tile adds the service and closes the dialog', async ( { page } ) => {
	const dialog = await openServices( page );

	await dialog.getByRole( 'searchbox' ).fill( 'typeform' );
	await dialog.locator( '.graphek-cc-gallery__grid button' ).click();

	await expect( dialog ).toHaveJSProperty( 'open', false );
	await expect( page.locator( '#a11y-speak-polite' ) ).toContainText(
		'Typeform'
	);
	await expect( page.getByText( 'Typeform' ).first() ).toBeVisible();
} );

test( 'a custom service gets an ID from its name', async ( { page } ) => {
	const dialog = await openServices( page );

	await dialog.locator( '.graphek-cc-gallery__tile--custom' ).click();

	const name = dialog.locator( 'input' ).first();

	await expect( name ).toBeFocused();
	await name.fill( 'Mein Chat-Widget' );
	await dialog.locator( '.graphek-cc-gallery__advanced summary' ).click();
	await expect(
		dialog.locator( '.graphek-cc-gallery__advanced input' )
	).toHaveValue( 'mein-chat-widget' );

	await dialog.locator( 'button[type="submit"]' ).click();

	await expect( dialog ).toHaveJSProperty( 'open', false );
	await expect( page.getByText( 'Mein Chat-Widget' ).first() ).toBeVisible();
} );

test( 'without an optional category only necessary templates can be added', async ( {
	page,
} ) => {
	await page.goto(
		'/wp-admin/options-general.php?page=graphek-cookie-consent'
	);
	// Remove all optional categories in the unsaved state.
	await page.locator( '[role="tab"][id$="-categories"]' ).click();

	// Every category except the strictly necessary one (ID "necessary" on the lab).
	const optional = page.locator(
		'.graphek-cc-admin__categories button.is-destructive:not([aria-label*=" necessary "]):not([aria-label$=" necessary"])'
	);

	while ( ( await optional.count() ) > 0 ) {
		await optional.first().click();
	}

	await page.locator( '[role="tab"][id$="-services"]' ).click();
	await page.getByRole( 'button', { name: ADD } ).first().click();

	const dialog = page.locator( 'dialog.graphek-cc-gallery' );

	await expect(
		dialog.locator( '.components-notice.is-warning' )
	).toBeVisible();
	await expect( dialog.getByRole( 'searchbox' ) ).toHaveAccessibleDescription(
		/./
	);
	await dialog.getByRole( 'searchbox' ).fill( 'hcaptcha' );
	await expect(
		dialog.locator( '.graphek-cc-gallery__grid button' )
	).toBeEnabled();
	await dialog.getByRole( 'searchbox' ).fill( 'matomo' );
	await expect(
		dialog.locator( '.graphek-cc-gallery__grid button' )
	).toBeDisabled();
	await expect(
		dialog.locator( '.graphek-cc-gallery__tile--custom' )
	).toBeDisabled();
} );

test( 'the close button and a click outside close the dialog', async ( {
	page,
} ) => {
	let dialog = await openServices( page );

	await dialog.locator( '.graphek-cc-gallery__header button' ).click();
	await expect( dialog ).toHaveJSProperty( 'open', false );

	dialog = await openServices( page );
	await page.mouse.click( 5, 5 );
	await expect( dialog ).toHaveJSProperty( 'open', false );
} );

test( 'the custom service comes before the templates', async ( { page } ) => {
	const dialog = await openServices( page );
	const custom = await dialog
		.locator( '.graphek-cc-gallery__tile--custom' )
		.boundingBox();
	const firstTemplate = await dialog
		.locator( '.graphek-cc-gallery__grid button' )
		.first()
		.boundingBox();

	expect( custom.y + custom.height ).toBeLessThanOrEqual( firstTemplate.y );

	// Also the first keyboard stop after the search field.
	await expect( dialog.getByRole( 'searchbox' ) ).toBeFocused();
	await page.keyboard.press( 'Tab' );
	await expect(
		dialog.locator( '.graphek-cc-gallery__tile--custom' )
	).toBeFocused();
} );
