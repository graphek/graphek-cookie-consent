/**
 * Unit tests for the cookie name patterns (Node's built-in test runner).
 */
import assert from 'node:assert/strict';
import { test } from 'node:test';

import {
	prepareCookiePatterns,
	wildcardPattern,
} from '../../src/frontend/cookie-patterns.js';

test( 'wildcard matches any suffix and nothing else', () => {
	const pattern = wildcardPattern( '_ga_*' );

	assert.ok( pattern.test( '_ga_ABC123' ) );
	assert.ok( pattern.test( '_ga_' ) );
	assert.ok( ! pattern.test( '_ga' ) );
	assert.ok( ! pattern.test( 'x_ga_ABC' ) );
} );

test( 'regex characters in names are literal', () => {
	const pattern = wildcardPattern( '_pk_id.*' );

	assert.ok( pattern.test( '_pk_id.1.abcd' ) );
	assert.ok( ! pattern.test( '_pk_idX1' ) );
	assert.ok( wildcardPattern( 'a+(b)*' ).test( 'a+(b)c' ) );
} );

test( 'config: only names with * become patterns', () => {
	const config = prepareCookiePatterns( {
		categories: {
			analytics: {
				services: {
					ga: { cookies: [ { name: '_ga' }, { name: '_ga_*' } ] },
				},
			},
			necessary: {},
		},
	} );
	const [ plain, wildcard ] = config.categories.analytics.services.ga.cookies;

	assert.equal( plain.name, '_ga' );
	assert.ok( wildcard.name instanceof RegExp );
	assert.ok( wildcard.name.test( '_ga_X' ) );
} );

test( 'config without categories is left alone', () => {
	assert.deepEqual( prepareCookiePatterns( {} ), {} );
} );
