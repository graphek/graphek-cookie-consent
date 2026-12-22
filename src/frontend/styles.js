/**
 * Loads external stylesheets and resource hints once their category or service is accepted.
 *
 * StyleBlocker (PHP) keeps the URL of a <link> in data-graphek-cc-url, and the URLs of the
 * @import rules of a <style> in data-graphek-cc-imports, with a data: URL in their place.
 * Both are restored where they are, so the order of the styles, media queries, integrity and
 * onload handlers of the page keep working. After a withdrawal the styles are removed again.
 */
const LINK_URL = 'data-graphek-cc-url';
const IMPORT_URLS = 'data-graphek-cc-imports';
const SELECTOR = `link[${ LINK_URL }],style[${ IMPORT_URLS }]`;

// Same as StyleBlocker::PLACEHOLDER, followed by the index in the list.
const PLACEHOLDER = /data:text\/css,graphek-cc-import-(\d+)/g;

/**
 * Held back imports of a style element.
 *
 * @param {HTMLStyleElement} style Style element.
 * @return {Array<{url: string, category: string, service: string}>} Imports.
 */
function importsOf( style ) {
	try {
		const imports = JSON.parse( style.getAttribute( IMPORT_URLS ) );

		return Array.isArray( imports ) ? imports : [];
	} catch {
		return [];
	}
}

/**
 * Starts managing held back stylesheets.
 *
 * @param {{isAllowed: function(Object): boolean}} consent Consent rules, see manageEmbeds().
 * @return {{start: function(): void}} Controller. start() handles the current document and
 *         observes later changes; call it after CookieConsent.run().
 */
export function manageStyles( { isAllowed } ) {
	// CSS as delivered, with placeholders, and the CSS set last.
	const delivered = new WeakMap();
	const current = new WeakMap();

	const updateLink = ( link ) => {
		const url = link.getAttribute( LINK_URL );
		const allowed =
			!! url &&
			isAllowed( {
				category: link.dataset.category || '',
				service: link.dataset.service || '',
			} );

		if ( allowed && ! link.hasAttribute( 'href' ) ) {
			link.setAttribute( 'href', url );
		} else if ( ! allowed && link.hasAttribute( 'href' ) ) {
			// A new element has no stylesheet attached, whatever the page did with the old one.
			const copy = link.cloneNode();
			copy.removeAttribute( 'href' );
			link.replaceWith( copy );
		}
	};

	const updateStyle = ( style ) => {
		if ( ! delivered.has( style ) ) {
			delivered.set( style, style.textContent );
			current.set( style, style.textContent );
		}

		const imports = importsOf( style );
		const css = delivered
			.get( style )
			.replace( PLACEHOLDER, ( placeholder, index ) => {
				const item = imports[ index ];

				return item?.url && isAllowed( item ) ? item.url : placeholder;
			} );

		// Setting the text parses the styles again, so only on a change.
		if ( css !== current.get( style ) ) {
			current.set( style, css );
			style.textContent = css;
		}
	};

	const update = ( element ) =>
		element.matches( 'link' )
			? updateLink( element )
			: updateStyle( element );

	const updateAll = () =>
		document.querySelectorAll( SELECTOR ).forEach( update );

	// For stored consent the library fires cc:onConsent within run().
	window.addEventListener( 'cc:onConsent', updateAll );
	window.addEventListener( 'cc:onChange', updateAll );

	return {
		start() {
			updateAll();

			new window.MutationObserver( ( mutations ) => {
				for ( const { addedNodes } of mutations ) {
					for ( const node of addedNodes ) {
						if ( ! ( node instanceof window.Element ) ) {
							continue;
						}

						if ( node.matches( SELECTOR ) ) {
							update( node );
						} else {
							node.querySelectorAll( SELECTOR ).forEach( update );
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
