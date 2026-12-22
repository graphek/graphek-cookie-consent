/**
 * Sends the stored choice of returning visitors as a Google Consent Mode update.
 *
 * Not bundled: includes/Frontend/ConsentMode.php prints this file inline right after the
 * consent default and calls the function, so the update comes before any Google tag. It
 * reads CookieConsent's cookie in the browser (PHP never does, because of page caches) and
 * accepts it only where CookieConsent would: valid JSON, same revision, consent ID and
 * both consent timestamps present and valid. Like CookieConsent, it leaves expiry to the browser, which deletes
 * the cookie when it expires. The resulting state is left in
 * window.graphekCcConsentState, so src/frontend/consent-mode.js does not send it again.
 *
 * @param {Object} config            Data from ConsentMode::stored_update().
 * @param {string} config.cookie     Cookie name.
 * @param {number} config.revision   Consent revision.
 * @param {Object} config.categories Consent types per optional category.
 * @param {Object} config.defaults   Default state per consent type.
 */
/* global gtag */
// eslint-disable-next-line no-unused-vars -- Called by the inline script.
function graphekCcStoredConsent( config ) {
	// Same check as CookieConsent: present and a valid date.
	const isValidDate = ( value ) =>
		!! value && ! Number.isNaN( new Date( value ).getTime() );

	let stored;

	try {
		const match = document.cookie.match(
			new RegExp( '(?:^|;\\s*)' + config.cookie + '=([^;]*)' )
		);

		if ( ! match ) {
			return;
		}

		let value = match[ 1 ];

		try {
			value = decodeURIComponent( value );
		} catch {}

		stored = JSON.parse( value );
	} catch {
		return;
	}

	if (
		! stored ||
		stored.revision !== config.revision ||
		typeof stored.consentId !== 'string' ||
		stored.consentId === '' ||
		! isValidDate( stored.consentTimestamp ) ||
		! isValidDate( stored.lastConsentTimestamp ) ||
		! Array.isArray( stored.categories )
	) {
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
