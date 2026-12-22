/**
 * Service management: services from templates or custom, with blocking rules and cookies.
 */
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Dashicon,
	Notice,
	SelectControl,
	TabPanel,
	TextareaControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { speak } from '@wordpress/a11y';
import { useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import {
	assignSignal,
	ConsentModeSelect,
	ConsentTypesTable,
	signalsOf,
} from '../components/ConsentMode';
import Chip from '../components/Chip';
import LanguageSelect from '../components/LanguageSelect';
import { serviceIssues } from '../service-issues';
import ServiceGallery from '../components/ServiceGallery';
import { categoryTone } from '../tones';
import {
	adminData,
	isGoogleTemplate,
	languageDefaults,
	localized,
} from '../utils';

/**
 * Deep copy of plain template data.
 *
 * @param {unknown} value Value.
 * @return {unknown} Copy.
 */
const copy = ( value ) => JSON.parse( JSON.stringify( value ?? null ) );

/**
 * Creates a new service, pre-filled from a template.
 *
 * Texts are not copied: they stay empty and show the template text in each language
 * (I18n\\Texts in PHP), until the site owner changes them.
 *
 * @param {string}        id         Service ID.
 * @param {Object|null}   template   Template or null for a custom service.
 * @param {Array<Object>} categories Categories of the settings.
 * @return {Object} Service.
 */
export function createService( id, template, categories ) {
	// Without the suggested category, a service meant to run without consent (spam
	// protection) goes to a strictly necessary category, any other to an optional one.
	const necessary = template?.category === 'necessary';
	const fallback = categories.find(
		( category ) => Boolean( category.read_only ) === necessary
	);
	// Never a tracking service in a necessary category: without an optional category,
	// ServiceGallery disables those tiles (hasOptional).
	let category = fallback?.id ?? ( necessary ? categories[ 0 ]?.id : '' );

	// The suggested category only if it is of the same kind (a site may have made it
	// strictly necessary).
	if (
		categories.some(
			( c ) =>
				c.id === template?.category &&
				Boolean( c.read_only ) === necessary
		)
	) {
		category = template.category;
	}

	return {
		id,
		template: template ? template.id : '',
		enabled: true,
		category,
		name: template?.name ?? '',
		provider: template?.provider ?? '',
		privacy_url: template?.privacy_url ?? '',
		description: {},
		transfer: {},
		cookies: ( Array.isArray( template?.cookies ) ? template.cookies : [] )
			.filter( ( cookie ) => typeof cookie?.name === 'string' )
			.map( ( cookie ) => ( {
				name: cookie.name,
				duration: {},
				purpose: {},
			} ) ),
		hosts: copy( template?.hosts ) ?? [],
		paths: copy( template?.paths ) ?? [],
		inline: copy( template?.inline ) ?? [],
		params: Object.fromEntries(
			Object.keys( template?.params ?? {} ).map( ( key ) => [ key, '' ] )
		),
		code: '',
	};
}

/**
 * Textarea that edits a list of strings, one entry per line.
 *
 * @param {Object}                    props          Props.
 * @param {string}                    props.label    Label.
 * @param {string}                    props.help     Help text.
 * @param {Array<string>}             props.value    Entries.
 * @param {(value: string[]) => void} props.onChange Receives the new entries.
 */
function LinesControl( { label, help, value, onChange } ) {
	return (
		<TextareaControl
			__nextHasNoMarginBottom
			label={ label }
			help={ help }
			rows={ 3 }
			value={ value.join( '\n' ) }
			onChange={ ( text ) => onChange( text.split( '\n' ) ) }
		/>
	);
}

/**
 * Validation message for a template parameter.
 *
 * @param {Object} schema Parameter schema.
 * @param {string} value  Value.
 * @return {string} Message or empty string.
 */
function paramError( schema, value ) {
	// Empty is allowed: the plugin then only blocks code added elsewhere.
	if ( value === '' ) {
		return '';
	}

	if ( schema.type === 'url' ) {
		return /^https:\/\/[^\s/]+/.test( value )
			? ''
			: __( 'Enter an https:// URL.', 'graphek-cookie-consent' );
	}

	let valid = true;

	try {
		valid = ! schema.pattern || new RegExp( schema.pattern ).test( value );
	} catch {
		// Invalid pattern from a filter: the server decides.
	}

	return valid
		? ''
		: sprintf(
				/* translators: %s: example value. */
				__(
					'Invalid format, expected e.g. %s.',
					'graphek-cookie-consent'
				),
				schema.placeholder
			);
}

/**
 * Editor of one service.
 *
 * @param {Object}                                               props             Props.
 * @param {Object}                                               props.service     Service.
 * @param {number}                                               props.index       Index in the list.
 * @param {Object}                                               props.settings    Settings.
 * @param {(path: Array<string|number>, value: unknown) => void} props.update      Settings updater.
 * @param {string}                                               props.language    Edited language.
 * @param {(language: string) => void}                           props.setLanguage Changes the edited language.
 * @param {() => void}                                           props.onRemove    Removes the service.
 * @param {(offset: number) => void}                             props.onMove      Moves the service by an offset.
 * @param {boolean}                                              props.isFirst     First in the list.
 * @param {boolean}                                              props.isLast      Last in the list.
 * @param {boolean}                                              props.isNew       Just added: opened for editing.
 */
function ServiceCard( {
	service,
	index,
	settings,
	update,
	language,
	setLanguage,
	onRemove,
	onMove,
	isFirst,
	isLast,
	isNew,
} ) {
	const [ isOpen, setIsOpen ] = useState( isNew || service.name === '' );
	const template = adminData().templates[ service.template ] ?? null;
	const canEditCode = Boolean( adminData().options.canEditCode );
	const defaults = languageDefaults( language );
	const templateTexts = defaults.templates[ service.template ] ?? {
		description: '',
		transfer: '',
		cookies: {},
	};
	const category = settings.categories.find(
		( item ) => item.id === service.category
	);
	const consentMode = settings.general.consent_mode;
	// Google tags get a Consent Mode section; its values are shared with the General tab.
	const isGoogleTag = isGoogleTemplate( service.template );
	// Templates of services that need consent never go to a strictly necessary
	// category; custom services may (e.g. a required script of the site itself).
	const needsConsent =
		Boolean( template ) && template.category !== 'necessary';
	const hasNecessary = settings.categories.some( ( item ) => item.read_only );
	let categoryHelp = '';

	if ( category?.read_only ) {
		categoryHelp = __(
			'Strictly necessary: the service is listed in the banner but never blocked.',
			'graphek-cookie-consent'
		);
	} else if (
		needsConsent &&
		! settings.categories.some( ( item ) => ! item.read_only )
	) {
		categoryHelp = __(
			'This service needs consent. Add an optional category under Categories first.',
			'graphek-cookie-consent'
		);
	} else if ( needsConsent && hasNecessary ) {
		categoryHelp = __(
			'Strictly necessary categories are not available, because this service needs consent.',
			'graphek-cookie-consent'
		);
	}
	const cardRef = useRef( null );
	const set = ( path, value ) =>
		update( [ 'services', index, ...path ], value );

	const issues = serviceIssues( service, settings );
	const { missingSignals } = issues;
	// Types the category can grant and no other category grants yet; a type granted with
	// another category is moved only in the table, deliberately.
	const grantable =
		category && ! category.read_only
			? missingSignals.filter(
					( signal ) =>
						signalsOf( category ).includes( signal ) &&
						! settings.categories.some( ( item ) =>
							( item.consent_signals ?? [] ).includes( signal )
						)
				)
			: [];
	const grantMissing = () => {
		update(
			[ 'categories' ],
			grantable.reduce(
				( categories, signal ) =>
					assignSignal(
						{ ...settings, categories },
						signal,
						category.id
					),
				settings.categories
			)
		);
		speak( __( 'Consent types granted.', 'graphek-cookie-consent' ) );
		// The notice with the focused button disappears.
		cardRef.current?.focus();
	};

	// Code the template adds, with the entered parameters (placeholders while empty).
	const templateParams = Object.entries( template?.params ?? {} );
	const templateCode = templateParams.reduce( ( code, [ key, schema ] ) => {
		const token = `__GRAPHEK_CC_${ key }__`;
		const value = service.params[ key ] || schema.placeholder || key;

		// URL parameters get a trailing slash in the code (e.g. Matomo).
		return code
			.replaceAll( token + '/', value.replace( /\/+$/, '' ) + '/' )
			.replaceAll( token, value );
	}, adminData().templateCode?.[ service.template ] ?? '' );
	let templateCodeHelp = __(
		'Added once all fields of the template are filled.',
		'graphek-cookie-consent'
	);

	if ( templateParams.every( ( [ key ] ) => service.params[ key ] ) ) {
		templateCodeHelp =
			isGoogleTag && consentMode === 'advanced'
				? __(
						'Added to the page head. In advanced Consent Mode it loads before consent.',
						'graphek-cookie-consent'
					)
				: __(
						'Added to the page head and blocked until the visitor accepts this service.',
						'graphek-cookie-consent'
					);
	}

	// The consent types the card shows: the template's, with the whole ad_* family for
	// advertising tags (ad_personalization for remarketing); all for Tag Manager.
	const templateSignals = template?.consent_signals ?? [];
	const cardSignals = templateSignals.length
		? adminData().options.consentSignals.filter(
				( signal ) =>
					templateSignals.includes( signal ) ||
					( signal.startsWith( 'ad_' ) &&
						templateSignals.some( ( item ) =>
							item.startsWith( 'ad_' )
						) )
			)
		: undefined;

	const resetToTemplate = () =>
		update( [ 'services', index ], {
			...createService( service.id, template, settings.categories ),
			enabled: service.enabled,
			name: service.name,
			category: service.category,
			params: service.params,
			code: service.code,
		} );

	// The card's fields in sections, so the card stays readable. Names end in -section,
	// so the tab IDs differ from the ones of the page tabs.
	const sectionTitle = ( label, hasIssue ) => (
		<>
			{ label }
			{ hasIssue && (
				<span className="graphek-cc-admin__tab-warning">
					<Dashicon icon="warning" size={ 16 } aria-hidden="true" />
					<span className="screen-reader-text">
						{ __( '(needs attention)', 'graphek-cookie-consent' ) }
					</span>
				</span>
			) }
		</>
	);
	const sections = [
		{
			name: 'general-section',
			title: sectionTitle(
				__( 'General', 'graphek-cookie-consent' ),
				! category ||
					issues.incompleteParams ||
					issues.coversSiteParams ||
					issues.necessaryCategory ||
					missingSignals.length > 0
			),
			render: () => (
				<>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Active', 'graphek-cookie-consent' ) }
						checked={ service.enabled }
						onChange={ ( value ) => set( [ 'enabled' ], value ) }
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Name', 'graphek-cookie-consent' ) }
						value={ service.name }
						onChange={ ( value ) => set( [ 'name' ], value ) }
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Category', 'graphek-cookie-consent' ) }
						value={ category ? service.category : '' }
						options={ [
							...( category
								? []
								: [
										{
											value: '',
											label: __(
												'— Choose —',
												'graphek-cookie-consent'
											),
										},
									] ),
							...settings.categories.map( ( item ) => ( {
								value: item.id,
								// A choice saved before stays visible, the notice explains it.
								disabled:
									needsConsent &&
									item.read_only &&
									item.id !== service.category,
								label:
									localized(
										item.label,
										language,
										defaults.categories[ item.id ]?.label
									) || item.id,
							} ) ),
						] }
						help={ categoryHelp }
						onChange={ ( value ) => set( [ 'category' ], value ) }
					/>

					{ Object.entries( template?.params ?? {} ).map(
						( [ key, schema ] ) => (
							<TextControl
								key={ key }
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								label={ schema.label }
								placeholder={ schema.placeholder }
								readOnly={ schema.loads_code && ! canEditCode }
								help={
									schema.loads_code && ! canEditCode
										? __(
												'Only users who may add unfiltered HTML can change this field, because it decides which JavaScript runs on the site.',
												'graphek-cookie-consent'
											)
										: paramError(
												schema,
												service.params[ key ] ?? ''
											) || schema.help
								}
								value={ service.params[ key ] ?? '' }
								onChange={ ( value ) =>
									set( [ 'params', key ], value.trim() )
								}
							/>
						)
					) }

					{ isGoogleTag && (
						<fieldset className="graphek-cc-admin__rules graphek-cc-admin__google">
							<legend>
								{ __(
									'Google Consent Mode',
									'graphek-cookie-consent'
								) }
							</legend>
							<ConsentModeSelect
								label={ __(
									'Mode for all Google services',
									'graphek-cookie-consent'
								) }
								help={ __(
									'The same setting as under General.',
									'graphek-cookie-consent'
								) }
								value={ consentMode }
								onChange={ ( value ) =>
									update(
										[ 'general', 'consent_mode' ],
										value
									)
								}
							/>
							{ consentMode !== 'off' && (
								<ConsentTypesTable
									settings={ settings }
									update={ update }
									// The types of the template; all for Tag Manager.
									signals={ cardSignals }
								/>
							) }
						</fieldset>
					) }
				</>
			),
		},
		{
			name: 'texts-section',
			title: __( 'Banner texts', 'graphek-cookie-consent' ),
			render: () => (
				<>
					<TextareaControl
						__nextHasNoMarginBottom
						label={ __(
							'Provider (name and address)',
							'graphek-cookie-consent'
						) }
						rows={ 3 }
						value={ service.provider }
						onChange={ ( value ) => set( [ 'provider' ], value ) }
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="url"
						label={ __(
							'Privacy policy URL of the provider',
							'graphek-cookie-consent'
						) }
						value={ service.privacy_url }
						onChange={ ( value ) =>
							set( [ 'privacy_url' ], value )
						}
					/>

					<LanguageSelect
						value={ language }
						onChange={ setLanguage }
					/>
					<TextareaControl
						__nextHasNoMarginBottom
						label={ __( 'Purpose', 'graphek-cookie-consent' ) }
						value={ localized(
							service.description,
							language,
							templateTexts.description
						) }
						onChange={ ( value ) =>
							set( [ 'description', language ], value )
						}
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Third-country transfer',
							'graphek-cookie-consent'
						) }
						help={ __(
							'E.g. the country and the legal basis of the transfer. Leave empty if data stays in the EU/EEA.',
							'graphek-cookie-consent'
						) }
						value={ localized(
							service.transfer,
							language,
							templateTexts.transfer
						) }
						onChange={ ( value ) =>
							set( [ 'transfer', language ], value )
						}
					/>
				</>
			),
		},
		{
			name: 'cookies-section',
			title: __( 'Cookies', 'graphek-cookie-consent' ),
			render: () => (
				<>
					<fieldset className="graphek-cc-admin__cookies">
						<legend>
							{ __( 'Cookies', 'graphek-cookie-consent' ) }
						</legend>
						<p className="description">
							{ __(
								'Cookies listed here are shown in the banner and deleted when a visitor rejects the service. Use * as a wildcard, e.g. _ga_*.',
								'graphek-cookie-consent'
							) }
						</p>
						{ service.cookies.map( ( cookie, cookieIndex ) => (
							<div
								className="graphek-cc-admin__cookie"
								key={ cookieIndex }
							>
								<TextControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									label={ __(
										'Name',
										'graphek-cookie-consent'
									) }
									value={ cookie.name }
									onChange={ ( value ) =>
										set(
											[ 'cookies', cookieIndex, 'name' ],
											value
										)
									}
								/>
								<TextControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									label={ __(
										'Duration',
										'graphek-cookie-consent'
									) }
									value={ localized(
										cookie.duration,
										language,
										templateTexts.cookies[ cookie.name ]
											?.duration
									) }
									onChange={ ( value ) =>
										set(
											[
												'cookies',
												cookieIndex,
												'duration',
												language,
											],
											value
										)
									}
								/>
								<TextControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									label={ __(
										'Purpose',
										'graphek-cookie-consent'
									) }
									value={ localized(
										cookie.purpose,
										language,
										templateTexts.cookies[ cookie.name ]
											?.purpose
									) }
									onChange={ ( value ) =>
										set(
											[
												'cookies',
												cookieIndex,
												'purpose',
												language,
											],
											value
										)
									}
								/>
								<Button
									size="small"
									isDestructive
									icon="trash"
									label={ __(
										'Remove cookie',
										'graphek-cookie-consent'
									) }
									onClick={ () =>
										set(
											[ 'cookies' ],
											service.cookies.filter(
												( _, i ) => i !== cookieIndex
											)
										)
									}
								/>
							</div>
						) ) }
						<Button
							variant="secondary"
							onClick={ () =>
								set(
									[ 'cookies' ],
									[
										...service.cookies,
										{
											name: '',
											duration: {},
											purpose: {},
										},
									]
								)
							}
						>
							{ __( 'Add cookie', 'graphek-cookie-consent' ) }
						</Button>
					</fieldset>
				</>
			),
		},
		{
			name: 'blocking-section',
			title: sectionTitle(
				__( 'Blocking', 'graphek-cookie-consent' ),
				issues.coversSiteHosts
			),
			render: () => (
				<>
					<fieldset className="graphek-cc-admin__rules">
						<legend>
							{ __( 'Blocking rules', 'graphek-cookie-consent' ) }
						</legend>
						<LinesControl
							label={ __( 'Hosts', 'graphek-cookie-consent' ) }
							help={ __(
								'One per line. Matches the host and its subdomains, optionally with a path prefix, e.g. www.googletagmanager.com/gtag/js. In the path, * stands for any characters except a slash.',
								'graphek-cookie-consent'
							) }
							value={ service.hosts }
							onChange={ ( value ) => set( [ 'hosts' ], value ) }
						/>
						<LinesControl
							label={ __(
								'Local paths',
								'graphek-cookie-consent'
							) }
							help={ __(
								'One per line. Path prefixes of scripts on this site, e.g. /matomo/.',
								'graphek-cookie-consent'
							) }
							value={ service.paths }
							onChange={ ( value ) => set( [ 'paths' ], value ) }
						/>
						<LinesControl
							label={ __(
								'Inline script patterns',
								'graphek-cookie-consent'
							) }
							help={ __(
								'One per line. Inline scripts containing one of these texts are blocked, e.g. fbq(.',
								'graphek-cookie-consent'
							) }
							value={ service.inline }
							onChange={ ( value ) => set( [ 'inline' ], value ) }
						/>
					</fieldset>
				</>
			),
		},
		{
			name: 'code-section',
			title: sectionTitle(
				__( 'Code', 'graphek-cookie-consent' ),
				issues.invalidCode
			),
			render: () => (
				<>
					<fieldset className="graphek-cc-admin__rules">
						<legend>
							{ __(
								'Code after consent',
								'graphek-cookie-consent'
							) }
						</legend>
						{ templateCode !== '' && (
							<TextareaControl
								__nextHasNoMarginBottom
								className="graphek-cc-admin__code"
								label={ __(
									'Added by the template',
									'graphek-cookie-consent'
								) }
								help={ templateCodeHelp }
								rows={ Math.min(
									templateCode.split( '\n' ).length,
									12
								) }
								readOnly
								value={ templateCode }
							/>
						) }
						<TextareaControl
							__nextHasNoMarginBottom
							className="graphek-cc-admin__code"
							label={
								templateCode !== ''
									? __(
											'Additional JavaScript',
											'graphek-cookie-consent'
										)
									: __(
											'JavaScript',
											'graphek-cookie-consent'
										)
							}
							help={
								canEditCode
									? __(
											'Without <script> tags. Runs in the footer once the visitor accepts this service. Withdrawing consent cannot undo it; use the JavaScript API for that.',
											'graphek-cookie-consent'
										)
									: __(
											'Only users who may add unfiltered HTML can change this code.',
											'graphek-cookie-consent'
										)
							}
							rows={ 6 }
							spellCheck={ false }
							readOnly={ ! canEditCode }
							maxLength={ adminData().options.maxCodeLength }
							value={ service.code ?? '' }
							onChange={ ( value ) => set( [ 'code' ], value ) }
						/>
					</fieldset>
				</>
			),
		},
	];

	return (
		<Card
			ref={ cardRef }
			tabIndex={ -1 }
			data-template={ service.template }
			className="graphek-cc-admin__item"
		>
			<CardHeader>
				<div className="graphek-cc-admin__item-title">
					<strong>
						{ service.name ||
							__( '(unnamed)', 'graphek-cookie-consent' ) }
					</strong>
					<Chip
						tone={ categoryTone( category ) }
						className="graphek-cc-admin__category-chip"
					>
						{ category
							? localized(
									category.label,
									language,
									defaults.categories[ category.id ]?.label
								) || category.id
							: __( 'No category', 'graphek-cookie-consent' ) }
					</Chip>
					{ ! service.enabled && (
						<Chip icon="hidden">
							{ __( 'inactive', 'graphek-cookie-consent' ) }
						</Chip>
					) }
					<code className="graphek-cc-admin__meta">
						{ service.id }
					</code>
				</div>
				<div className="graphek-cc-admin__row-actions">
					<Button
						size="small"
						variant={ isOpen ? 'tertiary' : 'secondary' }
						aria-expanded={ isOpen }
						onClick={ () => setIsOpen( ! isOpen ) }
					>
						{ isOpen
							? __( 'Collapse', 'graphek-cookie-consent' )
							: __( 'Edit', 'graphek-cookie-consent' ) }
					</Button>
					<Button
						size="small"
						icon="arrow-up-alt2"
						label={ __( 'Move up', 'graphek-cookie-consent' ) }
						disabled={ isFirst }
						onClick={ () => onMove( -1 ) }
					/>
					<Button
						size="small"
						icon="arrow-down-alt2"
						label={ __( 'Move down', 'graphek-cookie-consent' ) }
						disabled={ isLast }
						onClick={ () => onMove( 1 ) }
					/>
					<Button
						size="small"
						isDestructive
						icon="trash"
						label={ sprintf(
							/* translators: %s: service id. */
							__( 'Remove service %s', 'graphek-cookie-consent' ),
							service.id
						) }
						onClick={ onRemove }
					/>
				</div>
			</CardHeader>

			<div className="graphek-cc-admin__card-notices">
				{ ! category && (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'The category of this service does not exist. The service stays inactive until you choose a category.',
							'graphek-cookie-consent'
						) }
					</Notice>
				) }

				{ issues.incompleteParams && (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'Fill in all fields of this template, otherwise no code is added to the site.',
							'graphek-cookie-consent'
						) }
					</Notice>
				) }

				{ ( issues.coversSiteHosts || issues.coversSiteParams ) && (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'A host entry covers this whole site. It is ignored, otherwise every script of the site would be blocked. Add a path, e.g. example.com/matomo/.',
							'graphek-cookie-consent'
						) }
					</Notice>
				) }

				{ issues.invalidCode && (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'The code after consent starts with an HTML tag, so it is not added to the site. Enter JavaScript only; load an external script from it with document.createElement("script").',
							'graphek-cookie-consent'
						) }
					</Notice>
				) }

				{ issues.necessaryCategory && (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'This service is in a strictly necessary category, so it runs without consent. The template suggests an optional category.',
							'graphek-cookie-consent'
						) }
					</Notice>
				) }

				{ missingSignals.length > 0 && (
					<Notice
						status="warning"
						isDismissible={ false }
						actions={
							grantable.length > 0
								? [
										{
											label: __(
												'Grant missing consent types',
												'graphek-cookie-consent'
											),
											variant: 'secondary',
											onClick: grantMissing,
										},
									]
								: []
						}
					>
						{ category.read_only
							? sprintf(
									/* translators: %s: comma-separated consent types. */
									__(
										'Google Consent Mode: strictly necessary categories cannot grant %s. Google tags then treat these types as denied even after consent. Assign the service to an optional category.',
										'graphek-cookie-consent'
									),
									missingSignals.join( ', ' )
								)
							: sprintf(
									/* translators: %s: comma-separated consent types. */
									__(
										'Google Consent Mode: the category of this service does not grant %s. Google tags then treat these types as denied even after consent.',
										'graphek-cookie-consent'
									),
									missingSignals.join( ', ' )
								) }
						{ /* Types granted with another category are moved in the table only. */ }
						{ ! category.read_only && grantable.length === 0 && (
							<>
								{ ' ' }
								{ __(
									'Change the assignment in the consent type table below.',
									'graphek-cookie-consent'
								) }
							</>
						) }
					</Notice>
				) }
			</div>

			{ isOpen && (
				<CardBody className="graphek-cc-admin__service-body">
					<TabPanel
						className="graphek-cc-admin__service-tabs"
						tabs={ sections }
					>
						{ ( section ) => (
							<div className="graphek-cc-admin__fields">
								{ section.render() }
							</div>
						) }
					</TabPanel>
					{ template && (
						<div>
							<Button
								variant="tertiary"
								onClick={ resetToTemplate }
							>
								{ __(
									'Reset texts, cookies and rules to the template',
									'graphek-cookie-consent'
								) }
							</Button>
						</div>
					) }
				</CardBody>
			) }
		</Card>
	);
}

