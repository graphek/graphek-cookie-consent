/**
 * Reads the stored choice from CookieConsent's cookie.
 *
 * Not bundled: includes/Frontend/InlineScript.php prints this file inline in <head>, before
 * the scripts that need the choice early (consent-mode-stored.js, legacy-cookie.js). The
 * cookie is read in the browser (PHP never does, because of page caches) and accepted only
 * where CookieConsent would: valid JSON, same revision, consent ID and both consent
 * timestamps present and valid. Like CookieConsent, it leaves expiry to the browser, which
 * deletes the cookie when it expires.
 *
 * @param {string} cookie   Cookie name.
 * @param {number} revision Consent revision.
 * @return {Object|null} Content of the cookie, null without a valid choice.
 */
// eslint-disable-next-line no-unused-vars -- Called by the other inline scripts.
function graphekCcReadConsent( cookie, revision ) {
	// Same check as CookieConsent: present and a valid date.
	const isValidDate = ( value ) =>
		!! value && ! Number.isNaN( new Date( value ).getTime() );

	let stored;

	try {
		const match = document.cookie.match(
			new RegExp( '(?:^|;\\s*)' + cookie + '=([^;]*)' )
		);

		if ( ! match ) {
			return null;
		}

		let value = match[ 1 ];

		try {
			value = decodeURIComponent( value );
		} catch {}

		stored = JSON.parse( value );
	} catch {
		return null;
	}

	return stored &&
		stored.revision === revision &&
		typeof stored.consentId === 'string' &&
		stored.consentId !== '' &&
		isValidDate( stored.consentTimestamp ) &&
		isValidDate( stored.lastConsentTimestamp ) &&
		Array.isArray( stored.categories )
		? stored
		: null;
}
