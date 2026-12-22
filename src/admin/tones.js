/**
 * Colors of the categories: the category chip of each service card has the color
 * of its category, so services of one category show at a glance. The color only
 * repeats what the text says (the chip names the category).
 */

// Usual IDs of the categories, mapped to a fixed color.
// No red, green or yellow: they read as error, success or warning.
const KNOWN = {
	analytics: 'blue',
	statistics: 'blue',
	stats: 'blue',
	marketing: 'violet',
	advertising: 'violet',
	ads: 'violet',
	functional: 'petrol',
	functionality: 'petrol',
	preferences: 'petrol',
	comfort: 'petrol',
	media: 'taupe',
	external: 'taupe',
	embeds: 'taupe',
};

// Other categories get one of these, derived from the ID, so it does not change
// when the categories are reordered. Few hues are left without red, green or
// yellow, so taupe may repeat the color of a media category.
const OTHERS = [ 'indigo', 'taupe' ];

/**
 * Color of a category.
 *
 * @param {Object|undefined} category Category; undefined when it does not exist.
 * @return {string} Color name: slate, blue, violet, petrol, taupe, indigo,
 *                  or warning when the category does not exist.
 */
export function categoryTone( category ) {
	if ( ! category ) {
		return 'warning';
	}

	// Strictly necessary: always active, a neutral gray.
	if ( category.read_only ) {
		return 'slate';
	}

	if ( KNOWN[ category.id ] ) {
		return KNOWN[ category.id ];
	}

	const hash = [ ...category.id ].reduce(
		( sum, character ) => sum + character.charCodeAt( 0 ),
		0
	);

	return OTHERS[ hash % OTHERS.length ];
}
