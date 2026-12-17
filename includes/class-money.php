<?php
/**
 * Integer-cents money helpers.
 *
 * All monetary values inside this plugin are stored and calculated as integer
 * cents. Only the presentation layer converts back to decimal dollars.
 *
 * This class intentionally contains NO WordPress function calls so that the
 * pricing engine remains unit-testable outside of WordPress.
 *
 * @package Danport\DeliveryCalculator
 */

declare( strict_types = 1 );

namespace Danport\DeliveryCalculator;

defined( 'ABSPATH' ) || defined( 'DDRC_TESTING' ) || exit;

/**
 * Money value helpers.
 */
final class Money {

	/**
	 * Convert a user supplied dollar amount into integer cents.
	 *
	 * Accepts "20", "20.5", "$20.50", "1,234.56", 20.5, etc.
	 *
	 * @param mixed $dollars Raw dollar value.
	 * @return int Cents.
	 */
	public static function to_cents( $dollars ): int {
		if ( is_int( $dollars ) || is_float( $dollars ) ) {
			$value = (float) $dollars;
		} else {
			$clean = preg_replace( '/[^0-9.\-]/', '', (string) $dollars );
			$value = ( '' === $clean || '-' === $clean || '.' === $clean ) ? 0.0 : (float) $clean;
		}

		return self::round_cents( $value * 100 );
	}

	/**
	 * Round a fractional cent amount to a whole cent using half-up
	 * (away from zero) behaviour.
	 *
	 * A tiny epsilon guards against binary floating point values that land
	 * just below a .5 boundary (e.g. 2.674999999999 for 2.675).
	 *
	 * @param float $cents Fractional cents.
	 * @return int Whole cents.
	 */
	public static function round_cents( float $cents ): int {
		if ( ! is_finite( $cents ) ) {
			return 0;
		}

		$scaled = round( $cents, 6 );

		return (int) round( $scaled, 0, PHP_ROUND_HALF_UP );
	}

	/**
	 * Multiply a cents amount by a percentage, returning whole cents.
	 *
	 * @param int   $cents   Base amount in cents.
	 * @param float $percent Percentage (40.0 means 40%).
	 * @return int Whole cents.
	 */
	public static function percent_of( int $cents, float $percent ): int {
		return self::round_cents( $cents * ( $percent / 100 ) );
	}

	/**
	 * Convert cents to a float dollar amount (for JSON output).
	 *
	 * @param int $cents Cents.
	 * @return float Dollars.
	 */
	public static function to_dollars( int $cents ): float {
		return round( $cents / 100, 2 );
	}

	/**
	 * Format cents as a plain decimal string with exactly 2 decimals.
	 *
	 * @param int $cents Cents.
	 * @return string e.g. "1234.50".
	 */
	public static function to_decimal_string( int $cents ): string {
		return number_format( $cents / 100, 2, '.', '' );
	}

	/**
	 * Format cents for display, including thousands separators and symbol.
	 *
	 * @param int    $cents  Cents.
	 * @param string $symbol Currency symbol.
	 * @return string e.g. "$1,234.50".
	 */
	public static function format( int $cents, string $symbol = '$' ): string {
		$negative = $cents < 0;
		$abs      = abs( $cents );
		$out      = $symbol . number_format( $abs / 100, 2, '.', ',' );

		return $negative ? '-' . $out : $out;
	}
}
