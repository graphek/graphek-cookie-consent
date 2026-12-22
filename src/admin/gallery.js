/**
 * Data of the template gallery: normalizes templates (they may come from a filter) and
 * groups the search results by purpose.
 */

/**
 * Gallery groups in display order (PHP: Templates::GROUPS). Unknown groups count as tools.
 */
export const GROUP_IDS = [
	'analytics',
	'marketing',
	'media',
	'security',
	'tools',
];

/**
 * A string value or an empty string.
 *
 * @param {unknown} value Value.
 * @return {string} String.
 */
const text = ( value ) => ( typeof value === 'string' ? value : '' );

/**
 * Templates as the gallery shows them; the key is the ID.
 *
 * @param {Object<string, unknown>} templates Templates keyed by ID.
 * @return {Array<Object>} Templates with id, name, provider, description, group.
 */
export function normalizeTemplates( templates ) {
	return Object.entries( templates ?? {} )
		.filter(
			( [ id, template ] ) =>
				id !== '' && template !== null && typeof template === 'object'
		)
		.map( ( [ id, template ] ) => ( {
			...template,
			id,
			name: text( template.name ) || id,
			provider: text( template.provider ),
			description: text( template.description ),
			hosts: Array.isArray( template.hosts ) ? template.hosts : [],
			group: GROUP_IDS.includes( template.group )
				? template.group
				: 'tools',
		} ) );
}

/**
 * Templates matching all words of the query, grouped in display order. Empty groups are
 * left out.
 *
 * @param {Object<string, unknown>} templates Templates keyed by ID.
 * @param {string}                  query     Search text.
 * @return {Array<{id: string, templates: Array<Object>}>} Groups.
 */
export function gallerySections( templates, query ) {
	const words = query.toLowerCase().split( /\s+/ ).filter( Boolean );
	const matches = normalizeTemplates( templates ).filter( ( template ) => {
		const haystack = [
			template.name,
			template.provider,
			template.description,
			...template.hosts.map( String ),
		]
			.join( ' ' )
			.toLowerCase();

		return words.every( ( word ) => haystack.includes( word ) );
	} );

	return GROUP_IDS.map( ( id ) => ( {
		id,
		templates: matches.filter( ( template ) => template.group === id ),
	} ) ).filter( ( section ) => section.templates.length > 0 );
}

/**
 * Company name of a provider address ("Google Ireland Limited, Gordon House, …").
 *
 * @param {string} provider Provider with address.
 * @return {string} Company name.
 */
export const company = ( provider ) => provider.split( ',' )[ 0 ];
