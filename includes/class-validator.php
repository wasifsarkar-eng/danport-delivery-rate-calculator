<?php
/**
 * Input validation and normalisation.
 *
 * Every value that arrives from a browser passes through here before it
 * reaches the pricing engine or the database. WordPress helpers are used when
 * available but the class degrades gracefully so it stays unit-testable.
 *
 * @package Danport\DeliveryCalculator
 */

declare( strict_types = 1 );

namespace Danport\DeliveryCalculator;

defined( 'ABSPATH' ) || defined( 'DDRC_TESTING' ) || exit;

require_once __DIR__ . '/class-holidays.php';
require_once __DIR__ . '/class-pricing-engine.php';

/**
 * Validator.
 */
final class Validator {

	/**
	 * Upper sanity bound for weight, in pounds.
	 */
	public const MAX_WEIGHT_LBS = 20000.0;

	/**
	 * Upper sanity bound for anticipated wait time, in minutes.
	 */
	public const MAX_WAIT_MINUTES = 1440;

	/**
	 * Validate a Google Place ID.
	 *
	 * Place IDs are opaque, but they are always a bounded string of URL-safe
	 * characters. Anything else is a manually typed address (or an attack) and
	 * must never reach the Google Routes API.
	 *
	 * @param mixed $place_id Candidate place ID.
	 * @return bool
	 */
	public static function is_place_id( $place_id ): bool {
		if ( ! is_string( $place_id ) ) {
			return false;
		}

		$place_id = trim( $place_id );

		if ( strlen( $place_id ) < 8 || strlen( $place_id ) > 512 ) {
			return false;
		}

		return 1 === preg_match( '/^[A-Za-z0-9_\-]+$/', $place_id );
	}

	/**
	 * Validate and normalise quote calculation input.
	 *
	 * TEST 12: a quote is impossible without two valid Google Place IDs, so a
	 * manually typed address that was never confirmed against an autocomplete
	 * suggestion is rejected here rather than silently priced.
	 *
	 * @param array<string,mixed> $raw               Raw request payload.
	 * @param array<int,string>   $enabled_type_keys Delivery types the customer may pick.
	 * @return array{ok:bool,errors:array<string,string>,data:array<string,mixed>}
	 */
	public static function validate_quote_input( array $raw, array $enabled_type_keys ): array {
		$errors = array();
		$data   = array();

		/* -------- addresses -------- */
		$origin      = isset( $raw['origin_place_id'] ) ? trim( (string) $raw['origin_place_id'] ) : '';
		$destination = isset( $raw['destination_place_id'] ) ? trim( (string) $raw['destination_place_id'] ) : '';

		if ( ! self::is_place_id( $origin ) ) {
			$errors['origin_place_id'] = self::text( 'Please choose a pickup address from the suggestions list.' );
		}

		if ( ! self::is_place_id( $destination ) ) {
			$errors['destination_place_id'] = self::text( 'Please choose a delivery address from the suggestions list.' );
		}

		if ( '' !== $origin && $origin === $destination ) {
			$errors['destination_place_id'] = self::text( 'The pickup and delivery addresses must be different.' );
		}

		$data['origin_place_id']      = $origin;
		$data['destination_place_id'] = $destination;

		/* -------- delivery type -------- */
		$type = isset( $raw['delivery_type'] ) ? self::key( (string) $raw['delivery_type'] ) : '';

		if ( '' === $type || ! in_array( $type, $enabled_type_keys, true ) ) {
			$errors['delivery_type'] = self::text( 'Please select a valid delivery type.' );
			$type                    = '';
		}

		$data['delivery_type'] = $type;

		/* -------- weight (required) -------- */
		$weight_raw = $raw['weight_lbs'] ?? ( $raw['weight'] ?? '' );
		$weight_str = is_string( $weight_raw ) ? trim( $weight_raw ) : $weight_raw;

		if ( '' === $weight_str || null === $weight_str || ! is_numeric( $weight_str ) ) {
			$errors['weight_lbs'] = self::text( 'Please enter the shipment weight in pounds.' );
			$weight               = 0.0;
		} else {
			$weight = round( (float) $weight_str, 2 );

			if ( $weight <= 0 ) {
				$errors['weight_lbs'] = self::text( 'Weight must be greater than zero.' );
			} elseif ( $weight > self::MAX_WEIGHT_LBS ) {
				$errors['weight_lbs'] = sprintf(
					/* translators: %s: maximum weight */
					self::text( 'Weight cannot exceed %s lbs. Please contact us for freight shipments.' ),
					number_format( self::MAX_WEIGHT_LBS )
				);
			}
		}

		$data['weight_lbs'] = max( 0.0, $weight );

		/* -------- date -------- */
		$date = isset( $raw['date'] ) ? trim( (string) $raw['date'] ) : '';

		if ( ! Holidays::is_valid_date( $date ) ) {
			$errors['date'] = self::text( 'Please choose a valid delivery date.' );
			$date           = '';
		} elseif ( $date < self::today() ) {
			$errors['date'] = self::text( 'The delivery date cannot be in the past.' );
		}

		$data['date'] = $date;

		/* -------- time -------- */
		$time = isset( $raw['time'] ) ? Pricing_Engine::normalize_time( (string) $raw['time'] ) : '';

		if ( '' === $time ) {
			$errors['time'] = self::text( 'Please choose a valid delivery time.' );
		}

		$data['time'] = $time;

		/* -------- urgency -------- */
		$data['urgent'] = self::to_bool( $raw['urgent'] ?? false );

		/* -------- wait time -------- */
		$wait_raw = $raw['wait_minutes'] ?? 0;
		$wait     = ( is_numeric( $wait_raw ) ) ? (int) round( (float) $wait_raw ) : 0;

		if ( $wait < 0 ) {
			$wait = 0;
		}

		if ( $wait > self::MAX_WAIT_MINUTES ) {
			$errors['wait_minutes'] = self::text( 'Anticipated wait time cannot exceed 24 hours.' );
			$wait                   = self::MAX_WAIT_MINUTES;
		}

		$data['wait_minutes'] = $wait;

		return array(
			'ok'     => empty( $errors ),
			'errors' => $errors,
			'data'   => $data,
		);
	}

