/**
 * Categories tab. The tests never save.
 */
import { expect, test } from '@playwright/test';

test( 'the add button lines up with the ID field', async ( { page } ) => {
	await page.goto(
		'/wp-admin/options-general.php?page=graphek-cookie-consent'
	);
	await page.locator( '[role="tab"][id$="-categories"]' ).click();

	const field = page.getByLabel(
		/^(New category ID|ID der neuen Kategorie)$/
	);
	const button = page.getByRole( 'button', {
		name: /^(Add category|Kategorie hinzufügen)$/,
	} );

	await expect( field ).toBeVisible();
	await expect( field ).toHaveAccessibleDescription( /data-category/ );

	const a = await field.boundingBox();
	const b = await button.boundingBox();

	expect( Math.abs( a.y - b.y ) ).toBeLessThanOrEqual( 1 );
	expect( Math.abs( a.height - b.height ) ).toBeLessThanOrEqual( 1 );
} );

test( 'an existing ID explains why the button is disabled', async ( {
	page,
} ) => {
	await page.goto(
		'/wp-admin/options-general.php?page=graphek-cookie-consent'
	);
	await page.locator( '[role="tab"][id$="-categories"]' ).click();

	const field = page.getByLabel(
		/^(New category ID|ID der neuen Kategorie)$/
	);

	await field.fill( 'necessary' );
	await expect( field ).toHaveAccessibleDescription(
		/already exists|gibt es bereits/
	);
	await expect(
		page.getByRole( 'button', {
			name: /^(Add category|Kategorie hinzufügen)$/,
		} )
	).toBeDisabled();
} );
