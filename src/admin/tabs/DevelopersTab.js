/**
 * Reference for developers: HTML attributes, JavaScript API and PHP filters.
 * Nothing on this tab is saved.
 */
import { speak } from '@wordpress/a11y';
import { Button } from '@wordpress/components';
import { useCopyToClipboard } from '@wordpress/compose';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import SectionCard from '../components/SectionCard';
import { languageDefaults, localized } from '../utils';

const HTML_EXAMPLE = `<!-- Runs once the category "analytics" is accepted -->
<script type="text/plain" data-category="analytics">
	console.log( 'Analytics accepted' );
</script>

<!-- External script, runs only with the service "youtube" -->
<script type="text/plain" data-category="marketing" data-service="youtube"
	data-src="https://example.com/player.js"></script>

<!-- Runs when the visitor withdraws "analytics" -->
<script type="text/plain" data-category="!analytics">
	console.log( 'Analytics withdrawn' );
</script>

<!-- Never blocked automatically -->
<script src="/my-script.js" data-graphek-cc-ignore></script>`;

const JS_EXAMPLE = `window.graphekCookieConsent = window.graphekCookieConsent || [];
window.graphekCookieConsent.push( ( consent ) => {
	// Category
	consent.onAccept( 'analytics', () => {
		// Load the analytics script.
	} );
	consent.onReject( 'analytics', () => {
		// Remove what was set up.
	} );

	// Single service
	consent.onAccept( { service: 'youtube' }, () => {} );

	// Google Consent Mode type
	consent.onAccept( { consentType: 'ad_storage' }, () => {} );

	// Every change of the choice
	consent.onChange( ( state ) => console.log( state ) );
} );`;

const STATE_EXAMPLE = `{
	decided: true,
	categories: [ 'necessary', 'analytics' ],
	services: [ 'google-analytics' ],
	consentTypes: { analytics_storage: 'granted', ad_storage: 'denied' }
}`;

const PHP_EXAMPLE = `add_filter( 'graphek_cc_settings', function ( array $settings ): array {
	// Multilingual fields are keyed by WordPress locale.
	$settings['categories'][] = array(
		'id'    => 'chat',
		'label' => array( 'de_DE' => 'Chat', 'en_US' => 'Chat' ),
	);
	$settings['services'][] = array(
		'id'       => 'chat',
		'enabled'  => true,
		'category' => 'chat',
		'name'     => 'Chat',
		'provider' => 'Example Ltd., Example Street 1, Example City',
		'hosts'    => array( 'chat.example.com' ),
	);

	return $settings;
} );`;

/**
 * Code block.
 *
 * @param {Object}  props          Props.
 * @param {string}  props.children Code.
 * @param {boolean} props.wrap     Wrap long lines (prose such as a prompt).
 */
function Code( { children, wrap = false } ) {
	return (
		<pre
			className={
				wrap
					? 'graphek-cc-admin__code graphek-cc-admin__code--wrap'
					: 'graphek-cc-admin__code'
			}
		>
			<code>{ children }</code>
		</pre>
	);
}

/**
 * Starting prompt for an AI agent with access to the site. Translated, so the agent
 * answers in the admin's language.
 *
 * @return {string} Prompt.
 */
const agentPrompt = () =>
	[
		/* translators: Prompt for an AI agent. Keep commands, IDs and "unblocked" unchanged. */
		__(
			'This WordPress site uses the plugin Graphek Cookie Consent. Before you change anything, read its guide: run "wp graphek-cc guide" (WP-CLI) or call the ability graphek-cookie-consent/get-guide.',
			'graphek-cookie-consent'
		),
		[
			/* translators: Step of a prompt for an AI agent. Keep commands, IDs and "unblocked" unchanged. */
			__(
				'1. Scan the home page and the most important pages ("wp graphek-cc scan /path/" or the ability scan-page) and list the external scripts and iframes that load without consent.',
				'graphek-cookie-consent'
			),
			/* translators: Step of a prompt for an AI agent. Keep commands, IDs and "unblocked" unchanged. */
			__(
				'2. Suggest a service for each, from a template if one fits ("wp graphek-cc templates" or the ability list-templates), and wait for my OK.',
				'graphek-cookie-consent'
			),
			/* translators: Step of a prompt for an AI agent. Keep commands, IDs and "unblocked" unchanged. */
			__(
				'3. Add the approved services and scan again. Suggest anything still listed under "unblocked" and wait for my OK again.',
				'graphek-cookie-consent'
			),
			/* translators: Step of a prompt for an AI agent. Keep commands, IDs and "unblocked" unchanged. */
			__(
				'4. At the end, ask all visitors for consent again, once ("wp graphek-cc bump-revision" or bump_revision: true in update-settings).',
				'graphek-cookie-consent'
			),
		].join( '\n' ),
		__(
			"Never pre-select optional categories and do not delete scripts from the site's code.",
			'graphek-cookie-consent'
		),
	].join( '\n\n' );

