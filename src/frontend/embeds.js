/**
 * Placeholders for iframes that were blocked on the server (includes/Blocking/EmbedBlocker.php).
 *
 * A blocked iframe has no URL attributes; they are kept as data-graphek-cc-<attribute>. While
 * consent is missing, the iframe shows a placeholder through srcdoc. The iframe itself keeps
 * its place, classes and size, so theme and page builder CSS (aspect ratio boxes, fixed
 * heights) keep working without wrapper elements. The srcdoc document is same-origin, so its
 * buttons are wired up from here; it contains no scripts.
 *
 * Consent comes only from CookieConsent: no own cookies. "Load content" loads this one iframe
 * without storing anything, "Always allow" accepts the service in CookieConsent.
 *
 * Adapter placeholders (data-graphek-cc-adapter) stand in for content that other code creates,
 * e.g. an Elementor YouTube player (elementor.js). They have no URL; when released they
 * dispatch "graphek-cc:release" and are removed, and the adapter loads the real content.
 */

const MARKER = 'data-graphek-cc-embed';
const ADAPTER = 'data-graphek-cc-adapter';
export const RELEASE_EVENT = 'graphek-cc:release';
const SELECTOR = `iframe[${ MARKER }]`;
const STASH_PREFIX = 'data-graphek-cc-';

// Same list as EmbedBlocker::URL_ATTRIBUTES, plus sandbox: a sandboxed srcdoc document would
// not be accessible, so sandbox is set aside while the placeholder is shown.
const URL_ATTRIBUTES = [ 'src', 'data-src', 'data-lazy-src', 'data-lazy-load' ];
const STASHED_ATTRIBUTES = [ ...URL_ATTRIBUTES, 'sandbox' ];

// Lazy loaders that already ran will not look at the iframe again, so their URL becomes src.
// Elementor's data-lazy-load is excluded while its image overlay is visible: the overlay
// click copies it to src (assets/js/chunks/video.js).
const LAZY_ATTRIBUTES = [ 'data-lazy-src', 'data-src', 'data-lazy-load' ];

/**
 * Escapes text for HTML.
 *
 * @param {string} text Text.
 * @return {string} Escaped text.
 */
