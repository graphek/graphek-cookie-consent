/**
 * Notice on forms protected by Google reCAPTCHA while the reCAPTCHA service is blocked.
 *
 * Without consent the reCAPTCHA script does not load, so such forms cannot be sent (the
 * server rejects them without a token). The notice explains this and offers to allow the
 * service; submitting is held back until then, instead of failing on the server.
 *
 * Verified integrations:
 * - Elementor Pro forms (div.elementor-g-recaptcha): its script waits for window.grecaptcha
 *   and renders the field as soon as the released API has loaded.
 * - Contact Form 7 (hidden field _wpcf7_recaptcha_response): its reCAPTCHA script
 *   (modules/recaptcha/index.js) calls grecaptcha.ready() once on DOMContentLoaded. The
 *   blocked API is released later and loads asynchronously, also on page views with
 *   consent, so grecaptcha would be undefined at that point. installQueue() provides the
 *   grecaptcha.ready() queue Google documents for asynchronous loading
 *   (https://developers.google.com/recaptcha/docs/loading); the API runs the queued
 *   callbacks once it has loaded. CF7 also calls grecaptcha.execute() directly (on every
 *   change event and in wpcf7.submit), so the queue provides execute() as well.
 * - Other forms with the standard div.g-recaptcha, rendered by the API on load.
 */

import { isWebUrl } from './embeds';

const INTEGRATIONS = [
	'.elementor-g-recaptcha',
	'input[name="_wpcf7_recaptcha_response"]',
	'.g-recaptcha',
];

const BLOCKED_API = 'script[type="text/plain"][data-src*="/recaptcha/api.js"]';

const NOTICE_CLASS = 'graphek-cc-form-notice';

/**
 * Defines grecaptcha.ready() and execute() before the blocked API has loaded.
 *
 * Only on pages with a blocked reCAPTCHA script, and only while grecaptcha is undefined.
 * ready() follows Google's documented snippet. execute() waits for the API through that
 * queue and then calls the real execute(), which the API defines when it loads. The
 * object has no render(), so scripts that wait for render() (Elementor Pro) keep waiting
 * for the real API.
 */
function installQueue() {
	if (
		typeof window.grecaptcha !== 'undefined' ||
		! document.querySelector( BLOCKED_API )
	) {
		return;
	}

	const enqueue = ( callback ) => {
		const config = ( window.___grecaptcha_cfg ||= {} );

		( config.fns ||= [] ).push( callback );
	};

	// Compared by reference: the API may define its functions on this object or replace it.
	const ready = ( callback ) => {
		if ( window.grecaptcha.execute === execute ) {
			enqueue( callback );
		} else {
			callback();
		}
	};

	// Every call gets its own token, as with the loaded API (v3 tokens are valid once).
	function execute( ...args ) {
		return new Promise( ( resolve, reject ) => {
			ready( () => {
				const api = window.grecaptcha.execute;

				if ( api === execute ) {
					reject( new Error( 'reCAPTCHA API not loaded' ) );
					return;
				}

				Promise.resolve( api( ...args ) ).then( resolve, reject );
			} );
		} );
	}

	window.grecaptcha = { ready, execute };
}

/**
 * Starts the form notices.
 *
 * @param {Object} api    CookieConsent API (showPreferences).
 * @param {Object} embeds Controller of embeds.js (isAllowed, allow).
 * @param {Object} data   Placeholder data from ConfigBuilder::embeds().
 * @return {{start: function(): void}} Controller; start() handles the current document.
 */
export function manageForms( api, embeds, data = {} ) {
	const target = data.recaptcha || null;
	const texts = data.texts || {};
	const info =
		( target && ( data.services || {} )[ target.service ] ) || null;

	if ( ! target ) {
		return { start() {} };
	}

	installQueue();

	const protectedForms = () => {
		const forms = new Set();

		for ( const marker of INTEGRATIONS ) {
			for ( const element of document.querySelectorAll( marker ) ) {
				const form = element.closest( 'form' );

				if ( form ) {
					forms.add( form );
				}
			}
		}

		return forms;
	};

	const notice = () => {
		const box = document.createElement( 'div' );
		const text = document.createElement( 'p' );

		box.className = NOTICE_CLASS;
		box.setAttribute( 'role', 'note' );
		text.textContent = ( texts.recaptchaNotice || '' ).replaceAll(
			'{service}',
			info?.name || 'Google reCAPTCHA'
		);
		box.append( text );

		if ( info?.privacyUrl && isWebUrl( info.privacyUrl ) ) {
			const link = document.createElement( 'a' );

			link.href = info.privacyUrl;
			link.target = '_blank';
			link.rel = 'noopener';
			link.textContent = texts.providerPrivacy || info.privacyUrl;
			text.append( ' ', link );
		}

		const button = document.createElement( 'button' );

		button.type = 'button';

		// Accepting a whole category through the API would also accept every service of the
		// other accepted categories, so without a configured service the settings open.
		if ( info ) {
			button.textContent = ( texts.recaptchaAllow || '' ).replaceAll(
				'{service}',
				info.name
			);
			button.addEventListener( 'click', () => embeds.allow( target ) );
		} else {
			button.textContent = texts.settings || '';
			button.addEventListener( 'click', () => api.showPreferences() );
		}

		box.append( button );

		return box;
	};

	const update = () => {
		const allowed = embeds.isAllowed( target );

		for ( const form of protectedForms() ) {
			const existing = form.querySelector(
				`:scope > .${ NOTICE_CLASS }`
			);

			if ( allowed ) {
				existing?.remove();
			} else if ( ! existing ) {
				form.prepend( notice() );
			}
		}
	};

	// Capture phase: runs before the form plugins' own submit handlers.
	document.addEventListener(
		'submit',
		( event ) => {
			const box =
				event.target instanceof window.HTMLFormElement &&
				event.target.querySelector( `:scope > .${ NOTICE_CLASS }` );

			if ( box && ! embeds.isAllowed( target ) ) {
				event.preventDefault();
				event.stopImmediatePropagation();
				box.querySelector( 'button' )?.focus();
			}
		},
		true
	);

	window.addEventListener( 'cc:onConsent', update );
	window.addEventListener( 'cc:onChange', update );

	return {
		start() {
			update();

			// Forms inserted later (popups, AJAX). Our own notices settle after one more run.
			let queued = false;

			new window.MutationObserver( () => {
				if ( ! queued ) {
					queued = true;
					window.requestAnimationFrame( () => {
						queued = false;
						update();
					} );
				}
			} ).observe( document.documentElement, {
				childList: true,
				subtree: true,
			} );
		},
	};
}