	/**
	 * Validate and normalise the delivery request (customer) form.
	 *
	 * @param array<string,mixed> $raw Raw request payload.
	 * @return array{ok:bool,errors:array<string,string>,data:array<string,mixed>}
	 */
	public static function validate_request_fields( array $raw ): array {
		$errors = array();

		$required_text = array(
			'customer_name'         => self::text( 'Please enter your name.' ),
			'pickup_contact_name'   => self::text( 'Please enter the pickup contact name.' ),
			'pickup_address'        => self::text( 'Please enter the full pickup address.' ),
			'delivery_contact_name' => self::text( 'Please enter the delivery contact name.' ),
			'delivery_address'      => self::text( 'Please enter the full delivery address.' ),
		);

		$data = array();

		foreach ( $required_text as $field => $message ) {
			$value = self::text_field( $raw[ $field ] ?? '' );

			if ( '' === $value ) {
				$errors[ $field ] = $message;
			}

			$data[ $field ] = $value;
		}

		$data['company_name']    = self::text_field( $raw['company_name'] ?? '' );
		$data['cargo_description'] = self::textarea_field( $raw['cargo_description'] ?? '', 2000 );
		$data['special_instructions'] = self::textarea_field( $raw['special_instructions'] ?? '', 2000 );

		/* -------- email -------- */
		$email = self::email_field( $raw['email'] ?? '' );

		if ( '' === $email ) {
			$errors['email'] = self::text( 'Please enter a valid email address.' );
		}

		$data['email'] = $email;

		/* -------- phone -------- */
		$phone       = self::text_field( $raw['phone'] ?? '' );
		$phone_digits = preg_replace( '/\D/', '', $phone );

		if ( '' === $phone || strlen( (string) $phone_digits ) < 7 ) {
			$errors['phone'] = self::text( 'Please enter a valid phone number.' );
		}

		$data['phone'] = $phone;

		/* -------- pickup date & time -------- */
		$pickup_date = trim( (string) ( $raw['pickup_date'] ?? '' ) );

		if ( ! Holidays::is_valid_date( $pickup_date ) ) {
			$errors['pickup_date'] = self::text( 'Please choose a valid pickup date.' );
			$pickup_date           = '';
		} elseif ( $pickup_date < self::today() ) {
			$errors['pickup_date'] = self::text( 'The pickup date cannot be in the past.' );
		}

		$data['pickup_date'] = $pickup_date;

		$pickup_time = Pricing_Engine::normalize_time( (string) ( $raw['pickup_time'] ?? '' ) );

		if ( '' === $pickup_time ) {
			$errors['pickup_time'] = self::text( 'Please choose a preferred pickup time.' );
		}

		$data['pickup_time'] = $pickup_time;

		/* -------- acknowledgements -------- */
		if ( ! self::to_bool( $raw['acknowledge_estimate'] ?? false ) ) {
			$errors['acknowledge_estimate'] = self::text( 'Please acknowledge that the quote is an estimate.' );
		}

		if ( ! self::to_bool( $raw['agree_privacy'] ?? false ) ) {
			$errors['agree_privacy'] = self::text( 'Please agree to the privacy policy.' );
		}

		$data['acknowledge_estimate'] = self::to_bool( $raw['acknowledge_estimate'] ?? false );
		$data['agree_privacy']        = self::to_bool( $raw['agree_privacy'] ?? false );

		return array(
			'ok'     => empty( $errors ),
			'errors' => $errors,
			'data'   => $data,
		);
	}

