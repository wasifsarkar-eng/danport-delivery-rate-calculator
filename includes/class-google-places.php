<?php
/**
 * Places API (New) place details, used for server-side location validation.
 *
 * Autocomplete filtering in the browser is a convenience, not a control. Every
 * selected place is re-checked here before it is priced.
 *
 * @package Danport\DeliveryCalculator
 */

declare( strict_types = 1 );

namespace Danport\DeliveryCalculator;

defined( 'ABSPATH' ) || exit;

/**
 * Place details lookups.
 */
final class Google_Places {

	/**
	 * Places API (New) details endpoint.
	 */
	private const ENDPOINT = 'https://places.googleapis.com/v1/places/';

	/**
	 * Only the fields we actually need. Keeping this list minimal keeps the
	 * request in the cheapest Places SKU.
	 */
	private const FIELD_MASK = 'id,formattedAddress,addressComponents';

	/**
	 * Transient prefix.
	 */
	private const CACHE_PREFIX = 'ddrc_place_';

	/**
	 * Resolve a place ID to its normalised address details.
	 *
	 * Results are cached aggressively: a place's state and country do not
	 * change.
	 *
	 * @param string $place_id Google Place ID.
	 * @return array{place_id:string,formatted_address:string,state_code:string,country_code:string}|\WP_Error
	 */
	public static function details( string $place_id ) {
		if ( ! Validator::is_place_id( $place_id ) ) {
			return new \WP_Error(
				'ddrc_invalid_place',
				__( 'Please choose an address from the suggestions list.', 'danport-delivery-rate-calculator' ),
				array( 'status' => 400 )
			);
		}

		$cache_key = self::CACHE_PREFIX . substr( hash( 'sha256', $place_id ), 0, 32 );
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) && isset( $cached['place_id'] ) ) {
			return $cached;
		}

		$url  = self::ENDPOINT . rawurlencode( $place_id );
		$data = Google_Client::request( 'GET', $url, self::FIELD_MASK );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$details = array(
			'place_id'          => $place_id,
			'formatted_address' => isset( $data['formattedAddress'] ) ? sanitize_text_field( (string) $data['formattedAddress'] ) : '',
			'state_code'        => self::component( $data, 'administrative_area_level_1' ),
			'country_code'      => self::component( $data, 'country' ),
		);

		/**
		 * Filter the place details cache lifetime.
		 *
		 * @param int    $ttl      Seconds.
		 * @param string $place_id Place ID.
		 */
		$ttl = (int) apply_filters( 'danport_delivery_place_cache_ttl', 30 * DAY_IN_SECONDS, $place_id );

		if ( $ttl > 0 ) {
			set_transient( $cache_key, $details, $ttl );
		}

		return $details;
	}

	/**
	 * Validate a place against the configured service area.
	 *
	 * @param array<string,mixed> $details Result of details().
	 * @param string              $label   Human label for the field ("pickup").
	 * @return true|\WP_Error
	 */
	public static function validate_service_area( array $details, string $label ) {
		$google = Settings::google();

		if ( empty( $google['restrict_texas'] ) ) {
			return true;
		}

		/**
		 * Filter the accepted state / country codes.
		 *
		 * Returning a different list lets Danport expand beyond Texas without
		 * a code change.
		 *
		 * @param array{states:array<int,string>,countries:array<int,string>} $area Allowed area.
		 */
		$area = (array) apply_filters(
			'danport_delivery_service_area',
			array(
				'states'    => array( 'TX' ),
				'countries' => array( 'US' ),
			)
		);

		$states    = array_map( 'strtoupper', (array) ( $area['states'] ?? array( 'TX' ) ) );
		$countries = array_map( 'strtoupper', (array) ( $area['countries'] ?? array( 'US' ) ) );

		$state   = strtoupper( (string) ( $details['state_code'] ?? '' ) );
		$country = strtoupper( (string) ( $details['country_code'] ?? '' ) );

		if ( ! empty( $countries ) && ! in_array( $country, $countries, true ) ) {
			return self::area_error( $label );
		}

		if ( ! empty( $states ) && ! in_array( $state, $states, true ) ) {
			return self::area_error( $label );
		}

		return true;
	}

	/**
	 * Build the "outside our service area" error.
	 *
	 * @param string $label Field label.
	 * @return \WP_Error
	 */
	private static function area_error( string $label ): \WP_Error {
		return new \WP_Error(
			'ddrc_outside_service_area',
			sprintf(
				/* translators: %s: "pickup" or "delivery" */
				__( 'The %s address is outside our Texas service area. Please contact us directly for out-of-state deliveries.', 'danport-delivery-rate-calculator' ),
				$label
			),
			array( 'status' => 400 )
		);
	}

	/**
	 * Pull a short code out of the addressComponents array.
	 *
	 * @param array<string,mixed> $data Places response.
	 * @param string              $type Component type.
	 * @return string
	 */
	private static function component( array $data, string $type ): string {
		$components = isset( $data['addressComponents'] ) && is_array( $data['addressComponents'] )
			? $data['addressComponents']
			: array();

		foreach ( $components as $component ) {
			if ( ! is_array( $component ) ) {
				continue;
			}

			$types = isset( $component['types'] ) && is_array( $component['types'] ) ? $component['types'] : array();

			if ( ! in_array( $type, $types, true ) ) {
				continue;
			}

			$short = (string) ( $component['shortText'] ?? ( $component['longText'] ?? '' ) );

			return sanitize_text_field( $short );
		}

		return '';
	}
}
