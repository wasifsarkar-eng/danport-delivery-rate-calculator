<?php
/**
 * Weekend / holiday date evaluation.
 *
 * Pure logic, no WordPress dependency, so the pricing engine stays testable.
 *
 * @package Danport\DeliveryCalculator
 */

declare( strict_types = 1 );

namespace Danport\DeliveryCalculator;

defined( 'ABSPATH' ) || defined( 'DDRC_TESTING' ) || exit;

/**
 * Determines whether a delivery date is a weekend and/or a recognised holiday.
 */
final class Holidays {

	/**
	 * Saturday / Sunday check.
	 *
	 * @param string $date Date in Y-m-d format.
	 * @return bool
	 */
	public static function is_weekend( string $date ): bool {
		$day = self::day_of_week( $date );

		return ( 6 === $day || 7 === $day );
	}

	/**
	 * Check a date against the admin managed holiday list.
	 *
	 * @param string               $date     Date in Y-m-d format.
	 * @param array<int,array<string,mixed>> $holidays Holiday rows: name, date, annual.
	 * @return bool
	 */
	public static function is_holiday( string $date, array $holidays ): bool {
		return null !== self::match_holiday( $date, $holidays );
	}

	/**
	 * Return the matching holiday row, or null.
	 *
	 * @param string                         $date     Date in Y-m-d format.
	 * @param array<int,array<string,mixed>> $holidays Holiday rows.
	 * @return array<string,mixed>|null
	 */
	public static function match_holiday( string $date, array $holidays ) {
		if ( ! self::is_valid_date( $date ) ) {
			return null;
		}

		$md = substr( $date, 5 ); // MM-DD.

		foreach ( $holidays as $holiday ) {
			$holiday_date = isset( $holiday['date'] ) ? (string) $holiday['date'] : '';

			if ( ! self::is_valid_date( $holiday_date ) ) {
				continue;
			}

			$annual = ! empty( $holiday['annual'] );

			if ( $annual ) {
				if ( substr( $holiday_date, 5 ) === $md ) {
					return $holiday;
				}
				continue;
			}

			if ( $holiday_date === $date ) {
				return $holiday;
			}
		}

		return null;
	}

	/**
	 * ISO day of week (1 = Monday ... 7 = Sunday). Returns 0 for invalid input.
	 *
	 * @param string $date Date in Y-m-d format.
	 * @return int
	 */
	public static function day_of_week( string $date ): int {
		if ( ! self::is_valid_date( $date ) ) {
			return 0;
		}

		$dt = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, new \DateTimeZone( 'UTC' ) );

		if ( ! $dt instanceof \DateTimeImmutable ) {
			return 0;
		}

		return (int) $dt->format( 'N' );
	}

	/**
	 * Strict Y-m-d validation.
	 *
	 * @param string $date Candidate date.
	 * @return bool
	 */
	public static function is_valid_date( string $date ): bool {
		if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return false;
		}

		$dt = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, new \DateTimeZone( 'UTC' ) );

		return ( $dt instanceof \DateTimeImmutable && $dt->format( 'Y-m-d' ) === $date );
	}
}
