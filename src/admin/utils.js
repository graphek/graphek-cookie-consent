/**
 * Returns a copy of `object` with `value` set at `path`, without mutating the original.
 *
 * @param {Object|Array}         object Source object.
 * @param {Array<string|number>} path   Path segments.
 * @param {unknown}              value  New value.
 * @return {Object|Array} Updated copy.
 */
export function setIn( object, path, value ) {
	if ( path.length === 0 ) {
		return value;
	}

	const [ key, ...rest ] = path;
	// PHP sends empty maps (texts per language) as [], so a string key turns an array into
	// an object; JSON.stringify() would drop string keys of an array.
	const copy =
		Array.isArray( object ) && typeof key === 'number'
			? [ ...object ]
			: { ...object };

	copy[ key ] = setIn( object?.[ key ], rest, value );

	return copy;
}

/**
 * Admin data passed from PHP.
 *
 * @return {Object} Data.
 */
export function adminData() {
	return window.graphekCookieConsentAdmin;
}

/**
 * Default texts of a site language (texts, categories, service templates).
 *
 * @param {string} locale Locale.
 * @return {{texts: Object<string, string>, categories: Object, templates: Object}} Defaults.
 */
export function languageDefaults( locale ) {
	const language = adminData().languages.find(
		( item ) => item.locale === locale
	);

	return language?.defaults ?? { texts: {}, categories: {}, templates: {} };
}

/**
 * Stored text, otherwise the default (texts are stored per locale and text key).
 *
 * A key that exists with an empty value shows as empty (the editor cleared the field); it
 * falls back to the default once saved, because the server drops empty and default texts.
 *
 * @param {Object|Array|undefined} values   Stored texts, keyed by locale or text key.
 * @param {string}                 key      Locale or text key.
 * @param {string}                 fallback Default text.
 * @return {string} Text.
 */
export function localized( values, key, fallback = '' ) {
	return values &&
		! Array.isArray( values ) &&
		Object.prototype.hasOwnProperty.call( values, key )
		? values[ key ]
		: fallback;
}

/**
 * Whether a template is a Google tag: Analytics, Tag Manager, Ads, or a template from a
 * filter that declares the consent types its tag needs.
 *
 * @param {string} templateId Template ID.
 * @return {boolean} Whether the template is a Google tag.
 */
export function isGoogleTemplate( templateId ) {
	const { options, templates } = adminData();

	return (
		( options.googleTags ?? [] ).includes( templateId ) ||
		Array.isArray( templates[ templateId ]?.consent_signals )
	);
}

/**
 * Whether an enabled service is a Google tag. Only then do the Google Consent Mode
 * settings matter, so the admin shows them only then.
 *
 * @param {Object} settings Settings.
 * @return {boolean} Whether Google tags are configured.
 */
export function usesGoogleTags( settings ) {
	return settings.services.some(
		( service ) => service.enabled && isGoogleTemplate( service.template )
	);
}
