/**
 * Releases blocked scripts that are added to the page after the library started.
 *
 * The library collects script[data-category] once in run(). Blocked markup inserted later,
 * e.g. from a <template> (popups, lazy content, page builder blocks), would stay blocked
 * forever. This observer releases such scripts with the same rules and in the same way as the
 * library: in document order, waiting for each external script before the next one, so an
 * init call can rely on the library loaded before it. Released scripts lose
 * type="text/plain" and data-category, so they never match again.
 *
 * Note: markup loaded via AJAX/REST does not pass the server-side blocker, so only scripts
 * that are already blocked in the markup are handled here.
 */

const BLOCKED_SELECTOR = 'script[type="text/plain"][data-category]';

/**
 * Whether a blocked script may run, mirroring the library's rules: data-service requires the
 * service itself. A leading "!" means "run when the category/service was just rejected", so
 * such scripts only run on a consent change (cleanup scripts), never on insertion.
 *
 * @param {HTMLScriptElement} script Blocked script.
 * @param {Object}            api    CookieConsent API.
 * @param {Object|null}       change Detail of the cc:onChange event, otherwise null.
 * @return {boolean} True if the script may run.
 */
function mayRun( script, api, change ) {
	if ( ! api.validConsent() ) {
		return false;
	}

	let category = script.dataset.category || '';
	let service = script.dataset.service || '';
	let negated = false;

	if ( category.startsWith( '!' ) ) {
		category = category.slice( 1 );
		negated = true;
	}

	if ( service.startsWith( '!' ) ) {
		service = service.slice( 1 );
		negated = true;
	}

	if ( ! negated ) {
		return service
			? api.acceptedService( service, category )
			: api.acceptedCategory( category );
	}

	if ( ! change ) {
		return false;
	}

	if ( ! service ) {
		return (
			( change.changedCategories || [] ).includes( category ) &&
			! api.acceptedCategory( category )
		);
	}

	return (
		( ( change.changedServices || {} )[ category ] || [] ).includes(
			service
		) && ! api.acceptedService( service, category )
	);
}

/**
 * Replaces a blocked script with an executable copy, like the library does.
 *
 * @param {HTMLScriptElement} blocked Blocked script.
 * @return {Promise<void>} Resolves when the next script may be released.
 */
function release( blocked ) {
	const script = document.createElement( 'script' );
	const type = blocked.getAttribute( 'data-type' );
	// src stays in place only for URLs the server could not move (invalid UTF-8).
	const src =
		blocked.getAttribute( 'data-src' ) || blocked.getAttribute( 'src' );

	for ( const { name, value } of Array.from( blocked.attributes ) ) {
		if (
			! [ 'type', 'data-type', 'data-src', 'data-category' ].includes(
				name
			)
		) {
			script.setAttribute( name, value );
		}
	}

	// Browsers hide the nonce attribute once the element is connected; the property keeps it.
	if ( blocked.nonce ) {
		script.nonce = blocked.nonce;
	}

	if ( type ) {
		script.type = type;
	}

	script.textContent = blocked.textContent;

	const waits =
		!! src &&
		( ! type || [ 'text/javascript', 'module' ].includes( type ) );

	return new Promise( ( resolve ) => {
		if ( src ) {
			script.src = src;
		}

		if ( waits ) {
			script.onload = script.onerror = () => resolve();
		}

		blocked.replaceWith( script );

		if ( ! waits ) {
			resolve();
		}
	} );
}

/**
 * Starts observing the document.
 *
 * @param {Object} api CookieConsent API (validConsent, getUserPreferences, acceptedCategory,
 *                     acceptedService).
 */
export function observeLateScripts( api ) {
	// Scripts present now are managed by the library itself, even when moved in the DOM later.
	const managed = new WeakSet(
		document.querySelectorAll( BLOCKED_SELECTOR )
	);
	const pending = new Set();
	let queue = Promise.resolve();

	const releaseAllowed = ( change = null ) => {
		const ready = [];

		for ( const script of pending ) {
			if ( ! script.isConnected ) {
				pending.delete( script );
			} else if ( mayRun( script, api, change ) ) {
				pending.delete( script );
				ready.push( script );
			}
		}

		if ( ! ready.length ) {
			return;
		}

		ready.sort( ( a, b ) =>
			// eslint-disable-next-line no-bitwise
			a.compareDocumentPosition( b ) &
			window.Node.DOCUMENT_POSITION_FOLLOWING
				? -1
				: 1
		);

		queue = queue.then( async () => {
			for ( const script of ready ) {
				if ( script.isConnected ) {
					try {
						await release( script );
					} catch {
						// An invalid copied attribute must not stop later releases.
					}
				}
			}
		} );
	};

	const collect = ( node ) => {
		if ( ! ( node instanceof window.Element ) ) {
			return false;
		}

		const scripts = node.matches( BLOCKED_SELECTOR )
			? [ node ]
			: node.querySelectorAll( BLOCKED_SELECTOR );
		let added = false;

		for ( const script of scripts ) {
			if ( ! managed.has( script ) && ! pending.has( script ) ) {
				pending.add( script );
				added = true;
			}
		}

		return added;
	};

	new window.MutationObserver( ( mutations ) => {
		let added = false;

		for ( const mutation of mutations ) {
			for ( const node of mutation.addedNodes ) {
				added = collect( node ) || added;
			}
		}

		// Later consent changes are handled by the events below.
		if ( added ) {
			releaseAllowed();
		}
	} ).observe( document.documentElement, { childList: true, subtree: true } );

	window.addEventListener( 'cc:onConsent', () => releaseAllowed() );
	window.addEventListener( 'cc:onChange', ( event ) =>
		releaseAllowed( event.detail || null )
	);
}
