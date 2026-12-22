<?php
/**
 * Local WordPress test configuration (used outside wp-env).
 *
 * The defaults expect a WordPress in ../consent-lab/public and can be
 * overridden with environment variables. The test suite drops and recreates all tables
 * in this database, so never point it at a database with real content.
 *
 * @package Graphek\CookieConsent
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Constants required by the WordPress test suite.

$graphek_cc_env = static function ( string $name, string $fallback ): string {
	$value = getenv( $name );
	return false === $value ? $fallback : $value;
};

define( 'ABSPATH', rtrim( $graphek_cc_env( 'WP_CORE_DIR', dirname( __DIR__, 3 ) . '/consent-lab/public' ), '/' ) . '/' );

// The core is shared with the lab site; its must-use plugins (demo rules, URL rewrites)
// must not leak into the tests. A missing directory means no must-use plugins.
define( 'WPMU_PLUGIN_DIR', __DIR__ . '/no-mu-plugins' );

define( 'WP_DEFAULT_THEME', 'default' );
define( 'WP_DEBUG', true );

define( 'DB_NAME', $graphek_cc_env( 'WP_TESTS_DB_NAME', 'graphek_cc_tests' ) );
define( 'DB_USER', $graphek_cc_env( 'WP_TESTS_DB_USER', 'root' ) );
define( 'DB_PASSWORD', $graphek_cc_env( 'WP_TESTS_DB_PASSWORD', '' ) );
define( 'DB_HOST', $graphek_cc_env( 'WP_TESTS_DB_HOST', '127.0.0.1:3309' ) );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

$table_prefix = 'wptests_'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Required by the test suite.

define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Test Blog' );
define( 'WP_PHP_BINARY', 'php' );
define( 'WPLANG', '' );
