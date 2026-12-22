/**
 * Deleted default categories can be added again with their default values. The
 * test does not save, so the lab's categories stay as they are.
 */
import { expect, test } from '@playwright/test';

const PAGE = '/wp-admin/options-general.php?page=graphek-cookie-consent';
const ANALYTICS = /^(Analytics|Statistik)$/;

test( 'a deleted default category comes back with its texts and place', async ( {
	page,
} ) => {
	await page.goto( PAGE );
	await page.locator( '[role="tab"][id$="-categories"]' ).click();

	const cards = page.locator( '.graphek-cc-admin__item' );
	const analytics = cards.filter( {
		has: page.locator( 'code', { hasText: /^analytics$/ } ),
	} );

	// Without saving: delete it, if the lab still has it.
	if ( ( await analytics.count() ) > 0 ) {
		await analytics
			.getByRole( 'button', {
				name: /Remove category analytics|Kategorie analytics entfernen/,
			} )
			.click();
	}

	const defaults = page.getByRole( 'group', {
		name: /Default categories|Standardkategorien/,
	} );
	const button = defaults.getByRole( 'button', {
		name: /(Add category|Kategorie) (Analytics|Statistik)/,
	} );

	await expect( button ).toHaveText( ANALYTICS );
	await button.click();

	await expect( analytics ).toHaveCount( 1 );
	await expect( analytics.locator( 'strong' ) ).toHaveText( ANALYTICS );
	await expect( button ).toHaveCount( 0 );

	// Its default place: right after the strictly necessary category, if there is one.
	const ids = await cards.locator( 'code' ).allInnerTexts();
	expect( ids.indexOf( 'analytics' ) ).toBe(
		ids[ 0 ] === 'necessary' ? 1 : 0
	);

	// The focus does not get lost with the removed button.
	await expect(
		page
			.locator(
				'.graphek-cc-admin__defaults button, .graphek-cc-admin__add input'
			)
			.first()
	).toBeFocused();
} );

test( 'a typed default ID is announced as a default category', async ( {
	page,
} ) => {
	await page.goto( PAGE );
	await page.locator( '[role="tab"][id$="-categories"]' ).click();

	const field = page.getByLabel( /New category ID|ID der neuen Kategorie/ );

	await field.fill( 'external' );

	const taken = await page
		.locator( '.graphek-cc-admin__item code', { hasText: /^external$/ } )
		.count();

	// The field's description (useId IDs contain colons, so no CSS selector).
	await expect(
		page.locator(
			`[id="${ await field.getAttribute( 'aria-describedby' ) }"]`
		)
	).toHaveText(
		taken
			? /already exists|gibt es bereits/
			: /default category|Standardkategorie/
	);
} );
