/**
 * Plugins screen: asks before deactivating what happens to the data when the plugin is
 * deleted. Deleting itself cannot ask, the plugin is inactive by then. The choice goes along
 * with the deactivation link (Admin\DeactivationDialog); without JavaScript the link works
 * as usual and the stored setting applies.
 */
import './deactivate.scss';

const dialog = document.getElementById( 'graphek-cc-deactivate' );

if ( dialog ) {
	let url = '';

	// Delegated: searching the list replaces its rows.
	document.addEventListener( 'click', ( event ) => {
		const link = event.target.closest( 'tr[data-plugin] .deactivate a' );

		if (
			! link ||
			link.closest( 'tr' ).dataset.plugin !== dialog.dataset.plugin
		) {
			return;
		}

		event.preventDefault();
		url = link.href;
		dialog.showModal();
	} );

	dialog.addEventListener( 'close', () => {
		const isConfirmed = dialog.returnValue === 'deactivate';
		// Escape does not reset the value of an earlier choice.
		dialog.returnValue = '';

		if ( isConfirmed ) {
			const target = new URL( url );
			target.searchParams.set(
				dialog.dataset.param,
				dialog.querySelector( 'input' ).checked ? '1' : '0'
			);
			window.location.assign( target );
		}
	} );
}
