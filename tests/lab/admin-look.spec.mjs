/**
 * Structure of the settings page: the General and Texts tabs in groups with
 * headings, category and service cards with labels in their header.
 */
import { expect, test } from '@playwright/test';

const PAGE = '/wp-admin/options-general.php?page=graphek-cookie-consent';

const dot = ( chip ) =>
	chip
		.locator( '.graphek-cc-admin__chip-dot' )
		.evaluate(
			( element ) => window.getComputedStyle( element ).backgroundColor
		);

test( 'the General tab groups its settings under headings', async ( {
	page,
} ) => {
	await page.goto( PAGE );

	const sections = page.locator(
		'.components-tab-panel__tab-content .graphek-cc-admin__section'
	);

	await expect( sections ).toHaveCount( 5 );

	for ( const section of await sections.all() ) {
		await expect(
			section.getByRole( 'heading', { level: 2 } )
		).toHaveCount( 1 );
		// The icon is decoration only.
		await expect(
			section.locator( '.graphek-cc-admin__section-icon .dashicon' )
		).toHaveAttribute( 'aria-hidden', 'true' );
	}
} );

test( 'the Texts tab groups its fields, blocked content has its own section', async ( {
	page,
} ) => {
	await page.goto( PAGE );
	await page.locator( '[role="tab"][id$="-texts"]' ).click();

	const titles = page.locator(
		'.components-tab-panel__tab-content .graphek-cc-admin__section-title'
	);

	await expect( titles ).toHaveText( [
		/^(Language and default texts|Sprache und Standardtexte)$/,
		/^(Banner)$/,
		/^(Settings dialog|Einstellungsdialog)$/,
		/^(Cookie tables|Cookie-Tabellen)$/,
		/^(Blocked content|Blockierte Inhalte)$/,
		/^(Forms with reCAPTCHA|Formulare mit reCAPTCHA)$/,
	] );

	// Every text field once, each in a named group.
	await expect(
		page
			.locator( '.components-tab-panel__tab-content' )
			.getByRole( 'textbox' )
	).toHaveCount( 27 );

	// The group names the fields for screen readers: the same label appears
	// under blocked content and reCAPTCHA.
	const blocked = page.getByRole( 'group', {
		name: /^(Blocked content|Blockierte Inhalte)$/,
	} );

	await expect(
		blocked.getByRole( 'textbox', {
			name: /^(Notice|Hinweis) \(\{service\}/,
		} )
	).toHaveCount( 1 );
	await expect( blocked.getByRole( 'textbox' ) ).toHaveCount( 3 );
} );

// Every box has the same header: icon, heading. Category and service entries
// are list items with their own header.
for ( const tab of [
	'general',
	'categories',
	'texts',
	'consent-log',
	'check',
	'developers',
] ) {
	test( `boxes on the ${ tab } tab have an icon header`, async ( {
		page,
	} ) => {
		await page.goto( PAGE );
		await page.locator( `[role="tab"][id$="-${ tab }"]` ).click();

		const content = page.locator( '.components-tab-panel__tab-content' );

		// Wait until loaded boxes (consent log) are there.
		await expect( content.locator( '.components-spinner' ) ).toHaveCount(
			0
		);

		const boxes = content.locator(
			'.components-card:not(.graphek-cc-admin__item):not(.components-card .components-card)'
		);

		await expect( boxes.first() ).toBeVisible();
		for ( const box of await boxes.all() ) {
			await expect(
				box.locator(
					'.components-card__header .graphek-cc-admin__section-icon'
				)
			).toHaveCount( 1 );
		}
	} );
}

test( 'the boxes in the sidebar have an icon header', async ( { page } ) => {
	await page.goto( PAGE );

	for ( const tab of [ 'general', 'developers' ] ) {
		await page.locator( `[role="tab"][id$="-${ tab }"]` ).click();

		const boxes = page.locator(
			'.graphek-cc-admin__sidebar .components-card'
		);

		await expect( boxes ).toHaveCount( 2 );
		for ( const box of await boxes.all() ) {
			await expect(
				box.locator( '.graphek-cc-admin__section-icon' )
			).toHaveCount( 1 );
		}
	}
} );

test( 'a box without content shows its header only', async ( { page } ) => {
	await page.goto( PAGE );
	await page.locator( '[role="tab"][id$="-texts"]' ).click();

	const first = page
		.locator(
			'.components-tab-panel__tab-content .graphek-cc-admin__section'
		)
		.first();
	const languages = await page.evaluate(
		() => window.graphekCookieConsentAdmin.languages.length
	);

	// The lab has one language: no language select, no empty body.
	test.skip( languages > 1, 'The site offers several languages.' );
	await expect( first.locator( '.components-card__body' ) ).toBeHidden();
	await expect( first.locator( '.components-card__header' ) ).toHaveCSS(
		'border-bottom-width',
		'0px'
	);
} );

test( 'strictly necessary categories are marked, each card counts its services', async ( {
	page,
} ) => {
	await page.goto( PAGE );
	await page.locator( '[role="tab"][id$="-categories"]' ).click();

	const cards = page.locator( '.graphek-cc-admin__item' );
	const necessary = cards.filter( {
		has: page.locator( 'code', { hasText: /^necessary$/ } ),
	} );

	await expect( necessary.locator( '.dashicons-lock' ) ).toHaveCount( 1 );
	// No colored stripe on the cards.
	expect(
		await necessary.evaluate(
			( element ) =>
				window.getComputedStyle( element, '::before' ).content
		)
	).toBe( 'none' );
	// The service count names how many services use the category.
	await expect(
		necessary.locator( '.graphek-cc-admin__meta' ).last()
	).toHaveText( /\d/ );
} );

test( 'service cards name their category, one color per category', async ( {
	page,
} ) => {
	await page.goto( PAGE );
	await page.locator( '[role="tab"][id$="-services"]' ).click();

	// A missing category has a warning chip.
	const chips = page.locator(
		'.graphek-cc-admin__category-chip:not(.graphek-cc-tone--warning)'
	);

	test.skip(
		( await chips.count() ) === 0,
		'The lab has no service with an existing category.'
	);

	const colors = {};

	for ( const chip of await chips.all() ) {
		const name = ( await chip.innerText() ).trim();

		colors[ name ] ??= await dot( chip );
		expect( await dot( chip ) ).toBe( colors[ name ] );
	}
} );
