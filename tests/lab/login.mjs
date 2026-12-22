/**
 * Logs in once and stores the session for all lab tests.
 *
 * The form is posted directly: waiting for the redirect to the dashboard was flaky on
 * the lab (Elementor makes the dashboard slow).
 */
import { chromium } from '@playwright/test';

export default async function login( config ) {
	const { WP_USERNAME: username, WP_PASSWORD: password } = process.env;

	// No credentials in the repository: they come from the environment.
	if ( ! username || ! password ) {
		throw new Error(
			'Set WP_USERNAME and WP_PASSWORD to an administrator of the lab, e.g. WP_USERNAME=… WP_PASSWORD=… npm run test:lab'
		);
	}

	const { baseURL, storageState } = config.projects[ 0 ].use;
	const browser = await chromium.launch();
	const context = await browser.newContext( { baseURL } );

	try {
		for ( let attempt = 1; ; attempt++ ) {
			// Sets the test cookie WordPress expects with the login.
			await context.request.get( '/wp-login.php' );

			await context.request.post( '/wp-login.php', {
				form: {
					log: username,
					pwd: password,
					'wp-submit': 'Log In',
					testcookie: '1',
				},
				maxRedirects: 0,
				timeout: 60000,
			} );

			const cookies = await context.cookies();

			if (
				cookies.some( ( c ) =>
					c.name.startsWith( 'wordpress_logged_in_' )
				)
			) {
				break;
			}

			if ( attempt === 3 ) {
				throw new Error(
					'Login to the lab failed. Check WP_USERNAME and WP_PASSWORD.'
				);
			}
		}

		await context.storageState( { path: storageState } );
	} finally {
		await browser.close();
	}
}
