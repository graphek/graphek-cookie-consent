/**
 * Consent log: reports each consent event to the site and shows the consent ID.
 *
 * CookieConsent fires cc:onFirstConsent for a new choice (also after a revision change) and
 * cc:onChange when the visitor changes it; cc:onConsent on every page view is not logged.
 * An event that could not be delivered (offline, server error, rate limit) is kept in
 * localStorage and sent again on the next page view; after a rate limit answer only once the
 * server's window has passed. The server ignores events it already
 * has, so sending twice is harmless.
 */

const STORAGE_KEY = 'graphek_cc_consent_log';

/**
 * Time (ms since epoch) before which no event is sent after the server answered 429.
 */
const RETRY_KEY = 'graphek_cc_consent_log_retry';

/**
 * Pause after a 429 answer: the length of the server's rate limit window.
 */
const RETRY_DELAY = 10 * 60 * 1000;

/**
 * Pending events kept at most. Older ones are dropped.
 */
const MAX_PENDING = 10;

/**
 * Reads pending events.
 *
 * @return {Array<Object>} Events.
 */
function readPending() {
	try {
		const value = JSON.parse(
			window.localStorage.getItem( STORAGE_KEY ) || '[]'
		);
		return Array.isArray( value ) ? value : [];
	} catch {
		return [];
	}
}

/**
 * Stores pending events.
 *
 * @param {Array<Object>} events Events.
 */
function writePending( events ) {
	try {
		if ( events.length ) {
			window.localStorage.setItem(
				STORAGE_KEY,
				JSON.stringify( events.slice( -MAX_PENDING ) )
			);
		} else {
			window.localStorage.removeItem( STORAGE_KEY );
		}
	} catch {
		// Storage unavailable (private mode, blocked): the event is sent once without retry.
	}
}

/**
 * Whether sending is paused after a rate limit answer.
 *
 * @return {boolean} True while paused.
 */
function isPaused() {
	try {
		return (
			Number( window.localStorage.getItem( RETRY_KEY ) || 0 ) > Date.now()
		);
	} catch {
		return false;
	}
}

/**
 * Pauses sending after a rate limit answer.
 */
function pause() {
	try {
		window.localStorage.setItem(
			RETRY_KEY,
			String( Date.now() + RETRY_DELAY )
		);
	} catch {}
}

/**
 * Whether two events are the same.
 *
 * @param {Object} a Event.
 * @param {Object} b Event.
 * @return {boolean} Same consent ID and time.
 */
function sameEvent( a, b ) {
	return a.consent_id === b.consent_id && a.consent_time === b.consent_time;
}

/**
 * Starts logging.
 *
 * @param {Object}      api  CookieConsent API (getCookie, getUserPreferences).
 * @param {Object|null} data Data from PHP: url of the REST route, or null when disabled.
 */
export function manageConsentLog( api, data ) {
	if ( ! data || ! data.url ) {
		return;
	}

	/**
	 * Sends an event. Kept as pending until the server answered with a final result.
	 * While paused after a rate limit answer, the event is only kept: retrying would use up
	 * the limit that other visitors behind the same address share.
	 *
	 * @param {Object} event Event.
	 */
	const send = ( event ) => {
		writePending( [
			...readPending().filter( ( item ) => ! sameEvent( item, event ) ),
			event,
		] );

		if ( isPaused() ) {
			return;
		}

		window
			.fetch( data.url, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify( event ),
				// No cookies: the route is public and must not depend on a login session.
				credentials: 'omit',
				// Delivered even if the visitor navigates away right after the choice.
				keepalive: true,
			} )
			.then( ( response ) => {
				if ( response.status === 429 ) {
					pause();
				}

				// Retry later on rate limit and server errors. Other answers are final: the
				// event was stored, was already stored, or will never be accepted (e.g. an
				// outdated revision on a cached page).
				if ( response.status !== 429 && response.status < 500 ) {
					writePending(
						readPending().filter(
							( item ) => ! sameEvent( item, event )
						)
					);
				}
			} )
			.catch( () => {} );
	};

	const log = ( action ) => {
		const cookie = api.getCookie();

		if ( ! cookie || ! cookie.consentId ) {
			return;
		}

		send( {
			action,
			consent_id: cookie.consentId,
			consent_time:
				cookie.lastConsentTimestamp || cookie.consentTimestamp,
			revision: cookie.revision,
			accept_type: api.getUserPreferences().acceptType,
			language: cookie.languageCode,
			categories: cookie.categories,
			services: cookie.services,
		} );
	};

	// The settings dialog contains a section with an empty <code> for the consent ID
	// (includes/Frontend/ConfigBuilder.php). It is hidden until a choice was made. The dialog
	// is built when first shown and may stay open while the choice is made, so the ID is
	// filled in on both occasions.
	const showConsentId = () => {
		const consentId = api.getCookie( 'consentId' );

		for ( const code of document.querySelectorAll(
			'.graphek-cc-consent-id'
		) ) {
			code.textContent = consentId || '';

			const section = code.closest( '.pm__section' );

			// style instead of the hidden attribute: the library sets display on sections.
			if ( section ) {
				section.style.display = consentId ? '' : 'none';
			}
		}
	};

	window.addEventListener( 'cc:onFirstConsent', () => {
		log( 'first' );
		showConsentId();
	} );
	window.addEventListener( 'cc:onChange', () => log( 'change' ) );
	window.addEventListener( 'cc:onModalShow', ( { detail } ) => {
		if ( detail && detail.modalName === 'preferencesModal' ) {
			showConsentId();
		}
	} );

	// Retry events of earlier page views.
	for ( const event of readPending() ) {
		send( event );
	}
}
