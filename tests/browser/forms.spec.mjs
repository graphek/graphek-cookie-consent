/**
 * Browser tests for the reCAPTCHA form notice (src/frontend/forms.js) against the built
 * bundle.
 *
 * Run with `npm run build && npm run test:browser`.
 */
import { expect, test } from '@playwright/test';

import { DATA, openPage } from './fixture.mjs';

const API = 'https://www.google.com/recaptcha/api.js?render=KEY';

// Blocked API as rendered by ScriptBlocker, followed by a script that, like Contact Form 7
// (modules/recaptcha/index.js), calls grecaptcha.ready() once on DOMContentLoaded and
// grecaptcha.execute() on every change event.
const PAGE = `
<form id="cf7" action="/sent"><input type="hidden" name="_wpcf7_recaptcha_response" value="">
<input type="text" id="name"><button type="submit" id="send">Send</button></form>
<form id="plain" action="/sent"><button type="submit">Send</button></form>
<script type="text/plain" data-category="external" data-service="recaptcha" data-src="${ API }"></script>
<script>
document.addEventListener( 'DOMContentLoaded', () => {
	grecaptcha.ready( () => {
		document.querySelector( '[name="_wpcf7_recaptcha_response"]' ).value = 'token';
	} );
	document.addEventListener( 'change', () => {
		grecaptcha.execute( 'KEY', { action: 'contactform' } ).then( ( token ) => {
			window.changeTokens = ( window.changeTokens || 0 ) + 1;
		} );
	} );
} );
</script>`;

const errorsOf = ( page ) => {
	const errors = [];

	page.on( 'pageerror', ( error ) => errors.push( error.message ) );

	return errors;
};

test( 'shows a notice on protected forms and holds back submitting', async ( {
	page,
} ) => {
	const errors = errorsOf( page );
	const external = await openPage( page, PAGE );

	await expect( page.locator( '#cf7 > .graphek-cc-form-notice' ) ).toHaveText(
		'Protected by reCAPTCHA. Privacy policyAllow reCAPTCHA'
	);
	await expect(
		page.locator( '#plain .graphek-cc-form-notice' )
	).toHaveCount( 0 );

	// Decide in the banner first: when it opens, the banner moves the focus itself.
	await page.click( '#cc-main button[data-role="necessary"]' );
	await page.click( '#send' );
	await expect(
		page.locator( '#cf7 .graphek-cc-form-notice button' )
	).toBeFocused();
	expect( page.url() ).toBe( 'https://site.test/' );
	expect( external ).toEqual( [] );
	expect( errors ).toEqual( [] );
} );

test( 'allowing loads the API and runs callbacks queued before it', async ( {
	page,
} ) => {
	const errors = errorsOf( page );
	const external = await openPage( page, PAGE );

	await page.click( '#cf7 .graphek-cc-form-notice button' );

	await expect( page.locator( '.graphek-cc-form-notice' ) ).toHaveCount( 0 );
	await expect(
		page.locator( '[name="_wpcf7_recaptcha_response"]' )
	).toHaveValue( 'token' );
	expect( external ).toEqual( [ API ] );
	expect(
		await page.evaluate(
			() =>
				window.CookieConsent.getUserPreferences().acceptedServices
					.external
		)
	).toEqual( [ 'recaptcha' ] );
	expect( errors ).toEqual( [] );

	// Consent is kept: after a reload the queued callback runs again, without a notice.
	await page.reload();
	await expect(
		page.locator( '[name="_wpcf7_recaptcha_response"]' )
	).toHaveValue( 'token' );
	await expect( page.locator( '.graphek-cc-form-notice' ) ).toHaveCount( 0 );
	expect( errors ).toEqual( [] );
} );

test( 'withdrawing consent shows the notice again', async ( { page } ) => {
	await openPage( page, PAGE );
	await page.click( '#cf7 .graphek-cc-form-notice button' );
	await expect( page.locator( '.graphek-cc-form-notice' ) ).toHaveCount( 0 );

	await page.evaluate( () => window.CookieConsent.acceptCategory( [] ) );

	await expect(
		page.locator( '#cf7 > .graphek-cc-form-notice' )
	).toHaveCount( 1 );
} );

test( 'defines no grecaptcha without a blocked reCAPTCHA script', async ( {
	page,
} ) => {
	await openPage(
		page,
		'<form><div class="g-recaptcha"></div><button>Send</button></form>'
	);

	expect( await page.evaluate( () => typeof window.grecaptcha ) ).toBe(
		'undefined'
	);
	await expect( page.locator( '.graphek-cc-form-notice' ) ).toHaveCount( 1 );
} );

test( 'without a configured service the button opens the settings', async ( {
	page,
} ) => {
	const data = structuredClone( DATA );

	data.embeds.recaptcha = { category: 'external', service: 'unknown' };
	await openPage( page, PAGE, '', data );

	const button = page.locator( '#cf7 .graphek-cc-form-notice button' );

	await expect( button ).toHaveText( 'Settings' );
	await button.click();
	await expect( page.locator( '#cc-main .pm' ) ).toBeVisible();
} );

test( 'execute() before consent waits for the API instead of failing', async ( {
	page,
} ) => {
	const errors = errorsOf( page );

	await openPage( page, PAGE );
	await page.dispatchEvent( '#name', 'change' );
	await page.dispatchEvent( '#name', 'change' );
	expect( await page.evaluate( () => window.changeTokens ) ).toBeUndefined();

	await page.click( '#cf7 .graphek-cc-form-notice button' );

	// Every call gets its own token from the API once it has loaded.
	await expect
		.poll( () => page.evaluate( () => window.changeTokens ) )
		.toBe( 2 );
	expect( await page.evaluate( () => window.apiExecutes ) ).toBe(
		await page.evaluate( () => window.changeTokens )
	);
	expect(
		await page.evaluate(
			() => typeof window.grecaptcha.render === 'function'
		)
	).toBe( true );
	expect( errors ).toEqual( [] );
} );

test( 'forms inserted later get the notice', async ( { page } ) => {
	await openPage( page, PAGE );

	await page.evaluate( () => {
		document.body.insertAdjacentHTML(
			'beforeend',
			'<form id="late"><div class="g-recaptcha"></div></form>'
		);
	} );

	await expect(
		page.locator( '#late > .graphek-cc-form-notice' )
	).toHaveCount( 1 );
} );
