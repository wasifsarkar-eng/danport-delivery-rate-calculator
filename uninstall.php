<?php
/**
 * Uninstall routine.
 *
 * Removes settings, cached routes and (optionally) stored delivery requests.
 *
 * Delivery requests are business records, so they are KEPT by default. To
 * delete them too, define this in wp-config.php before uninstalling:
 *
 *     define( 'DANPORT_DELETE_REQUESTS_ON_UNINSTALL', true );
 *
 * @package Danport\DeliveryCalculator
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove every plugin option, transient and (optionally) request post.
 *
 * @return void
 */
function ddrc_uninstall_site(): void {
	global $wpdb;

	$options = array(
		'ddrc_rates',
		'ddrc_weight_rules',
		'ddrc_hours',
		'ddrc_holidays',
		'ddrc_google',
		'ddrc_general',
		'ddrc_version',
	);

	foreach ( $options as $option ) {
		delete_option( $option );
	}

	// Sweep plugin transients (routes, place details, rate limiter buckets,
	// the Google test result).
	$prefixes = array( 'ddrc_route_', 'ddrc_place_', 'ddrc_rl_', 'ddrc_google_test' );

	foreach ( $prefixes as $prefix ) {
		$like = $wpdb->esc_like( '_transient_' . $prefix ) . '%';

		$names = $wpdb->get_col(
			$wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like )
		);

		foreach ( (array) $names as $name ) {
			delete_transient( substr( (string) $name, strlen( '_transient_' ) ) );
		}
	}

	if ( ! defined( 'DANPORT_DELETE_REQUESTS_ON_UNINSTALL' ) || ! DANPORT_DELETE_REQUESTS_ON_UNINSTALL ) {
		return;
	}

	$ids = $wpdb->get_col(
		$wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'ddrc_request' )
	);

	foreach ( (array) $ids as $id ) {
		wp_delete_post( (int) $id, true );
	}
}

if ( is_multisite() ) {
	$ddrc_sites = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );

	foreach ( $ddrc_sites as $ddrc_site_id ) {
		switch_to_blog( (int) $ddrc_site_id );
		ddrc_uninstall_site();
		restore_current_blog();
	}
} else {
	ddrc_uninstall_site();
}
