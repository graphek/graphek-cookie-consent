/**
 * Consent for Elementor embeds that are created in JavaScript (see
 * includes/Blocking/ElementorAdapter.php).
 *
 * - Video APIs: Elementor loads the YouTube IFrame API and the Vimeo player API through
 *   elementorFrontend.utils.youtube / .vimeo onApiReady() (video widget, background videos,
 *   lightbox, Pro video playlist). Calls are held back until the API's service is allowed, so
 *   neither the API script nor a player is loaded before consent.
 * - Video widget with YouTube: the server marks the widget; a placeholder (embeds.js adapter
 *   iframe) is shown in div.elementor-video, which the YouTube player replaces later.
 * - Lightbox videos: the server stashes the attributes Elementor reacts to. A click opens a
 *   dialog with the placeholder; after consent (or "load once") the attributes are restored
 *   and the click is repeated, so Elementor opens its lightbox.
 */
import { RELEASE_EVENT } from './embeds';

const STASH_PREFIX = 'data-graphek-cc-';

// Attributes a gate may stash (ElementorAdapter::LIGHTBOX_ATTRIBUTES plus href). The list in
// data-graphek-cc-gate is markup that authors without unfiltered_html can write too, so only
// these names are ever restored.
const GATE_ATTRIBUTES = [
	'data-elementor-lightbox',
	'data-elementor-lightbox-video',
	'data-elementor-open-lightbox',
	'data-e-action-hash',
	'href',
];

