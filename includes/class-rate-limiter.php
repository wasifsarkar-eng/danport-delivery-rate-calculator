<?php
/**
 * Transient backed rate limiting for the public REST endpoints.
 *
 * Client IPs are never stored: only a salted one-way hash is used as the
 * transient key.
 *
 * @package Danport\DeliveryCalculator
 */

declare( strict_types = 1 );

namespace Danport\DeliveryCalculator;

defined( 'ABSPATH' ) || exit;

/**
 * Rate limiter.
 */
final class Rate_Limiter {

	/**
	 * Per-bucket limits: [max requests, window in seconds].
	 *
	 * @var array<string,array{0:int,1:int}>
	 */
	private const BUCKETS = array(
		'route'   => array( 25, 600 ),   // Google-billing endpoint: tightest.
		'quote'   => array( 200, 600 ),  // Local computation only.
		'request' => array( 6, 3600 ),   // Form submissions.
	);

	/**
	 * Consume one unit from a bucket.
	 *
	 * @param string $bucket Bucket name.
	 * @return true|\WP_Error True when allowed, WP_Error (429) when throttled.
	 */
	public static function check( string $bucket ) {
		$config = self::BUCKETS[ $bucket ] ?? array( 60, 600 );

		/**
		 * Filter the rate limit for a bucket.
		 *
		 * @param array{0:int,1:int} $config [max requests, window seconds].
		 * @param string             $bucket Bucket name.
		 */
		$config = (array) apply_filters( 'danport_delivery_rate_limit', $config, $bucket );

		$max    = max( 1, (int) ( $config[0] ?? 60 ) );
		$window = max( 30, (int) ( $config[1] ?? 600 ) );

		if ( self::is_exempt() ) {
			return true;
		}

		$key   = 'ddrc_rl_' . $bucket . '_' . self::client_hash();
		$count = get_transient( $key );
		$count = false === $count ? 0 : (int) $count;

		if ( $count >= $max ) {
			Logger::debug( 'Rate limit hit', array( 'bucket' => $bucket, 'max' => $max, 'window' => $window ) );

			return new \WP_Error(
				'ddrc_rate_limited',
				__( 'Too many requests. Please wait a moment and try again.', 'danport-delivery-rate-calculator' ),
				array( 'status' => 429 )
			);
		}

		set_transient( $key, $count + 1, $window );

		return true;
	}

	/**
	 * Logged-in users who can manage the site are not throttled (admin testing).
	 *
	 * @return bool
	 */
	private static function is_exempt(): bool {
		return function_exists( 'current_user_can' ) && current_user_can( 'manage_options' );
	}

	/**
	 * Salted, truncated hash identifying the caller. Not reversible.
	 *
	 * @return string
	 */
	private static function client_hash(): string {
		$ip = '';

		// REMOTE_ADDR only: forwarded headers are trivially spoofed and using
		// them would let an attacker bypass the limiter entirely.
		if ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = (string) filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ), FILTER_VALIDATE_IP );
		}

		if ( '' === $ip ) {
			$ip = 'unknown';
		}

		return substr( wp_hash( 'ddrc|' . $ip, 'nonce' ), 0, 24 );
	}
}
