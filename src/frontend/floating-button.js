/**
 * Optional floating button that reopens the cookie settings (setting "floating_button",
 * off by default). Shown once the visitor has made a choice: before that, the banner
 * itself is on screen. An open settings dialog covers it with its backdrop, and the
 * library returns the focus to it when the dialog closes.
 */

// Cookie outline, drawn with currentColor.
const ICON =
	'<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M12 3a9 9 0 1 0 9 9 3 3 0 0 1-3.5-3A3 3 0 0 1 14 5.5 3 3 0 0 1 12 3Z"/><circle cx="8.5" cy="10" r="1.1" fill="currentColor"/><circle cx="10" cy="15.5" r="1.1" fill="currentColor"/><circle cx="15" cy="14" r="1.1" fill="currentColor"/></svg>';

/**
 * Adds the button.
 *
 * @param {Object}                                 CookieConsent Library API.
 * @param {{position: string, label: string}|null} options       Data from PHP, null while off.
 */
export function manageFloatingButton( CookieConsent, options ) {
	if ( ! options ) {
		return;
	}

	const button = document.createElement( 'button' );

	button.type = 'button';
	button.className = `graphek-cc-floating graphek-cc-floating--${
		options.position === 'right' ? 'right' : 'left'
	}`;
	button.setAttribute( 'aria-label', options.label );
	button.title = options.label;
	button.innerHTML = ICON;
	button.addEventListener( 'click', () => CookieConsent.showPreferences() );

	const update = () => {
		button.hidden = ! CookieConsent.validConsent();
	};

	window.addEventListener( 'cc:onConsent', update );
	window.addEventListener( 'cc:onChange', update );
	// Also after a dialog closes: code may have reset the choice in between
	// (CookieConsent.reset() fires no event).
	window.addEventListener( 'cc:onModalHide', update );

	update();
	document.body.append( button );
}
