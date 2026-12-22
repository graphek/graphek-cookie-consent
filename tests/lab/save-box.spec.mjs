/**
 * The save box stays in view while scrolling: at the side below the admin bar on wide
 * screens, at the bottom edge on narrow ones.
 */
import { expect, test } from '@playwright/test';

async function openTexts( page, width ) {
	await page.setViewportSize( { width, height: 700 } );
	await page.goto(
		'/wp-admin/options-general.php?page=graphek-cookie-consent'
	);
	// The texts tab is long on any site.
	await page.locator( '[role="tab"][id$="-texts"]' ).click();

	// Without a page taller than the viewport the test would prove nothing.
	expect(
		await page.evaluate(
			() =>
				document.documentElement.scrollHeight > window.innerHeight + 500
		)
	).toBe( true );

	return page.locator( '.graphek-cc-admin__sidebar' );
}

const SAVE = { name: /^(Save settings|Einstellungen speichern)$/ };

test( 'the save box sticks below the admin bar on wide screens', async ( {
	page,
} ) => {
	const box = await openTexts( page, 1440 );

	await page.evaluate( () => window.scrollTo( 0, 600 ) );
	await expect
		.poll( () => page.evaluate( () => window.scrollY ) )
		.toBe( 600 );

	await expect( box.getByRole( 'button', SAVE ) ).toBeInViewport();
	expect( Math.round( ( await box.boundingBox() ).y ) ).toBe( 48 );
} );

test( 'the save box sticks to the bottom on narrow screens', async ( {
	page,
} ) => {
	const box = await openTexts( page, 800 );

	// Before scrolling: in view although the page goes on below.
	await expect( box.getByRole( 'button', SAVE ) ).toBeInViewport();

	await page.evaluate( () => window.scrollTo( 0, 600 ) );
	await expect( box.getByRole( 'button', SAVE ) ).toBeInViewport();

	const { y, height } = await box.boundingBox();

	expect( Math.round( y + height ) ).toBe( 700 );
} );

test( 'the developer tab shows an info box in place of the save box', async ( {
	page,
} ) => {
	await page.setViewportSize( { width: 1440, height: 900 } );
	await page.goto(
		'/wp-admin/options-general.php?page=graphek-cookie-consent'
	);

	const box = page.locator( '.graphek-cc-admin__sidebar' );
	const saveBox = await box.boundingBox();

	await page.locator( '[role="tab"][id$="-developers"]' ).click();

	await expect( box ).toHaveClass( /graphek-cc-admin__sidebar--info/ );
	await expect( box ).toContainText(
		/nothing here is saved|hier wird nichts gespeichert/
	);
	await expect( box.getByRole( 'button', SAVE ) ).toHaveCount( 0 );

	// Same place as the save box: no layout jump between the tabs.
	const infoBox = await box.boundingBox();

	expect( Math.abs( infoBox.x - saveBox.x ) ).toBeLessThanOrEqual( 1 );
	expect( Math.abs( infoBox.y - saveBox.y ) ).toBeLessThanOrEqual( 1 );
	expect( Math.abs( infoBox.width - saveBox.width ) ).toBeLessThanOrEqual(
		1
	);
} );

test( 'the appearance button sits in the tab bar, the box level with the content', async ( {
	page,
} ) => {
	await page.setViewportSize( { width: 1440, height: 900 } );
	await page.goto(
		'/wp-admin/options-general.php?page=graphek-cookie-consent'
	);

	const tabs = page.locator( '.components-tab-panel__tabs' );
	const content = page.locator( '.components-tab-panel__tab-content' );
	const tools = page.locator( '.graphek-cc-admin__tools button' );
	const box = page.locator( '.graphek-cc-admin__sidebar' );

	await expect( tools ).toHaveText(
		/^(Preview and appearance|Vorschau und Darstellung)$/
	);

	const tabBar = await tabs.boundingBox();
	const button = await tools.boundingBox();
	const main = await content.boundingBox();
	const side = await box.boundingBox();

	// Vertically centered in the tab bar, right of it.
	expect(
		Math.abs(
			button.y + button.height / 2 - ( tabBar.y + tabBar.height / 2 )
		)
	).toBeLessThanOrEqual( 1 );
	expect( button.x ).toBeGreaterThan( tabBar.x + tabBar.width );

	// The first card of the tab content and the save box start level.
	const firstCard = await content
		.locator( '.components-card' )
		.first()
		.boundingBox();

	expect( Math.abs( firstCard.y - side.y ) ).toBeLessThanOrEqual( 1 );
	expect( main.y ).toBeLessThan( side.y );

	// The developer tab keeps the button in its tab bar.
	await page.locator( '[role="tab"][id$="-developers"]' ).click();
	await expect( tools ).toBeInViewport();
} );

