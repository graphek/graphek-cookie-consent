/**
 * Privacy check tab: checks pages of the lab like a new visitor. Nothing is saved.
 */
import { expect, test } from '@playwright/test';

const PAGE = '/wp-admin/options-general.php?page=graphek-cookie-consent';

const openTab = async ( page ) => {
	await page.goto( PAGE );
	await page.locator( '[role="tab"][id$="-check"]' ).click();
};

test( 'the whole site is checked page by page', async ( { page } ) => {
	test.setTimeout( 120_000 );
	await openTab( page );

	const summary = page.locator( '.graphek-cc-admin__check-summary' );

	await expect( summary ).toHaveAttribute( 'role', 'status' );
	await page
		.getByRole( 'button', { name: /^(Check site|Website prüfen)$/ } )
		.click();
	await expect( summary ).toHaveText(
		/\d+ (pages? checked|Seiten? geprüft)/,
		{
			timeout: 100_000,
		}
	);

	const pages = page.locator( '.graphek-cc-admin__check-pages li' );

	// The home page comes first, each page once, none failed.
	await expect( pages.first().locator( 'a' ) ).toHaveAttribute(
		'href',
		/^https?:\/\/[^/]+\/$/
	);
	const links = await pages
		.locator( 'a' )
		.evaluateAll( ( items ) =>
			items.map( ( item ) => item.getAttribute( 'href' ) )
		);
	expect( new Set( links ).size ).toBe( links.length );
	await expect(
		page.locator( '.graphek-cc-admin__check-error' )
	).toHaveCount( 0 );

	// Results are grouped in sections with a heading each.
	await expect(
		page.getByRole( 'heading', {
			name: /^(Loads without consent|Lädt ohne Einwilligung)$/,
		} )
	).toBeVisible();
} );

test( 'a found service is added from the result and the results survive a tab switch', async ( {
	page,
} ) => {
	test.setTimeout( 60_000 );
	await openTab( page );

	await page
		.getByRole( 'textbox', {
			name: /^(Check a single page|Einzelne Seite prüfen)$/,
		} )
		.fill( '/' );
	await page
		.getByRole( 'button', { name: /^(Check page|Seite prüfen)$/ } )
		.click();
	await expect(
		page.locator( '.graphek-cc-admin__check-summary' )
	).toHaveText( /1 (page checked|Seite geprüft)/, { timeout: 50_000 } );

	const add = page
		.locator( '.graphek-cc-admin__finding' )
		.getByRole( 'button', { name: /^(Add service|Dienst .* hinzufügen)/ } )
		.first();

	test.skip(
		( await add.count() ) === 0,
		'The lab home page has no unblocked service with a template.'
	);

	await add.click();

	// The button gives way to a note that keeps the keyboard focus.
	const note = page.locator( '.graphek-cc-admin__finding-note:focus' );
	await expect( note ).toHaveText(
		/(Save and check again|Speichere und prüfe erneut)/
	);
	await expect(
		page.locator( '.graphek-cc-admin__status.is-dirty' )
	).toBeVisible();

	await page.locator( '[role="tab"][id$="-general"]' ).click();
	await page.locator( '[role="tab"][id$="-check"]' ).click();
	await expect(
		page.locator( '.graphek-cc-admin__check-pages li' )
	).toHaveCount( 1 );
	await expect(
		page.locator( '.components-notice', {
			hasText:
				/The check uses the saved settings|Die Prüfung nutzt die gespeicherten Einstellungen/,
		} )
	).toBeVisible();
} );

test( 'a page that fails is not reported as clean', async ( { page } ) => {
	test.setTimeout( 60_000 );
	await openTab( page );

	await page
		.getByRole( 'textbox', {
			name: /^(Check a single page|Einzelne Seite prüfen)$/,
		} )
		.fill( '/graphek-cc-missing-page/' );
	await page
		.getByRole( 'button', { name: /^(Check page|Seite prüfen)$/ } )
		.click();

	await expect(
		page.locator( '.graphek-cc-admin__check-summary' )
	).toHaveText(
		/^1 (page could not be checked|Seite konnte nicht geprüft werden)\.$/,
		{ timeout: 50_000 }
	);
	await expect( page.locator( '.graphek-cc-admin__check-error' ) ).toHaveText(
		/404/
	);
	await expect(
		page.getByRole( 'heading', {
			name: /^(Loads without consent|Lädt ohne Einwilligung)$/,
		} )
	).toHaveCount( 0 );
} );
