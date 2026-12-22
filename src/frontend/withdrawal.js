/**
 * Makes a withdrawal take effect: stops running scripts and deletes the cookies of rejected
 * services.
 *
 * A script that has run cannot be stopped, only a new page load ends it. Until then it can
 * keep sending requests and set its cookies again after they were deleted. So the page is
 * loaded again after every withdrawal. Whether a script of the service has run is not known
 * here: tag managers load tags of other services.
 *
 * Cookies are deleted after each choice and on every page load, because a script may set one
 * between the withdrawal and the new page load, or in another tab. CookieConsent's own
 * auto-clear is not used for services: it runs only for services whose state changes (not
 * for a first rejection), also deletes names that an accepted service shares, and leaves out
 * parent domains.
 */

/**
 * Whether a cookie belongs to one of the services.
 *
 * @param {string}        name     Cookie name.
 * @param {Array<Object>} services Services with cookies from prepareCookiePatterns().
 * @return {boolean} True if one of them lists the cookie.
 */
function isListed( name, services ) {
	return services.some( ( { cookies = [] } ) =>
		cookies.some( ( cookie ) =>
			cookie.name instanceof RegExp
				? cookie.name.test( name )
				: cookie.name === name
		)
	);
}

/**
 * Names of the cookies that only rejected services list. A name shared with an accepted
 * service (e.g. Google Analytics and a tag manager) stays.
 *
 * @param {string[]}                          names      Names of the present cookies.
 * @param {Object}                            categories Categories of the configuration.
 * @param {function(string, string): boolean} isAccepted Whether a service of a category is accepted.
 * @return {string[]} Cookies to delete.
 */
export function rejectedCookies( names, categories, isAccepted ) {
	const accepted = [];
	const rejected = [];

	for ( const [ category, { readOnly, services = {} } ] of Object.entries(
		categories
	) ) {
		for ( const [ id, service ] of Object.entries( services ) ) {
			( readOnly || isAccepted( id, category )
				? accepted
				: rejected
			).push( service );
		}
	}

	return names.filter(
		( name ) => isListed( name, rejected ) && ! isListed( name, accepted )
	);
}

/**
 * Whether the stored choice rejects something this page still treats as accepted.
 *
 * @param {Object} stored      Content of the consent cookie.
 * @param {Object} preferences Preferences the page runs with (getUserPreferences()).
 * @param {Object} categories  Categories of the configuration.
 * @return {boolean} True if the choice was withdrawn in another tab or on a later page.
 */
export function isOutdated( stored, preferences, categories ) {
	// Without a stored choice there is no withdrawal, e.g. if the browser blocks cookies.
	if ( ! stored?.consentId || ! Array.isArray( stored.categories ) ) {
		return false;
	}

	return preferences.acceptedCategories.some( ( category ) => {
		if ( ! categories[ category ] || categories[ category ].readOnly ) {
			return false;
		}

		const services = stored.services?.[ category ];

		return (
			! stored.categories.includes( category ) ||
			( Array.isArray( services ) &&
				( preferences.acceptedServices[ category ] || [] ).some(
					( service ) => ! services.includes( service )
				) )
		);
	} );
}

/**
 * Deletes cookies on this host and on every parent domain: analytics and advertising scripts
 * set theirs on the topmost possible domain. Browsers ignore public suffixes.
 *
 * @param {string[]} names Cookie names.
 */
function expireCookies( names ) {
	const { hostname, protocol } = window.location;
	const labels = hostname.split( '.' );
	const domains = labels.map( ( label, index ) =>
		labels.slice( index ).join( '.' )
	);

	for ( const name of names ) {
		for ( const domain of [ '', ...domains ] ) {
			document.cookie =
				name +
				'=; Path=/; Expires=Thu, 01 Jan 1970 00:00:01 GMT' +
				( domain ? '; Domain=' + domain : '' ) +
				( protocol === 'https:' ? '; Secure' : '' );
		}
	}
}

/**
 * Takes the cookies of the services out of the configuration, so the library does not delete
 * them itself. Rules a filter adds per category (autoClear) stay with the library.
 *
 * @param {Object} categories Categories of the configuration.
 * @return {Object} Copy of the categories with the cookies.
 */
function takeCookies( categories ) {
	const copy = {};

	for ( const [ id, { readOnly, services = {} } ] of Object.entries(
		categories
	) ) {
		copy[ id ] = { readOnly, services: {} };

		for ( const [ service, options ] of Object.entries( services ) ) {
			copy[ id ].services[ service ] = { cookies: options.cookies };
			options.cookies = [];
		}
	}

	return copy;
}

/**
 * Starts handling withdrawals. Call it before CookieConsent.run().
 *
 * @param {Object}      api    CookieConsent API.
 * @param {Object}      config Configuration for CookieConsent.run(), after
 *                             prepareCookiePatterns().
 * @param {Object|null} data   Data from PHP: post, whether the page answers a POST request.
 *                             Without it the page is not loaded again.
 * @return {{start: function(): void}} start() is called after CookieConsent.run().
 */
export function manageWithdrawal( api, config, data ) {
	const categories = takeCookies( config.categories || {} );

	const deleteCookies = () => {
		if ( config.autoClearCookies === false || ! api.validConsent() ) {
			return;
		}

		const names = document.cookie
			.split( /;\s*/ )
			.map( ( cookie ) => cookie.split( '=' )[ 0 ] )
			.filter( ( name ) => name && name !== config.cookie?.name );

		expireCookies(
			rejectedCookies( names, categories, ( id, category ) =>
				api.acceptedService( id, category )
			)
		);
	};

	let reloading = false;

	const reload = () => {
		if ( reloading || ! data ) {
			return;
		}

		reloading = true;

		// After all listeners of the event, so code of the site can still react to it.
		window.setTimeout( () => {
			// The visitor may cancel leaving the page (beforeunload) and withdraw again.
			reloading = false;

			if ( data.post ) {
				// reload() would send the form again. Without the hash, which would only
				// scroll the page, this is a new GET request.
				window.location.replace(
					window.location.href.split( '#' )[ 0 ]
				);
			} else {
				window.location.reload();
			}
		} );
	};

	window.addEventListener( 'cc:onFirstConsent', deleteCookies );
	window.addEventListener( 'cc:onChange', ( { detail } ) => {
		deleteCookies();

		const withdrawn =
			( detail?.changedCategories || [] ).some(
				( category ) => ! api.acceptedCategory( category )
			) ||
			Object.entries( detail?.changedServices || {} ).some(
				( [ category, services ] ) =>
					services.some(
						( service ) =>
							! api.acceptedService( service, category )
					)
			);

		if ( withdrawn ) {
			reload();
		}
	} );

	// Withdrawn elsewhere: this page comes back from the back/forward cache, or its tab is
	// shown again. Its scripts still run with the previous choice.
	const check = () => {
		if (
			api.validConsent() &&
			isOutdated( api.getCookie(), api.getUserPreferences(), categories )
		) {
			reload();
		}
	};

	return {
		start() {
			deleteCookies();

			window.addEventListener( 'pageshow', ( { persisted } ) => {
				if ( persisted ) {
					check();
				}
			} );
			document.addEventListener( 'visibilitychange', () => {
				if ( document.visibilityState === 'visible' ) {
					check();
				}
			} );
		},
	};
}
