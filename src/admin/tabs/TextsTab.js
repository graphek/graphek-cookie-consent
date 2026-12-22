/**
 * Banner and dialog texts per language.
 */
import { TextareaControl, TextControl } from '@wordpress/components';
import { __, _x } from '@wordpress/i18n';

import LanguageSelect from '../components/LanguageSelect';
import SectionCard from '../components/SectionCard';
import { adminData, languageDefaults, localized } from '../utils';

/**
 * Groups of fields, each in its own card. Labels leave out the group name.
 */
const GROUPS = [
	{
		id: 'banner',
		icon: 'megaphone',
		title: __( 'Banner', 'graphek-cookie-consent' ),
		description: __(
			'The first notice visitors see, with its buttons and links.',
			'graphek-cookie-consent'
		),
		fields: [
			{
				key: 'consent_title',
				label: __( 'Banner title', 'graphek-cookie-consent' ),
			},
			{
				key: 'consent_description',
				label: __( 'Banner text', 'graphek-cookie-consent' ),
				multiline: true,
			},
			{
				key: 'accept_all',
				label: __( 'Button: accept all', 'graphek-cookie-consent' ),
				help: __(
					'Also used in the settings dialog.',
					'graphek-cookie-consent'
				),
			},
			{
				key: 'accept_necessary',
				label: __( 'Button: necessary only', 'graphek-cookie-consent' ),
				help: __(
					'Also used in the settings dialog.',
					'graphek-cookie-consent'
				),
			},
			{
				key: 'show_preferences',
				label: __( 'Button: open settings', 'graphek-cookie-consent' ),
				help: __(
					'Also used on the notice of forms with reCAPTCHA.',
					'graphek-cookie-consent'
				),
			},
			{
				key: 'privacy_label',
				label: __(
					'Link text: privacy policy',
					'graphek-cookie-consent'
				),
			},
			{
				key: 'imprint_label',
				label: __(
					'Link text: legal notice',
					'graphek-cookie-consent'
				),
			},
		],
	},
	{
		id: 'preferences',
		icon: 'admin-settings',
		title: __( 'Settings dialog', 'graphek-cookie-consent' ),
		description: __(
			'Where visitors choose categories and services, and find their consent ID.',
			'graphek-cookie-consent'
		),
		fields: [
			{
				key: 'preferences_title',
				label: _x(
					'Title',
					'text field of the settings dialog',
					'graphek-cookie-consent'
				),
			},
			{
				key: 'preferences_description',
				label: _x(
					'Introduction',
					'text field of the settings dialog',
					'graphek-cookie-consent'
				),
				multiline: true,
			},
			{
				key: 'save_preferences',
				label: __( 'Button: save selection', 'graphek-cookie-consent' ),
			},
			{
				key: 'close_label',
				label: __( 'Label: close', 'graphek-cookie-consent' ),
				help: __(
					'Also used for the close icon of the banner and of video lightboxes.',
					'graphek-cookie-consent'
				),
			},
			{
				key: 'service_counter',
				label: __(
					'Service counter (singular|plural)',
					'graphek-cookie-consent'
				),
			},
			{
				key: 'consent_id_title',
				label: __(
					'Title of the consent ID section',
					'graphek-cookie-consent'
				),
			},
			{
				key: 'consent_id_description',
				label: __(
					'Consent ID text ({consent_id} is replaced)',
					'graphek-cookie-consent'
				),
				multiline: true,
			},
		],
	},
	{
		id: 'tables',
		icon: 'editor-table',
		title: __( 'Cookie tables', 'graphek-cookie-consent' ),
		description: __(
			'Tables of the services in the settings dialog and in the [graphek_cookie_list] shortcode, including the row of the consent cookie.',
			'graphek-cookie-consent'
		),
		fields: [
			{
				key: 'table_service',
				label: __( 'Table heading: service', 'graphek-cookie-consent' ),
			},
			{
				key: 'table_purpose',
				label: __( 'Table heading: purpose', 'graphek-cookie-consent' ),
			},
			{
				key: 'table_cookies',
				label: __( 'Table heading: cookies', 'graphek-cookie-consent' ),
			},
			{
				key: 'provider_privacy',
				label: __(
					'Link text: privacy policy of the provider',
					'graphek-cookie-consent'
				),
				help: __(
					'Also used on blocked content and on forms with reCAPTCHA.',
					'graphek-cookie-consent'
				),
			},
			{
				key: 'transfer_label',
				label: __(
					'Label: third-country transfer',
					'graphek-cookie-consent'
				),
			},
			{
				key: 'own_cookie_service',
				label: __(
					'Consent cookie: name in the cookie table',
					'graphek-cookie-consent'
				),
			},
			{
				key: 'own_cookie_purpose',
				label: __(
					'Consent cookie: purpose',
					'graphek-cookie-consent'
				),
				multiline: true,
			},
			{
				key: 'own_cookie_duration',
				label: __(
					'Consent cookie: lifetime (singular|plural, {days} = number of days)',
					'graphek-cookie-consent'
				),
			},
		],
	},
	{
		id: 'embeds',
		icon: 'format-video',
		title: __( 'Blocked content', 'graphek-cookie-consent' ),
		description: __(
			'Placeholder shown instead of videos, maps and other embedded content until the visitor allows the service. Colors and corners come from “Preview and appearance”.',
			'graphek-cookie-consent'
		),
		fields: [
			{
				key: 'embed_notice',
				label: __(
					'Notice ({service} = name of the service)',
					'graphek-cookie-consent'
				),
				multiline: true,
			},
			{
				key: 'embed_load',
				label: __(
					'Button that loads the content once',
					'graphek-cookie-consent'
				),
			},
			{
				key: 'embed_always',
				label: __(
					'Button that allows the service',
					'graphek-cookie-consent'
				),
			},
		],
	},
	{
		id: 'recaptcha',
		icon: 'feedback',
		title: __( 'Forms with reCAPTCHA', 'graphek-cookie-consent' ),
		description: __(
			'Notice on forms that can only be sent once reCAPTCHA is allowed.',
			'graphek-cookie-consent'
		),
		fields: [
			{
				key: 'recaptcha_notice',
				label: __(
					'Notice ({service} = name of the service)',
					'graphek-cookie-consent'
				),
				multiline: true,
			},
			{
				key: 'recaptcha_allow',
				label: __(
					'Button that allows the service',
					'graphek-cookie-consent'
				),
			},
		],
	},
];

