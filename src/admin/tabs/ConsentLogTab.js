/**
 * Consent log: settings and a searchable list of stored consent events.
 */
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	Notice,
	SearchControl,
	Spinner,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';

import SectionCard from '../components/SectionCard';
import { adminData, languageDefaults, localized } from '../utils';

const PER_PAGE = 20;

/**
 * Label of a consent event.
 *
 * @param {Object} entry Log entry.
 * @return {string} Label.
 */
function choiceLabel( entry ) {
	const types = {
		all: __( 'Accepted all', 'graphek-cookie-consent' ),
		necessary: __( 'Necessary only', 'graphek-cookie-consent' ),
		custom: __( 'Selection', 'graphek-cookie-consent' ),
	};
	const actions = {
		first: __( 'first choice', 'graphek-cookie-consent' ),
		change: __( 'change', 'graphek-cookie-consent' ),
	};

	return `${ types[ entry.accept_type ] || entry.accept_type } (${
		actions[ entry.action ] || entry.action
	})`;
}

/**
 * Formats an ISO date in the browser's locale.
 *
 * @param {string} value ISO 8601 date.
 * @return {string} Date and time.
 */
function formatDate( value ) {
	const date = new Date( value );

	return Number.isNaN( date.getTime() ) ? value : date.toLocaleString();
}

/**
 * Names of the configured categories and services by ID, for readable log entries.
 *
 * @param {Object} settings Settings.
 * @param {string} language Locale of the admin.
 * @return {{categories: Object<string, string>, services: Object<string, string>}} Names.
 */
function names( settings, language ) {
	const defaults = languageDefaults( language ).categories;

	return {
		categories: Object.fromEntries(
			settings.categories.map( ( category ) => [
				category.id,
				localized(
					category.label,
					language,
					defaults[ category.id ]?.label
				) || category.id,
			] )
		),
		services: Object.fromEntries(
			settings.services.map( ( service ) => [
				service.id,
				service.name || service.id,
			] )
		),
	};
}

/**
 * IDs as names; unknown IDs (deleted in the meantime) stay as they are.
 *
 * @param {Array<string>}          ids    IDs.
 * @param {Object<string, string>} lookup Names by ID.
 * @return {string} Names.
 */
const named = ( ids, lookup ) =>
	ids
		.map( ( id ) => ( Object.hasOwn( lookup, id ) ? lookup[ id ] : id ) )
		.join( ', ' );

/**
 * Explains what the log is for and how to use a consent ID.
 */
function About() {
	return (
		<details className="graphek-cc-admin__about">
			<summary>
				{ __(
					'What is the consent log for?',
					'graphek-cookie-consent'
				) }
			</summary>
			<p>
				{ __(
					'The GDPR requires you to be able to prove consent (Art. 7(1)). The log stores no IP address or browser details, only a random consent ID, so an entry can only be linked to a person who tells you their consent ID. Visitors find it at the bottom of the cookie settings on your site.',
					'graphek-cookie-consent'
				) }
			</p>
			<ul>
				<li>
					{ __(
						'A visitor asks what they agreed to: ask for their consent ID and search for it below.',
						'graphek-cookie-consent'
					) }
				</li>
				<li>
					{ __(
						'Someone claims they were tracked without consent: with their consent ID, the entries show when they chose what, and which consent version applied.',
						'graphek-cookie-consent'
					) }
				</li>
				<li>
					{ __(
						'An authority reviews your site: the CSV export shows the recorded choices, including rejections.',
						'graphek-cookie-consent'
					) }
				</li>
			</ul>
		</details>
	);
}

