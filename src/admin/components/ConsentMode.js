/**
 * Google Consent Mode controls shared by the General and Services tabs.
 *
 * The mode is a global setting; each consent type is granted with one category
 * (categories[].consent_signals), so every place edits the same values.
 */
import { Notice, SelectControl } from '@wordpress/components';
import { useId } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { consentTypeLabel } from '../consent-types';
import { adminData, languageDefaults, localized } from '../utils';

/**
 * Consent types a category may grant. Strictly necessary categories grant their types
 * without consent, so they only offer the types that need none
 * (Settings::consent_signals() enforces the same).
 *
 * @param {Object} category Category.
 * @return {Array<string>} Consent types.
 */
export function signalsOf( category ) {
	const { consentSignals, necessarySignals } = adminData().options;

	return category.read_only ? necessarySignals : consentSignals;
}

/**
 * Select for the Google Consent Mode, with the warning for the advanced mode.
 *
 * @param {Object}                  props          Props.
 * @param {string}                  props.label    Label.
 * @param {string}                  props.help     Help text.
 * @param {string}                  props.value    Mode: basic, advanced or off.
 * @param {(value: string) => void} props.onChange Receives the new mode.
 */
export function ConsentModeSelect( { label, help, value, onChange } ) {
	return (
		<>
			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ label }
				help={ help }
				value={ value }
				options={ [
					{
						value: 'basic',
						label: __(
							'Basic: Google tags load only after consent',
							'graphek-cookie-consent'
						),
					},
					{
						value: 'advanced',
						label: __(
							'Advanced: Google tags load before consent',
							'graphek-cookie-consent'
						),
					},
					{
						value: 'off',
						label: __( 'Off', 'graphek-cookie-consent' ),
					},
				] }
				onChange={ onChange }
			/>
			{ value === 'advanced' && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'In advanced mode, the Google tags that this plugin adds from the IDs of your Google Analytics, Tag Manager and Google Ads services load before consent. Before consent they send cookieless pings to Google, including the consent state, the page address, browser information and, as part of every request, the IP address. A Tag Manager container must check the consent state itself before it loads other tags. Google tags added by other code stay blocked until consent. Check with your data protection officer whether this is permitted for your site.',
						'graphek-cookie-consent'
					) }
				</Notice>
			) }
		</>
	);
}

/**
 * Assigns each consent type to the category whose acceptance grants it.
 *
 * @param {Object} settings Settings.
 * @param {string} signal   Consent type.
 * @param {string} id       Category ID, '' for none.
 * @return {Array<Object>} Categories.
 */
export function assignSignal( settings, signal, id ) {
	return settings.categories.map( ( category ) => ( {
		...category,
		consent_signals: signalsOf( category ).filter( ( item ) =>
			item === signal
				? category.id === id
				: ( category.consent_signals ?? [] ).includes( item )
		),
	} ) );
}

/**
 * One select per consent type: the category whose acceptance grants it. Applies to every
 * Google tag on the site, also ones added by other plugins. Category names in the admin
 * language, so every place shows the same.
 *
 * @param {Object}                                props           Props.
 * @param {Object}                                props.settings  Settings.
 * @param {(path: Array, value: unknown) => void} props.update    Settings updater.
 * @param {Array<string>}                         [props.signals] Types to show; all by default.
 */
export function ConsentTypesTable( {
	settings,
	update,
	signals = adminData().options.consentSignals,
} ) {
	const descriptionId = useId();
	const language = adminData().language;
	const defaults = languageDefaults( language ).categories;
	const name = ( category ) =>
		localized( category.label, language, defaults[ category.id ]?.label ) ||
		category.id;

	return (
		<fieldset
			className="graphek-cc-admin__consent-types"
			aria-describedby={ descriptionId }
		>
			<legend>
				{ __(
					'Consent types for Google tags',
					'graphek-cookie-consent'
				) }
			</legend>
			<p className="description" id={ descriptionId }>
				{ __(
					'Each type is granted when visitors accept the chosen category; until then Google tags treat it as denied. Applies to every Google tag on the site, also ones added by other plugins.',
					'graphek-cookie-consent'
				) }
			</p>
			{ signals.map( ( signal ) => {
				// Stored data may grant a type with several categories (abilities,
				// filters); the select shows the first and says so.
				const owners = settings.categories.filter( ( category ) =>
					( category.consent_signals ?? [] ).includes( signal )
				);
				const owner = owners[ 0 ];

				return (
					<div
						key={ signal }
						className="graphek-cc-admin__consent-type"
					>
						<label htmlFor={ `${ descriptionId }-${ signal }` }>
							{ consentTypeLabel( signal ) }{ ' ' }
							<code>{ signal }</code>
						</label>
						<SelectControl
							id={ `${ descriptionId }-${ signal }` }
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							help={
								owners.length > 1
									? sprintf(
											/* translators: %s: comma-separated category names. */
											__(
												'Granted with each of: %s. Choose one category.',
												'graphek-cookie-consent'
											),
											owners.map( name ).join( ', ' )
										)
									: undefined
							}
							// With several categories every real choice resolves it.
							value={
								owners.length > 1
									? '__several'
									: ( owner?.id ?? '' )
							}
							options={ [
								...( owners.length > 1
									? [
											{
												value: '__several',
												label: __(
													'Several categories',
													'graphek-cookie-consent'
												),
												disabled: true,
											},
										]
									: [] ),
								{
									value: '',
									label: __(
										'Not granted',
										'graphek-cookie-consent'
									),
								},
								// Strictly necessary categories only offer the types that
								// need no consent.
								...settings.categories
									.filter( ( category ) =>
										signalsOf( category ).includes( signal )
									)
									.map( ( category ) => ( {
										value: category.id,
										label: category.read_only
											? sprintf(
													/* translators: %s: category name. */
													__(
														'%s (always, without consent)',
														'graphek-cookie-consent'
													),
													name( category )
												)
											: name( category ),
									} ) ),
							] }
							onChange={ ( id ) =>
								update(
									[ 'categories' ],
									assignSignal( settings, signal, id )
								)
							}
						/>
					</div>
				);
			} ) }
		</fieldset>
	);
}
