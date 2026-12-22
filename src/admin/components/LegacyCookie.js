/**
 * Settings for the cookie of the previous banner (general.legacy_cookie).
 */
import { Notice, TextControl, ToggleControl } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import { adminData, languageDefaults, localized } from '../utils';

/**
 * Keeps writing the cookie of the previous banner, with its category names.
 *
 * @param {Object}                                props          Props.
 * @param {Object}                                props.settings Settings.
 * @param {(path: Array, value: unknown) => void} props.update   Settings updater.
 */
export default function LegacyCookie( { settings, update } ) {
	const { cookie_name: ownName, legacy_cookie: legacy } = settings.general;
	const { language } = adminData();
	const defaults = languageDefaults( language ).categories;

	const set = ( ...path ) => {
		return ( value ) =>
			update( [ 'general', 'legacy_cookie', ...path ], value );
	};

	return (
		<>
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __(
					'Keep the cookie of the previous banner up to date',
					'graphek-cookie-consent'
				) }
				help={ __(
					'For Tag Manager containers and scripts that still read the visitor’s choice from the cookie of your previous banner: they keep working without changes. Only for banners built with CookieConsent v3 by Orest Bida. A category only counts as accepted there if the visitor accepted all its services. Choices made in the previous banner no longer count, visitors are asked again.',
					'graphek-cookie-consent'
				) }
				checked={ legacy.enabled }
				onChange={ set( 'enabled' ) }
			/>
			{ legacy.enabled && (
				<>
					{ legacy.name === ownName && (
						<Notice status="error" isDismissible={ false }>
							{ __(
								'The previous cookie has the same name as the cookie of this banner. Choose another name for one of them, otherwise this option is turned off when you save.',
								'graphek-cookie-consent'
							) }
						</Notice>
					) }
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Name of the previous cookie',
							'graphek-cookie-consent'
						) }
						value={ legacy.name }
						onChange={ set( 'name' ) }
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="number"
						min={ 0 }
						label={ __(
							'Revision of the previous banner',
							'graphek-cookie-consent'
						) }
						help={ __(
							'The value of "revision" in the previous cookie. It stays the same when you ask your visitors again.',
							'graphek-cookie-consent'
						) }
						value={ String( legacy.revision ) }
						onChange={ ( value ) =>
							// Keep the raw input while typing; the server validates it.
							set( 'revision' )(
								value === '' ? '' : Number( value )
							)
						}
					/>
					{ settings.categories.map( ( category ) => (
						<TextControl
							key={ category.id }
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ sprintf(
								/* translators: %s: category name. */
								__(
									'Previous name of the category "%s"',
									'graphek-cookie-consent'
								),
								localized(
									category.label,
									language,
									defaults[ category.id ]?.label
								) || category.id
							) }
							placeholder={ category.id }
							value={ localized(
								legacy.categories,
								category.id
							) }
							onChange={ set( 'categories', category.id ) }
						/>
					) ) }
				</>
			) }
		</>
	);
}
