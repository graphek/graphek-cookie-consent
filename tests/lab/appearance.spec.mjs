/**
 * Appearance editor (src/admin/components/AppearanceEditor.js): full-screen modal with
 * the settings and the live preview, reachable from every tab. The tests never save.
 */
import { expect, test } from '@playwright/test';

const OPEN = /^(Preview and appearance|Vorschau und Darstellung)$/;

async function openFrom( page, tab ) {
	await page.goto(
		'/wp-admin/options-general.php?page=graphek-cookie-consent'
	);
	await page.locator( `[role="tab"][id$="-${ tab }"]` ).click();
	await page.getByRole( 'button', { name: OPEN } ).click();

	const modal = page.locator( '.graphek-cc-appearance' );

	await expect( modal ).toBeVisible();
	// The modal moves the focus into itself after opening; a popover opened before
	// that would close again.
	await expect
		.poll( () =>
			modal.evaluate( ( element ) =>
				element.contains( element.ownerDocument.activeElement )
			)
		)
		.toBe( true );

	return modal;
}

test( 'the appearance is no longer a tab', async ( { page } ) => {
	await page.goto(
		'/wp-admin/options-general.php?page=graphek-cookie-consent'
	);

	await expect( page.locator( '[role="tab"][id$="-layout"]' ) ).toHaveCount(
		0
	);
} );

test( 'opens from the services tab with settings and a rendered preview', async ( {
	page,
} ) => {
	const modal = await openFrom( page, 'services' );

	await expect(
		modal.locator( '.graphek-cc-appearance__sidebar select' ).first()
	).toBeVisible();

	const frame = modal
		.locator( '.graphek-cc-preview__stage iframe' )
		.contentFrame();

	await expect( frame.locator( '#cc-main' ) ).toBeAttached();
} );

test( 'layouts and positions show names instead of the stored values', async ( {
	page,
} ) => {
	const modal = await openFrom( page, 'general' );
	const layout = modal
		.locator( '.graphek-cc-appearance__sidebar select' )
		.first();

	// The bar layout has its own positions.
	for ( const value of [ 'box', 'bar' ] ) {
		await layout.selectOption( value );

		const unnamed = await modal
			.locator( '.graphek-cc-appearance__sidebar select option' )
			.evaluateAll( ( options ) =>
				options
					.filter( ( option ) => option.label === option.value )
					.map( ( option ) => option.value )
			);

		expect( unnamed ).toEqual( [] );
	}
} );

test( 'a color picker works inside the modal', async ( { page } ) => {
	const modal = await openFrom( page, 'general' );

	await modal.locator( '.graphek-cc-admin__color' ).first().click();

	const picker = page.locator(
		'.components-popover .components-color-picker'
	);

	await expect( picker ).toBeVisible();
	// Usable, i.e. not covered by the modal or hidden from assistive technology.
	const hex = picker.getByRole( 'textbox', { name: /Hex/ } );

	await hex.fill( '123456' );
	await hex.press( 'Enter' );
	await expect(
		modal.locator( '.graphek-cc-admin__color code' ).first()
	).toHaveText( '#123456' );
} );

test( 'changes stay unsaved after closing, Esc closes', async ( { page } ) => {
	const modal = await openFrom( page, 'categories' );
	const radius = modal.locator( 'select' ).filter( {
		has: page.locator( 'option[value="none"]' ),
	} );

	// Another value than the current one, so there is a change to save.
	await radius.selectOption(
		( await radius.inputValue() ) === 'none' ? 'small' : 'none'
	);
	await expect(
		modal.getByRole( 'button', {
			name: /^(Save settings|Einstellungen speichern)$/,
		} )
	).toBeEnabled();

	await page.keyboard.press( 'Escape' );

	await expect( modal ).toHaveCount( 0 );
	await expect( page.locator( '.graphek-cc-admin__status' ) ).toHaveText(
		/Unsaved changes|Ungespeicherte Änderungen/
	);
} );

