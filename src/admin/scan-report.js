/**
 * Privacy check: merges the scan results of several pages into one report per provider.
 */

/**
 * Hosts of web font services. Same list as Scanner::FONT_HOSTS in PHP.
 */
export const FONT_HOSTS = [
	'fonts.googleapis.com',
	'fonts.gstatic.com',
	'use.typekit.net',
	'p.typekit.net',
	'fonts.bunny.net',
	'use.fontawesome.com',
	'kit.fontawesome.com',
];

/**
 * Host of a URL, lowercase; empty for inline code and invalid URLs.
 *
 * @param {string} url Absolute or protocol-relative URL.
 * @return {string} Host.
 */
export function hostOf( url ) {
	if ( typeof url !== 'string' || ! /^(?:https?:)?\/\//i.test( url ) ) {
		return '';
	}

	try {
		return new URL( url, 'https://invalid.invalid' ).hostname.toLowerCase();
	} catch {
		return '';
	}
}

/**
 * Adds a value to a list once.
 *
 * @param {Array<string>} list  List, changed in place.
 * @param {string}        value Value.
 */
const addOnce = ( list, value ) => {
	if ( value !== '' && ! list.includes( value ) ) {
		list.push( value );
	}
};

/**
 * Entry of a group, created on first use.
 *
 * @param {Map<string, Object>} groups Groups by key.
 * @param {string}              key    Key.
 * @param {Object}              fields Fields of a new entry.
 * @return {Object} Entry.
 */
const entry = ( groups, key, fields ) => {
	if ( ! groups.has( key ) ) {
		groups.set( key, { ...fields, tags: [], urls: [], pages: [] } );
	}
	return groups.get( key );
};

/**
 * Merges the results of the scanned pages.
 *
 * Items that load without consent are grouped by the matching template, else by host.
 * Other external resources are grouped by host, with the template that would hold them back
 * if there is one; blocked and necessary items are grouped by service.
 *
 * @param {Array<{url: string, title: string, result?: Object}>} pages Pages; only those with a result count.
 * @return {{unblocked: Array<Object>, resources: Array<Object>, blocked: Array<Object>, necessary: Array<Object>, withoutBanner: Array<string>, withoutSettingsLink: Array<string>}} Report.
 */
export function buildReport( pages ) {
	const unblocked = new Map();
	const resources = new Map();
	const blocked = new Map();
	const necessary = new Map();
	const withoutBanner = [];
	const withoutSettingsLink = [];

	for ( const page of pages ) {
		const result = page.result;

		if ( ! result ) {
			continue;
		}
		if ( ! result.banner ) {
			withoutBanner.push( page.title );
		} else if ( result.settings_link === false ) {
			// Only with banner: without it there is nothing to reopen.
			withoutSettingsLink.push( page.title );
		}

		for ( const item of result.unblocked ?? [] ) {
			const host = hostOf( item.url );
			const group = entry(
				unblocked,
				item.template
					? `template:${ item.template }`
					: `host:${ host }`,
				{ template: item.template ?? '', host }
			);
			addOnce( group.tags, item.tag );
			addOnce( group.urls, item.url );
			addOnce( group.pages, page.title );
		}

		for ( const item of result.resources ?? [] ) {
			const host = hostOf( item.url );
			const group = entry( resources, host, {
				host,
				font: FONT_HOSTS.includes( host ),
				template: '',
			} );
			group.template ||= item.template ?? '';
			addOnce( group.tags, item.tag );
			addOnce( group.urls, item.url );
			addOnce( group.pages, page.title );
		}

		for ( const [ list, groups ] of [
			[ result.blocked, blocked ],
			[ result.necessary, necessary ],
		] ) {
			for ( const item of list ?? [] ) {
				// Code for visitors who declined a category ("!marketing") does not wait.
				if ( item.category?.startsWith( '!' ) ) {
					continue;
				}
				const group = entry(
					groups,
					item.service || `category:${ item.category ?? '' }`,
					{
						service: item.service ?? '',
						category: item.category ?? '',
					}
				);
				addOnce( group.tags, item.tag );
				addOnce( group.urls, item.url ?? '' );
				addOnce( group.pages, page.title );
			}
		}
	}

	return {
		unblocked: [ ...unblocked.values() ],
		// Connections prepared by preconnect usually belong to another entry: listed last.
		resources: [ ...resources.values() ].sort(
			( a, b ) =>
				Number( isOnlyConnection( a ) ) -
				Number( isOnlyConnection( b ) )
		),
		blocked: [ ...blocked.values() ],
		necessary: [ ...necessary.values() ],
		withoutBanner,
		withoutSettingsLink,
	};
}

/**
 * Whether a resource group only prepares connections (preconnect, dns-prefetch).
 *
 * @param {{tags: Array<string>}} group Group of buildReport().resources.
 * @return {boolean} True if nothing else is loaded from the host.
 */
export function isOnlyConnection( group ) {
	return group.tags.every( ( tag ) => tag === 'connection' );
}

/**
 * The service that already covers an item that still loads, if any: one from the same
 * template, or a custom one listing the host.
 *
 * @param {Object}        group    Group of buildReport().unblocked or .resources.
 * @param {Array<Object>} services Services of the settings (unsaved changes included).
 * @return {Object|undefined} Service.
 */
export function coveringService( group, services ) {
	// Like Blocking\Rules in PHP: a host rule also covers its subdomains.
	const covers = ( rule ) => {
		const host = rule.split( '/' )[ 0 ].toLowerCase();
		return (
			host !== '' &&
			( group.host === host || group.host.endsWith( `.${ host }` ) )
		);
	};

	return services.find( ( service ) =>
		group.template
			? service.template === group.template
			: group.host !== '' && ( service.hosts ?? [] ).some( covers )
	);
}