function escapeHtml( text ) {
	return String( text ).replace(
		/[&<>"']/g,
		( char ) =>
			( {
				'&': '&amp;',
				'<': '&lt;',
				'>': '&gt;',
				'"': '&quot;',
				"'": '&#39;',
			} )[ char ]
	);
}

/**
 * Whether a URL may be used as link target.
 *
 * @param {string} url URL.
 * @return {boolean} True for http(s) URLs.
 */
export function isWebUrl( url ) {
	try {
		return [ 'https:', 'http:' ].includes(
			new window.URL( url, window.location.href ).protocol
		);
	} catch {
		return false;
	}
}

/**
 * Colors of the placeholder when the page passes none (CookieConsent defaults, like
 * Defaults::COLORS_LIGHT).
 */
const DEFAULT_THEME = {
	light: {
		background: '#ffffff',
		text: '#2c2f31',
		accent: '#30363c',
		accentText: '#ffffff',
		secondary: '#eaeff2',
	},
	dark: null,
	radius: '6.4px',
};

const HEX = /^#[0-9a-f]{6}$/i;
const LENGTH = /^(0|\d*\.?\d+(rem|em|px))$/;

/**
 * CSS rules of one color scheme. Values are checked again because they end up in a
 * style element of the placeholder document.
 *
 * @param {Object} colors Colors (background, text, accent, accentText, secondary).
 * @return {string} CSS, empty for invalid colors.
 */
function schemeCss( colors ) {
	const c = colors || {};

	if (
		! [ c.background, c.text, c.accent, c.accentText, c.secondary ].every(
			( value ) => HEX.test( value || '' )
		)
	) {
		return '';
	}

	return `body{background:${ c.background };color:${ c.text }}
button{border-color:${ c.accent };background:${ c.accent };color:${ c.accentText }}
button[data-action=always]{border-color:${ c.secondary };background:${ c.secondary };color:${ c.text }}
button:focus-visible,a:focus-visible{outline-color:${ c.text }}`;
}

/**
 * Style of the placeholder document: the colors and button radius of the consent box,
 * with the dark colors for visitors whose system uses a dark scheme.
 *
 * @param {Object|undefined} theme Theme from Theme::placeholder().
 * @return {string} CSS.
 */
function placeholderCss( theme ) {
	const light = schemeCss( theme?.light ) || schemeCss( DEFAULT_THEME.light );
	const dark = schemeCss( theme?.dark );
	const radius = LENGTH.test( theme?.radius || '' )
		? theme.radius
		: DEFAULT_THEME.radius;

	return `html{color-scheme:${ dark ? 'light dark' : 'light' };height:100%}
body{box-sizing:border-box;height:100%;margin:0;padding:1em;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:.75em;overflow:auto;font-size:14px;line-height:1.45;text-align:center}
p{margin:0;max-width:40em}
a{color:inherit}
.actions{display:flex;flex-wrap:wrap;justify-content:center;gap:.5em}
button{font:inherit;padding:.55em 1.1em;border-radius:${ radius };border:1px solid;cursor:pointer}
button:focus-visible,a:focus-visible{outline:2px solid;outline-offset:2px}
${ light }${ dark ? `@media (prefers-color-scheme:dark){${ dark }}` : '' }`;
}

/**
 * Starts managing blocked iframes.
 *
 * @param {Object} api  CookieConsent API.
 * @param {Object} data Placeholder data from ConfigBuilder::embeds().
 * @return {{start: function(): void, isAllowed: function(Object): boolean, allow: function(Object): void}}
 *         Controller. start() handles the current document and observes later changes; call
 *         it after CookieConsent.run(). isAllowed({category, service}) applies the consent
 *         rules, allow({category, service}) accepts a configured service.
 */
export function manageEmbeds( api, data = {} ) {
	const services = data.services || {};
	const categories = data.categories || {};
	const texts = data.texts || {};
	const style = placeholderCss( data.theme );

	const target = ( iframe ) => ( {
		category: iframe.dataset.category || '',
		service: iframe.dataset.service || '',
	} );

	const isAllowed = ( { category, service } ) => {
		if ( ! api.validConsent() ) {
			return false;
		}

		// The library only knows configured services (and those of scripts present at run()).
		// Rules from the graphek_cc_blocking_rules filter may name others; the category decides.
		return service && services[ service ]
			? api.acceptedService( service, category )
			: api.acceptedCategory( category );
	};

	const allowed = ( iframe ) => isAllowed( target( iframe ) );

	const hasPlaceholder = ( iframe ) => iframe.hasAttribute( 'srcdoc' );

	// Blocked by the server (URLs stashed, no placeholder yet) or showing a placeholder.
	const isStashed = ( iframe ) =>
		STASHED_ATTRIBUTES.some( ( name ) =>
			iframe.hasAttribute( STASH_PREFIX + name )
		);

	const isAdapter = ( iframe ) => iframe.hasAttribute( ADAPTER );

	const isBlocked = ( iframe ) =>
		hasPlaceholder( iframe ) || isStashed( iframe ) || isAdapter( iframe );

	const release = ( iframe, fromPlaceholder = false ) => {
		if ( isAdapter( iframe ) ) {
			iframe.dispatchEvent(
				new window.CustomEvent( RELEASE_EVENT, {
					bubbles: true,
					detail: { ...target( iframe ), once: fromPlaceholder },
				} )
			);
			iframe.remove();
			return;
		}

		const hadSrc = iframe.hasAttribute( STASH_PREFIX + 'src' );

		for ( const name of STASHED_ATTRIBUTES ) {
			const stashed = STASH_PREFIX + name;

			if ( iframe.hasAttribute( stashed ) ) {
				iframe.setAttribute( name, iframe.getAttribute( stashed ) );
				iframe.removeAttribute( stashed );
			}
		}

		// Lazy loaders put a dummy into src (WP Rocket: about:blank). Without a stashed src,
		// any src was set by page scripts while blocked (Elementor's autoplay sets one derived
		// from the empty src), so the lazy URL wins.
		const src = ( iframe.getAttribute( 'src' ) || '' ).trim();

		if (
			! hadSrc ||
			! src ||
			src === 'about:blank' ||
			src.startsWith( 'data:' )
		) {
			const overlay = iframe
				.closest( '.elementor-widget-video' )
				?.querySelector( '.elementor-custom-embed-image-overlay' );
			const overlayVisible =
				!! overlay &&
				! fromPlaceholder &&
				window.getComputedStyle( overlay ).display !== 'none';

			for ( const name of LAZY_ATTRIBUTES ) {
				const url = iframe.getAttribute( name );

				if (
					url &&
					! ( name === 'data-lazy-load' && overlayVisible )
				) {
					iframe.setAttribute( 'src', url );
					break;
				}
			}
		}

		// Removing srcdoc makes the browser navigate to src.
		iframe.removeAttribute( 'srcdoc' );
	};

	const placeholder = ( iframe ) => {
		const { category, service } = target( iframe );
		const info = services[ service ] || null;
		const name = info?.name || categories[ category ] || category;
		const lang = document.documentElement.lang || '';
		// Web fonts of the page are not loaded inside srcdoc; system fonts are the fallback.
		const font = `${
			window.getComputedStyle( iframe.parentElement || iframe ).fontFamily
		}, system-ui, sans-serif`.replace( /^, /, '' );
		const notice = ( texts.notice || '' ).replaceAll( '{service}', name );
		const always = ( texts.always || '' ).replaceAll( '{service}', name );
		const privacy =
			info?.privacyUrl && isWebUrl( info.privacyUrl )
				? `<a href="${ escapeHtml(
						info.privacyUrl
					) }" target="_blank" rel="noopener">${ escapeHtml(
						texts.providerPrivacy || info.privacyUrl
					) }</a>`
				: '';
		// "Always allow" needs a service: accepting a whole category through the API would
		// also accept every service of the other accepted categories.
		const alwaysButton =
			info && always
				? `<button type="button" data-action="always">${ escapeHtml(
						always
					) }</button>`
				: '';

		return `<!doctype html><html lang="${ escapeHtml(
			lang
		) }"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><style>${ style }</style></head><body style="font-family:${ escapeHtml(
			// In an attribute, HTML escaping is undone before CSS parsing (quoted font names).
			font
		) }"><p>${ escapeHtml( notice ) }${
			privacy ? ` ${ privacy }` : ''
		}</p><div class="actions"><button type="button" data-action="load">${ escapeHtml(
			texts.load || ''
		) }</button>${ alwaysButton }</div></body></html>`;
	};

	const allow = ( { category, service } ) => {
		const accepted = api.validConsent()
			? api.getUserPreferences().acceptedServices[ category ] || []
			: [];

		// acceptService() replaces the accepted services of the category.
		api.acceptService(
			[ ...new Set( [ ...accepted, service ] ) ],
			category
		);
		api.hide();
	};

	const listening = new WeakSet();

	const wire = ( iframe ) => {
		const doc = hasPlaceholder( iframe ) ? iframe.contentDocument : null;

		if ( ! doc ) {
			return;
		}

		doc.addEventListener( 'click', ( event ) => {
			const button = event.target.closest?.( 'button[data-action]' );

			if ( ! button || ! isBlocked( iframe ) ) {
				return;
			}

			if ( button.dataset.action === 'always' ) {
				allow( target( iframe ) );
			}

			// The consent events release all matching iframes; this one is released in any
			// case, also when it is only loaded once.
			if ( iframe.isConnected && isBlocked( iframe ) ) {
				release( iframe, true );
			}
		} );
	};

	const block = ( iframe ) => {
		for ( const name of STASHED_ATTRIBUTES ) {
			if ( iframe.hasAttribute( name ) ) {
				iframe.setAttribute(
					STASH_PREFIX + name,
					iframe.getAttribute( name )
				);
				iframe.removeAttribute( name );
			}
		}

		// One listener per iframe; every load of a placeholder document wires its buttons.
		if ( ! listening.has( iframe ) ) {
			listening.add( iframe );
			iframe.addEventListener( 'load', () => wire( iframe ) );
		}

		iframe.setAttribute( 'srcdoc', placeholder( iframe ) );
	};

	const update = ( iframe, change = null ) => {
		if ( allowed( iframe ) ) {
			if ( isBlocked( iframe ) ) {
				release( iframe );
			}
			return;
		}

		if ( hasPlaceholder( iframe ) ) {
			return;
		}

		// Stashed iframes come from the server or a template. A released iframe is blocked
		// again only when its consent was just withdrawn, not when it was loaded once on
		// purpose.
		if (
			isStashed( iframe ) ||
			isAdapter( iframe ) ||
			( change && wasWithdrawn( iframe, change ) )
		) {
			block( iframe );
		}
	};

	const wasWithdrawn = ( iframe, change ) => {
		const { category, service } = target( iframe );

		return service
			? ( ( change.changedServices || {} )[ category ] || [] ).includes(
					service
				)
			: ( change.changedCategories || [] ).includes( category );
	};

	const updateAll = ( change = null ) => {
		for ( const iframe of document.querySelectorAll( SELECTOR ) ) {
			update( iframe, change );
		}
	};

	window.addEventListener( 'cc:onConsent', () => updateAll() );
	window.addEventListener( 'cc:onChange', ( event ) =>
		updateAll( event.detail || null )
	);

	return {
		isAllowed,
		allow,
		start() {
			updateAll();

			new window.MutationObserver( ( mutations ) => {
				for ( const mutation of mutations ) {
					for ( const node of mutation.addedNodes ) {
						if ( ! ( node instanceof window.Element ) ) {
							continue;
						}

						const iframes = node.matches( SELECTOR )
							? [ node ]
							: node.querySelectorAll( SELECTOR );

						for ( const iframe of iframes ) {
							update( iframe );
						}
					}
				}
			} ).observe( document.documentElement, {
				childList: true,
				subtree: true,
			} );
		},
	};
}
