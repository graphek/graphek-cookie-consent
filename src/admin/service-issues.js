/**
 * Problems of a service's configuration. The service card shows them as notices, the
 * services tab marks itself when one exists.
 */
import { adminData } from './utils';

/**
 * Whether a blocking entry (host with optional path) covers the whole site.
 *
 * @param {string} entry    Host entry or URL.
 * @param {string} siteHost Host of the site, lowercase.
 * @return {boolean} Whether it covers the site.
 */
function coversHost( entry, siteHost ) {
	const [ hostWithPort, ...path ] = entry
		.trim()
		.toLowerCase()
		.replace( /^(https?:)?\/\//, '' )
		.split( '/' );
	const host = hostWithPort.split( ':' )[ 0 ];

	return (
		host !== '' &&
		( siteHost === host || siteHost.endsWith( '.' + host ) ) &&
		path.join( '' ).replace( /\*/g, '' ) === ''
	);
}

/**
 * Whether the code of a service is HTML rather than JavaScript once saved, like
 * Settings::sanitize_code() and Settings::code_is_markup() in PHP: an outer script wrapper
 * without attributes (or with type="text/javascript") is removed, anything else starting
 * with "<" is not printed.
 *
 * @param {string} code Code as entered.
 * @return {boolean} Whether it is markup.
 */
export function codeIsMarkup( code ) {
	// Only the characters PHP's trim() removes.
	const trim = ( text ) =>
		text.replace( /^[ \t\n\r\0\v]+|[ \t\n\r\0\v]+$/g, '' );
	let trimmed = trim( code ?? '' );
	const wrapper = trimmed.match(
		/^<script(?:\s+type\s*=\s*(["']?)text\/javascript\1)?\s*>([\s\S]*)<\/script\s*>$/i
	);

	if ( wrapper && ! /<script/i.test( wrapper[ 2 ] ) ) {
		trimmed = trim( wrapper[ 2 ] );
	}

	return trimmed.startsWith( '<' );
}

/**
 * @typedef {Object} ServiceIssues
 * @property {boolean}       missingCategory   The category does not exist.
 * @property {boolean}       incompleteParams  Some, but not all template fields are filled.
 * @property {boolean}       coversSiteHosts   A host entry covers the whole site.
 * @property {boolean}       coversSiteParams  A URL field of the template covers the whole site.
 * @property {boolean}       necessaryCategory A template that needs consent is in a strictly necessary category.
 * @property {Array<string>} missingSignals    Consent types the Google tag needs but the category does not grant.
 * @property {boolean}       invalidCode       The code is HTML and is not printed.
 */

/**
 * Finds the problems of a service.
 *
 * @param {Object} service  Service.
 * @param {Object} settings Settings.
 * @return {ServiceIssues} Problems.
 */
export function serviceIssues( service, settings ) {
	const template = adminData().templates[ service.template ] ?? null;
	const category = settings.categories.find(
		( item ) => item.id === service.category
	);
	const params = Object.entries( template?.params ?? {} );
	const filled = params.filter(
		( [ key ] ) => ( service.params[ key ] ?? '' ) !== ''
	).length;
	const siteHost = adminData().siteHost.toLowerCase();

	return {
		missingCategory: ! category,
		incompleteParams: filled > 0 && filled < params.length,
		// Host entries (tab Blocking) and URL fields of the template (tab General).
		coversSiteHosts: service.hosts.some( ( entry ) =>
			coversHost( entry, siteHost )
		),
		coversSiteParams: params
			.filter( ( [ , schema ] ) => schema.type === 'url' )
			.some( ( [ key ] ) =>
				coversHost( service.params[ key ] ?? '', siteHost )
			),
		// A template that needs consent in a strictly necessary category, also when the
		// category became necessary later (Manager::warnings() in PHP).
		necessaryCategory: Boolean(
			category?.read_only && template && template.category !== 'necessary'
		),
		invalidCode: codeIsMarkup( service.code ),
		// Templates may come from a filter, so the field is checked before use.
		missingSignals:
			category &&
			settings.general.consent_mode !== 'off' &&
			Array.isArray( template?.consent_signals )
				? template.consent_signals.filter(
						( signal ) =>
							! ( category.consent_signals ?? [] ).includes(
								signal
							)
					)
				: [],
	};
}

/**
 * Number of services with at least one problem.
 *
 * @param {Object} settings Settings.
 * @return {number} Count.
 */
export function countServiceIssues( settings ) {
	return settings.services.filter( ( service ) => {
		const issues = serviceIssues( service, settings );

		return (
			issues.missingCategory ||
			issues.incompleteParams ||
			issues.coversSiteHosts ||
			issues.coversSiteParams ||
			issues.necessaryCategory ||
			issues.invalidCode ||
			issues.missingSignals.length > 0
		);
	} ).length;
}
