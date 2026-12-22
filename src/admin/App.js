/**
 * Settings app.
 */
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	CheckboxControl,
	Dashicon,
	Notice,
	Spinner,
	TabPanel,
} from '@wordpress/components';
import { useCallback, useEffect, useId, useState } from '@wordpress/element';
import { __, _n, _x, sprintf } from '@wordpress/i18n';

import AppearanceEditor from './components/AppearanceEditor';
import Chip from './components/Chip';
import SectionCard from './components/SectionCard';
import ShortcodeBox from './components/ShortcodeBox';
import { countServiceIssues } from './service-issues';
import CategoriesTab from './tabs/CategoriesTab';
import CheckTab from './tabs/CheckTab';
import ConsentLogTab from './tabs/ConsentLogTab';
import DevelopersTab from './tabs/DevelopersTab';
import GeneralTab from './tabs/GeneralTab';
import ServicesTab from './tabs/ServicesTab';
import TextsTab from './tabs/TextsTab';
import { setIn } from './utils';

const { restPath, language: initialLanguage } =
	window.graphekCookieConsentAdmin;

export default function App() {
	const [ settings, setSettings ] = useState( null );
	const [ isSaving, setIsSaving ] = useState( false );
	const [ isDirty, setIsDirty ] = useState( false );
	const sidebarTitleId = useId();
	const [ bumpRevision, setBumpRevision ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	// Kept here so the edited language survives tab switches (TabPanel unmounts inactive tabs).
	// Starts with the language of the WPML/Polylang admin bar switch, else the site language.
	const [ language, setLanguage ] = useState( initialLanguage );
	const [ activeTab, setActiveTab ] = useState( null );
	// Results of the privacy check, kept while the visitor adds services in another tab.
	const [ check, setCheck ] = useState( {
		pages: [],
		running: false,
		error: '',
	} );

	useEffect( () => {
		apiFetch( { path: restPath } )
			.then( ( loaded ) => setSettings( loaded ) )
			.catch( ( error ) =>
				setNotice( { status: 'error', message: error.message } )
			);
	}, [] );

	// Warn before leaving the page with unsaved changes.
	useEffect( () => {
		if ( ! isDirty ) {
			return undefined;
		}
		const onBeforeUnload = ( event ) => {
			event.preventDefault();
		};
		window.addEventListener( 'beforeunload', onBeforeUnload );
		return () =>
			window.removeEventListener( 'beforeunload', onBeforeUnload );
	}, [ isDirty ] );

	const update = useCallback( ( path, value ) => {
		setSettings( ( current ) => setIn( current, path, value ) );
		setIsDirty( true );
	}, [] );

	const save = () => {
		setIsSaving( true );
		setNotice( null );

		apiFetch( {
			path: restPath,
			method: 'POST',
			data: { settings, bump_revision: bumpRevision },
		} )
			.then( ( saved ) => {
				setSettings( saved );
				setIsDirty( false );
				setBumpRevision( false );
				setNotice( {
					status: 'success',
					message: __( 'Settings saved.', 'graphek-cookie-consent' ),
				} );
			} )
			.catch( ( error ) =>
				setNotice( { status: 'error', message: error.message } )
			)
			.finally( () => setIsSaving( false ) );
	};

	if ( ! settings ) {
		return (
			<div className="graphek-cc-admin">
				<h1>{ __( 'Cookie Consent', 'graphek-cookie-consent' ) }</h1>
				{ notice ? (
					<Notice status={ notice.status } isDismissible={ false }>
						{ notice.message }
					</Notice>
				) : (
					<Spinner />
				) }
			</div>
		);
	}

	// Marks the services tab while a service card shows a warning.
	const serviceIssues = countServiceIssues( settings );
	const servicesTitle = (
		<>
			{ __( 'Services', 'graphek-cookie-consent' ) }
			{ serviceIssues > 0 && (
				<span className="graphek-cc-admin__tab-warning">
					<Dashicon icon="warning" size={ 16 } aria-hidden="true" />{ ' ' }
					<span className="screen-reader-text">
						{ sprintf(
							/* translators: %d: number of services. */
							_n(
								'(%d service needs attention)',
								'(%d services need attention)',
								serviceIssues,
								'graphek-cookie-consent'
							),
							serviceIssues
						) }
					</span>
				</span>
			) }
		</>
	);

	const tabs = [
		{
			name: 'general',
			title: __( 'General', 'graphek-cookie-consent' ),
			render: () => (
				<GeneralTab settings={ settings } update={ update } />
			),
		},
		{
			name: 'categories',
			title: __( 'Categories', 'graphek-cookie-consent' ),
			render: () => (
				<CategoriesTab
					settings={ settings }
					update={ update }
					language={ language }
					setLanguage={ setLanguage }
				/>
			),
		},
		{
			name: 'services',
			title: servicesTitle,
			render: () => (
				<ServicesTab
					settings={ settings }
					update={ update }
					language={ language }
					setLanguage={ setLanguage }
				/>
			),
		},
		{
			name: 'texts',
			title: __( 'Texts', 'graphek-cookie-consent' ),
			render: () => (
				<TextsTab
					settings={ settings }
					update={ update }
					language={ language }
					setLanguage={ setLanguage }
				/>
			),
		},
		{
			name: 'consent-log',
			title: __( 'Consent log', 'graphek-cookie-consent' ),
			render: () => (
				<ConsentLogTab
					settings={ settings }
					language={ language }
					update={ update }
				/>
			),
		},
		{
			name: 'check',
			title: __( 'Privacy check', 'graphek-cookie-consent' ),
			render: () => (
				<CheckTab
					settings={ settings }
					update={ update }
					isDirty={ isDirty }
					check={ check }
					setCheck={ setCheck }
					language={ language }
				/>
			),
		},
		{
			name: 'developers',
			title: __( 'Developers', 'graphek-cookie-consent' ),
			render: () => (
				<DevelopersTab settings={ settings } language={ language } />
			),
		},
	];

	return (
		<div className="graphek-cc-admin">
			<div className="graphek-cc-admin__header">
				<h1>{ __( 'Cookie Consent', 'graphek-cookie-consent' ) }</h1>
				{ /* Only the state that needs attention: visitors are not asked. As edited;
				the save box says whether it is saved. */ }
				{ ! settings.general.enabled && (
					<Chip tone="warning" icon="hidden">
						{ __( 'Banner off', 'graphek-cookie-consent' ) }
					</Chip>
				) }
			</div>

			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.message }
				</Notice>
			) }

			{ /* Like the publish box of the post editor: saving stays in view at the side
			(at the bottom on narrow screens). The developer reference has nothing to save;
			its box at the same place says so, so the layout stays the same. */ }
			<div className="graphek-cc-admin__layout">
				{ /* Shown at the end of the tab bar, above the save box; first in the DOM, so the
				keyboard reaches it before the tabs, as the page title area before. */ }
				<div className="graphek-cc-admin__tools">
					<AppearanceEditor
						settings={ settings }
						update={ update }
						language={ language }
						setLanguage={ setLanguage }
						isDirty={ isDirty }
						isSaving={ isSaving }
						onSave={ save }
						notice={ notice }
					/>
				</div>

				{ /* Locked while saving: the response replaces the whole state. */ }
				<fieldset
					className="graphek-cc-admin__form"
					disabled={ isSaving }
				>
					<TabPanel
						className="graphek-cc-admin__tabs"
						tabs={ tabs }
						onSelect={ setActiveTab }
					>
						{ ( tab ) => tab.render() }
					</TabPanel>
				</fieldset>

				{ activeTab === 'developers' && (
					<aside
						className="graphek-cc-admin__sidebar graphek-cc-admin__sidebar--info"
						aria-labelledby={ sidebarTitleId }
					>
						<SectionCard
							icon="info-outline"
							title={ __(
								'About this tab',
								'graphek-cookie-consent'
							) }
							titleId={ sidebarTitleId }
							bodyClassName=""
							isGroup={ false }
						>
							<p className="graphek-cc-admin__status">
								{ __(
									'Code of your site can react to the visitor’s choice. This tab only explains how; nothing here is saved.',
									'graphek-cookie-consent'
								) }
							</p>
						</SectionCard>
						<ShortcodeBox />
					</aside>
				) }

				{ activeTab !== 'developers' && (
					<aside
						className="graphek-cc-admin__sidebar"
						aria-labelledby={ sidebarTitleId }
					>
						<SectionCard
							icon="cloud-saved"
							title={ _x(
								'Save',
								'heading of the save box',
								'graphek-cookie-consent'
							) }
							titleId={ sidebarTitleId }
							bodyClassName="graphek-cc-admin__actions"
							isGroup={ false }
						>
							<p
								className={ `graphek-cc-admin__status ${
									isDirty ? 'is-dirty' : 'is-saved'
								}` }
								role="status"
							>
								<Dashicon
									icon={ isDirty ? 'edit' : 'yes-alt' }
									size={ 16 }
									aria-hidden="true"
								/>
								{ isDirty
									? __(
											'Unsaved changes',
											'graphek-cookie-consent'
										)
									: __(
											'All changes saved',
											'graphek-cookie-consent'
										) }
							</p>
							{ /* The notice at the top may be out of view. */ }
							{ notice?.status === 'error' && (
								<p className="graphek-cc-admin__status is-error">
									{ notice.message }
								</p>
							) }
							<CheckboxControl
								__nextHasNoMarginBottom
								label={ __(
									'Ask all visitors for consent again',
									'graphek-cookie-consent'
								) }
								help={ sprintf(
									/* translators: %d: current consent revision number. */
									__(
										'Use this after adding services or changing the purpose of existing ones. Current consent version: %d',
										'graphek-cookie-consent'
									),
									settings.revision
								) }
								checked={ bumpRevision }
								disabled={ isSaving }
								onChange={ ( value ) => {
									setBumpRevision( value );
									setIsDirty( true );
								} }
							/>
							<Button
								__next40pxDefaultSize
								variant="primary"
								// aria-disabled keeps the focus on the button while saving.
								aria-disabled={ isSaving || ! isDirty }
								onClick={ () => {
									if ( ! isSaving && isDirty ) {
										save();
									}
								} }
								isBusy={ isSaving }
							>
								{ __(
									'Save settings',
									'graphek-cookie-consent'
								) }
							</Button>
						</SectionCard>
						<ShortcodeBox />
					</aside>
				) }
			</div>
		</div>
	);
}
