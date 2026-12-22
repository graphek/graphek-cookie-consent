/**
 * Google Consent Mode settings only show while a Google tag is configured. Adding a
 * service only changes the unsaved state; the tests never save.
 */
import { expect, test } from '@playwright/test';

import { openWithAnalyticsCategory } from './helpers.mjs';

const MODE = /^Google Consent Mode$/;

async function open( page ) {
	await openWithAnalyticsCategory( page );
}

async function removeGoogleServices( page ) {
	await page.locator( '[role="tab"][id$="-services"]' ).click();

	// Google tags by template, whatever their service ID.
	const remove = page.locator(
		'.graphek-cc-admin__services :is([data-template="google-analytics"], [data-template="google-tag-manager"], [data-template="google-ads"]) .components-card__header button.is-destructive'
	);

	// Bounded, so a click that removes nothing fails instead of hanging.
	for ( let i = 0; i < 20 && ( await remove.count() ) > 0; i++ ) {
		await remove.first().click();
	}

	await expect( remove ).toHaveCount( 0 );
}

async function addTemplate( page, name ) {
	await page
		.getByRole( 'button', { name: /^(Add service|Dienst hinzufügen)$/ } )
		.first()
		.click();

	const dialog = page.locator( 'dialog.graphek-cc-gallery' );

	await dialog.getByRole( 'searchbox' ).fill( name );
	await dialog
		.locator( '.graphek-cc-gallery__grid button' )
		.filter( { hasText: name } )
		.first()
		.click();
}

const addGoogleAnalytics = ( page ) => addTemplate( page, 'Google Analytics' );

// Independent of the saved state; the tests never save.
async function basicMode( page ) {
	await page
		.locator( '.graphek-cc-admin__google' )
		.first()
		.getByLabel(
			/^(Mode for all Google services|Modus für alle Google-Dienste)$/
		)
		.selectOption( 'basic' );
}

test( 'without Google services only a hint is shown', async ( { page } ) => {
	await open( page );
	await removeGoogleServices( page );

	await page.locator( '[role="tab"][id$="-general"]' ).click();
	await expect( page.getByLabel( MODE ) ).toHaveCount( 0 );
	await expect(
		page.getByText(
			/Google Tag Manager or Google Ads as a service|Google Tag Manager oder Google Ads als Dienst/
		)
	).toBeVisible();
} );

test( 'categories have no consent types of their own', async ( { page } ) => {
	await open( page );
	await addGoogleAnalytics( page );

	await page.locator( '[role="tab"][id$="-categories"]' ).click();
	await expect( page.getByLabel( /analytics_storage/ ) ).toHaveCount( 0 );
} );

test( 'with a Google service the settings appear', async ( { page } ) => {
	await open( page );
	await removeGoogleServices( page );
	await addGoogleAnalytics( page );

	await page.locator( '[role="tab"][id$="-general"]' ).click();
	await expect( page.getByLabel( MODE ) ).toBeVisible();
} );

test( 'an inactive Google service does not count', async ( { page } ) => {
	await open( page );
	await removeGoogleServices( page );
	await addGoogleAnalytics( page );

	await page
		.locator( '.graphek-cc-admin__services' )
		.getByRole( 'checkbox', { name: /^(Active|Aktiv)$/ } )
		.last()
		.uncheck();

	await page.locator( '[role="tab"][id$="-general"]' ).click();
	await expect( page.getByLabel( MODE ) ).toHaveCount( 0 );
} );

test( 'the service card and the General tab assign consent types to categories', async ( {
	page,
} ) => {
	await open( page );
	await removeGoogleServices( page );
	await addGoogleAnalytics( page );
	await basicMode( page );

	const card = page.locator( '[data-template="google-analytics"]' );
	const analytics = card
		.locator( '.graphek-cc-admin__google' )
		.getByLabel( /analytics_storage$/ );
	const categoryId = await card
		.getByLabel( /^(Category|Kategorie)$/ )
		.inputValue();

	// Whatever the lab grants, a type without category shows the notice.
	await analytics.selectOption( '' );

	const grant = page.getByRole( 'button', {
		name: /^(Grant missing consent types|Fehlende Consent-Typen erteilen)$/,
	} );

	// The notice sits inside the card with the card's inset.
	const inset = await card.evaluate( ( element ) => {
		const notice = element
			.querySelector( '.components-notice' )
			.getBoundingClientRect();
		const box = element.getBoundingClientRect();

		return [ notice.left - box.left, box.right - notice.right ];
	} );

	expect( Math.min( ...inset ) ).toBeGreaterThanOrEqual( 16 );

	await grant.click();
	await expect( analytics ).toHaveValue( categoryId );
	await expect( grant ).toHaveCount( 0 );

	// Strictly necessary categories only offer types that need no consent.
	await expect(
		analytics.locator( 'option[value="necessary"]' )
	).toHaveCount( 0 );

	// The General tab shows the same value.
	await page.locator( '[role="tab"][id$="-general"]' ).click();
	await expect(
		page
			.locator( '.graphek-cc-admin__consent-types' )
			.getByLabel( /analytics_storage$/ )
	).toHaveValue( categoryId );
} );

test( 'a Google service cannot be moved to a strictly necessary category', async ( {
	page,
} ) => {
	await open( page );
	await removeGoogleServices( page );
	await addGoogleAnalytics( page );

	const select = page
		.locator( '[data-template="google-analytics"]' )
		.getByLabel( /^(Category|Kategorie)$/ );

	await expect(
		select.locator( 'option[value="necessary"]' )
	).toBeDisabled();
	await expect( select.locator( 'option[value="analytics"]' ) ).toBeEnabled();
} );

test( 'the services tab is marked while a service needs attention', async ( {
	page,
} ) => {
	await open( page );
	await removeGoogleServices( page );
	await addGoogleAnalytics( page );

	const tab = page.locator( '[role="tab"][id$="-services"]' );
	const warning = tab.locator( '.graphek-cc-admin__tab-warning' );
	const card = page.locator( '[data-template="google-analytics"]' );
	const analytics = card
		.locator( '.graphek-cc-admin__google' )
		.getByLabel( /analytics_storage$/ );

	await basicMode( page );
	await analytics.selectOption(
		await card.getByLabel( /^(Category|Kategorie)$/ ).inputValue()
	);
	await expect( warning ).toHaveCount( 0 );

	await analytics.selectOption( '' );
	await expect( warning ).toBeVisible();
	await expect( tab ).toHaveAccessibleName(
		/needs attention|braucht Aufmerksamkeit/
	);
} );

test( 'the card shows the code the template adds', async ( { page } ) => {
	await open( page );
	await removeGoogleServices( page );
	await addGoogleAnalytics( page );

	const card = page.locator( '[data-template="google-analytics"]' );
	const code = card.getByLabel(
		/^(Added by the template|Von der Vorlage eingefügt)$/
	);
	const codeTab = card.getByRole( 'tab', { name: /^Code/ } );

	await codeTab.click();
	await expect( code ).toHaveJSProperty( 'readOnly', true );
	await expect( code ).toHaveValue( /gtm\.js\?id=G-XXXXXXXXXX/ );

	await card.getByRole( 'tab', { name: /^(General|Allgemein)/ } ).click();
	await card
		.getByLabel( /^(Measurement ID|Mess-ID)$/ )
		.fill( 'G-ABCDE12345' );
	await codeTab.click();
	await expect( code ).toHaveValue( /gtm\.js\?id=G-ABCDE12345/ );
} );