export default function ServicesTab( {
	settings,
	update,
	language,
	setLanguage,
} ) {
	const templates = adminData().templates;
	const [ addedId, setAddedId ] = useState( '' );
	const { services } = settings;

	const setServices = ( next ) => update( [ 'services' ], next );

	const add = ( id, template, name ) => {
		const service = createService( id, template, settings.categories );

		setServices( [ ...services, name ? { ...service, name } : service ] );
		setAddedId( id );
	};

	const move = ( index, offset ) => {
		const next = [ ...services ];
		const [ item ] = next.splice( index, 1 );
		next.splice( index + offset, 0, item );
		setServices( next );
	};

	return (
		<div className="graphek-cc-admin__services">
			<LanguageSelect value={ language } onChange={ setLanguage } />

			{ services.length === 0 && (
				<p className="description">
					{ __(
						'No services yet. Add the services your site uses: their scripts are blocked until consent and visitors can allow each service individually.',
						'graphek-cookie-consent'
					) }
				</p>
			) }

			{ services.map( ( service, index ) => (
				<ServiceCard
					key={ service.id }
					service={ service }
					index={ index }
					settings={ settings }
					update={ update }
					language={ language }
					setLanguage={ setLanguage }
					isFirst={ index === 0 }
					isLast={ index === services.length - 1 }
					isNew={ service.id === addedId }
					onMove={ ( offset ) => move( index, offset ) }
					onRemove={ () =>
						setServices(
							services.filter( ( _, i ) => i !== index )
						)
					}
				/>
			) ) }

			<div>
				<ServiceGallery
					templates={ templates }
					services={ services }
					hasOptional={ settings.categories.some(
						( category ) => ! category.read_only
					) }
					onAdd={ add }
				/>
			</div>
		</div>
	);
}
