/**
 * General settings.
 */
import {
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import {
	ConsentModeSelect,
	ConsentTypesTable,
} from '../components/ConsentMode';
import LegacyCookie from '../components/LegacyCookie';
import PageSelect from '../components/PageSelect';
import SectionCard from '../components/SectionCard';
import { usesGoogleTags } from '../utils';

export default function GeneralTab( { settings, update } ) {
	const { general } = settings;

	const set = ( key ) => ( value ) => update( [ 'general', key ], value );

	return (
		<div className="graphek-cc-admin__stack">
			<SectionCard
				icon="megaphone"
				title={ __( 'Banner', 'graphek-cookie-consent' ) }
				description={ __(
					'Whether visitors are asked, which pages the banner links to and how visitors reopen their settings.',
					'graphek-cookie-consent'
				) }
			>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __(
						'Show consent banner',
						'graphek-cookie-consent'
					) }
					help={ __(
						'When disabled, the banner and the consent API are not loaded.',
						'graphek-cookie-consent'
					) }
					checked={ general.enabled }
					onChange={ set( 'enabled' ) }
				/>
				<PageSelect
					label={ __(
						'Privacy policy page',
						'graphek-cookie-consent'
					) }
					help={ __(
						'If empty, the privacy policy page from Settings → Privacy is used.',
						'graphek-cookie-consent'
					) }
					value={ general.privacy_page_id }
					onChange={ set( 'privacy_page_id' ) }
				/>
				<PageSelect
					label={ __(
						'Legal notice page',
						'graphek-cookie-consent'
					) }
					value={ general.imprint_page_id }
					onChange={ set( 'imprint_page_id' ) }
				/>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __(
						'Floating button for the cookie settings',
						'graphek-cookie-consent'
					) }
					help={ __(
						'After their choice, visitors can reopen the settings from a small button at the bottom of every page. Alternatively, link to the settings in the footer or menu (#cookie-settings).',
						'graphek-cookie-consent'
					) }
					checked={ general.floating_button }
					onChange={ set( 'floating_button' ) }
				/>
				{ general.floating_button && (
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Position of the button',
							'graphek-cookie-consent'
						) }
						value={ general.floating_position }
						options={ [
							{
								value: 'left',
								label: __(
									'Bottom left',
									'graphek-cookie-consent'
								),
							},
							{
								value: 'right',
								label: __(
									'Bottom right',
									'graphek-cookie-consent'
								),
							},
						] }
						onChange={ set( 'floating_position' ) }
					/>
				) }
			</SectionCard>

			<SectionCard
				icon="clock"
				title={ __( 'Stored choice', 'graphek-cookie-consent' ) }
				description={ __(
					'Where the visitor’s choice is stored and when the banner asks again.',
					'graphek-cookie-consent'
				) }
			>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Cookie name', 'graphek-cookie-consent' ) }
					help={ __(
						'Letters, digits, hyphen and underscore. Changing it asks every visitor again.',
						'graphek-cookie-consent'
					) }
					value={ general.cookie_name }
					onChange={ set( 'cookie_name' ) }
				/>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="number"
					min={ 1 }
					max={ 730 }
					label={ __(
						'Consent lifetime (days)',
						'graphek-cookie-consent'
					) }
					help={ __(
						'Between 1 and 730. Empty or invalid values use the default of 182 days.',
						'graphek-cookie-consent'
					) }
					value={ String( general.cookie_expires_days ) }
					onChange={ ( value ) =>
						// Keep the raw input while typing; the server validates the range.
						update(
							[ 'general', 'cookie_expires_days' ],
							value === '' ? '' : Number( value )
						)
					}
				/>
				<LegacyCookie settings={ settings } update={ update } />
			</SectionCard>

			<SectionCard
				icon="shield"
				title={ __( 'Before consent', 'graphek-cookie-consent' ) }
				description={ __(
					'What is held back until the visitor decides.',
					'graphek-cookie-consent'
				) }
			>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __(
						'Block known scripts automatically',
						'graphek-cookie-consent'
					) }
					help={ __(
						'Scripts of configured services are held back until visitors consent. Scripts you mark yourself with type="text/plain" and data-category always work.',
						'graphek-cookie-consent'
					) }
					checked={ general.auto_block }
					onChange={ set( 'auto_block' ) }
				/>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __(
						'Respect Global Privacy Control',
						'graphek-cookie-consent'
					) }
					help={ __(
						'For visitors whose browser sends the GPC signal, the banner is not shown automatically and optional categories stay disabled until they choose otherwise.',
						'graphek-cookie-consent'
					) }
					checked={ general.respect_gpc }
					onChange={ set( 'respect_gpc' ) }
				/>
			</SectionCard>

			<SectionCard
				icon="google"
				title={ __( 'Google tags', 'graphek-cookie-consent' ) }
				description={ __(
					'How Google Analytics, Google Tag Manager and Google Ads learn the visitor’s choice.',
					'graphek-cookie-consent'
				) }
			>
				{ /* Only relevant with Google tags; the setting keeps working regardless. */ }
				{ usesGoogleTags( settings ) ? (
					<>
						<ConsentModeSelect
							label={ __(
								'Google Consent Mode',
								'graphek-cookie-consent'
							) }
							help={ __(
								'Passes the consent choice to Google tags (Google Analytics, Tag Manager, Google Ads). Below, choose which category grants which consent type.',
								'graphek-cookie-consent'
							) }
							value={ general.consent_mode }
							onChange={ set( 'consent_mode' ) }
						/>
						{ general.consent_mode !== 'off' && (
							<>
								<ToggleControl
									__nextHasNoMarginBottom
									label={ __(
										'Redact ad click IDs without consent',
										'graphek-cookie-consent'
									) }
									help={ __(
										'Google option ads_data_redaction: while advertising storage is denied, ad click IDs are removed from requests to Google.',
										'graphek-cookie-consent'
									) }
									checked={ general.ads_data_redaction }
									onChange={ set( 'ads_data_redaction' ) }
								/>
								<ToggleControl
									__nextHasNoMarginBottom
									label={ __(
										'Pass ad click information through URLs',
										'graphek-cookie-consent'
									) }
									help={ __(
										'Google option url_passthrough: while storage is denied, ad click information is added to internal links, so conversions can be attributed without cookies.',
										'graphek-cookie-consent'
									) }
									checked={ general.url_passthrough }
									onChange={ set( 'url_passthrough' ) }
								/>
								<ConsentTypesTable
									settings={ settings }
									update={ update }
								/>
							</>
						) }
					</>
				) : (
					<p className="description">
						{ __(
							'Google Consent Mode settings appear once you add Google Analytics, Google Tag Manager or Google Ads as a service.',
							'graphek-cookie-consent'
						) }
					</p>
				) }
			</SectionCard>

			<SectionCard
				icon="database"
				title={ __( 'Data', 'graphek-cookie-consent' ) }
				description={ __(
					'What happens to the settings and the consent log when you delete the plugin.',
					'graphek-cookie-consent'
				) }
			>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __(
						'Delete all data together with the plugin',
						'graphek-cookie-consent'
					) }
					help={
						general.delete_data
							? __(
									'Deleting the plugin also deletes the settings and all stored consents for good. Export the consent log first if you still need the proof.',
									'graphek-cookie-consent'
								)
							: __(
									'The settings and the stored consents stay in the database. Without the plugin, old consents are no longer deleted automatically.',
									'graphek-cookie-consent'
								)
					}
					checked={ general.delete_data }
					onChange={ set( 'delete_data' ) }
				/>
			</SectionCard>
		</div>
	);
}
