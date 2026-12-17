<?php
/**
 * Google Routes API (computeRoutes) driving distance lookups.
 *
 * The legacy Distance Matrix API is deliberately NOT used.
 *
 * Every successful lookup is cached in a transient keyed on a hash of
 * origin place ID + destination place ID + travel mode, so no other pricing
 * input (weight, date, urgency, wait time, delivery type) can ever cause a
 * billable Google request.
 *
 * @package Danport\DeliveryCalculator
 */

declare( strict_types = 1 );

namespace Danport\DeliveryCalculator;

defined( 'ABSPATH' ) || defined( 'DDRC_TESTING' ) || exit;

/**
 * Routes API service.
 */
final class Google_Routes {

	/**
	 * Compute Routes endpoint.
	 */
	private const ENDPOINT = 'https://routes.googleapis.com/directions/v2:computeRoutes';

	/**
	 * Request only what the UI needs. No polyline, no legs, no steps.
	 */
	private const FIELD_MASK = 'routes.distanceMeters,routes.duration';

	/**
	 * Metres in one statute mile.
	 */
	public const METERS_PER_MILE = 1609.344;

	/**
	 * Transient key prefix.
	 */
	private const CACHE_PREFIX = 'ddrc_route_';

	/**
	 * Build the route cache key.
	 *
	 * Deliberately depends on nothing but the two place IDs and the travel
	 * mode. This is what guarantees that changing weight, date, time, urgency,
	 * wait time or delivery type reuses the cached distance.
	 *
	 * @param string $origin_place_id      Origin place ID.
	 * @param string $destination_place_id Destination place ID.
	 * @param string $travel_mode          Travel mode.
	 * @return string
	 */
	public static function cache_key( string $origin_place_id, string $destination_place_id, string $travel_mode = 'DRIVE' ): string {
		$hash = hash( 'sha256', $origin_place_id . '|' . $destination_place_id . '|' . strtoupper( $travel_mode ) );

		return self::CACHE_PREFIX . substr( $hash, 0, 40 );
	}

	/**
	 * Convert metres to miles at full precision.
	 *
	 * @param float $meters Metres.
	 * @return float Miles (unrounded).
	 */
	public static function meters_to_miles( float $meters ): float {
		return $meters / self::METERS_PER_MILE;
	}