// Narrowest width with two columns, on a tab with the save box and one with the
// info box.
for ( const tab of [ 'general', 'developers' ] ) {
	test( `the tabs do not run under the appearance button (${ tab })`, async ( {
		page,
	} ) => {
		await page.setViewportSize( { width: 1281, height: 900 } );
		await page.goto(
			'/wp-admin/options-general.php?page=graphek-cookie-consent'
		);
		await page.locator( `[role="tab"][id$="-${ tab }"]` ).click();

		const button = await page
			.locator( '.graphek-cc-admin__tools button' )
			.boundingBox();
		const lastTab = await page
			.locator( '[role="tab"]' )
			.last()
			.boundingBox();

		expect(
			lastTab.x + lastTab.width <= button.x ||
				lastTab.y >= button.y + button.height
		).toBe( true );
	} );
}

test( 'the keyboard reaches the appearance button before the tabs', async ( {
	page,
} ) => {
	await page.goto(
		'/wp-admin/options-general.php?page=graphek-cookie-consent'
	);

	await expect(
		page.locator( '.graphek-cc-admin__tools button' )
	).toBeVisible();

	const order = await page.evaluate( () => {
		const button = document.querySelector(
			'.graphek-cc-admin__tools button'
		);
		const tab = document.querySelector( '[role="tab"]' );

		return button.compareDocumentPosition( tab );
	} );

	// DOCUMENT_POSITION_FOLLOWING: the tab comes after the button.
	expect( order & 4 ).toBe( 4 );
} );

test( 'the info box stays in the flow on narrow screens', async ( {
	page,
} ) => {
	await page.setViewportSize( { width: 800, height: 700 } );
	await page.goto(
		'/wp-admin/options-general.php?page=graphek-cookie-consent'
	);
	await page.locator( '[role="tab"][id$="-developers"]' ).click();

	const box = page.locator( '.graphek-cc-admin__sidebar--info' );

	await expect( box ).toBeVisible();
	expect(
		await box.evaluate(
			( element ) => getComputedStyle( element ).position
		)
	).toBe( 'static' );
	await expect( box.locator( 'h2' ).first() ).toBeVisible();
	await expect( box.locator( '.graphek-cc-shortcodes' ) ).toBeVisible();
} );

test( 'the shortcodes sit below the save box, ready to copy', async ( {
	page,
} ) => {
	await page.setViewportSize( { width: 1440, height: 900 } );
	await page.goto(
		'/wp-admin/options-general.php?page=graphek-cookie-consent'
	);

	const box = page.locator( '.graphek-cc-admin__sidebar' );
	const shortcodes = box.getByRole( 'region', { name: 'Shortcodes' } );
	const copy = shortcodes.getByRole( 'button', {
		name: /^(Copy|Kopieren) \[graphek_cookie_list\]$|^\[graphek_cookie_list\] kopieren$/,
	} );

	await expect( shortcodes ).toContainText( '[graphek_cookie_list]' );
	await expect( shortcodes ).toContainText( '[graphek_cookie_settings]' );

	// Below the save button, both in view.
	const save = await box.getByRole( 'button', SAVE ).boundingBox();
	const card = await shortcodes.boundingBox();

	expect( card.y ).toBeGreaterThan( save.y + save.height );
	await expect( copy ).toBeInViewport();

	// clipboard.js works without HTTPS; the announcement only comes after a
	// successful copy.
	await copy.click();
	await expect( page.locator( '#a11y-speak-polite' ) ).toHaveText(
		/^(Shortcode copied|Shortcode kopiert)\.$/
	);

	// Narrow screens: not in the bar at the bottom edge, which stays small.
	await page.setViewportSize( { width: 800, height: 700 } );
	await expect( shortcodes ).toBeHidden();
} );
