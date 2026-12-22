/**
 * Dialog for adding a service: searchable gallery of templates grouped by purpose, plus a
 * custom service. IDs are generated; the ID of a custom service can be changed under
 * "Advanced".
 */
import { speak } from '@wordpress/a11y';
import { Button, Notice, TextControl } from '@wordpress/components';
import { useEffect, useId, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { company, gallerySections } from '../gallery';
import { toId, uniqueId } from '../ids';
import ServiceIcon from './ServiceIcon';

/**
 * Labels of the gallery groups.
 *
 * @return {Object<string, string>} Labels by group ID.
 */
const groupLabels = () => ( {
	analytics: __( 'Statistics', 'graphek-cookie-consent' ),
	marketing: __( 'Marketing', 'graphek-cookie-consent' ),
	media: __( 'Videos, maps and social media', 'graphek-cookie-consent' ),
	security: __( 'Spam protection', 'graphek-cookie-consent' ),
	tools: __( 'Forms, booking and other tools', 'graphek-cookie-consent' ),
} );

/**
 * Form for a custom service.
 *
 * @param {Object}                             props        Props.
 * @param {Array<string>}                      props.taken  IDs in use.
 * @param {(name: string, id: string) => void} props.onAdd  Adds the service.
 * @param {() => void}                         props.onBack Back to the gallery.
 */
function CustomForm( { taken, onAdd, onBack } ) {
	const [ name, setName ] = useState( '' );
	const [ customId, setCustomId ] = useState( '' );
	const id = customId || uniqueId( name, taken );
	const idTaken = taken.includes( id );

	return (
		<form
			className="graphek-cc-gallery__custom"
			onSubmit={ ( event ) => {
				event.preventDefault();

				if ( name.trim() !== '' && ! idTaken ) {
					onAdd( name.trim(), id );
				}
			} }
		>
			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Name', 'graphek-cookie-consent' ) }
				help={ __(
					'Shown to visitors in the cookie settings. Blocking rules, cookies and texts follow after adding.',
					'graphek-cookie-consent'
				) }
				value={ name }
				onChange={ setName }
				required
			/>
			<details className="graphek-cc-gallery__advanced">
				<summary>
					{ __( 'Advanced', 'graphek-cookie-consent' ) }
				</summary>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Service ID', 'graphek-cookie-consent' ) }
					help={
						idTaken
							? __(
									'This ID already exists.',
									'graphek-cookie-consent'
								)
							: __(
									'Generated from the name. Lowercase letters, digits, hyphen and underscore. Used in data-service attributes; changing it later requires new consent.',
									'graphek-cookie-consent'
								)
					}
					value={ id }
					onChange={ ( value ) => setCustomId( toId( value ) ) }
				/>
			</details>
			<div className="graphek-cc-gallery__buttons">
				<Button variant="tertiary" onClick={ onBack }>
					{ __( 'Back to templates', 'graphek-cookie-consent' ) }
				</Button>
				<Button
					variant="primary"
					type="submit"
					disabled={ name.trim() === '' || idTaken }
				>
					{ __( 'Add service', 'graphek-cookie-consent' ) }
				</Button>
			</div>
		</form>
	);
}

/**
 * Button that opens the gallery, and the gallery dialog.
 *
 * @param {Object}                                                     props             Props.
 * @param {Object<string, Object>}                                     props.templates   Templates by ID.
 * @param {Array<Object>}                                              props.services    Configured services.
 * @param {boolean}                                                    props.hasOptional Whether an optional category exists.
 * @param {(id: string, template: Object|null, name?: string) => void} props.onAdd       Adds a service.
 */
export default function ServiceGallery( {
	templates,
	services,
	hasOptional,
	onAdd,
} ) {
	const dialog = useRef( null );
	const titleId = useId();
	const noticeId = useId();
	const [ isOpen, setIsOpen ] = useState( false );
	const [ query, setQuery ] = useState( '' );
	const [ isCustom, setIsCustom ] = useState( false );
	const [ status, setStatus ] = useState( '' );
	const taken = services.map( ( service ) => service.id );
	const used = new Set( services.map( ( service ) => service.template ) );

	const close = () => {
		// Close right away: while the modal is open, the rest of the page (including the
		// live region of speak()) is inert and would not be announced.
		if ( dialog.current?.open ) {
			dialog.current.close();
		}
		setIsOpen( false );
		setStatus( '' );
		setQuery( '' );
		setIsCustom( false );
	};

	// Esc, back gesture and click outside close the dialog natively; keep the state in sync.
	useEffect( () => {
		const element = dialog.current;

		// Click outside closes it too (where supported; Esc works everywhere).
		element?.setAttribute( 'closedby', 'any' );
		element?.addEventListener( 'close', close );

		return () => element?.removeEventListener( 'close', close );
	}, [] );

	useEffect( () => {
		const element = dialog.current;

		if ( isOpen && element && ! element.open ) {
			element.showModal();
		} else if ( ! isOpen && element?.open ) {
			element.close();
		}

		// The first field (search or name) gets the focus, also when switching views.
		if ( isOpen ) {
			element?.querySelector( 'input' )?.focus();
		}
	}, [ isOpen, isCustom ] );

	const add = ( id, template, name ) => {
		onAdd( id, template, name );
		close();
		speak(
			sprintf(
				/* translators: %s: service name. */
				__( 'Service %s added.', 'graphek-cookie-consent' ),
				name ?? template.name
			)
		);
	};

	const labels = groupLabels();
	const sections = gallerySections( templates, query );
	const count = sections.reduce(
		( sum, section ) => sum + section.templates.length,
		0
	);

	// Screen readers hear the number of results once typing pauses. The status region sits
	// inside the dialog, because everything outside a modal dialog is inert.
	useEffect( () => {
		if ( ! isOpen || isCustom || query === '' ) {
			setStatus( '' );
			return;
		}

		const timer = setTimeout(
			() =>
				setStatus(
					sprintf(
						/* translators: %d: number of templates. */
						_n(
							'%d template found.',
							'%d templates found.',
							count,
							'graphek-cookie-consent'
						),
						count
					)
				),
			500
		);

		return () => clearTimeout( timer );
	}, [ query, count, isOpen, isCustom ] );

	return (
		<>
			<Button variant="secondary" onClick={ () => setIsOpen( true ) }>
				{ __( 'Add service', 'graphek-cookie-consent' ) }
			</Button>

			{ /* Native modal: focus containment, Esc and focus return come from the browser. */ }
			<dialog
				ref={ dialog }
				className="graphek-cc-gallery"
				aria-labelledby={ titleId }
			>
				<div className="graphek-cc-gallery__header">
					<h1 id={ titleId }>
						{ isCustom
							? __( 'Custom service', 'graphek-cookie-consent' )
							: __( 'Add service', 'graphek-cookie-consent' ) }
					</h1>
					<Button
						icon="no-alt"
						label={ __( 'Close', 'graphek-cookie-consent' ) }
						// The tooltip would render below the modal's top layer.
						showTooltip={ false }
						onClick={ close }
					/>
				</div>

				<p role="status" className="screen-reader-text">
					{ status }
				</p>

				{ isOpen && isCustom && (
					<CustomForm
						taken={ taken }
						onAdd={ ( name, id ) => add( id, null, name ) }
						onBack={ () => setIsCustom( false ) }
					/>
				) }

				{ isOpen && ! isCustom && (
					<div className="graphek-cc-gallery__body">
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							type="search"
							label={ __(
								'Search templates',
								'graphek-cookie-consent'
							) }
							hideLabelFromVision
							placeholder={ __(
								'Search by name, provider or domain',
								'graphek-cookie-consent'
							) }
							value={ query }
							onChange={ setQuery }
							// Read with the search field, which gets the focus on opening.
							aria-describedby={
								hasOptional ? undefined : noticeId
							}
						/>

						{ ! hasOptional && (
							<div id={ noticeId }>
								<Notice
									status="warning"
									isDismissible={ false }
									// speak() of the Notice would go to the inert page outside.
									spokenMessage={ null }
								>
									{ __(
										'There is no optional category. Add one in the Categories tab first: services that need consent must not go into a strictly necessary category.',
										'graphek-cookie-consent'
									) }
								</Notice>
							</div>
						) }

						{ /* First: for services without a template, before the long list. */ }
						<button
							type="button"
							className="graphek-cc-gallery__tile graphek-cc-gallery__tile--custom"
							disabled={ ! hasOptional }
							onClick={ () => setIsCustom( true ) }
						>
							<span className="graphek-cc-gallery__name">
								{ __(
									'Custom service',
									'graphek-cookie-consent'
								) }
							</span>
							<span className="graphek-cc-gallery__description">
								{ __(
									'Enter name, provider and blocking rules yourself.',
									'graphek-cookie-consent'
								) }
							</span>
						</button>

						{ sections.map( ( section ) => (
							<section key={ section.id }>
								<h2>{ labels[ section.id ] }</h2>
								<ul className="graphek-cc-gallery__grid">
									{ section.templates.map( ( template ) => (
										<li key={ template.id }>
											<button
												type="button"
												className="graphek-cc-gallery__tile"
												// Services that need consent need an optional category.
												disabled={
													! hasOptional &&
													template.category !==
														'necessary'
												}
												onClick={ () =>
													add(
														uniqueId(
															template.id,
															taken
														),
														template
													)
												}
											>
												<span className="graphek-cc-gallery__heading">
													<ServiceIcon
														id={ template.id }
														name={ template.name }
													/>
													<span className="graphek-cc-gallery__title">
														<span className="graphek-cc-gallery__name">
															{ template.name }
															{ used.has(
																template.id
															) && (
																<span className="graphek-cc-admin__badge">
																	{ __(
																		'already added',
																		'graphek-cookie-consent'
																	) }
																</span>
															) }
														</span>
														{ template.provider && (
															<span className="graphek-cc-gallery__provider">
																{ company(
																	template.provider
																) }
															</span>
														) }
													</span>
												</span>
												{ template.description && (
													<span className="graphek-cc-gallery__description">
														{ template.description }
													</span>
												) }
											</button>
										</li>
									) ) }
								</ul>
							</section>
						) ) }

						{ sections.length === 0 && hasOptional && (
							<p className="description">
								{ __(
									'No template matches. Add the service as a custom service.',
									'graphek-cookie-consent'
								) }
							</p>
						) }
					</div>
				) }
			</dialog>
		</>
	);
}