	/* =====================================================================
	 * Primitive helpers (WordPress-optional)
	 * ================================================================== */

	/**
	 * Loose boolean coercion for form values.
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	public static function to_bool( $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}

		if ( is_numeric( $value ) ) {
			return 0 !== (int) $value;
		}

		if ( is_string( $value ) ) {
			return in_array( strtolower( trim( $value ) ), array( '1', 'true', 'yes', 'on' ), true );
		}

		return false;
	}

	/**
	 * Today's date in the site timezone (or UTC outside WordPress).
	 *
	 * @return string Y-m-d.
	 */
	public static function today(): string {
		if ( function_exists( 'wp_date' ) ) {
			return (string) wp_date( 'Y-m-d' );
		}

		return gmdate( 'Y-m-d' );
	}

	/**
	 * sanitize_key() with a fallback.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function key( string $value ): string {
		if ( function_exists( 'sanitize_key' ) ) {
			return sanitize_key( $value );
		}

		return strtolower( (string) preg_replace( '/[^a-zA-Z0-9_\-]/', '', $value ) );
	}

	/**
	 * sanitize_text_field() with a fallback and a length cap.
	 *
	 * @param mixed $value  Raw value.
	 * @param int   $length Maximum length.
	 * @return string
	 */
	public static function text_field( $value, int $length = 200 ): string {
		$value = is_scalar( $value ) ? (string) $value : '';

		if ( function_exists( 'sanitize_text_field' ) ) {
			$value = sanitize_text_field( $value );
		} else {
			$value = trim( (string) preg_replace( '/[\r\n\t\0\x0B]+/', ' ', wp_strip_all_tags_fallback( $value ) ) );
		}

		return mb_substr( $value, 0, $length );
	}

	/**
	 * sanitize_textarea_field() with a fallback and a length cap.
	 *
	 * @param mixed $value  Raw value.
	 * @param int   $length Maximum length.
	 * @return string
	 */
	public static function textarea_field( $value, int $length = 2000 ): string {
		$value = is_scalar( $value ) ? (string) $value : '';

		if ( function_exists( 'sanitize_textarea_field' ) ) {
			$value = sanitize_textarea_field( $value );
		} else {
			$value = trim( wp_strip_all_tags_fallback( $value ) );
		}

		return mb_substr( $value, 0, $length );
	}

	/**
	 * sanitize_email() + is_email() with a fallback.
	 *
	 * @param mixed $value Raw value.
	 * @return string Empty string when invalid.
	 */
	public static function email_field( $value ): string {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';

		if ( function_exists( 'sanitize_email' ) && function_exists( 'is_email' ) ) {
			$value = sanitize_email( $value );

			return is_email( $value ) ? $value : '';
		}

		return false !== filter_var( $value, FILTER_VALIDATE_EMAIL ) ? $value : '';
	}

	/**
	 * Translate when WordPress is loaded.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function text( string $text ): string {
		if ( function_exists( '__' ) ) {
			// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- literals are passed by callers.
			return __( $text, 'danport-delivery-rate-calculator' );
		}

		return $text;
	}
}

if ( ! function_exists( __NAMESPACE__ . '\wp_strip_all_tags_fallback' ) ) {
	/**
	 * Minimal tag stripper used only when WordPress is not loaded (tests).
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	function wp_strip_all_tags_fallback( string $value ): string {
		$value = (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $value );

		return strip_tags( $value );
	}
}
