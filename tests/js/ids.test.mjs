/**
 * Unit tests for generated service IDs (Node's built-in test runner).
 */
import assert from 'node:assert/strict';
import { test } from 'node:test';

import { toId, uniqueId } from '../../src/admin/ids.js';

test( 'names become valid IDs', () => {
	assert.equal( toId( 'Mein Chat-Widget' ), 'mein-chat-widget' );
	assert.equal( toId( 'Übersicht & Größe' ), 'ubersicht--groe' );
	assert.equal( toId( 'x'.repeat( 50 ) ).length, 40 );
} );

test( 'taken IDs get a number', () => {
	assert.equal( uniqueId( 'youtube', [] ), 'youtube' );
	assert.equal( uniqueId( 'youtube', [ 'youtube' ] ), 'youtube-2' );
	assert.equal(
		uniqueId( 'youtube', [ 'youtube', 'youtube-2' ] ),
		'youtube-3'
	);
} );

test( 'numbered IDs stay within 40 characters', () => {
	const base = 'a'.repeat( 40 );

	assert.equal( uniqueId( base, [ base ] ), 'a'.repeat( 38 ) + '-2' );
} );

test( 'a name without usable characters still gets an ID', () => {
	assert.equal( uniqueId( '!!!', [] ), 'service' );
	assert.equal( uniqueId( '', [ 'service' ] ), 'service-2' );
} );
