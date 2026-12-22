<?php
/**
 * Minimal Polylang API for tests (signatures as in polylang/src/api.php).
 *
 * @package Graphek\CookieConsent
 */

// phpcs:disable -- Stubs of a third-party API.

function pll_languages_list( $args = array() ) {
	$languages = array(
		array( 'slug' => 'de', 'locale' => 'de_DE', 'name' => 'Deutsch' ),
		array( 'slug' => 'en', 'locale' => 'en_GB', 'name' => 'English' ),
	);

	return array_column( $languages, $args['fields'] ?? 'slug' );
}

function pll_default_language( $field = 'slug' ) {
	return 'locale' === $field ? 'de_DE' : 'de';
}

function pll_current_language( $field = 'slug' ) {
	return $GLOBALS['graphek_cc_test_pll_current'] ?? false;
}

function pll_get_post( $post_id, $lang = '' ) {
	return $GLOBALS['graphek_cc_test_pll_posts'][ $post_id ][ $lang ] ?? false;
}
