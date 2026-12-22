/**
 * Sends the stored choice of returning visitors as a Google Consent Mode update.
 *
 * Not bundled: includes/Frontend/ConsentMode.php prints this file inline right after the
 * consent default and calls the function, so the update comes before any Google tag. The
 * resulting state is left in window.graphekCcConsentState, so src/frontend/consent-mode.js
 * does not send it again.
 *
 * @param {Object} config            Data from ConsentMode::stored_update().
 * @param {string} config.cookie     Cookie name.
 * @param {number} config.revision   Consent revision.
 * @param {Object} config.categories Consent types per optional category.
 * @param {Object} config.defaults   Default state per consent type.
 */
/* global gtag, graphekCcReadConsent */
// eslint-disable-next-line no-unused-vars -- Called by the inline script.
function graphekCcStoredConsent( config ) {
	const stored = graphekCcReadConsent( config.cookie, config.revision );

	if ( ! stored ) {
		return;
	}

	const state = { ...config.defaults };

	for ( const [ category, signals ] of Object.entries( config.categories ) ) {
		if ( stored.categories.includes( category ) ) {
			for ( const signal of signals ) {
				state[ signal ] = 'granted';
			}
		}
	}

	window.graphekCcConsentState = JSON.stringify( state );

	if ( window.graphekCcConsentState !== JSON.stringify( config.defaults ) ) {
		// Plain gtag: optimization plugins may wrap inline scripts in a function, then the
		// gtag of the default above is not a property of window.
		gtag( 'consent', 'update', state );
	}
}