/**
 * How to work with AI agents, with a prompt to copy.
 */
function Agents() {
	const prompt = agentPrompt();
	const [ copied, setCopied ] = useState( false );
	const ref = useCopyToClipboard( prompt, () => {
		setCopied( true );
		speak( __( 'Prompt copied.', 'graphek-cookie-consent' ) );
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
		<SectionCard
			icon="format-chat"
			title={ __( 'Working with AI agents', 'graphek-cookie-consent' ) }
			bodyClassName=""
			isGroup={ false }
		>
			<p>
				{ __(
					'AI agents such as Claude Code, Codex or Cursor can set up the plugin for you: find scripts that load without consent, add services and check the result. They need access to the site through WP-CLI, or through the Abilities API of WordPress 6.9 or later (as MCP tools via the MCP Adapter plugin). The plugin brings a guide for agents and checks every change like the settings page does.',
					'graphek-cookie-consent'
				) }
			</p>
			<p>
				{ __(
					'Starting prompt for your agent:',
					'graphek-cookie-consent'
				) }
			</p>
			<Code wrap>{ prompt }</Code>
			<Button
				variant="secondary"
				ref={ ref }
				onBlur={ () => setCopied( false ) }
			>
				{ copied
					? __( 'Copied', 'graphek-cookie-consent' )
					: __( 'Copy prompt', 'graphek-cookie-consent' ) }
			</Button>
		</SectionCard>
	);
}

/**
 * List of names with descriptions.
 *
 * @param {Object}               props       Props.
 * @param {Array<Array<string>>} props.items Pairs of name and description.
 */
function Reference( { items } ) {
	return (
		<dl className="graphek-cc-admin__reference">
			{ items.map( ( [ name, description ] ) => (
				<div key={ name }>
					<dt>
						<code>{ name }</code>
					</dt>
					<dd>{ description }</dd>
				</div>
			) ) }
		</dl>
	);
}

export default function DevelopersTab( { settings, language } ) {
	const defaults = languageDefaults( language ).categories;

	return (
		<div className="graphek-cc-admin__developers">
			<Agents />

			<SectionCard
				icon="tag"
				title={ __( 'IDs of this site', 'graphek-cookie-consent' ) }
				bodyClassName=""
				isGroup={ false }
			>
				<p>
					{ __(
						'Shows the state of this page, including unsaved changes. Inactive services are left out.',
						'graphek-cookie-consent'
					) }
				</p>
				<table className="widefat striped">
					<thead>
						<tr>
							<th>
								{ __( 'Category', 'graphek-cookie-consent' ) }
							</th>
							<th>
								{ __( 'Services', 'graphek-cookie-consent' ) }
							</th>
						</tr>
					</thead>
					<tbody>
						{ settings.categories.map( ( category ) => (
							<tr key={ category.id }>
								<td>
									<code>{ category.id }</code>{ ' ' }
									{ localized(
										category.label,
										language,
										defaults[ category.id ]?.label
									) }
								</td>
								<td>
									{ settings.services
										.filter(
											( service ) =>
												service.enabled &&
												service.category === category.id
										)
										.map( ( service ) => (
											<span
												key={ service.id }
												className="graphek-cc-admin__id"
											>
												<code>{ service.id }</code>{ ' ' }
												{ service.name }
											</span>
										) ) }
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			</SectionCard>

			<SectionCard
				icon="editor-code"
				title={ __( 'Scripts in HTML', 'graphek-cookie-consent' ) }
				bodyClassName=""
				isGroup={ false }
			>
				<p>
					{ __(
						'Scripts with type="text/plain" and data-category wait for consent to that category; data-service additionally requires the service. A leading ! runs the script when the visitor withdraws consent, e.g. to clean up. This also works for scripts added to the page later.',
						'graphek-cookie-consent'
					) }
				</p>
				<Code>{ HTML_EXAMPLE }</Code>
			</SectionCard>

			<SectionCard
				icon="media-code"
				title={ __( 'JavaScript API', 'graphek-cookie-consent' ) }
				bodyClassName=""
				isGroup={ false }
			>
				<p>
					{ __(
						'Use the queue so your code works whether it runs before or after the banner script. Functions you push run once the API is ready, later ones right away.',
						'graphek-cookie-consent'
					) }
				</p>
				<Code>{ JS_EXAMPLE }</Code>
				<Reference
					items={ [
						[
							'onAccept( target, callback )',
							__(
								'Runs when the target is accepted: right away if it already is, and again each time it becomes accepted after a change.',
								'graphek-cookie-consent'
							),
						],
						[
							'onReject( target, callback )',
							__(
								'Runs when the visitor decides against the target, also when consent is withdrawn later. Before the first choice, neither runs.',
								'graphek-cookie-consent'
							),
						],
						[
							'onChange( callback )',
							__(
								'Runs right away and after every change of the choice.',
								'graphek-cookie-consent'
							),
						],
						[
							'isAccepted( target )',
							__(
								'Returns true or false for the current state.',
								'graphek-cookie-consent'
							),
						],
						[
							'getState()',
							__(
								'Returns the current state (see below).',
								'graphek-cookie-consent'
							),
						],
						[
							'showSettings()',
							__(
								'Opens the settings dialog.',
								'graphek-cookie-consent'
							),
						],
					] }
				/>
				<p>
					{ __(
						'A target is a category ID as a string, { service: "id" } or { consentType: "ad_storage" }. The on… functions pass the state to the callback and return a function that removes the listener.',
						'graphek-cookie-consent'
					) }
				</p>
				<Code>{ STATE_EXAMPLE }</Code>
				<p>
					{ __(
						'Consent types are only available while Google Consent Mode is on. Types granted by a strictly necessary category count as granted before the first choice.',
						'graphek-cookie-consent'
					) }
				</p>
				<Reference
					items={ [
						[
							'graphek-cc:ready',
							__(
								'Event on window once the API is ready; event.detail is the API.',
								'graphek-cookie-consent'
							),
						],
						[
							'graphek-cc:change',
							__(
								'Event on window after every change of the choice; event.detail is the state.',
								'graphek-cookie-consent'
							),
						],
						[
							'window.CookieConsent',
							__(
								'API of the bundled library vanilla-cookieconsent. It stays available, but may change with library updates; prefer the API above.',
								'graphek-cookie-consent'
							),
						],
					] }
				/>
			</SectionCard>

			<SectionCard
				icon="admin-links"
				title={ __(
					'Link to the settings dialog',
					'graphek-cookie-consent'
				) }
				bodyClassName=""
				isGroup={ false }
			>
				<Reference
					items={ [
						[
							'[graphek_cookie_settings]',
							__(
								'Shortcode that outputs a button.',
								'graphek-cookie-consent'
							),
						],
						[
							'href="#cookie-settings"',
							__(
								'Links ending in #cookie-settings open the dialog, e.g. in menus.',
								'graphek-cookie-consent'
							),
						],
						[
							'class="graphek-cc-settings-link"',
							__(
								'Any element with this class opens the dialog.',
								'graphek-cookie-consent'
							),
						],
					] }
				/>
			</SectionCard>

			<SectionCard
				icon="filter"
				title={ __( 'PHP filters', 'graphek-cookie-consent' ) }
				bodyClassName=""
				isGroup={ false }
			>
				<p>
					{ __(
						'Whether a visitor consented is only known in the browser, because pages may come from a page cache. The filters change what the plugin outputs.',
						'graphek-cookie-consent'
					) }
				</p>
				<Reference
					items={ [
						[
							'graphek_cc_settings',
							__(
								'Settings in effect, e.g. categories or services added in code. They are sanitized like saved settings, never stored and not shown on this page. Multilingual fields such as label and description are arrays keyed by WordPress locale; locales the site does not offer are dropped. Return the same result on every request, also in REST and cron requests, because the consent log is checked against it.',
								'graphek-cookie-consent'
							),
						],
						[
							'graphek_cc_enabled',
							__(
								'Whether the banner and the blocking run on the current request.',
								'graphek-cookie-consent'
							),
						],
						[
							'graphek_cc_config',
							__(
								'Configuration passed to the library.',
								'graphek-cookie-consent'
							),
						],
						[
							'graphek_cc_blocking_rules',
							__(
								'Rules for blocking scripts, iframes and external stylesheets.',
								'graphek-cookie-consent'
							),
						],
						[
							'graphek_cc_process_output',
							__(
								'Whether the page output is checked for scripts, iframes and stylesheets to block.',
								'graphek-cookie-consent'
							),
						],
						[
							'graphek_cc_service_templates',
							__(
								'Service templates offered on this page.',
								'graphek-cookie-consent'
							),
						],
						[
							'graphek_cc_languages',
							__(
								'Languages the texts are maintained in.',
								'graphek-cookie-consent'
							),
						],
						[
							'graphek_cc_consent_log_rate_limit',
							__(
								'Consent log requests per client in ten minutes; 0 disables the limit.',
								'graphek-cookie-consent'
							),
						],
						[
							'graphek_cc_consent_log_client_address',
							__(
								'Client address for the rate limit, e.g. behind a reverse proxy.',
								'graphek-cookie-consent'
							),
						],
					] }
				/>
				<Code>{ PHP_EXAMPLE }</Code>
			</SectionCard>
		</div>
	);
}
