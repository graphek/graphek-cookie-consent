/**
 * Readable labels of the Google Consent Mode types.
 */
import { __ } from '@wordpress/i18n';

/**
 * Returns the label of a consent type, or the type itself if it is unknown.
 *
 * @param {string} type Consent type, e.g. ad_storage.
 * @return {string} Label.
 */
export function consentTypeLabel( type ) {
	const labels = {
		ad_storage: __( 'Store advertising cookies', 'graphek-cookie-consent' ),
		ad_user_data: __(
			'Send user data to Google for advertising',
			'graphek-cookie-consent'
		),
		ad_personalization: __(
			'Personalized advertising (remarketing)',
			'graphek-cookie-consent'
		),
		analytics_storage: __(
			'Store analytics cookies',
			'graphek-cookie-consent'
		),
		functionality_storage: __(
			'Store data for website functions, e.g. language',
			'graphek-cookie-consent'
		),
		personalization_storage: __(
			'Store data for personalization, e.g. recommendations',
			'graphek-cookie-consent'
		),
		security_storage: __(
			'Store data for security, e.g. login and fraud prevention',
			'graphek-cookie-consent'
		),
	};

	return labels[ type ] ?? type;
}
