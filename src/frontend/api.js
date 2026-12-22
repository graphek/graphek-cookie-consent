/**
 * Public JavaScript API: window.graphekCookieConsent.
 *
 * Code of the site reacts to the visitor's choice without depending on the bundled
 * library. Targets are a category ('analytics'), a service ({ service: 'youtube' }) or a
 * Google Consent Mode type ({ consentType: 'analytics_storage' }).
 *
 * Code that may run before this script uses the queue, like gtag/_paq:
 *   window.graphekCookieConsent = window.graphekCookieConsent || [];
 *   window.graphekCookieConsent.push( ( consent ) => consent.onAccept( 'analytics', fn ) );
 * Queued functions run once the API is ready; push() on the API runs them right away.
 */
import { consentState } from './consent-mode';

export const READY_EVENT = 'graphek-cc:ready';
export const CHANGE_EVENT = 'graphek-cc:change';

// Passes per change before update() gives up on callbacks that keep changing the choice.
const MAX_PASSES = 10;

/**
 * Normalizes a target to { kind, name }.
 *
 * @param {string|Object} target Category id, { category }, { service } or { consentType }.
 * @return {{kind: string, name: string}|null} Target, null if invalid.
 */
function parseTarget( target ) {
	if ( 'string' === typeof target && target ) {
		return { kind: 'category', name: target };
	}

	if ( target && 'object' === typeof target ) {
		for ( const kind of [ 'category', 'service', 'consentType' ] ) {
			if ( 'string' === typeof target[ kind ] && target[ kind ] ) {
				return { kind, name: target[ kind ] };
			}
		}
	}

	return null;
}

/**
 * Calls code of the site. An error must not stop the other callbacks; it is rethrown
 * asynchronously, so it stays visible in the console.
 *
 * @param {function(Object): void} callback Callback.
 * @param {Object}                 argument State or API.
 */
function run( callback, argument ) {
	try {
		callback( argument );
	} catch ( error ) {
		window.setTimeout( () => {
			throw error;
		} );
	}
}

/**
 * Creates the API and exposes it as window.graphekCookieConsent.
 *
 * @param {Object}      api         CookieConsent API.
 * @param {Object}      config      Configuration passed to CookieConsent.run().
 * @param {Object|null} consentMode Data from ConsentMode::data(), null when it is off.
 * @return {{start: function(): void}} start() is called after CookieConsent.run().
 */
