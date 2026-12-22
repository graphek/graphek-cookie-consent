/**
 * Category management.
 */
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	TextareaControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { speak } from '@wordpress/a11y';
import { useEffect, useId, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { insertCategory, missingDefaults, newCategory } from '../categories';
import Chip from '../components/Chip';
import LanguageSelect from '../components/LanguageSelect';
import SectionCard from '../components/SectionCard';
import { adminData, languageDefaults, localized } from '../utils';

/**
 * Turns user input into a valid category id (matches PHP sanitize_key()).
 *
 * @param {string} value Raw value.
 * @return {string} Id.
 */
const toId = ( value ) => value.toLowerCase().replace( /[^a-z0-9_-]/g, '' );

export default function CategoriesTab( {
	settings,
	update,
	language,
	setLanguage,
} ) {
	const [ newId, setNewId ] = useState( '' );
	const newIdHelp = useId();
	const { categories } = settings;
	// Default texts exist for the built-in categories only.
	const defaults = languageDefaults( language ).categories;

	const serviceCounts = settings.services.reduce(
		( counts, service ) => ( {
			...counts,
			[ service.category ]: ( counts[ service.category ] ?? 0 ) + 1,
		} ),
		{}
	);

	const setCategories = ( next ) => update( [ 'categories' ], next );

	const move = ( index, offset ) => {
		const next = [ ...categories ];
		const [ item ] = next.splice( index, 1 );
		next.splice( index + offset, 0, item );
		setCategories( next );
	};

	const remove = ( index ) =>
		setCategories( categories.filter( ( _, i ) => i !== index ) );

	const { consentSignals, necessarySignals } = adminData().options;

	const idTaken = categories.some( ( category ) => category.id === newId );
	const defaultCategories = adminData().defaults.categories;
	const missing = missingDefaults( categories, defaultCategories );
	const isDefaultId = missing.some( ( item ) => item.id === newId );
	const defaultsTitle = useId();
	const defaultsHelp = useId();
	const addCard = useRef( null );
	const [ refocus, setRefocus ] = useState( false );

	// The clicked button disappears: the focus moves to the first remaining
	// default category, or to the ID field once all exist.
	useEffect( () => {
		if ( ! refocus ) {
			return;
		}
		setRefocus( false );
		(
			addCard.current?.querySelector(
				'.graphek-cc-admin__defaults button'
			) ?? addCard.current?.querySelector( 'input' )
		)?.focus();
	}, [ refocus ] );

	const add = ( id ) => {
		setCategories(
			insertCategory(
				newCategory( id, categories, defaultCategories ),
				categories,
				defaultCategories
			)
		);
	};

	const addDefault = ( id ) => {
		add( id );
		speak(
			sprintf(
				/* translators: %s: category name. */
				__( 'Category %s added.', 'graphek-cookie-consent' ),
				defaults[ id ]?.label || id
			)
		);
		setRefocus( true );
	};

	return (
		<div className="graphek-cc-admin__categories">
			<LanguageSelect value={ language } onChange={ setLanguage } />

			{ categories.map( ( category, index ) => (
				<Card key={ category.id } className="graphek-cc-admin__item">
					<CardHeader>
						<div className="graphek-cc-admin__item-title">
							<strong>
								{ localized(
									category.label,
									language,
									defaults[ category.id ]?.label
								) || category.id }
							</strong>
							<code className="graphek-cc-admin__meta">
								{ category.id }
							</code>
							{ category.read_only && (
								<Chip tone="slate" icon="lock">
									{ __(
										'Always active',
										'graphek-cookie-consent'
									) }
								</Chip>
							) }
							<span className="graphek-cc-admin__meta">
								{ sprintf(
									/* translators: %d: number of services. */
									_n(
										'%d service',
										'%d services',
										serviceCounts[ category.id ] ?? 0,
										'graphek-cookie-consent'
									),
									serviceCounts[ category.id ] ?? 0
								) }
							</span>
						</div>
						<div className="graphek-cc-admin__row-actions">
							<Button
								size="small"
								icon="arrow-up-alt2"
								label={ __(
									'Move up',
									'graphek-cookie-consent'
								) }
								disabled={ index === 0 }
								onClick={ () => move( index, -1 ) }
							/>
							<Button
								size="small"
								icon="arrow-down-alt2"
								label={ __(
									'Move down',
									'graphek-cookie-consent'
								) }
								disabled={ index === categories.length - 1 }
								onClick={ () => move( index, 1 ) }
							/>
							<Button
								size="small"
								isDestructive
								icon="trash"
								label={ sprintf(
									/* translators: %s: category id. */
									__(
										'Remove category %s',
										'graphek-cookie-consent'
									),
									category.id
								) }
								disabled={ categories.length === 1 }
								onClick={ () => remove( index ) }
							/>
						</div>
					</CardHeader>
					<CardBody className="graphek-cc-admin__fields">
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'Name', 'graphek-cookie-consent' ) }
							value={ localized(
								category.label,
								language,
								defaults[ category.id ]?.label
							) }
							onChange={ ( value ) =>
								update(
									[ 'categories', index, 'label', language ],
									value
								)
							}
						/>
						<TextareaControl
							__nextHasNoMarginBottom
							label={ __(
								'Description',
								'graphek-cookie-consent'
							) }
							value={ localized(
								category.description,
								language,
								defaults[ category.id ]?.description
							) }
							onChange={ ( value ) =>
								update(
									[
										'categories',
										index,
										'description',
										language,
									],
									value
								)
							}
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Strictly necessary (always active)',
								'graphek-cookie-consent'
							) }
							help={ __(
								'Visitors cannot disable this category. Use it only for technically required cookies. Optional categories are never pre-selected.',
								'graphek-cookie-consent'
							) }
							checked={ category.read_only }
							onChange={ ( value ) =>
								update( [ 'categories', index ], {
									...category,
									read_only: value,
									consent_signals: (
										category.consent_signals ?? []
									).filter( ( signal ) =>
										( value
											? necessarySignals
											: consentSignals
										).includes( signal )
									),
								} )
							}
						/>
					</CardBody>
				</Card>
			) ) }

			<SectionCard
				icon="plus-alt"
				title={ __( 'Add category', 'graphek-cookie-consent' ) }
				bodyClassName=""
				isGroup={ false }
			>
				<div ref={ addCard }>
					{ missing.length > 0 && (
						<div className="graphek-cc-admin__defaults">
							<p
								id={ defaultsTitle }
								className="graphek-cc-admin__defaults-title"
							>
								{ __(
									'Default categories',
									'graphek-cookie-consent'
								) }
							</p>
							<div
								role="group"
								aria-labelledby={ defaultsTitle }
								aria-describedby={ defaultsHelp }
								className="graphek-cc-admin__defaults-buttons"
							>
								{ missing.map( ( item ) => {
									const name =
										defaults[ item.id ]?.label || item.id;

									return (
										<Button
											key={ item.id }
											size="compact"
											variant="secondary"
											icon="plus-alt2"
											aria-label={ sprintf(
												/* translators: %s: category name. */
												__(
													'Add category %s',
													'graphek-cookie-consent'
												),
												name
											) }
											onClick={ () =>
												addDefault( item.id )
											}
										>
											{ name }
										</Button>
									);
								} ) }
							</div>
							<p
								id={ defaultsHelp }
								className="components-base-control__help graphek-cc-admin__add-help"
							>
								{ __(
									'Adds the category with its default texts and the consent types no other category grants yet.',
									'graphek-cookie-consent'
								) }
							</p>
						</div>
					) }
					{ /* The help sits below the row, so the button lines up with the field. */ }
					<div className="graphek-cc-admin__add">
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'New category ID',
								'graphek-cookie-consent'
							) }
							aria-describedby={ newIdHelp }
							value={ newId }
							onChange={ ( value ) => setNewId( toId( value ) ) }
						/>
						<Button
							__next40pxDefaultSize
							variant="secondary"
							disabled={ newId === '' || idTaken }
							onClick={ () => {
								add( newId );
								setNewId( '' );
							} }
						>
							{ __( 'Add category', 'graphek-cookie-consent' ) }
						</Button>
					</div>
					<p
						id={ newIdHelp }
						aria-live="polite"
						className="components-base-control__help graphek-cc-admin__add-help"
					>
						{ idTaken &&
							__(
								'This ID already exists.',
								'graphek-cookie-consent'
							) }
						{ isDefaultId &&
							__(
								'A default category: it gets its default texts and the consent types no other category grants yet.',
								'graphek-cookie-consent'
							) }
						{ ! idTaken &&
							! isDefaultId &&
							__(
								'Lowercase letters, digits, hyphen and underscore. Used in data-category attributes.',
								'graphek-cookie-consent'
							) }
					</p>
				</div>
			</SectionCard>
		</div>
	);
}