export default function TextsTab( {
	settings,
	update,
	language,
	setLanguage,
} ) {
	const defaults = languageDefaults( language ).texts;
	const isMultilingual = adminData().languages.length > 1;

	return (
		<div className="graphek-cc-admin__stack">
			<SectionCard
				icon="translation"
				title={ __(
					'Language and default texts',
					'graphek-cookie-consent'
				) }
				description={ [
					__(
						'Each field shows the text the plugin brings for this language. Only texts you change are saved; clear a field to use the plugin’s text again. Long texts allow links and <strong>/<em>.',
						'graphek-cookie-consent'
					),
					// Without a multilingual plugin there is no select to look for.
					isMultilingual
						? __(
								'Each language has its own texts; choose the language below.',
								'graphek-cookie-consent'
							)
						: __(
								'Once WPML, Polylang, TranslatePress or Weglot offers more than one language, a language select appears here and each language gets its own texts.',
								'graphek-cookie-consent'
							),
				].join( ' ' ) }
				isGroup={ false }
			>
				<LanguageSelect value={ language } onChange={ setLanguage } />
			</SectionCard>
			{ GROUPS.map( ( group ) => (
				<SectionCard
					key={ group.id }
					icon={ group.icon }
					title={ group.title }
					description={ group.description }
				>
					{ group.fields.map( ( field ) => {
						const Control = field.multiline
							? TextareaControl
							: TextControl;

						return (
							<Control
								key={ `${ language }-${ field.key }` }
								__next40pxDefaultSize={ ! field.multiline }
								__nextHasNoMarginBottom
								label={ field.label }
								help={ field.help }
								placeholder={ defaults[ field.key ] }
								value={ localized(
									settings.texts?.[ language ],
									field.key,
									defaults[ field.key ]
								) }
								onChange={ ( value ) =>
									update(
										[ 'texts', language, field.key ],
										value
									)
								}
							/>
						);
					} ) }
				</SectionCard>
			) ) }
		</div>
	);
}