	/**
	 * Resolve the driving distance between two Google places.
	 *
	 * @param string $origin_place_id      Origin place ID.
	 * @param string $destination_place_id Destination place ID.
	 * @return array{miles:float,meters:int,duration_seconds:int,cached:bool}|\WP_Error
	 */
	public static function distance( string $origin_place_id, string $destination_place_id ) {
		if ( ! Validator::is_place_id( $origin_place_id ) || ! Validator::is_place_id( $destination_place_id ) ) {
			return new \WP_Error(
				'ddrc_invalid_place',
				__( 'Please choose both addresses from the suggestions list.', 'danport-delivery-rate-calculator' ),
				array( 'status' => 400 )
			);
		}

		$cache_key = self::cache_key( $origin_place_id, $destination_place_id );
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) && isset( $cached['meters'] ) ) {
			$cached['cached'] = true;

			return $cached;
		}

		$body = array(
			'origin'             => array( 'placeId' => $origin_place_id ),
			'destination'        => array( 'placeId' => $destination_place_id ),
			'travelMode'         => 'DRIVE',
			'routingPreference'  => 'TRAFFIC_UNAWARE',
			'units'              => 'IMPERIAL',
			'languageCode'       => 'en-US',
		);

		/**
		 * Filter the Compute Routes request body.
		 *
		 * @param array<string,mixed> $body Request body.
		 */
		$body = (array) apply_filters( 'danport_delivery_routes_request', $body );

		$data = Google_Client::request( 'POST', self::ENDPOINT, self::FIELD_MASK, $body );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$routes = isset( $data['routes'] ) && is_array( $data['routes'] ) ? $data['routes'] : array();

		if ( empty( $routes ) || ! isset( $routes[0]['distanceMeters'] ) ) {
			Logger::debug( 'Routes API returned no drivable route' );

			return new \WP_Error(
				'ddrc_no_route',
				__( 'We could not find a driving route between those two addresses. Please check them and try again.', 'danport-delivery-rate-calculator' ),
				array( 'status' => 400 )
			);
		}

		$meters = (int) $routes[0]['distanceMeters'];

		if ( $meters <= 0 ) {
			return new \WP_Error(
				'ddrc_no_route',
				__( 'The pickup and delivery addresses appear to be the same location.', 'danport-delivery-rate-calculator' ),
				array( 'status' => 400 )
			);
		}

		$result = array(
			'miles'            => self::meters_to_miles( (float) $meters ),
			'meters'           => $meters,
			'duration_seconds' => self::parse_duration( (string) ( $routes[0]['duration'] ?? '' ) ),
			'cached'           => false,
		);

		$google = Settings::google();

		/**
		 * Filter the route cache lifetime.
		 *
		 * @param int    $ttl                  Seconds.
		 * @param string $origin_place_id      Origin place ID.
		 * @param string $destination_place_id Destination place ID.
		 */
		$ttl = (int) apply_filters(
			'danport_delivery_route_cache_ttl',
			(int) $google['cache_ttl'],
			$origin_place_id,
			$destination_place_id
		);

		if ( $ttl > 0 ) {
			set_transient( $cache_key, $result, $ttl );
		}

		return $result;
	}

	/**
	 * Run a single live Routes API call to verify the server key.
	 *
	 * Uses two fixed lat/lng waypoints inside Texas (Dallas -> Fort Worth) so
	 * the check does not depend on a hard-coded Place ID, and never touches
	 * the route cache.
	 *
	 * @return array{miles:float}|\WP_Error
	 */
	public static function test_connection() {
		$body = array(
			'origin'            => array(
				'location' => array( 'latLng' => array( 'latitude' => 32.7767, 'longitude' => -96.7970 ) ),
			),
			'destination'       => array(
				'location' => array( 'latLng' => array( 'latitude' => 32.7555, 'longitude' => -97.3308 ) ),
			),
			'travelMode'        => 'DRIVE',
			'routingPreference' => 'TRAFFIC_UNAWARE',
			'units'             => 'IMPERIAL',
		);

		$data = Google_Client::request( 'POST', self::ENDPOINT, self::FIELD_MASK, $body );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( empty( $data['routes'][0]['distanceMeters'] ) ) {
			return new \WP_Error(
				'ddrc_no_route',
				__( 'The Routes API responded but returned no route. Check that the Routes API is enabled for this key.', 'danport-delivery-rate-calculator' )
			);
		}

		return array( 'miles' => self::meters_to_miles( (float) $data['routes'][0]['distanceMeters'] ) );
	}

	/**
	 * Parse a protobuf duration string ("1234s") into seconds.
	 *
	 * @param string $duration Duration string.
	 * @return int
	 */
	private static function parse_duration( string $duration ): int {
		if ( 1 === preg_match( '/^(\d+(?:\.\d+)?)s$/', trim( $duration ), $m ) ) {
			return (int) round( (float) $m[1] );
		}

		return 0;
	}

	/**
	 * Delete every cached route (used when Google settings change).
	 *
	 * @return void
	 */
	public static function flush_cache(): void {
		global $wpdb;

		if ( ! isset( $wpdb ) ) {
			return;
		}

		// Transients live in the options table on single-site installs; when an
		// external object cache is active there is nothing to sweep here and
		// the TTL takes care of expiry.
		if ( wp_using_ext_object_cache() ) {
			return;
		}

		$like = $wpdb->esc_like( '_transient_' . self::CACHE_PREFIX ) . '%';
		$keys = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );

		foreach ( (array) $keys as $option_name ) {
			$transient = substr( (string) $option_name, strlen( '_transient_' ) );
			delete_transient( $transient );
		}
	}
}