test( 'the settings column scrolls on its own and reaches the last setting', async ( {
	page,
} ) => {
	await page.setViewportSize( { width: 1280, height: 720 } );

	const modal = await openFrom( page, 'general' );
	const sidebar = modal.locator( '.graphek-cc-appearance__sidebar' );

	expect(
		await sidebar.evaluate(
			( element ) => element.scrollHeight > element.clientHeight
		)
	).toBe( true );

	const last = sidebar.getByRole( 'button', {
		name: /^(Reset colors|Farben zurücksetzen)$/,
	} );

	await last.scrollIntoViewIfNeeded();
	await expect( last ).toBeInViewport();
} );

test( 'Esc closes an open color picker first, then the modal', async ( {
	page,
} ) => {
	const modal = await openFrom( page, 'general' );

	const picker = page.locator( '.components-color-picker' );

	// The modal may still move its initial focus, which closes a popover opened in
	// the same moment; open it again then.
	await expect( async () => {
		if ( ! ( await picker.isVisible() ) ) {
			await modal.locator( '.graphek-cc-admin__color' ).first().click();
		}

		await expect( picker ).toBeVisible( { timeout: 1000 } );
	} ).toPass();

	await page.keyboard.press( 'Escape' );
	await expect( page.locator( '.components-color-picker' ) ).toHaveCount( 0 );
	await expect( modal ).toBeVisible();

	await page.keyboard.press( 'Escape' );
	await expect( modal ).toHaveCount( 0 );
} );

test( 'settings are sections without boxes, colors two per row', async ( {
	page,
} ) => {
	await page.setViewportSize( { width: 1440, height: 900 } );

	const modal = await openFrom( page, 'general' );
	const sidebar = modal.locator( '.graphek-cc-appearance__sidebar' );

	await expect( sidebar.locator( '.components-card' ) ).toHaveCount( 0 );

	// Both positions in one go: the layout may still shift while the preview loads.
	const [ first, second ] = await sidebar
		.locator( '.graphek-cc-admin__color' )
		.evaluateAll( ( buttons ) =>
			buttons.slice( 0, 2 ).map( ( button ) => {
				const { x, y } = button.getBoundingClientRect();

				return { x, y };
			} )
		);

	expect( Math.round( second.y ) ).toBe( Math.round( first.y ) );
	expect( second.x ).toBeGreaterThan( first.x );
} );

test( 'the preview toolbar uses toggle groups with named icon buttons', async ( {
	page,
} ) => {
	const modal = await openFrom( page, 'general' );
	const device = modal.getByRole( 'group', {
		name: /^(Screen size|Bildschirmgröße)$/,
	} );

	await expect(
		device.getByRole( 'button', { name: /^(Mobile|Mobil)$/ } )
	).toHaveAttribute( 'aria-pressed', 'false' );
	await device.getByRole( 'button', { name: /^(Mobile|Mobil)$/ } ).click();
	await expect(
		device.getByRole( 'button', { name: /^(Mobile|Mobil)$/ } )
	).toHaveAttribute( 'aria-pressed', 'true' );
} );

test( 'focus rings have room inside the scrolling columns', async ( {
	page,
} ) => {
	const modal = await openFrom( page, 'general' );

	// Focus rings reach up to 4px beyond a control.
	const room = await modal
		.locator( '.graphek-cc-appearance__sidebar select' )
		.first()
		.evaluate( ( select ) => {
			const column = select.closest( '.graphek-cc-appearance__sidebar' );

			return (
				select.getBoundingClientRect().left -
				column.getBoundingClientRect().left
			);
		} );

	expect( room ).toBeGreaterThanOrEqual( 4 );
} );

test( 'the color scheme toggles show a sun and a moon with text', async ( {
	page,
} ) => {
	const modal = await openFrom( page, 'general' );
	const darkMode = modal.getByRole( 'checkbox', {
		name: /^(Dark mode|Dunkelmodus)$/,
	} );

	if ( ! ( await darkMode.isChecked() ) ) {
		await darkMode.click();
	}

	const scheme = modal.getByRole( 'group', {
		name: /^(Color scheme|Farbschema)$/,
	} );

	for ( const name of [ /^(Light|Hell)$/, /^(Dark|Dunkel)$/ ] ) {
		const button = scheme.getByRole( 'button', { name } );

		await expect( button.locator( 'svg' ) ).toHaveCount( 1 );
		await expect( button ).toHaveText( name );
	}
} );
