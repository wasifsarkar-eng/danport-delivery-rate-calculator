<?php
/**
 * Opt-in debug logging.
 *
 * Logging is disabled unless WP_DEBUG is on AND the plugin debug setting is
 * enabled. API keys and customer PII are never written to the log.
 *
 * @package Danport\DeliveryCalculator
 */

declare( strict_types = 1 );

namespace Danport\DeliveryCalculator;

defined( 'ABSPATH' ) || exit;

/**
 * Logger.
 */
final class Logger {

	/**
	 * Keys that must never reach the log, in any nesting level.
	 *
	 * @var array<int,string>
	 */
	private const REDACTED_KEYS = array(
		'key',
		'api_key',
		'apikey',
		'browser_key',
		'server_key',
		'x-goog-api-key',
		'authorization',
		'email',
		'phone',
		'customer_name',
		'name',
		'address',
		'pickup_address',
		'delivery_address',
		'special_instructions',
	);

	/**
	 * Whether logging is currently active.
	 *
	 * @return bool
	 */
	public static function enabled(): bool {
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return false;
		}

		$general = Settings::general();

		/**
		 * Filter whether Danport debug logging is active.
		 *
		 * @param bool $enabled Enabled.
		 */
		return (bool) apply_filters( 'danport_delivery_debug_enabled', ! empty( $general['debug'] ) );
	}

	/**
	 * Write a sanitised debug line.
	 *
	 * @param string              $message Short technical message.
	 * @param array<string,mixed> $context Extra context (redacted before output).
	 * @return void
	 */
	public static function debug( string $message, array $context = array() ): void {
		if ( ! self::enabled() ) {
			return;
		}

		$line = '[Danport Delivery] ' . $message;

		if ( ! empty( $context ) ) {
			$encoded = wp_json_encode( self::redact( $context ) );
			$line   .= ' ' . ( false === $encoded ? '{"context":"unencodable"}' : $encoded );
		}

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- guarded by WP_DEBUG + opt-in setting.
		error_log( $line );
	}

	/**
	 * Recursively redact sensitive values.
	 *
	 * @param array<mixed,mixed> $data Data.
	 * @return array<mixed,mixed>
	 */
	private static function redact( array $data ): array {
		$out = array();

		foreach ( $data as $key => $value ) {
			if ( is_string( $key ) && in_array( strtolower( $key ), self::REDACTED_KEYS, true ) ) {
				$out[ $key ] = '[redacted]';
				continue;
			}

			if ( is_array( $value ) ) {
				$out[ $key ] = self::redact( $value );
				continue;
			}

			if ( is_string( $value ) ) {
				$out[ $key ] = self::scrub_string( $value );
				continue;
			}

			$out[ $key ] = $value;
		}

		return $out;
	}

	/**
	 * Remove anything that looks like a Google key or an email address.
	 *
	 * @param string $value Raw string.
	 * @return string
	 */
	private static function scrub_string( string $value ): string {
		$value = (string) preg_replace( '/AIza[0-9A-Za-z_\-]{10,}/', '[redacted-key]', $value );
		$value = (string) preg_replace( '/[^\s@]+@[^\s@]+\.[^\s@]+/', '[redacted-email]', $value );

		return mb_substr( $value, 0, 500 );
	}
}
