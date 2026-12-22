<?php
/**
 * Removes the plugin data on uninstall, if the site owner chose that when deactivating the
 * plugin or in the settings. Otherwise the settings and the consent log stay: the log is the
 * proof of consent, and a reinstalled plugin needs its retention period and consent version.
 *
 * @package Graphek\CookieConsent
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Removes the data of the current site: purge schedule and, if chosen, settings and log table.
 */
function graphek_cc_uninstall_site(): void {
	global $wpdb;

	wp_clear_scheduled_hook( 'graphek_cc_purge_consent_log' );

	$settings = get_option( 'graphek_cc_settings' );

	if ( ! is_array( $settings ) || empty( $settings['general']['delete_data'] ) ) {
		return;
	}

	delete_option( 'graphek_cc_settings' );
	delete_option( 'graphek_cc_db_version' );

	// The autoloader is not registered during uninstall, so the table is dropped here.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing the plugin's own table.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'graphek_cc_consent_log' ) );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $graphek_cc_site_id ) {
		switch_to_blog( $graphek_cc_site_id );
		graphek_cc_uninstall_site();
		restore_current_blog();
	}
} else {
	graphek_cc_uninstall_site();
}