function LogList( { settings, language } ) {
	const lookup = names( settings, language );
	const { logPath, exportUrl } = adminData();
	const [ search, setSearch ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const [ result, setResult ] = useState( null );
	const [ error, setError ] = useState( null );

	useEffect( () => {
		let active = true;
		setError( null );

		// Waits briefly so typing an ID does not send a request per character.
		const timer = setTimeout( () => {
			apiFetch( {
				path: addQueryArgs( logPath, {
					search,
					page,
					per_page: PER_PAGE,
				} ),
			} )
				.then( ( loaded ) => active && setResult( loaded ) )
				.catch(
					( loadError ) => active && setError( loadError.message )
				);
		}, 300 );

		return () => {
			active = false;
			clearTimeout( timer );
		};
	}, [ logPath, search, page ] );

	return (
		<SectionCard
			icon="list-view"
			title={ __( 'Stored consents', 'graphek-cookie-consent' ) }
			isGroup={ false }
			actions={
				<Button
					variant="secondary"
					href={ addQueryArgs( exportUrl, { search } ) }
				>
					{ __( 'Export CSV', 'graphek-cookie-consent' ) }
				</Button>
			}
		>
			<SearchControl
				__nextHasNoMarginBottom
				label={ __( 'Search by consent ID', 'graphek-cookie-consent' ) }
				placeholder={ __(
					'Consent ID or its beginning',
					'graphek-cookie-consent'
				) }
				value={ search }
				onChange={ ( value ) => {
					setSearch( value );
					setPage( 1 );
				} }
			/>

			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }

			{ ! result && ! error && <Spinner /> }

			{ result && result.items.length === 0 && (
				<p>
					{ search
						? __(
								'No consent found for this ID.',
								'graphek-cookie-consent'
							)
						: __(
								'No consents stored yet.',
								'graphek-cookie-consent'
							) }
				</p>
			) }

			{ result && result.items.length > 0 && (
				<>
					<table className="widefat striped graphek-cc-admin__log">
						<thead>
							<tr>
								<th>
									{ __(
										'Received',
										'graphek-cookie-consent'
									) }
								</th>
								<th>
									{ __(
										'Consent ID',
										'graphek-cookie-consent'
									) }
								</th>
								<th>
									{ __( 'Choice', 'graphek-cookie-consent' ) }
								</th>
								<th>
									{ __(
										'Categories',
										'graphek-cookie-consent'
									) }
								</th>
								<th>
									{ __(
										'Services',
										'graphek-cookie-consent'
									) }
								</th>
								<th>
									{ __(
										'Consent version',
										'graphek-cookie-consent'
									) }
								</th>
								<th>
									{ __(
										'Language',
										'graphek-cookie-consent'
									) }
								</th>
							</tr>
						</thead>
						<tbody>
							{ result.items.map( ( entry ) => (
								<tr key={ entry.id }>
									<td>{ formatDate( entry.created_at ) }</td>
									<td>
										<code>{ entry.consent_id }</code>
									</td>
									<td>{ choiceLabel( entry ) }</td>
									<td>
										{ named(
											entry.categories,
											lookup.categories
										) }
									</td>
									<td>
										{ named(
											Object.values(
												entry.services
											).flat(),
											lookup.services
										) }
									</td>
									<td>{ entry.revision }</td>
									<td>{ entry.language }</td>
								</tr>
							) ) }
						</tbody>
					</table>

					<p className="description">
						{ __(
							'Names follow the current settings. The CSV export contains the stored IDs.',
							'graphek-cookie-consent'
						) }
					</p>

					<div className="graphek-cc-admin__pagination">
						<Button
							variant="tertiary"
							disabled={ page <= 1 }
							onClick={ () => setPage( page - 1 ) }
						>
							{ __( 'Previous', 'graphek-cookie-consent' ) }
						</Button>
						<span>
							{ sprintf(
								/* translators: 1: current page, 2: number of pages, 3: number of entries. */
								__(
									'Page %1$d of %2$d (%3$d entries)',
									'graphek-cookie-consent'
								),
								page,
								result.pages,
								result.total
							) }
						</span>
						<Button
							variant="tertiary"
							disabled={ page >= result.pages }
							onClick={ () => setPage( page + 1 ) }
						>
							{ __( 'Next', 'graphek-cookie-consent' ) }
						</Button>
					</div>
				</>
			) }
		</SectionCard>
	);
}

export default function ConsentLogTab( { settings, language, update } ) {
	const { general } = settings;

	return (
		<div className="graphek-cc-admin__stack">
			<SectionCard
				icon="shield"
				title={ __( 'Proof of consent', 'graphek-cookie-consent' ) }
				description={ __(
					'Whether the choices of visitors are stored, and for how long.',
					'graphek-cookie-consent'
				) }
			>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __(
						'Store proof of consent',
						'graphek-cookie-consent'
					) }
					help={ __(
						'Stores each choice with a random consent ID, time, accepted categories and services, banner version and language. No IP address, no browser details. Visitors see their consent ID in the cookie settings.',
						'graphek-cookie-consent'
					) }
					checked={ general.consent_log }
					onChange={ ( value ) =>
						update( [ 'general', 'consent_log' ], value )
					}
				/>
				<TextControl
					__nextHasNoMarginBottom
					type="number"
					min={ 1 }
					max={ 3650 }
					label={ __(
						'Keep entries for (days)',
						'graphek-cookie-consent'
					) }
					help={ __(
						'Between 1 and 3650. Empty or invalid values use the default of 1095 days (3 years, the regular limitation period in Germany). Older entries are deleted daily, also while logging is off.',
						'graphek-cookie-consent'
					) }
					value={ String( general.consent_log_days ) }
					onChange={ ( value ) =>
						// Keep the raw input while typing; the server validates the range.
						update(
							[ 'general', 'consent_log_days' ],
							value === '' ? '' : Number( value )
						)
					}
				/>
				<About />
				{ general.consent_log && (
					<Notice status="info" isDismissible={ false }>
						{ __(
							'Mention the consent log in your privacy policy. A suggested text is available under Settings > Privacy > Policy Guide.',
							'graphek-cookie-consent'
						) }
					</Notice>
				) }
			</SectionCard>

			<LogList settings={ settings } language={ language } />
		</div>
	);
}
