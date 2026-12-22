/**
 * Privacy check: loads pages of the site like a new visitor and lists what comes from
 * other servers before consent.
 */
import apiFetch from '@wordpress/api-fetch';
import { speak } from '@wordpress/a11y';
import {
	Button,
	Dashicon,
	Notice,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import Chip from '../components/Chip';
import SectionCard from '../components/SectionCard';
import { uniqueId } from '../ids';
import { buildReport, coveringService, isOnlyConnection } from '../scan-report';
import { adminData, languageDefaults, localized } from '../utils';
import { createService } from './ServicesTab';

/**
 * Labels of the kinds of items.
 *
 * @return {Object<string, string>} Label by kind.
 */
const kindLabels = () => ( {
	script: __( 'Script', 'graphek-cookie-consent' ),
	iframe: __( 'Embedded content', 'graphek-cookie-consent' ),
	stylesheet: __( 'Stylesheet', 'graphek-cookie-consent' ),
	font: __( 'Font', 'graphek-cookie-consent' ),
	image: __( 'Image', 'graphek-cookie-consent' ),
	media: __( 'Audio or video', 'graphek-cookie-consent' ),
	connection: __( 'Connection', 'graphek-cookie-consent' ),
	other: __( 'Other content', 'graphek-cookie-consent' ),
} );

/**
 * Page address from the single page field: a path of this site or an absolute URL.
 *
 * @param {string} value Input.
 * @return {string} URL or path for the scan.
 */
const pageUrl = ( value ) => {
	const trimmed = value.trim();

	return /^https?:\/\//i.test( trimmed ) || trimmed.startsWith( '/' )
		? trimmed
		: `/${ trimmed }`;
};

/**
 * Address of a page for its link: the scanned URL (after redirects, below the home URL of
 * the site), else the suggested absolute URL. Paths typed in have none until scanned.
 *
 * @param {{url: string, result?: {url: string}}} page Page.
 * @return {string} URL or empty.
 */
const pageLink = ( page ) =>
	page.result?.url ?? ( /^https?:\/\//i.test( page.url ) ? page.url : '' );

/**
 * Pages an entry was found on, and its URLs.
 *
 * @param {Object} props       Props.
 * @param {Object} props.group Group of the report.
 * @param {Object} props.kinds Labels by kind (kindLabels()).
 */
function FindingDetails( { group, kinds } ) {
	const urls = group.urls.filter( ( url ) => url && url !== 'inline' );

	return (
		<>
			<p className="graphek-cc-admin__finding-meta">
				{ group.tags.map( ( tag ) => (
					<Chip key={ tag }>{ kinds[ tag ] ?? tag }</Chip>
				) ) }
				<span className="graphek-cc-admin__meta">
					{ sprintf(
						/* translators: %s: page titles, separated by commas. */
						__( 'On: %s', 'graphek-cookie-consent' ),
						group.pages.join( ', ' )
					) }
				</span>
			</p>
			{ urls.length > 0 && (
				<details className="graphek-cc-admin__finding-urls">
					<summary>
						{ sprintf(
							/* translators: %d: number of addresses. */
							_n(
								'%d address',
								'%d addresses',
								urls.length,
								'graphek-cookie-consent'
							),
							urls.length
						) }
					</summary>
					<ul>
						{ urls.map( ( url ) => (
							<li key={ url }>
								<code>{ url }</code>
							</li>
						) ) }
					</ul>
				</details>
			) }
		</>
	);
}

export default function CheckTab( {
	settings,
	update,
	isDirty,
	check,
	setCheck,
	language,
} ) {
	const { scanPath } = adminData();
	const templates = adminData().templates;
	const kinds = kindLabels();
	const [ single, setSingle ] = useState( '' );
	const [ added, setAdded ] = useState( '' );
	const addedRef = useRef( null );

	// The button of an added service is replaced by a note: keyboard focus moves there.
	useEffect( () => {
		addedRef.current?.focus();
	}, [ added ] );

	const { pages, running, error } = check;
	const checked = pages.filter( ( page ) => page.status === 'done' ).length;
	const failed = pages.filter( ( page ) => page.status === 'error' ).length;
	const done = checked + failed;
	const report = buildReport( pages );
	const finished = ! running && done > 0;
	// Results only from pages that loaded: if every page failed, nothing was checked.
	const hasResults = finished && checked > 0;

	const setPage = ( url, fields ) =>
		setCheck( ( current ) => ( {
			...current,
			pages: current.pages.map( ( page ) =>
				page.url === url ? { ...page, ...fields } : page
			),
		} ) );

	// One page after the other: each loads the whole page on the server.
	const scan = async ( list ) => {
		for ( const page of list ) {
			try {
				const result = await apiFetch( {
					path: scanPath,
					method: 'POST',
					data: { url: page.url },
				} );
				setPage( page.url, { status: 'done', result } );
			} catch ( failure ) {
				setPage( page.url, {
					status: 'error',
					error: failure.message,
				} );
			}
		}
		setCheck( ( current ) => ( { ...current, running: false } ) );
	};

	const checkSite = async () => {
		setCheck( { pages: [], running: true, error: '' } );

		let list;
		try {
			list = await apiFetch( { path: `${ scanPath }/pages` } );
		} catch ( failure ) {
			setCheck( { pages: [], running: false, error: failure.message } );
			return;
		}

		const pending = list.map( ( page ) => ( {
			...page,
			status: 'pending',
		} ) );
		setCheck( { pages: pending, running: true, error: '' } );
		await scan( pending );
	};

	const checkSingle = async ( event ) => {
		event.preventDefault();
		const url = pageUrl( single );

		if ( url === '/' && single.trim() === '' ) {
			return;
		}

		const page = { url, title: single.trim(), status: 'pending' };
		setCheck( ( current ) => ( {
			error: '',
			running: true,
			pages: [
				...current.pages.filter( ( item ) => item.url !== url ),
				page,
			],
		} ) );
		await scan( [ page ] );
	};

	const name = ( group ) =>
		group.template
			? ( templates[ group.template ]?.name ?? group.template )
			: group.host;

	const hasOptional = settings.categories.some(
		( category ) => ! category.read_only
	);

	const addService = ( group, key ) => {
		const template = group.template
			? ( templates[ group.template ] ?? null )
			: null;
		const id = uniqueId(
			template ? template.id : group.host.replace( /\./g, '-' ),
			settings.services.map( ( service ) => service.id )
		);
		let service = createService( id, template, settings.categories );

		if ( ! template ) {
			service = { ...service, name: group.host, hosts: [ group.host ] };
		}

		update( [ 'services' ], [ ...settings.services, service ] );
		setAdded( key );
		speak(
			sprintf(
				/* translators: %s: service name. */
				__(
					'Service %s added. Save the settings and check again.',
					'graphek-cookie-consent'
				),
				name( group )
			)
		);
	};

	const serviceName = ( group ) => {
		const service = settings.services.find(
			( item ) => item.id === group.service
		);
		if ( group.service ) {
			return service?.name || group.service;
		}
		const category = settings.categories.find(
			( item ) => item.id === group.category
		);
		return category
			? localized(
					category.label,
					language,
					languageDefaults( language ).categories[ category.id ]
						?.label
				) || category.id
			: group.service || group.category;
	};

	const action = ( group, key ) => {
		const covering = coveringService( group, settings.services );

		if ( covering ) {
			return (
				<p
					className="graphek-cc-admin__finding-note"
					tabIndex={ -1 }
					ref={ key === added ? addedRef : undefined }
				>
					{ covering.enabled
						? sprintf(
								/* translators: %s: service name. */
								__(
									'Service “%s” is set up for this. Save and check again. If it still loads, check the hosts of the service.',
									'graphek-cookie-consent'
								),
								covering.name || covering.id
							)
						: sprintf(
								/* translators: %s: service name. */
								__(
									'Service “%s” is set up for this, but inactive.',
									'graphek-cookie-consent'
								),
								covering.name || covering.id
							) }
				</p>
			);
		}

		const template = group.template ? templates[ group.template ] : null;
		if ( ! hasOptional && template?.category !== 'necessary' ) {
			return (
				<p className="graphek-cc-admin__finding-note">
					{ __(
						'Add an optional category first, so the service can wait for consent.',
						'graphek-cookie-consent'
					) }
				</p>
			);
		}

		return (
			<Button
				variant="secondary"
				size="compact"
				onClick={ () => addService( group, key ) }
			>
				{ template
					? sprintf(
							/* translators: %s: service name. */
							__( 'Add service %s', 'graphek-cookie-consent' ),
							name( group )
						)
					: __( 'Add as custom service', 'graphek-cookie-consent' ) }
			</Button>
		);
	};

	const advice = ( group ) => {
		if ( group.template ) {
			return __(
				'Loaded without consent, so the provider receives the visitor’s IP address. If the license allows it, host the files on your own server. Otherwise add the service, so they wait for consent.',
				'graphek-cookie-consent'
			);
		}
		if ( group.font || group.tags.includes( 'font' ) ) {
			return __(
				'Fonts from another server: the visitor’s browser sends its IP address to the provider. Host the fonts on your own server; many themes and page builders have a setting for this.',
				'graphek-cookie-consent'
			);
		}
		if ( isOnlyConnection( group ) ) {
			return __(
				'Only prepares a connection (preconnect or DNS prefetch). It usually belongs to one of the other entries and goes away with it.',
				'graphek-cookie-consent'
			);
		}
		return __(
			'Loaded without consent, so the provider receives the visitor’s IP address. Host the files on your own server, or name the provider in your privacy policy.',
			'graphek-cookie-consent'
		);
	};

	let summary = '';
	if ( running ) {
		summary = pages.length
			? sprintf(
					/* translators: 1: number of checked pages, 2: number of pages. */
					__(
						'Checking pages: %1$d of %2$d done …',
						'graphek-cookie-consent'
					),
					done,
					pages.length
				)
			: __( 'Looking for pages …', 'graphek-cookie-consent' );
	} else if ( finished ) {
		const parts = [
			sprintf(
				/* translators: %d: number of pages. */
				_n(
					'%d page checked.',
					'%d pages checked.',
					checked,
					'graphek-cookie-consent'
				),
				checked
			),
			sprintf(
				/* translators: %d: number of services or hosts. */
				_n(
					'%d item loads without consent.',
					'%d items load without consent.',
					report.unblocked.length,
					'graphek-cookie-consent'
				),
				report.unblocked.length
			),
			sprintf(
				/* translators: %d: number of hosts. */
				_n(
					'Content from %d other server.',
					'Content from %d other servers.',
					report.resources.length,
					'graphek-cookie-consent'
				),
				report.resources.length
			),
		];
		const failures = sprintf(
			/* translators: %d: number of pages. */
			_n(
				'%d page could not be checked.',
				'%d pages could not be checked.',
				failed,
				'graphek-cookie-consent'
			),
			failed
		);

		if ( checked === 0 ) {
			summary = failures;
		} else {
			summary = ( failed > 0 ? [ ...parts, failures ] : parts ).join(
				' '
			);
		}
	}

	return (
		<div className="graphek-cc-admin__stack">
			<SectionCard
				icon="search"
				title={ __( 'Check the site', 'graphek-cookie-consent' ) }
				description={ __(
					'Loads pages of your site like a new visitor who has not chosen yet, and lists what comes from other servers. It reads the HTML of the page: what scripts load later is not seen.',
					'graphek-cookie-consent'
				) }
			>
				{ isDirty && (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'The check uses the saved settings. Save your changes to check them.',
							'graphek-cookie-consent'
						) }
					</Notice>
				) }

				<div className="graphek-cc-admin__check-actions">
					<Button
						variant="primary"
						onClick={ checkSite }
						disabled={ running }
						accessibleWhenDisabled
					>
						{ __( 'Check site', 'graphek-cookie-consent' ) }
					</Button>
					<span className="description">
						{ __(
							'Home page, privacy policy, imprint, the latest post and recently changed pages.',
							'graphek-cookie-consent'
						) }
					</span>
				</div>

				<form
					className="graphek-cc-admin__check-single"
					onSubmit={ checkSingle }
				>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Check a single page',
							'graphek-cookie-consent'
						) }
						help={ __(
							'Path or address of a page of this site, e.g. /contact/.',
							'graphek-cookie-consent'
						) }
						value={ single }
						onChange={ setSingle }
					/>
					<Button
						variant="secondary"
						type="submit"
						disabled={ running || single.trim() === '' }
						accessibleWhenDisabled
						__next40pxDefaultSize
					>
						{ __( 'Check page', 'graphek-cookie-consent' ) }
					</Button>
				</form>

				<p className="description">
					{ __(
						'A page cache may still deliver older versions of a page. Clear it after saving.',
						'graphek-cookie-consent'
					) }
				</p>

				{ /* Live region: present before the first check, so changes are announced. */ }
				<p className="graphek-cc-admin__check-summary" role="status">
					{ running && <Spinner /> }
					{ summary }
				</p>

				{ error && (
					<Notice status="error" isDismissible={ false }>
						{ error }
					</Notice>
				) }

				{ pages.length > 0 && (
					<ul className="graphek-cc-admin__check-pages">
						{ pages.map( ( page ) => (
							<li key={ page.url }>
								{ page.status === 'pending' && (
									<Dashicon
										icon="clock"
										size={ 16 }
										aria-hidden="true"
									/>
								) }
								{ page.status === 'done' && (
									<Dashicon
										icon="yes"
										size={ 16 }
										aria-hidden="true"
									/>
								) }
								{ page.status === 'error' && (
									<Dashicon
										icon="warning"
										size={ 16 }
										aria-hidden="true"
									/>
								) }
								{ pageLink( page ) ? (
									<a
										href={ pageLink( page ) }
										target="_blank"
										rel="noreferrer"
									>
										{ page.title || page.url }
									</a>
								) : (
									<span>{ page.title || page.url }</span>
								) }
								{ page.status === 'pending' && (
									<span className="graphek-cc-admin__meta">
										{ __(
											'waiting',
											'graphek-cookie-consent'
										) }
									</span>
								) }
								{ page.status === 'error' && (
									<span className="graphek-cc-admin__check-error">
										{ page.error }
									</span>
								) }
							</li>
						) ) }
					</ul>
				) }
			</SectionCard>

			{ hasResults && report.withoutBanner.length > 0 && (
				<Notice status="warning" isDismissible={ false }>
					{ sprintf(
						/* translators: %s: page titles, separated by commas. */
						__(
							'No banner on: %s. Is the banner switched off, or does a page cache deliver an older version?',
							'graphek-cookie-consent'
						),
						report.withoutBanner.join( ', ' )
					) }
				</Notice>
			) }

			{ hasResults &&
				! settings.general.floating_button &&
				report.withoutSettingsLink.length > 0 && (
					<Notice status="warning" isDismissible={ false }>
						{ sprintf(
							/* translators: %s: page titles, separated by commas. */
							__(
								'No link to the cookie settings found on: %s. Withdrawing consent must be as easy as giving it. Turn on the floating button in the General tab, or add the [graphek_cookie_settings] shortcode or a link to #cookie-settings to the footer or menu.',
								'graphek-cookie-consent'
							),
							report.withoutSettingsLink.join( ', ' )
						) }
					</Notice>
				) }

			{ hasResults && (
				<SectionCard
					icon="warning"
					title={ __(
						'Loads without consent',
						'graphek-cookie-consent'
					) }
					description={ __(
						'Scripts and embedded content from other servers that run before the visitor chooses. Add a service for each, so it waits for consent.',
						'graphek-cookie-consent'
					) }
				>
					{ report.unblocked.length === 0 ? (
						<p>
							{ failed > 0
								? __(
										'Nothing found on the checked pages: their scripts and embedded content from other servers wait for consent.',
										'graphek-cookie-consent'
									)
								: __(
										'Nothing found: all scripts and embedded content from other servers wait for consent.',
										'graphek-cookie-consent'
									) }
						</p>
					) : (
						<ul className="graphek-cc-admin__findings">
							{ report.unblocked.map( ( group ) => {
								const key = group.template || group.host;
								return (
									<li
										key={ key }
										className="graphek-cc-admin__finding"
									>
										<strong>{ name( group ) }</strong>
										<FindingDetails
											group={ group }
											kinds={ kinds }
										/>
										{ action( group, key ) }
									</li>
								);
							} ) }
						</ul>
					) }
				</SectionCard>
			) }

			{ hasResults && report.resources.length > 0 && (
				<SectionCard
					icon="admin-site-alt3"
					title={ __(
						'Other content from other servers',
						'graphek-cookie-consent'
					) }
					description={ __(
						'Fonts, stylesheets, images and media that load before the visitor chooses. Each transfers the visitor’s IP address to the provider.',
						'graphek-cookie-consent'
					) }
				>
					<ul className="graphek-cc-admin__findings">
						{ report.resources.map( ( group ) => (
							<li
								key={ group.host }
								className="graphek-cc-admin__finding"
							>
								<strong>{ group.host }</strong>
								<FindingDetails
									group={ group }
									kinds={ kinds }
								/>
								<p className="graphek-cc-admin__finding-note">
									{ advice( group ) }
								</p>
								{ group.template &&
									action(
										group,
										`resource:${ group.host }`
									) }
							</li>
						) ) }
					</ul>
				</SectionCard>
			) }

			{ hasResults &&
				( report.blocked.length > 0 ||
					report.necessary.length > 0 ) && (
					<SectionCard
						icon="lock"
						title={ __(
							'Handled by the banner',
							'graphek-cookie-consent'
						) }
					>
						{ report.blocked.length > 0 && (
							<>
								<h3 className="graphek-cc-admin__check-heading">
									{ __(
										'Waits for consent',
										'graphek-cookie-consent'
									) }
								</h3>
								<ul className="graphek-cc-admin__check-list">
									{ report.blocked.map( ( group ) => (
										<li
											key={
												group.service || group.category
											}
										>
											{ serviceName( group ) }
											<span className="graphek-cc-admin__meta">
												{ sprintf(
													/* translators: %s: page titles, separated by commas. */
													__(
														'On: %s',
														'graphek-cookie-consent'
													),
													group.pages.join( ', ' )
												) }
											</span>
										</li>
									) ) }
								</ul>
							</>
						) }
						{ report.necessary.length > 0 && (
							<>
								<h3 className="graphek-cc-admin__check-heading">
									{ __(
										'Strictly necessary, runs without consent',
										'graphek-cookie-consent'
									) }
								</h3>
								<ul className="graphek-cc-admin__check-list">
									{ report.necessary.map( ( group ) => (
										<li
											key={
												group.service || group.category
											}
										>
											{ serviceName( group ) }
											<span className="graphek-cc-admin__meta">
												{ sprintf(
													/* translators: %s: page titles, separated by commas. */
													__(
														'On: %s',
														'graphek-cookie-consent'
													),
													group.pages.join( ', ' )
												) }
											</span>
										</li>
									) ) }
								</ul>
							</>
						) }
					</SectionCard>
				) }
		</div>
	);
}
