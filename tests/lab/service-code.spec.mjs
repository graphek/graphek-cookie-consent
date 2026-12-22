/**
 * "Code after consent" in a service card. Adding only changes the unsaved state; the tests
 * never save. The lab admin may add unfiltered HTML, so the field is editable.
 */
import { expect, test } from '@playwright/test';

import { openWithAnalyticsCategory } from './helpers.mjs';

test( 'a service card offers a code field in a monospace font', async ( {
	page,
} ) => {
	await openWithAnalyticsCategory( page );
	await page
		.getByRole( 'button', { name: /^(Add service|Dienst hinzufügen)$/ } )
		.first()
		.click();

	const dialog = page.locator( 'dialog.graphek-cc-gallery' );

	await dialog.locator( '.graphek-cc-gallery__tile--custom' ).click();
	await dialog.locator( 'input' ).first().fill( 'Code test' );
	await dialog.locator( 'button[type="submit"]' ).click();
	await expect( dialog ).toHaveJSProperty( 'open', false );

	const card = page
		.locator( '.graphek-cc-admin__services .components-card' )
		.filter( { hasText: 'Code test' } );

	await card.getByRole( 'tab', { name: /^Code/ } ).click();

	const code = card.locator( '.graphek-cc-admin__code textarea' );

	await expect( code ).toBeEditable();
	await expect( code ).toHaveAttribute( 'spellcheck', 'false' );
	await expect( code ).toHaveCSS( 'font-family', /monospace/ );

	await code.fill( 'window.chat = 1;' );
	await expect( code ).toHaveValue( 'window.chat = 1;' );

	// HTML instead of JavaScript marks the Code tab.
	const tab = card.getByRole( 'tab', { name: /^Code/ } );

	await expect( tab ).not.toHaveAccessibleName( /attention|Aufmerksamkeit/ );
	await code.fill( '<script src="https://chat.example.com/w.js"></script>' );
	await expect( tab ).toHaveAccessibleName( /attention|Aufmerksamkeit/ );
} );
