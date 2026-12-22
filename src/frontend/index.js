/**
 * Frontend entry: starts the consent banner with the configuration rendered by PHP.
 */
import * as CookieConsent from 'vanilla-cookieconsent';
import 'vanilla-cookieconsent/dist/cookieconsent.css';

import './frontend.scss';
import { prepareCookiePatterns } from './cookie-patterns';
import { observeLateScripts } from './late-scripts';
import { manageEmbeds } from './embeds';
import { manageElementor } from './elementor';
import { manageConsentMode } from './consent-mode';
import { manageConsentLog } from './consent-log';
import { exposeApi } from './api';
import { manageForms } from './forms';
import { manageStyles } from './styles';
import { manageFloatingButton } from './floating-button';
import { manageWithdrawal } from './withdrawal';

/**
 * Elements that open the settings dialog.
 *
 * The library only binds [data-cc] elements that exist when run() is called. A delegated
 * listener also covers content added later (sliders, popups, AJAX) and the conventions used
 * in existing themes: the class "cookie_settings" and links to "#cookie-settings". The links
 * of CCM19 keep working after switching from it, so footers need no changes. Keep in sync
 * with Scanner::opens_settings().
 */
const OPEN_SETTINGS_SELECTOR = [
	'[data-cc="show-preferencesModal"]',
	'.cookie_settings',
	'.graphek-cc-settings-link',
	'a[href$="#cookie-settings"]',
	'a[href$="#CCM.openWidget"]',
	'a[href$="#ccm19-cookie-einstellungen"]',
].join( ',' );

/**
 * Whether the click hit a different control inside a trigger used as a wrapper.
 *
 * Page builders put CSS classes on the widget wrapper (e.g. Elementor: div.cookie_settings
 * around a.elementor-button). A wrapper with a single control is treated as the trigger; in a
 * wrapper with several controls, clicks on the other links and buttons keep their behaviour.
 *
 * @param {unknown} target  Click target.
 * @param {Element} trigger Matched trigger element.
 * @return {boolean} True if the click belongs to another control.
 */
function isOtherControl( target, trigger ) {
	const control = target.closest( 'a, button' );

	if ( ! control || control === trigger || ! trigger.contains( control ) ) {
		return false;
	}

	return trigger.querySelectorAll( 'a, button' ).length > 1;
}

const data = window.graphekCookieConsentData;

if ( data && data.config ) {
	// Expose the API under the same global name as the UMD build, so existing theme code
	// (e.g. CookieConsent.acceptedCategory()) keeps working when the plugin replaces it.
	window.CookieConsent = CookieConsent;

	document.addEventListener(
		'click',
		( event ) => {
			const trigger =
				event.target instanceof window.Element &&
				event.target.closest( OPEN_SETTINGS_SELECTOR );

			if ( ! trigger || isOtherControl( event.target, trigger ) ) {
				return;
			}

			event.preventDefault();
			// Stop the library's own listener on [data-cc] elements from opening it twice.
			event.stopImmediatePropagation();
			CookieConsent.showPreferences();
		},
		// Capture phase: runs before handlers bound directly to the element.
		true
	);

	// Listens for consent events before run(), which fires cc:onConsent for stored consent.
	const embeds = manageEmbeds( CookieConsent, data.embeds );
	const elementor = manageElementor( embeds, data.embeds );
	const forms = manageForms( CookieConsent, embeds, data.embeds );
	const styles = manageStyles( embeds );

	manageConsentMode( CookieConsent, data.consentMode );
	// Before run(), so scripts released by run() can already use the API; listeners and
	// queued code are served in start(), after run() has read the stored choice.
	const publicApi = exposeApi( CookieConsent, data.config, data.consentMode );
	manageConsentLog( CookieConsent, data.consentLog );
	const withdrawal = manageWithdrawal(
		CookieConsent,
		prepareCookiePatterns( data.config ),
		data.withdrawal
	);

	// finally(): placeholders are needed even if run() fails; its error stays visible.
	CookieConsent.run( data.config ).finally( () => {
		embeds.start();
		elementor.start();
		forms.start();
		styles.start();
		publicApi.start();
		withdrawal.start();
		manageFloatingButton( CookieConsent, data.floating );
	} );
	observeLateScripts( CookieConsent );
}
