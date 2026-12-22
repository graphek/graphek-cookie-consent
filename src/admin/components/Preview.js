/**
 * Live preview of the consent box with the unsaved settings.
 *
 * A frame runs the real CookieConsent library (build/preview.js) with the configuration
 * and CSS that the preview route builds from the current settings, i.e. the same code as
 * on the site. The frame is rendered at a fixed device size and scaled to fit.
 */
import apiFetch from '@wordpress/api-fetch';
import { Button, Notice, SelectControl } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { adminData } from '../utils';

const DEVICES = {
	desktop: { width: 1280, height: 800 },
	mobile: { width: 390, height: 780 },
};

// No sun and moon among the Dashicons and WordPress icons.
const SUN = (
	<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true">
		<circle cx="12" cy="12" r="4" fill="currentColor" />
		<path
			d="M12 2.5v3M12 18.5v3M2.5 12h3M18.5 12h3M5.3 5.3l2.1 2.1M16.6 16.6l2.1 2.1M5.3 18.7l2.1-2.1M16.6 7.4l2.1-2.1"
			stroke="currentColor"
			strokeWidth="1.5"
			strokeLinecap="round"
		/>
	</svg>
);

const MOON = (
	<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true">
		<path
			d="M19.5 14.6A7.5 7.5 0 0 1 9.4 4.5a7.5 7.5 0 1 0 10.1 10.1Z"
			fill="currentColor"
		/>
	</svg>
);

/**
 * Group of toggle buttons of which one is pressed, styled like WordPress' toggle group
 * control (which is still experimental in WordPress 6.6). Options with an icon show only
 * the icon; the label is their accessible name and tooltip.
 *
 * @param {Object}                  props          Props.
 * @param {string}                  props.label    Accessible name of the group.
 * @param {string}                  props.value    Pressed value.
 * @param {(value: string) => void} props.onChange Receives the new value.
 * @param {Array}                   props.options  Options with value, label, icon and
 *                                                 withText (icon and label).
 */
function Segmented( { label, value, onChange, options } ) {
	return (
		<div
			className="graphek-cc-preview__segmented"
			role="group"
			aria-label={ label }
		>
			{ options.map( ( option ) => (
				<Button
					key={ option.value }
					size="compact"
					icon={ option.icon }
					// Icon only: the label names the button and shows as tooltip.
					label={
						option.icon && ! option.withText
							? option.label
							: undefined
					}
					isPressed={ value === option.value }
					onClick={ () => onChange( option.value ) }
				>
					{ option.icon && ! option.withText ? null : option.label }
				</Button>
			) ) }
		</div>
	);
}

/**
 * Escapes a value for an HTML attribute.
 *
 * @param {string} value Value.
 * @return {string} Escaped value.
 */
