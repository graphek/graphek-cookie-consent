<?php
/**
 * Minimal Weglot API for tests (as in weglot/weglot-functions.php 6.5.2).
 *
 * @package Graphek\CookieConsent
 */

// phpcs:disable -- Stubs of a third-party API.

function weglot_get_original_language() {
	return 'de';
}

function weglot_get_destination_languages() {
	return array(
		array( 'language_to' => 'pt-br', 'public' => true ),
		array( 'language_to' => 'fr', 'public' => false ),
		array( 'language_to' => 'en', 'public' => true ),
	);
}

function weglot_get_current_language() {
	return 'pt-br';
}
