<?php
/**
 * Shared HTTP transport and error mapping for Google Maps Platform calls.
 *
 * The server API key is read here and here only. It is never returned to the
 * caller, never localised into JavaScript, and never logged.
 *
 * @package Danport\DeliveryCalculator
 */

declare( strict_types = 1 );

namespace Danport\DeliveryCalculator;

defined( 'ABSPATH' ) || exit;

/**
 * Google Maps Platform HTTP client.
 */
final class Google_Client {

	/**
	 * Default request timeout in seconds.
	 */
	private const TIMEOUT = 8;

	/**
	 * Perform a JSON request against a Google endpoint.
	 *
	 * @param string               $method     'GET' or 'POST'.
	 * @param string               $url        Absolute endpoint URL.
	 * @param string               $field_mask X-Goog-FieldMask value.
	 * @param array<string,mixed>|null $body   JSON body for POST requests.
	 * @return array<string,mixed>|\WP_Error Decoded response, or WP_Error.
	 */
	public static function request( string $method, string $url, string $field_mask, ?array $body = null ) {
		$key = Settings::server_key();

		if ( '' === $key ) {
			return new \WP_Error(
				'ddrc_google_not_configured',
				__( 'Distance lookup is not available right now. Please contact us for a quote.', 'danport-delivery-rate-calculator' ),
				array( 'status' => 503 )
			);
		}

		$args = array(
			'method'  => $method,
			'timeout' => (int) apply_filters( 'danport_delivery_google_timeout', self::TIMEOUT ),
			'headers' => array(
				'Content-Type'     => 'application/json',
				'X-Goog-Api-Key'   => $key,
				'X-Goog-FieldMask' => $field_mask,
			),
		);

		if ( null !== $body ) {
			$encoded = wp_json_encode( $body );

			if ( false === $encoded ) {
				return new \WP_Error( 'ddrc_google_encode', __( 'Unable to prepare the distance request.', 'danport-delivery-rate-calculator' ), array( 'status' => 500 ) );
			}

			$args['body'] = $encoded;
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			Logger::debug(
				'Google transport error',
				array(
					'endpoint' => self::endpoint_label( $url ),
					'code'     => $response->get_error_code(),
				)
			);

			return new \WP_Error(
				'ddrc_google_network',
				__( 'We could not reach the mapping service. Please try again in a moment.', 'danport-delivery-rate-calculator' ),
				array( 'status' => 503 )
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$raw    = (string) wp_remote_retrieve_body( $response );
		$data   = json_decode( $raw, true );

		if ( 200 !== $status ) {
			return self::map_http_error( $status, is_array( $data ) ? $data : array(), $url );
		}

		if ( ! is_array( $data ) ) {
			Logger::debug( 'Google returned an unparseable body', array( 'endpoint' => self::endpoint_label( $url ) ) );

			return new \WP_Error(
				'ddrc_google_bad_response',
				__( 'The mapping service returned an unexpected response. Please try again.', 'danport-delivery-rate-calculator' ),
				array( 'status' => 502 )
			);
		}

		return $data;
	}

	/**
	 * Translate an HTTP status into a safe, user-facing WP_Error.
	 *
	 * Internal Google messages are only written to the debug log (when
	 * enabled) and are never returned to the browser.
	 *
	 * @param int                 $status HTTP status code.
	 * @param array<string,mixed> $data   Decoded error body.
	 * @param string              $url    Endpoint URL.
	 * @return \WP_Error
	 */
	private static function map_http_error( int $status, array $data, string $url ): \WP_Error {
		$google_status  = isset( $data['error']['status'] ) ? (string) $data['error']['status'] : '';
		$google_message = isset( $data['error']['message'] ) ? (string) $data['error']['message'] : '';

		Logger::debug(
			'Google API error',
			array(
				'endpoint'       => self::endpoint_label( $url ),
				'http_status'    => $status,
				'google_status'  => $google_status,
				'google_message' => $google_message,
			)
		);

		switch ( true ) {
			case ( 400 === $status ):
				return new \WP_Error(
					'ddrc_google_invalid_location',
					__( 'One of the selected addresses could not be used. Please re-select the pickup and delivery addresses from the suggestions.', 'danport-delivery-rate-calculator' ),
					array( 'status' => 400 )
				);

			case ( 401 === $status || 403 === $status ):
				return new \WP_Error(
					'ddrc_google_auth',
					__( 'Distance lookup is temporarily unavailable. Please contact us for a quote.', 'danport-delivery-rate-calculator' ),
					array( 'status' => 503 )
				);

			case ( 404 === $status ):
				return new \WP_Error(
					'ddrc_google_not_found',
					__( 'We could not find one of the selected addresses. Please re-select it from the suggestions.', 'danport-delivery-rate-calculator' ),
					array( 'status' => 400 )
				);

			case ( 429 === $status ):
				return new \WP_Error(
					'ddrc_google_quota',
					__( 'Distance lookups are busy right now. Please try again in a minute.', 'danport-delivery-rate-calculator' ),
					array( 'status' => 503 )
				);

			default:
				return new \WP_Error(
					'ddrc_google_unavailable',
					__( 'The mapping service is temporarily unavailable. Please try again shortly.', 'danport-delivery-rate-calculator' ),
					array( 'status' => 503 )
				);
		}
	}

	/**
	 * Host-only label for logging (never includes the key or query string).
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function endpoint_label( string $url ): string {
		$parts = wp_parse_url( $url );

		return ( $parts['host'] ?? 'google' ) . ( $parts['path'] ?? '' );
	}
}