export function exposeApi( api, config, consentMode ) {
	const categories = config.categories || {};
	const listeners = new Set();
	let ready = false;
	// While start() runs the queue: listeners are notified together afterwards.
	let starting = false;
	// A notification pass is running; again: the choice changed during it.
	let notifying = false;
	let again = false;
	// Accepted state of every target a listener watches, key "kind:name".
	let snapshot = null;

	// False before run() has read the cookie; true from then on for a valid stored choice,
	// so scripts released by run() already see it.
	const decided = () => api.validConsent();

	const getState = () => {
		const preferences = decided() ? api.getUserPreferences() : null;

		return {
			decided: !! preferences,
			categories: preferences
				? [ ...preferences.acceptedCategories ]
				: [],
			services: preferences
				? [
						...new Set(
							Object.values( preferences.acceptedServices ).flat()
						),
					]
				: [],
			consentTypes: consentMode ? consentState( api, consentMode ) : {},
		};
	};

	const accepted = ( state, { kind, name } ) => {
		if ( 'consentType' === kind ) {
			return 'granted' === state.consentTypes[ name ];
		}

		return state[
			'category' === kind ? 'categories' : 'services'
		].includes( name );
	};

	const isAccepted = ( target ) => {
		const parsed = parseTarget( target );

		return !! parsed && accepted( getState(), parsed );
	};

	/**
	 * Status of a target: 'accepted', 'rejected' (the visitor decided against it) or
	 * 'pending' (no choice yet). Consent types keep their default before a choice, so a
	 * type granted by a strictly necessary category is accepted from the start.
	 *
	 * @param {Object} state  State from getState().
	 * @param {Object} target Parsed target.
	 * @return {string} Status.
	 */
	const status = ( state, target ) => {
		if ( accepted( state, target ) ) {
			return 'accepted';
		}

		return state.decided ? 'rejected' : 'pending';
	};

	/**
	 * Calls a listener if its target reached the status it waits for. onAccept() and
	 * onReject() run again after every change of that status, onChange() on every change.
	 *
	 * @param {Object}  listener Listener.
	 * @param {Object}  state    Current state.
	 * @param {boolean} initial  Whether the listener sees the state for the first time.
	 */
	const notify = ( listener, state, initial ) => {
		let call = 'change' === listener.type;

		if ( ! call ) {
			const now = status( state, listener.target );

			if ( ! initial && now === listener.last ) {
				return;
			}

			listener.last = now;
			call =
				( 'accept' === listener.type && 'accepted' === now ) ||
				( 'reject' === listener.type && 'rejected' === now );
		}

		listener.notified = true;

		if ( ! call ) {
			return;
		}

		run( listener.callback, state );
	};

	/**
	 * Notifies the listeners still registered (one may remove another).
	 *
	 * @param {Object}  state   Current state.
	 * @param {boolean} initial Whether this is the first notification after start().
	 */
	const notifyAll = ( state, initial ) => {
		for ( const listener of [ ...listeners ] ) {
			if ( listeners.has( listener ) ) {
				notify( listener, state, initial );
			}
		}
	};

	const update = () => {
		if ( ! ready ) {
			return;
		}

		// A callback that changes the choice must not interleave with this pass: the
		// remaining listeners would get the old state afterwards. Repeat the pass instead.
		if ( notifying ) {
			again = true;
			return;
		}

		notifying = true;

		try {
			let passes = 0;

			do {
				again = false;

				// Callbacks that keep switching the choice would loop forever.
				if ( ++passes > MAX_PASSES ) {
					// eslint-disable-next-line no-console
					console.error(
						'graphekCookieConsent: the choice was changed by callbacks too often.'
					);
					break;
				}

				const state = getState();
				const serialized = JSON.stringify( state );

				if ( serialized !== snapshot ) {
					snapshot = serialized;
					notifyAll( state, false );
					window.dispatchEvent(
						new window.CustomEvent( CHANGE_EVENT, {
							detail: state,
						} )
					);
				}
			} while ( again );
		} finally {
			notifying = false;
		}
	};

	const subscribe = ( type, target, callback ) => {
		const parsed = 'change' === type ? null : parseTarget( target );

		if (
			'function' !== typeof callback ||
			( 'change' !== type && ! parsed )
		) {
			throw new TypeError(
				'graphekCookieConsent: expected a target and a callback.'
			);
		}

		if (
			'category' === parsed?.kind &&
			! Object.hasOwn( categories, parsed.name )
		) {
			// eslint-disable-next-line no-console
			console.warn(
				`graphekCookieConsent: unknown category "${ parsed.name }".`
			);
		}

		if ( 'consentType' === parsed?.kind && ! consentMode ) {
			// eslint-disable-next-line no-console
			console.warn(
				'graphekCookieConsent: Google Consent Mode is off, consent types are never granted.'
			);
		}

		const listener = {
			type,
			target: parsed,
			callback,
			last: null,
			notified: false,
		};

		listeners.add( listener );

		if ( ready && ! starting ) {
			// Asynchronous like a later change, so callers can rely on one behaviour.
			window.queueMicrotask( () => {
				// Skipped if a change already reached it.
				if ( listeners.has( listener ) && ! listener.notified ) {
					notify( listener, getState(), true );
				}
			} );
		}

		return () => listeners.delete( listener );
	};

	const queued = Array.isArray( window.graphekCookieConsent )
		? [ ...window.graphekCookieConsent ]
		: [];

	const publicApi = Object.freeze( {
		version: 1,
		isReady: () => ready,
		getState,
		isAccepted,
		onAccept: ( target, callback ) =>
			subscribe( 'accept', target, callback ),
		onReject: ( target, callback ) =>
			subscribe( 'reject', target, callback ),
		onChange: ( callback ) => subscribe( 'change', null, callback ),
		showSettings: () => api.showPreferences(),
		push: ( ...callbacks ) => {
			// Before start(), even after the bundle replaced the queue array.
			if ( ! ready ) {
				queued.push( ...callbacks );
				return;
			}

			for ( const callback of callbacks ) {
				if ( 'function' === typeof callback ) {
					run( callback, publicApi );
				}
			}
		},
	} );

	window.graphekCookieConsent = publicApi;

	window.addEventListener( 'cc:onConsent', update );
	window.addEventListener( 'cc:onChange', update );

	return {
		start() {
			ready = true;
			// Queued code first, so it is notified in the same pass, before the event. A
			// choice changed by queued code is part of this first state (no change event);
			// again only covers changes made by callbacks during notifyAll().
			starting = true;
			notifying = true;

			try {
				publicApi.push( ...queued.splice( 0 ) );
				starting = false;

				const state = getState();

				snapshot = JSON.stringify( state );
				notifyAll( state, true );
			} finally {
				starting = false;
				notifying = false;
			}

			window.dispatchEvent(
				new window.CustomEvent( READY_EVENT, { detail: publicApi } )
			);

			if ( again ) {
				update();
			}
		},
	};
}
