/**
 * Admin entry: mounts the settings app.
 */
import domReady from '@wordpress/dom-ready';
import { createRoot } from '@wordpress/element';

import App from './App';
import './admin.scss';

domReady( () => {
	const root = document.getElementById( 'graphek-cc-admin' );

	if ( root ) {
		createRoot( root ).render( <App /> );
	}
} );
