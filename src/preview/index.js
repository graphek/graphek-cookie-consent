/**
 * Admin preview: runs CookieConsent inside the preview frame of the appearance editor.
 *
 * The admin (src/admin/components/Preview.js) builds the frame and calls
 * window.graphekCcPreview() with the configuration and CSS that the preview route builds
 * from the unsaved settings, i.e. the same code as on the site.
 */
import * as CookieConsent from 'vanilla-cookieconsent';
import 'vanilla-cookieconsent/dist/cookieconsent.css';

import './preview.scss';

// The library focuses the banner when it opens. Each change in the admin re-renders the
// preview; focusing the frame then would close the admin's popovers (e.g. the color picker)
// and take the keyboard focus away. Focus therefore only moves while the frame has it,
// i.e. when the preview itself is being used.
const focus = window.HTMLElement.prototype.focus;
window.HTMLElement.prototype.focus = function ( options ) {
	if ( document.hasFocus() ) {
		focus.call( this, options );
	}
};

let started = false;
let queue = Promise.resolve();

/**
 * Renders the banner or the settings dialog.
 *
 * @param {Object} payload        Preview data.
 * @param {Object} payload.config CookieConsent configuration.
 * @param {string} payload.css    CSS of Frontend\Theme.
 * @param {string} payload.view   "consent" or "preferences".
 */
function render( { config, css, view } ) {
	queue = queue
		.then( async () => {
			// Set in the queue, so a running render does not get the next CSS halfway.
			document.getElementById( 'graphek-cc-preview-theme' ).textContent =
				css;

			if ( started ) {
				// Removes the dialogs and the stored choice, so run() starts from scratch.
				CookieConsent.reset( true );
			}

			started = true;

			await CookieConsent.run( {
				...config,
				// Stored in the frame's localStorage under its own name, never as a site cookie.
				cookie: { name: 'graphek_cc_preview', useLocalStorage: true },
				autoShow: false,
				hideFromBots: false,
				manageScriptTags: false,
				autoClearCookies: false,
			} );

			if ( view === 'preferences' ) {
				CookieConsent.showPreferences();
			} else {
				CookieConsent.show( true );
			}
		} )
		// A failed render must not block the next one; the error stays in the console.
		.catch( ( error ) => window.console.error( error ) );
}

window.graphekCcPreview = render;

// Links in the texts (privacy policy, legal notice) must not navigate the frame.
document.addEventListener(
	'click',
	( event ) => {
		if (
			event.target instanceof window.Element &&
			event.target.closest( 'a' )
		) {
			event.preventDefault();
		}
	},
	true
);
