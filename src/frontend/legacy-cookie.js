/**
 * Keeps the cookie of the previous banner up to date.
 *
 * Tag Manager containers and scripts maintained by others often read the visitor's choice
 * from the cookie of the banner the site used before. This writes the current choice to that
 * cookie, in the format of CookieConsent v3 and with the previous category names, so they
 * keep working unchanged. Without a valid choice the cookie is deleted: a choice made in the
 * previous banner must not count any more.
 *
 * Not bundled: includes/Frontend/LegacyCookie.php prints this file inline first in wp_head
 * and calls the function. A leftover cookie is gone before the tags printed there read it,
 * and the listeners of CookieConsent's events run before those of the tags.
 *
 * @param {Object} config                Data from LegacyCookie::data().
 * @param {string} config.name           Name of the previous cookie.
 * @param {number} config.revision       Revision the readers of that cookie expect.
 * @param {Object} config.categories     Category IDs per previous category name.
 * @param {Object} config.services       Service IDs per optional category ID.
 * @param {string} config.cookie         Cookie name of this banner.
 * @param {number} config.cookieRevision Consent revision of this banner.
 */
/* global graphekCcReadConsent */
// eslint-disable-next-line no-unused-vars -- Called by the inline script.
function graphekCcLegacyCookie( config ) {
	const { hostname, protocol } = window.location;

	const write = ( value, domain, expires ) => {
		document.cookie =
			config.name +
			'=' +
			value +
			'; Path=/; SameSite=Lax' +
			( domain ? '; Domain=' + domain : '' ) +
			( expires ? '; Expires=' + expires.toUTCString() : '' ) +
			( protocol === 'https:' ? '; Secure' : '' );
	};

	// The readers of the cookie only know categories. CookieConsent lists a category as soon
	// as one of its services is accepted, here it takes all of them.
	const isAccepted = ( stored, id ) =>
		stored.categories.includes( id ) &&
		( config.services[ id ] ?? [] ).every( ( service ) =>
			stored.services?.[ id ]?.includes( service )
		);

	const sync = () => {
		const stored = graphekCcReadConsent(
			config.cookie,
			config.cookieRevision
		);

		// Host only, on this host and on every parent domain: another cookie of the same name
		// could otherwise win over the one written below. Browsers ignore public suffixes.
		const labels = hostname.split( '.' );

		write( '', '', new Date( 0 ) );
		labels.forEach( ( label, index ) =>
			write( '', labels.slice( index ).join( '.' ), new Date( 0 ) )
		);

		if ( ! stored ) {
			return;
		}

		const categories = [];
		const services = {};

		// A previous category that covers several of today's counts only if all are accepted.
		for ( const [ name, ids ] of Object.entries( config.categories ) ) {
			if ( ids.every( ( id ) => isAccepted( stored, id ) ) ) {
				categories.push( name );
			}

			services[ name ] = ids.flatMap(
				( id ) => stored.services?.[ id ] ?? []
			);
		}

		write(
			encodeURIComponent(
				JSON.stringify( {
					...stored,
					categories,
					services,
					revision: config.revision,
				} )
			),
			// Like CookieConsent: no domain for hosts without a dot (localhost).
			hostname.includes( '.' ) ? hostname : '',
			Number.isFinite( stored.expirationTime )
				? new Date( stored.expirationTime )
				: null
		);
	};

	sync();

	// CookieConsent has written its own cookie before it dispatches these.
	for ( const type of [
		'cc:onFirstConsent',
		'cc:onConsent',
		'cc:onChange',
	] ) {
		window.addEventListener( type, sync );
	}
}
