/**
 * Appearance settings (shown next to the live preview in AppearanceEditor).
 */
import {
	Button,
	Notice,
	SelectControl,
	ToggleControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import { contrast, isHex } from '../color';
import ColorField from '../components/ColorField';
import { adminData } from '../utils';

/**
 * Select options with readable names. Values without a name, e.g. added later in PHP, show
 * as they are.
 *
 * @param {Array<string>}          values Values of the setting.
 * @param {Object<string, string>} labels Names by value.
 * @return {Array<{value: string, label: string}>} Options.
 */
const toOptions = ( values, labels ) =>
	values.map( ( value ) => ( { value, label: labels[ value ] ?? value } ) );

// The values are the layout names of the CookieConsent library.
const consentLayoutLabels = () => ( {
	box: __( 'Box', 'graphek-cookie-consent' ),
	'box wide': __( 'Wide box', 'graphek-cookie-consent' ),
	'box inline': __( 'Box, buttons side by side', 'graphek-cookie-consent' ),
	cloud: __( 'Flat box, buttons on the right', 'graphek-cookie-consent' ),
	'cloud inline': __(
		'Flat box, buttons side by side on the right',
		'graphek-cookie-consent'
	),
	bar: __( 'Full-width bar', 'graphek-cookie-consent' ),
	'bar inline': __(
		'Full-width bar, buttons on the right',
		'graphek-cookie-consent'
	),
} );

const preferencesLayoutLabels = () => ( {
	box: __( 'Centered window', 'graphek-cookie-consent' ),
	bar: __( 'Side panel', 'graphek-cookie-consent' ),
	'bar wide': __( 'Wide side panel', 'graphek-cookie-consent' ),
} );

const positionLabels = () => ( {
	'top left': __( 'Top left', 'graphek-cookie-consent' ),
	'top center': __( 'Top center', 'graphek-cookie-consent' ),
	'top right': __( 'Top right', 'graphek-cookie-consent' ),
	'middle left': __( 'Middle left', 'graphek-cookie-consent' ),
	'middle center': __( 'Middle center', 'graphek-cookie-consent' ),
	'middle right': __( 'Middle right', 'graphek-cookie-consent' ),
	'bottom left': __( 'Bottom left', 'graphek-cookie-consent' ),
	'bottom center': __( 'Bottom center', 'graphek-cookie-consent' ),
	'bottom right': __( 'Bottom right', 'graphek-cookie-consent' ),
	top: __( 'Top', 'graphek-cookie-consent' ),
	bottom: __( 'Bottom', 'graphek-cookie-consent' ),
	left: __( 'Left', 'graphek-cookie-consent' ),
	right: __( 'Right', 'graphek-cookie-consent' ),
} );

const colorLabels = () => ( {
	background: __( 'Background', 'graphek-cookie-consent' ),
	text: __( 'Text', 'graphek-cookie-consent' ),
	accent: __( 'Accent (main button, switches)', 'graphek-cookie-consent' ),
	accent_text: __( 'Text on accent', 'graphek-cookie-consent' ),
	secondary: __( 'Secondary button', 'graphek-cookie-consent' ),
} );

const radiusLabels = () => ( {
	none: __( 'None', 'graphek-cookie-consent' ),
	small: __( 'Small', 'graphek-cookie-consent' ),
	medium: __( 'Medium', 'graphek-cookie-consent' ),
	large: __( 'Large', 'graphek-cookie-consent' ),
} );

/**
 * Color pairs below the WCAG AA minimum.
 *
 * @param {Object} colors Color set.
 * @return {string[]} Warnings.
 */
function contrastWarnings( colors ) {
	const checks = [
		[
			colors.text,
			colors.background,
			4.5,
			__( 'Text on background', 'graphek-cookie-consent' ),
		],
		[
			colors.accent_text,
			colors.accent,
			4.5,
			__( 'Text on accent', 'graphek-cookie-consent' ),
		],
		// Links use the accent color, so it needs the contrast of text.
		[
			colors.accent,
			colors.background,
			4.5,
			__( 'Accent (links) on background', 'graphek-cookie-consent' ),
		],
		[
			colors.text,
			colors.secondary,
			4.5,
			__( 'Text on secondary button', 'graphek-cookie-consent' ),
		],
	];

	return checks
		.filter(
			( [ a, b, minimum ] ) =>
				isHex( a ) && isHex( b ) && contrast( a, b ) < minimum
		)
		.map( ( [ a, b, minimum, label ] ) =>
			sprintf(
				/* translators: 1: color pair, 2: contrast ratio, 3: required ratio. */
				__(
					'%1$s: contrast %2$s:1, at least %3$s:1 recommended.',
					'graphek-cookie-consent'
				),
				label,
				contrast( a, b ).toFixed( 1 ),
				minimum
			)
		);
}

/**
 * Section with the colors of one scheme.
 *
 * @param {Object}                                props              Props.
 * @param {string}                                props.title        Heading.
 * @param {string}                                props.scheme       light or dark.
 * @param {Object}                                props.colors       Colors of the scheme.
 * @param {(path: Array, value: unknown) => void} props.update       Changes a setting.
 * @param {boolean}                               [props.showColors] Whether to show the color fields.
 * @param {Object}                                [props.children]   Shown before the colors (e.g. a switch).
 */
function ColorSet( {
	title,
	scheme,
	colors,
	update,
	showColors = true,
	children,
} ) {
	const labels = colorLabels();
	const warnings = showColors ? contrastWarnings( colors ) : [];

	return (
		<section className="graphek-cc-appearance__section">
			<h2 className="graphek-cc-appearance__heading">{ title }</h2>
			<div className="graphek-cc-admin__fields">
				{ children }
				{ showColors && (
					<div className="graphek-cc-admin__colors">
						{ Object.keys( labels ).map( ( key ) => (
							<ColorField
								key={ key }
								label={ labels[ key ] }
								value={ colors[ key ] }
								onChange={ ( value ) =>
									update(
										[ 'layout', 'colors', scheme, key ],
										value
									)
								}
							/>
						) ) }
					</div>
				) }
				{ warnings.length > 0 && (
					<Notice status="warning" isDismissible={ false }>
						<ul className="graphek-cc-admin__warnings">
							{ warnings.map( ( warning ) => (
								<li key={ warning }>{ warning }</li>
							) ) }
						</ul>
					</Notice>
				) }
			</div>
		</section>
	);
}

export default function LayoutTab( { settings, update } ) {
	const { layout } = settings;
	const { options, defaults } = adminData();

	const set = ( key ) => ( value ) => update( [ 'layout', key ], value );
	const isBar = layout.consent_layout.startsWith( 'bar' );
	const positions = isBar ? options.barPositions : options.consentPositions;

	// Bar layouts only know "top" and "bottom"; keep the vertical part when switching.
	const setLayout = ( value ) => {
		update( [ 'layout', 'consent_layout' ], value );
		const vertical = layout.consent_position.split( ' ' )[ 0 ];
		if ( value.startsWith( 'bar' ) ) {
			update(
				[ 'layout', 'consent_position' ],
				vertical === 'top' ? 'top' : 'bottom'
			);
		} else if (
			! options.consentPositions.includes( layout.consent_position )
		) {
			update( [ 'layout', 'consent_position' ], `${ vertical } center` );
		}
	};

	return (
		<div className="graphek-cc-appearance__sections">
			<section className="graphek-cc-appearance__section">
				<h2 className="graphek-cc-appearance__heading">
					{ __( 'Layout', 'graphek-cookie-consent' ) }
				</h2>
				<div className="graphek-cc-admin__fields">
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Banner layout',
							'graphek-cookie-consent'
						) }
						value={ layout.consent_layout }
						options={ toOptions(
							options.consentLayouts,
							consentLayoutLabels()
						) }
						onChange={ setLayout }
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Banner position',
							'graphek-cookie-consent'
						) }
						value={ layout.consent_position }
						options={ toOptions( positions, positionLabels() ) }
						onChange={ set( 'consent_position' ) }
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Settings dialog layout',
							'graphek-cookie-consent'
						) }
						value={ layout.preferences_layout }
						options={ toOptions(
							options.preferencesLayouts,
							preferencesLayoutLabels()
						) }
						onChange={ set( 'preferences_layout' ) }
					/>
					{ layout.preferences_layout !== 'box' && (
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Settings dialog position',
								'graphek-cookie-consent'
							) }
							value={ layout.preferences_position }
							options={ toOptions(
								options.preferencesPositions,
								positionLabels()
							) }
							onChange={ set( 'preferences_position' ) }
						/>
					) }
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Buttons with equal weight',
							'graphek-cookie-consent'
						) }
						help={ __(
							'"Accept all" and "Necessary only" look the same. Recommended by data protection authorities.',
							'graphek-cookie-consent'
						) }
						checked={ layout.equal_weight_buttons }
						onChange={ set( 'equal_weight_buttons' ) }
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Swap button order',
							'graphek-cookie-consent'
						) }
						checked={ layout.flip_buttons }
						onChange={ set( 'flip_buttons' ) }
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Show close button in the banner',
							'graphek-cookie-consent'
						) }
						help={ __(
							'Closing the banner counts as "Necessary only".',
							'graphek-cookie-consent'
						) }
						checked={ layout.show_close_icon }
						onChange={ set( 'show_close_icon' ) }
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Block the page until a choice is made',
							'graphek-cookie-consent'
						) }
						checked={ layout.disable_page_interaction }
						onChange={ set( 'disable_page_interaction' ) }
					/>
				</div>
			</section>

			<ColorSet
				title={ __( 'Colors', 'graphek-cookie-consent' ) }
				scheme="light"
				colors={ layout.colors.light }
				update={ update }
			/>

			{ /* The switch heads the dark colors, which only show while it is on. */ }
			<ColorSet
				title={ __( 'Colors in dark mode', 'graphek-cookie-consent' ) }
				scheme="dark"
				colors={ layout.colors.dark }
				update={ update }
				showColors={ layout.dark_mode }
			>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __( 'Dark mode', 'graphek-cookie-consent' ) }
					help={ __(
						'Uses the dark colors when the visitor’s system is set to dark mode.',
						'graphek-cookie-consent'
					) }
					checked={ layout.dark_mode }
					onChange={ set( 'dark_mode' ) }
				/>
			</ColorSet>

			<section className="graphek-cc-appearance__section">
				<h2 className="graphek-cc-appearance__heading">
					{ __( 'Style', 'graphek-cookie-consent' ) }
				</h2>
				<div className="graphek-cc-admin__fields">
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Corner radius',
							'graphek-cookie-consent'
						) }
						value={ layout.radius }
						options={ toOptions( options.radii, radiusLabels() ) }
						onChange={ set( 'radius' ) }
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Use the font of the site',
							'graphek-cookie-consent'
						) }
						help={ __(
							'Otherwise the banner uses the system font.',
							'graphek-cookie-consent'
						) }
						checked={ layout.inherit_font }
						onChange={ set( 'inherit_font' ) }
					/>
					<div>
						<Button
							variant="secondary"
							onClick={ () =>
								update(
									[ 'layout', 'colors' ],
									defaults.layout.colors
								)
							}
						>
							{ __( 'Reset colors', 'graphek-cookie-consent' ) }
						</Button>
					</div>
				</div>
			</section>
		</div>
	);
}
