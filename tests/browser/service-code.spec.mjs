/**
 * Browser tests for the code of a service (Snippets::print_code()) against the built bundle.
 *
 * Run with `npm run build && npm run test:browser`.
 */
import { expect, test } from '@playwright/test';

import { openPage } from './fixture.mjs';

// As printed by Snippets::print_code() for the code
// var scripts = [ 1, 2 ]; for ( var i = 0; i<scripts.length; i++ ) window.ran = ( window.ran || 0 ) + 1;
// window.text = "</script><!--";
const PAGE = `
<script type="text/plain" data-category="external" data-service="youtube">
var scripts = [ 1, 2 ]; for ( var i = 0; i<\\u0073cripts.length; i++ ) window.ran = ( window.ran || 0 ) + 1;
window.text = "</\\u0073cript><\\u0021--";
</script>`;

test( 'runs the code of a service only after consent', async ( { page } ) => {
	await openPage( page, PAGE );

	await expect(
		page.locator( '#cc-main button[data-role="all"]' )
	).toBeVisible();
	expect( await page.evaluate( () => window.ran ) ).toBeUndefined();

	await page.click( '#cc-main button[data-role="all"]' );

	await expect.poll( () => page.evaluate( () => window.ran ) ).toBe( 2 );
	expect( await page.evaluate( () => window.text ) ).toBe( '</script><!--' );

	// A returning visitor: runs on page load, once.
	await page.reload();
	await expect.poll( () => page.evaluate( () => window.ran ) ).toBe( 2 );
	await expect(
		page.locator( '#cc-main button[data-role="all"]' )
	).toBeHidden();
} );

test( 'does not run the code when the visitor rejects', async ( { page } ) => {
	await openPage( page, PAGE );

	await page.click( '#cc-main button[data-role="necessary"]' );
	await page.waitForTimeout( 300 );

	expect( await page.evaluate( () => window.ran ) ).toBeUndefined();
} );
