/**
 * Default categories: a deleted one can be added again with its default values.
 */

/**
 * A new category. A default ID gets the default's values (strictly necessary, consent
 * types); its texts stay empty and show the default texts. Consent types another
 * category grants already stay there, so no type is granted twice.
 *
 * @param {string}        id         Category ID.
 * @param {Array<Object>} categories Existing categories.
 * @param {Array<Object>} defaults   Default categories (Defaults::get() in PHP).
 * @return {Object} Category.
 */
export function newCategory( id, categories, defaults ) {
	const preset = defaults.find( ( item ) => item.id === id );
	const granted = categories.flatMap(
		( category ) => category.consent_signals ?? []
	);

	return {
		id,
		read_only: Boolean( preset?.read_only ),
		label: {},
		description: {},
		consent_signals: ( preset?.consent_signals ?? [] ).filter(
			( signal ) => ! granted.includes( signal )
		),
	};
}

/**
 * Adds a category. A default category goes after the last category that comes
 * before it by default (else first), so it keeps its place in a reordered list; a
 * custom one goes to the end.
 *
 * @param {Object}        category   New category.
 * @param {Array<Object>} categories Existing categories.
 * @param {Array<Object>} defaults   Default categories.
 * @return {Array<Object>} Categories.
 */
export function insertCategory( category, categories, defaults ) {
	const order = ( id ) => {
		const index = defaults.findIndex( ( item ) => item.id === id );

		return index === -1 ? Infinity : index;
	};

	if ( order( category.id ) === Infinity ) {
		return [ ...categories, category ];
	}

	const before = categories.findLastIndex(
		( item ) => order( item.id ) < order( category.id )
	);

	return [
		...categories.slice( 0, before + 1 ),
		category,
		...categories.slice( before + 1 ),
	];
}

/**
 * Default categories that do not exist.
 *
 * @param {Array<Object>} categories Existing categories.
 * @param {Array<Object>} defaults   Default categories.
 * @return {Array<Object>} Missing default categories, in default order.
 */
export function missingDefaults( categories, defaults ) {
	return defaults.filter(
		( item ) => ! categories.some( ( category ) => category.id === item.id )
	);
}
