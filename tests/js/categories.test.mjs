/**
 * Unit tests for adding default categories again (Node's built-in test runner).
 */
import assert from 'node:assert/strict';
import { test } from 'node:test';

import {
	insertCategory,
	missingDefaults,
	newCategory,
} from '../../src/admin/categories.js';

const DEFAULTS = [
	{ id: 'necessary', read_only: true, consent_signals: [] },
	{
		id: 'analytics',
		read_only: false,
		consent_signals: [ 'analytics_storage' ],
	},
	{
		id: 'marketing',
		read_only: false,
		consent_signals: [ 'ad_storage', 'ad_user_data', 'ad_personalization' ],
	},
	{ id: 'external', read_only: false, consent_signals: [] },
];

const category = ( id, signals = [] ) => ( {
	id,
	read_only: false,
	label: {},
	description: {},
	consent_signals: signals,
} );

test( 'a default category gets its default values', () => {
	assert.deepEqual(
		newCategory( 'analytics', [], DEFAULTS ),
		category( 'analytics', [ 'analytics_storage' ] )
	);
	assert.equal( newCategory( 'necessary', [], DEFAULTS ).read_only, true );
} );

test( 'consent types granted elsewhere stay there', () => {
	const existing = [ category( 'stats', [ 'ad_user_data' ] ) ];

	assert.deepEqual(
		newCategory( 'marketing', existing, DEFAULTS ).consent_signals,
		[ 'ad_storage', 'ad_personalization' ]
	);
} );

test( 'a custom category starts empty', () => {
	assert.deepEqual( newCategory( 'shop', [], DEFAULTS ), category( 'shop' ) );
} );

test( 'default categories go to their default place, custom ones to the end', () => {
	const ids = ( list ) => list.map( ( item ) => item.id );
	const existing = [
		category( 'necessary' ),
		category( 'external' ),
		category( 'shop' ),
	];

	assert.deepEqual(
		ids( insertCategory( category( 'analytics' ), existing, DEFAULTS ) ),
		[ 'necessary', 'analytics', 'external', 'shop' ]
	);
	assert.deepEqual(
		ids(
			insertCategory(
				category( 'necessary' ),
				existing.slice( 1 ),
				DEFAULTS
			)
		),
		[ 'necessary', 'external', 'shop' ]
	);
	assert.deepEqual(
		ids( insertCategory( category( 'blog' ), existing, DEFAULTS ) ),
		[ 'necessary', 'external', 'shop', 'blog' ]
	);
} );

test( 'a default category keeps its place in a reordered list', () => {
	const ids = ( list ) => list.map( ( item ) => item.id );

	assert.deepEqual(
		ids(
			insertCategory(
				category( 'analytics' ),
				[
					category( 'shop' ),
					category( 'necessary' ),
					category( 'marketing' ),
				],
				DEFAULTS
			)
		),
		[ 'shop', 'necessary', 'analytics', 'marketing' ]
	);
} );

test( 'missing default categories keep the default order', () => {
	assert.deepEqual(
		missingDefaults( [ category( 'analytics' ) ], DEFAULTS ).map(
			( item ) => item.id
		),
		[ 'necessary', 'marketing', 'external' ]
	);
} );
