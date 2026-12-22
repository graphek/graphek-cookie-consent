/**
 * Switches the language whose texts are edited. Hidden when the site has one language.
 */
import { SelectControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { adminData } from '../utils';

export default function LanguageSelect( { value, onChange } ) {
	const { languages } = adminData();

	if ( languages.length < 2 ) {
		return null;
	}

	return (
		<SelectControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			className="graphek-cc-admin__language"
			label={ __( 'Language', 'graphek-cookie-consent' ) }
			help={ __(
				'Languages of the site, taken from WPML, Polylang, TranslatePress or Weglot.',
				'graphek-cookie-consent'
			) }
			value={ value }
			options={ languages.map( ( language ) => ( {
				value: language.locale,
				label: language.label,
			} ) ) }
			onChange={ onChange }
		/>
	);
}
