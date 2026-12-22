/**
 * Unit tests for the report of the privacy check (Node's built-in test runner).
 */
import assert from 'node:assert/strict';
import { test } from 'node:test';

import {
	buildReport,
	coveringService,
	hostOf,
	isOnlyConnection,
} from '../../src/admin/scan-report.js';

test( 'hosts of absolute and protocol-relative URLs, none for inline code', () => {
	assert.equal( hostOf( 'https://Fonts.Googleapis.com/css?x' ), 'fonts.googleapis.com' );
	assert.equal( hostOf( '//cdn.example.net/a.js' ), 'cdn.example.net' );
	assert.equal( hostOf( 'inline' ), '' );
	assert.equal( hostOf( '/local.css' ), '' );
} );

test( 'items are merged per template or host across pages', () => {
	const report = buildReport( [
		{
			title: 'Home',
			result: {
				banner: true,
				unblocked: [
					{ tag: 'script', url: 'https://www.googletagmanager.com/gtag/js?id=G-1', template: 'google-analytics' },
					{ tag: 'iframe', url: 'https://widget.example.net/a' },
				],
				resources: [
					{ tag: 'connection', url: 'https://fonts.gstatic.com' },
					{ tag: 'image', url: 'https://img.example.net/a.jpg' },
				],
				blocked: [ { tag: 'iframe', url: 'https://www.youtube.com/embed/x', category: 'external', service: 'youtube' } ],
				necessary: [],
			},
		},
		{
			title: 'Contact',
			result: {
				banner: false,
				unblocked: [
					{ tag: 'script', url: 'https://www.googletagmanager.com/gtag/js?id=G-1', template: 'google-analytics' },
					{ tag: 'script', url: 'https://widget.example.net/b.js' },
				],
				resources: [ { tag: 'image', url: 'https://img.example.net/a.jpg' } ],
				blocked: [],
				necessary: [ { tag: 'script', url: 'inline', category: '!marketing' }, { tag: 'script', url: 'https://challenges.cloudflare.com/x.js', category: 'necessary', service: 'turnstile' } ],
			},
		},
		{ title: 'Broken', status: 'error' },
	] );

	assert.deepEqual(
		report.unblocked.map( ( group ) => [ group.template, group.host, group.tags, group.pages ] ),
		[
			[ 'google-analytics', 'www.googletagmanager.com', [ 'script' ], [ 'Home', 'Contact' ] ],
			[ '', 'widget.example.net', [ 'iframe', 'script' ], [ 'Home', 'Contact' ] ],
		]
	);
	assert.deepEqual( report.unblocked[ 1 ].urls, [ 'https://widget.example.net/a', 'https://widget.example.net/b.js' ] );
	// Connections only last; fonts are marked.
	assert.deepEqual( report.resources.map( ( group ) => [ group.host, group.font ] ), [
		[ 'img.example.net', false ],
		[ 'fonts.gstatic.com', true ],
	] );
	assert.ok( isOnlyConnection( report.resources[ 1 ] ) );
	assert.deepEqual( report.resources[ 0 ].pages, [ 'Home', 'Contact' ] );
	assert.deepEqual( report.blocked.map( ( group ) => group.service ), [ 'youtube' ] );
	assert.deepEqual( report.necessary.map( ( group ) => group.service ), [ 'turnstile' ] );
	assert.deepEqual( report.withoutBanner, [ 'Contact' ] );
} );

test( 'resources name the service that can hold them back', () => {
	const { resources } = buildReport( [
		{
			title: 'Home',
			result: {
				banner: true,
				resources: [
					{ tag: 'font', url: 'https://use.typekit.net' },
					{ tag: 'font', url: 'https://use.typekit.net/a.css', template: 'adobe-fonts' },
					{ tag: 'stylesheet', url: 'https://cdn.example.net/a.css' },
				],
			},
		},
	] );

	assert.deepEqual(
		resources.map( ( group ) => [ group.host, group.template ] ),
		[
			[ 'use.typekit.net', 'adobe-fonts' ],
			[ 'cdn.example.net', '' ],
		]
	);
	assert.equal( coveringService( resources[ 0 ], [ { id: 'adobe-fonts', template: 'adobe-fonts' } ] )?.id, 'adobe-fonts' );
} );

test( 'pages with banner but without a way to reopen the settings are listed', () => {
	const report = buildReport( [
		{ title: 'Home', result: { banner: true, settings_link: true } },
		{ title: 'Blog', result: { banner: true, settings_link: false } },
		// Without banner there is nothing to reopen: reported as such instead.
		{ title: 'Landing', result: { banner: false, settings_link: false } },
		// Results of older plugin versions do not say.
		{ title: 'Old', result: { banner: true } },
	] );

	assert.deepEqual( report.withoutSettingsLink, [ 'Blog' ] );
	assert.deepEqual( report.withoutBanner, [ 'Landing' ] );
} );

test( 'an existing service covers its template or its host', () => {
	const services = [
		{ id: 'ga', template: 'google-analytics', hosts: [] },
		{ id: 'widget', template: '', hosts: [ 'Widget.example.net/embed' ] },
	];

	assert.equal( coveringService( { template: 'google-analytics', host: 'www.googletagmanager.com' }, services )?.id, 'ga' );
	assert.equal( coveringService( { template: '', host: 'widget.example.net' }, services )?.id, 'widget' );
	assert.equal( coveringService( { template: 'hotjar', host: 'static.hotjar.com' }, services ), undefined );
	assert.equal( coveringService( { template: '', host: 'other.example.net' }, services ), undefined );
	assert.equal( coveringService( { template: '', host: 'cdn.widget.example.net' }, services )?.id, 'widget' );
	assert.equal( coveringService( { template: '', host: 'notwidget.example.net' }, services ), undefined );
} );
