/**
 * Box in the sidebar with the plugin's shortcodes, ready to copy.
 */
import { speak } from '@wordpress/a11y';
import { Button } from '@wordpress/components';
import { useCopyToClipboard } from '@wordpress/compose';
import { useEffect, useId, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { check, copy } from '@wordpress/icons';

import SectionCard from './SectionCard';

/**
 * One shortcode with description and copy button.
 *
 * @param {Object} props             Props.
 * @param {string} props.code        Shortcode.
 * @param {string} props.description What it outputs.
 * @param {string} props.options     Optional attributes.
 */
function Shortcode( { code, description, options } ) {
	const [ copied, setCopied ] = useState( false );
	const ref = useCopyToClipboard( code, () => {
		setCopied( true );
		speak( __( 'Shortcode copied.', 'graphek-cookie-consent' ) );
	} );

	// Also without blur: Safari does not focus buttons on click.
	useEffect( () => {
		if ( ! copied ) {
			return;
		}
		const timer = setTimeout( () => setCopied( false ), 3000 );

		return () => clearTimeout( timer );
	}, [ copied ] );

	return (
		<li className="graphek-cc-shortcodes__item">
			<div className="graphek-cc-shortcodes__code">
				<code>{ code }</code>
				<Button
					size="small"
					ref={ ref }
					icon={ copied ? check : copy }
					// Name and tooltip; the check mark shows the copy, speak() announces it.
					label={ sprintf(
						/* translators: %s: shortcode, e.g. [graphek_cookie_list]. */
						__( 'Copy %s', 'graphek-cookie-consent' ),
						code
					) }
					onBlur={ () => setCopied( false ) }
				/>
			</div>
			<p>{ description }</p>
			<p className="graphek-cc-shortcodes__options">{ options }</p>
		</li>
	);
}

export default function ShortcodeBox() {
	const titleId = useId();

	// A region of its own inside the sidebar, which is named after the save box.
	return (
		<SectionCard
			as="section"
			icon="shortcode"
			title={ __( 'Shortcodes', 'graphek-cookie-consent' ) }
			className="graphek-cc-shortcodes"
			bodyClassName=""
			isGroup={ false }
			aria-labelledby={ titleId }
			titleId={ titleId }
		>
			<ul>
				<Shortcode
					code="[graphek_cookie_list]"
					description={ __(
						'Tables of all services and cookies with a button to the cookie settings, e.g. for the privacy policy.',
						'graphek-cookie-consent'
					) }
					options={ sprintf(
						/* translators: %s: list of shortcode attributes. */
						__( 'Options: %s', 'graphek-cookie-consent' ),
						'category="analytics,marketing", heading="h2", settings="no"'
					) }
				/>
				<Shortcode
					code="[graphek_cookie_settings]"
					description={ __(
						'Button that reopens the cookie settings, e.g. in the footer.',
						'graphek-cookie-consent'
					) }
					options={ sprintf(
						/* translators: %s: list of shortcode attributes. */
						__( 'Options: %s', 'graphek-cookie-consent' ),
						'label="…", class="…"'
					) }
				/>
			</ul>
		</SectionCard>
	);
}