// Stashed href values the server writes: Elementor URL actions only.
const ACTION_HREF = /^(#|%23)elementor-action/i;

/**
 * Stashed attribute names of a gate, limited to GATE_ATTRIBUTES.
 *
 * @param {string|undefined} list Space-separated names.
 * @return {string[]} Names.
 */
const gateNames = ( list ) =>
	( list || '' )
		.split( ' ' )
		.filter( ( name ) => GATE_ATTRIBUTES.includes( name ) );

/**
 * Category and service of a marked element.
 *
 * @param {HTMLElement} element Element.
 * @return {{category: string, service: string}} Target.
 */
const targetOf = ( element ) => ( {
	category: element.dataset.graphekCcCategory || '',
	service: element.dataset.graphekCcService || '',
} );

/**
 * Creates an adapter placeholder iframe for embeds.js.
 *
 * @param {Object} target  Category and service.
 * @param {string} adapter Adapter name.
 * @param {string} title   Accessible title.
 * @return {HTMLIFrameElement} Iframe.
 */
function adapterFrame( target, adapter, title ) {
	const iframe = document.createElement( 'iframe' );

	iframe.setAttribute( 'data-graphek-cc-embed', '' );
	iframe.setAttribute( 'data-graphek-cc-adapter', adapter );
	iframe.dataset.category = target.category;

	if ( target.service ) {
		iframe.dataset.service = target.service;
	}

	if ( title ) {
		iframe.title = title;
	}

	return iframe;
}

/**
 * Calls back once elementorFrontend.utils exists (created in elementorFrontend.init(), right
 * before the element handlers run).
 *
 * @param {function(Object): void} callback Receives the utils object.
 */
function onElementorUtils( callback ) {
	const hook = () => {
		const frontend = window.elementorFrontend;

		if ( ! frontend ) {
			return false;
		}

		if ( frontend.utils ) {
			callback( frontend.utils );
			return true;
		}

		let utils;

		Object.defineProperty( frontend, 'utils', {
			configurable: true,
			enumerable: true,
			get: () => utils,
			set: ( value ) => {
				utils = value;

				if ( value ) {
					callback( value );
				}
			},
		} );

		return true;
	};

	// Elementor's frontend script normally runs before this deferred bundle. If optimization
	// plugins delay it, its init event comes later.
	if ( ! hook() ) {
		window.addEventListener( 'elementor/frontend/init', hook, {
			once: true,
		} );
	}
}

/**
 * Starts the Elementor adapter.
 *
 * @param {Object} embeds Controller of embeds.js (isAllowed).
 * @param {Object} data   Placeholder data from ConfigBuilder::embeds().
 * @return {{start: function(): void}} Controller; start() handles the current document.
 */
export function manageElementor( embeds, data = {} ) {
	const apis = data.elementorApis || {};
	const texts = data.texts || {};

	// API name => callbacks waiting for consent; names released once by "load content".
	const waiting = { youtube: [], vimeo: [] };
	const releasedOnce = new Set();
	const originals = {};

	const apiAllowed = ( name ) =>
		! apis[ name ] ||
		releasedOnce.has( name ) ||
		embeds.isAllowed( apis[ name ] );

	const flush = () => {
		for ( const name of Object.keys( waiting ) ) {
			if ( originals[ name ] && apiAllowed( name ) ) {
				for ( const callback of waiting[ name ].splice( 0 ) ) {
					originals[ name ]( callback );
				}
			}
		}
	};

	onElementorUtils( ( utils ) => {
		for ( const name of Object.keys( waiting ) ) {
			const loader = utils[ name ];

			if ( ! loader || ! apis[ name ] || originals[ name ] ) {
				continue;
			}

			const original = loader.onApiReady.bind( loader );

			// insertAPI() inserts the API before the first script found at startup
			// (BaseLoader: elements.$firstScript). CookieConsent replaces released scripts, so
			// that element may be detached by now and the API would never load.
			originals[ name ] = ( callback ) => {
				const first = loader.elements?.$firstScript;

				if (
					first?.[ 0 ] &&
					! first[ 0 ].isConnected &&
					window.jQuery
				) {
					loader.elements.$firstScript = window
						.jQuery( 'script' )
						.first();
				}

				original( callback );
			};
			loader.onApiReady = ( callback ) => {
				if ( apiAllowed( name ) ) {
					originals[ name ]( callback );
				} else {
					waiting[ name ].push( callback );
				}
			};
		}
	} );

	const apiOf = ( target ) =>
		Object.keys( apis ).find(
			( name ) =>
				apis[ name ] &&
				apis[ name ].category === target.category &&
				apis[ name ].service === target.service
		);

	// Video widgets: placeholder inside div.elementor-video.
	const placeVideoPlaceholders = () => {
		for ( const widget of document.querySelectorAll(
			'[data-graphek-cc-placeholder="elementor-video"]'
		) ) {
			const target = targetOf( widget );
			const video = widget.querySelector( '.elementor-video' );

			if (
				! video ||
				embeds.isAllowed( target ) ||
				// Loaded once: the player replaces div.elementor-video when the API is ready.
				releasedOnce.has( apiOf( target ) ) ||
				video.querySelector( '[data-graphek-cc-adapter]' )
			) {
				continue;
			}

			video.append(
				adapterFrame( target, 'elementor-video', texts.notice || '' )
			);
		}
	};

	// Without consent, a click on the image overlay would only queue the player behind the
	// overlay. Hiding the overlay shows the placeholder; the queued player starts after consent.
	document.addEventListener(
		'click',
		( event ) => {
			const overlay =
				event.target instanceof window.Element &&
				event.target.closest( '.elementor-custom-embed-image-overlay' );
			const widget = overlay?.closest(
				'[data-graphek-cc-placeholder="elementor-video"]'
			);

			if ( widget && ! embeds.isAllowed( targetOf( widget ) ) ) {
				overlay.style.display = 'none';
			}
		},
		true
	);

	// Lightbox gates.
	let dialog = null;
	let pendingGate = null;

	// Restored gates, to close them again when consent is withdrawn.
	const restored = new Set();

	const moveAttributes = ( gate, names, toStash ) => {
		for ( const name of names ) {
			const [ from, to ] = toStash
				? [ name, STASH_PREFIX + name ]
				: [ STASH_PREFIX + name, name ];
			const value = gate.getAttribute( from );

			if ( value === null ) {
				continue;
			}

			if ( name === 'href' && ! toStash && ! ACTION_HREF.test( value ) ) {
				continue;
			}

			gate.setAttribute( to, value );
			gate.removeAttribute( from );
		}

		// Keeps the link focusable while its action is stashed, as the server does.
		if ( toStash && names.includes( 'href' ) ) {
			gate.setAttribute( 'href', '#' );
		}
	};

	const restoreGate = ( gate ) => {
		const names = gateNames( gate.dataset.graphekCcGate );

		moveAttributes( gate, names, false );
		gate.dataset.graphekCcOpen = names.join( ' ' );
		gate.removeAttribute( 'data-graphek-cc-gate' );
		restored.add( gate );
	};

	const closeGate = ( gate ) => {
		const names = gateNames( gate.dataset.graphekCcOpen );

		moveAttributes( gate, names, true );
		gate.dataset.graphekCcGate = names.join( ' ' );
		gate.removeAttribute( 'data-graphek-cc-open' );
		restored.delete( gate );
	};

	// A slideshow lightbox (Pro media carousel) builds its slides from all links of the group,
	// so gates of the same service in that group are restored together.
	const restoreGroup = ( gate ) => {
		const group = gate.dataset.elementorLightboxSlideshow;

		restoreGate( gate );

		if ( ! group ) {
			return;
		}

		const target = targetOf( gate );

		for ( const other of document.querySelectorAll(
			'[data-graphek-cc-gate][data-elementor-lightbox-slideshow]'
		) ) {
			const otherTarget = targetOf( other );

			if (
				other.dataset.elementorLightboxSlideshow === group &&
				otherTarget.category === target.category &&
				otherTarget.service === target.service
			) {
				restoreGate( other );
			}
		}
	};

	const openPendingGate = () => {
		const gate = pendingGate;

		pendingGate = null;

		if ( dialog?.open ) {
			dialog.close();
		}

		if ( gate?.isConnected ) {
			restoreGroup( gate );
			// Elementor reacts to the click through delegated handlers.
			gate.click();
		}
	};

	const showDialog = ( gate ) => {
		if ( ! dialog ) {
			dialog = document.createElement( 'dialog' );
			dialog.className = 'graphek-cc-dialog';

			const close = document.createElement( 'button' );

			close.type = 'button';
			close.className = 'graphek-cc-dialog__close';
			close.textContent = '×';
			close.setAttribute( 'aria-label', texts.close || 'Close' );
			close.addEventListener( 'click', () => dialog.close() );

			const frame = document.createElement( 'div' );

			frame.className = 'graphek-cc-dialog__frame';
			dialog.append( close, frame );
			dialog.addEventListener( 'close', () => {
				pendingGate = null;
				frame.replaceChildren();
			} );
			document.body.append( dialog );
		}

		pendingGate = gate;
		dialog
			.querySelector( '.graphek-cc-dialog__frame' )
			.replaceChildren(
				adapterFrame(
					targetOf( gate ),
					'elementor-lightbox',
					texts.notice || ''
				)
			);
		dialog.showModal();
	};

	document.addEventListener(
		'click',
		( event ) => {
			const gate =
				event.target instanceof window.Element &&
				event.target.closest( '[data-graphek-cc-gate]' );

			if ( ! gate ) {
				return;
			}

			if ( embeds.isAllowed( targetOf( gate ) ) ) {
				// Restored before Elementor's delegated handlers see the click.
				restoreGroup( gate );
				return;
			}

			event.preventDefault();
			event.stopImmediatePropagation();
			showDialog( gate );
		},
		true
	);

	document.addEventListener( RELEASE_EVENT, ( event ) => {
		const adapter = event.target.getAttribute?.(
			'data-graphek-cc-adapter'
		);

		if (
			adapter !== 'elementor-lightbox' &&
			adapter !== 'elementor-video'
		) {
			return;
		}

		// The slideshow lightbox plays videos through the APIs as well.
		const api = event.detail?.once && apiOf( event.detail );

		if ( api ) {
			releasedOnce.add( api );
			flush();
		}

		if ( adapter === 'elementor-lightbox' ) {
			openPendingGate();
		}
	} );

	const update = () => {
		flush();

		// Players that already exist stay until the page is reloaded, like executed scripts.
		for ( const gate of restored ) {
			if ( ! gate.isConnected ) {
				restored.delete( gate );
			} else if ( ! embeds.isAllowed( targetOf( gate ) ) ) {
				closeGate( gate );
			}
		}

		for ( const gate of document.querySelectorAll(
			'[data-graphek-cc-gate]'
		) ) {
			if ( embeds.isAllowed( targetOf( gate ) ) ) {
				restoreGate( gate );
			}
		}

		placeVideoPlaceholders();
	};

	window.addEventListener( 'cc:onConsent', update );
	window.addEventListener( 'cc:onChange', update );

	return {
		start() {
			update();

			if ( ! apis.youtube && ! apis.vimeo ) {
				return;
			}

			// Widgets inserted later (popups, loop "load more"). Our own insertions settle after
			// one more run, because update() only adds what is missing.
			let queued = false;

			new window.MutationObserver( () => {
				if ( ! queued ) {
					queued = true;
					window.requestAnimationFrame( () => {
						queued = false;
						placeVideoPlaceholders();
					} );
				}
			} ).observe( document.documentElement, {
				childList: true,
				subtree: true,
			} );
		},
	};
}
