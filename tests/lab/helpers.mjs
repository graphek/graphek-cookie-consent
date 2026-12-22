/**
 * Shared steps of the lab tests. They only change the unsaved state.
 */

/**
 * Opens the settings page and makes sure an optional category with the ID "analytics"
 * exists, whatever was saved on the lab (the Google Analytics template suggests it).
 *
 * @param {import('@playwright/test').Page} page Page.
 */
export async function openWithAnalyticsCategory( page ) {
	await page.goto(
		'/wp-admin/options-general.php?page=graphek-cookie-consent'
	);
	await page.locator( '[role="tab"][id$="-categories"]' ).click();

	const categories = page.locator( '.graphek-cc-admin__categories' );
	const exists =
		( await categories
			.locator( '.components-card__header code', {
				hasText: /^analytics$/,
			} )
			.count() ) > 0;

	if ( ! exists ) {
		await categories
			.getByLabel( /^(New category ID|ID der neuen Kategorie)$/ )
			.fill( 'analytics' );
		await categories
			.getByRole( 'button', {
				name: /^(Add category|Kategorie hinzufügen)$/,
			} )
			.click();
	}

	await page.locator( '[role="tab"][id$="-services"]' ).click();
}
