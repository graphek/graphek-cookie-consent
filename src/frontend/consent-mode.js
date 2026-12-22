/**
 * Google Consent Mode v2: sends the visitor's choice as a consent update.
 *
 * The default state is printed by includes/Frontend/ConsentMode.php before any Google tag.
 * For returning visitors, that script already sends the stored choice and leaves it in
 * window.graphekCcConsentState, so the same state is not sent twice.
 * A consent type is granted while at least one accepted category carries it. CookieConsent
 * releases blocked tags before it dispatches cc:onConsent / cc:onChange; the default sets
 * wait_for_update, so released Google tags wait for this update.
 */

/**
 * Same as Google's gtag() snippet: pushes the arguments object to the data layer.
 */
function gtag() {
	window.dataLayer = window.dataLayer || [];
	// gtag.js expects the arguments object itself, not an array.
	window.dataLayer.push( arguments );
}

/**
 * Current state of the consent types: the defaults, plus 'granted' for every type of an
 * accepted category.
 *
 * @param {Object} api  CookieConsent API (acceptedCategory).
 * @param {Object} data Data from ConsentMode::data(): categories, defaults.
 * @return {Object<string, string>} Consent type => 'granted' or 'denied'.
 */
export function consentState( api, data ) {
	const state = { ...data.defaults };

	for ( const [ category, signals ] of Object.entries(
		data.categories || {}
	) ) {
		if ( api.acceptedCategory( category ) ) {
			for ( const signal of signals ) {
				state[ signal ] = 'granted';
			}
		}
	}

	return state;
}

/**
 * Starts sending consent updates.
 *
 * @param {Object}      api  CookieConsent API (acceptedCategory).
 * @param {Object|null} data Data from ConsentMode::data(): categories, defaults.
 */
export function manageConsentMode( api, data ) {
	if ( ! data || ! data.defaults ) {
		return;
	}

	let last = window.graphekCcConsentState || JSON.stringify( data.defaults );

	const update = () => {
		const state = consentState( api, data );
		const serialized = JSON.stringify( state );

		if ( serialized !== last ) {
			last = serialized;
			gtag( 'consent', 'update', state );
		}
	};

	window.addEventListener( 'cc:onConsent', update );
	window.addEventListener( 'cc:onChange', update );
}