const escapeAttribute = ( value ) =>
	String( value ).replace(
		/[&"<>]/g,
		( char ) =>
			( { '&': '&amp;', '"': '&quot;', '<': '&lt;', '>': '&gt;' } )[
				char
			]
	);

/**
 * Document of the preview frame: a stand-in page, the library CSS, a style element for the
 * theme CSS and the preview script.
 *
 * @param {Object} assets URLs of build/preview.js and build/preview.css.
 * @param {string} lang   Locale of the previewed texts (de_DE).
 * @return {string} HTML.
 */
function frameDocument( assets, lang ) {
	const lines = '<div class="graphek-cc-preview-page__line"></div>'.repeat(
		6
	);

	return `<!doctype html><html lang="${ escapeAttribute(
		lang.replaceAll( '_', '-' )
	) }"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><link rel="stylesheet" href="${ escapeAttribute(
		assets.style
	) }"><style id="graphek-cc-preview-theme"></style></head><body><div class="graphek-cc-preview-page" aria-hidden="true"><div class="graphek-cc-preview-page__bar"></div><div class="graphek-cc-preview-page__block"></div>${ lines }</div><script src="${ escapeAttribute(
		assets.script
	) }"></script></body></html>`;
}

export default function Preview( { settings, language, setLanguage } ) {
	const assets = adminData().preview;
	const container = useRef( null );
	const frame = useRef( null );
	const [ view, setView ] = useState( 'consent' );
	const [ device, setDevice ] = useState( 'desktop' );
	const [ chosenScheme, setScheme ] = useState( 'light' );
	// Without dark mode the site always shows the light colors.
	const scheme = settings.layout.dark_mode ? chosenScheme : 'light';
	const [ width, setWidth ] = useState( 0 );
	const [ ready, setReady ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ replay, setReplay ] = useState( 0 );

	// Scales the frame to the available width.
	useEffect( () => {
		const element = container.current;

		if ( ! element ) {
			return undefined;
		}

		const observer = new window.ResizeObserver( ( [ entry ] ) =>
			setWidth( entry.contentRect.width )
		);
		observer.observe( element );

		return () => observer.disconnect();
	}, [] );

	// Renders the current settings; waits briefly while values change (e.g. color picker).
	useEffect( () => {
		if ( ! ready || ! assets ) {
			return undefined;
		}

		let active = true;
		const timer = setTimeout( () => {
			apiFetch( {
				path: assets.path,
				method: 'POST',
				data: { settings, language, scheme },
			} )
				.then( ( payload ) => {
					const render =
						frame.current?.contentWindow?.graphekCcPreview;

					if ( active && render ) {
						setError( null );
						render( { ...payload, view } );
					}
				} )
				.catch(
					( loadError ) => active && setError( loadError.message )
				);
		}, 250 );

		return () => {
			active = false;
			clearTimeout( timer );
		};
	}, [ assets, ready, settings, language, scheme, view, replay ] );

	if ( ! assets ) {
		return (
			<Notice status="warning" isDismissible={ false }>
				{ __(
					'The preview is not built. Run npm run build.',
					'graphek-cookie-consent'
				) }
			</Notice>
		);
	}

	const size = DEVICES[ device ];
	const scale = width ? Math.min( 1, width / size.width ) : 0;

	return (
		<div className="graphek-cc-preview">
			<div className="graphek-cc-preview__toolbar">
				<Segmented
					label={ __( 'View', 'graphek-cookie-consent' ) }
					value={ view }
					onChange={ setView }
					options={ [
						{
							value: 'consent',
							label: __( 'Banner', 'graphek-cookie-consent' ),
						},
						{
							value: 'preferences',
							label: __(
								'Settings dialog',
								'graphek-cookie-consent'
							),
						},
					] }
				/>
				<Segmented
					label={ __( 'Screen size', 'graphek-cookie-consent' ) }
					value={ device }
					onChange={ setDevice }
					options={ [
						{
							value: 'desktop',
							label: __( 'Desktop', 'graphek-cookie-consent' ),
							icon: 'desktop',
						},
						{
							value: 'mobile',
							label: __( 'Mobile', 'graphek-cookie-consent' ),
							icon: 'smartphone',
						},
					] }
				/>
				{ settings.layout.dark_mode && (
					<Segmented
						label={ __( 'Color scheme', 'graphek-cookie-consent' ) }
						value={ scheme }
						onChange={ setScheme }
						options={ [
							{
								value: 'light',
								label: __( 'Light', 'graphek-cookie-consent' ),
								icon: SUN,
								withText: true,
							},
							{
								value: 'dark',
								label: __( 'Dark', 'graphek-cookie-consent' ),
								icon: MOON,
								withText: true,
							},
						] }
					/>
				) }
				{ adminData().languages.length > 1 && (
					<SelectControl
						size="compact"
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						className="graphek-cc-preview__language"
						label={ __( 'Language', 'graphek-cookie-consent' ) }
						hideLabelFromVision
						value={ language }
						options={ adminData().languages.map( ( item ) => ( {
							value: item.locale,
							label: item.label,
						} ) ) }
						onChange={ setLanguage }
					/>
				) }
				<Button
					size="compact"
					variant="tertiary"
					icon="update"
					onClick={ () => setReplay( ( count ) => count + 1 ) }
				>
					{ __( 'Show again', 'graphek-cookie-consent' ) }
				</Button>
			</div>

			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }

			<div
				ref={ container }
				className="graphek-cc-preview__stage"
				style={ { height: size.height * scale } }
			>
				<iframe
					ref={ frame }
					title={ __(
						'Preview of the consent banner',
						'graphek-cookie-consent'
					) }
					srcDoc={ frameDocument( assets, language ) }
					onLoad={ () => setReady( true ) }
					style={ {
						width: size.width,
						height: size.height,
						transform: `scale(${ scale })`,
					} }
				/>
			</div>
		</div>
	);
}
