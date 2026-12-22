<?php
/**
 * PHPUnit bootstrap for the WordPress integration tests (wp-env or a local database).
 *
 * @package Graphek\CookieConsent
 */

$graphek_cc_root      = dirname( __DIR__, 2 );
$graphek_cc_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $graphek_cc_tests_dir ) {
	$graphek_cc_tests_dir = $graphek_cc_root . '/vendor/wp-phpunit/wp-phpunit';
}

// wp-env provides its own config; locally the bundled one is used.
if ( ! getenv( 'WP_PHPUNIT__TESTS_CONFIG' ) ) {
	$graphek_cc_config = file_exists( '/wordpress-phpunit/wp-tests-config.php' )
		? '/wordpress-phpunit/wp-tests-config.php'
		: __DIR__ . '/wp-tests-config.php';
	putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . $graphek_cc_config ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Read by wp-phpunit.
}

require_once $graphek_cc_root . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';
require_once $graphek_cc_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $graphek_cc_root ): void {
		require $graphek_cc_root . '/graphek-cookie-consent.php';
	}
);

require $graphek_cc_tests_dir . '/includes/bootstrap.php';
