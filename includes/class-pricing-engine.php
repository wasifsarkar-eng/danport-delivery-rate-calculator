<?php
/**
 * Authoritative pricing engine.
 *
 * THE single source of pricing truth for this plugin.
 *
 * Deliberately free of WordPress dependencies (every apply_filters() call is
 * guarded) so the engine can be unit tested standalone. Do not add direct
 * WordPress API calls here -- pass everything in through $settings.
 *
 * Calculation order (authoritative, see README.md):
 *
 *   1. base_fee + mileage_fee            (weekday rules OR weekend/holiday replacement)
 *   2. + weight_fee                       => applicable_delivery_fee
 *   3. off_hours_percentage_fee = applicable_delivery_fee * off_hours_percent
 *      off_hours_fixed_fee
 *   4. pre_urgency_subtotal = applicable_delivery_fee + off_hours_percentage_fee + off_hours_fixed_fee
 *   5. urgency_fee = pre_urgency_subtotal * urgency_percent
 *   6. wait_fee = max(0, wait_minutes - grace) * per_minute_rate   (NOT marked up by urgency)
 *   7. total = sum of all of the above
 *
 * @package Danport\DeliveryCalculator
 */

declare( strict_types = 1 );

namespace Danport\DeliveryCalculator;

defined( 'ABSPATH' ) || defined( 'DDRC_TESTING' ) || exit;

require_once __DIR__ . '/class-money.php';
require_once __DIR__ . '/class-holidays.php';

/**
 * Pricing engine.
 */
final class Pricing_Engine {

	/**
	 * Normalised settings (money already expressed in integer cents).
	 *
	 * @var array<string,mixed>
	 */
	private array $settings;

	/**
	 * Constructor.
	 *
	 * @param array<string,mixed> $settings Normalised settings array. See Settings::for_engine().
	 */
	public function __construct( array $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Calculate a full quote breakdown.
	 *
	 * @param array<string,mixed> $input Calculation input. See normalize_input().
	 * @return array<string,mixed> Structured breakdown.
	 */
	public function calculate( array $input ): array {
		$input = $this->normalize_input( $input );
		$input = self::filter( 'danport_delivery_calculation_input', $input, $this->settings );

		$type_key = (string) $input['delivery_type'];
		$type     = $this->delivery_type( $type_key );
		$miles    = (float) $input['miles'];

		/* ------------------------------------------------------------------
		 * Date context: weekend and holiday are evaluated ONCE. A date that is
		 * both a Saturday and a recognised holiday triggers the weekend/holiday
		 * mileage replacement exactly one time.
		 * ---------------------------------------------------------------- */
		$holidays     = isset( $this->settings['holidays'] ) && is_array( $this->settings['holidays'] ) ? $this->settings['holidays'] : array();
		$holiday_row  = Holidays::match_holiday( (string) $input['date'], $holidays );
		$is_weekend   = Holidays::is_weekend( (string) $input['date'] );
		$is_holiday   = ( null !== $holiday_row );
		$premium_rate = ( $is_weekend || $is_holiday );

		/* ---------------- STEP 1: base + mileage ---------------- */
		$base_cents = (int) $type['base_cents'];

		$mileage = $this->mileage_fee( $miles, $type, $premium_rate );

		/* ---------------- STEP 2: weight ---------------- */
		$weight_rule  = $this->match_weight_rule( (float) $input['weight_lbs'], $type_key );
		$weight_cents = null === $weight_rule ? 0 : (int) $weight_rule['charge_cents'];

		$applicable_delivery_fee_cents = $base_cents + $mileage['cents'] + $weight_cents;

		/* ---------------- STEP 3: off hours ---------------- */
		$is_off_hours = $this->is_off_hours( (string) $input['time'] );

		$off_hours_percent     = (float) $this->settings['off_hours_percent'];
		$off_hours_pct_cents   = 0;
		$off_hours_fixed_cents = 0;

		if ( $is_off_hours ) {
			$off_hours_pct_cents   = Money::percent_of( $applicable_delivery_fee_cents, $off_hours_percent );
			$off_hours_fixed_cents = (int) $this->settings['off_hours_fixed_cents'];
		}

		/* ---------------- STEP 4: pre-urgency subtotal ---------------- */
		$pre_urgency_subtotal_cents = $applicable_delivery_fee_cents + $off_hours_pct_cents + $off_hours_fixed_cents;

		/* ---------------- STEP 5: urgency (applied exactly once) ---------------- */
		$urgency_percent = (float) $this->settings['urgency_percent'];
		$urgency_cents   = ! empty( $input['urgent'] )
			? $this->urgency_fee( $pre_urgency_subtotal_cents, $urgency_percent )
			: 0;

		/* ---------------- STEP 6: wait time (never marked up by urgency) ---------------- */
		$wait = $this->wait_fee( (int) $input['wait_minutes'] );

		/* ---------------- STEP 7: total ---------------- */
		$total_cents = $base_cents
			+ $mileage['cents']
			+ $weight_cents
			+ $off_hours_pct_cents
			+ $off_hours_fixed_cents
			+ $urgency_cents
			+ $wait['cents'];

		$breakdown = array(
			'delivery_type'     => $type_key,
			'delivery_type_label' => (string) $type['label'],
			'distance'          => array(
				'miles'         => $miles,
				'miles_display' => number_format( $miles, 1, '.', ',' ),
			),
			'weight_lbs'        => (float) $input['weight_lbs'],
			'date'              => (string) $input['date'],
			'time'              => (string) $input['time'],
			'flags'             => array(
				'is_weekend'       => $is_weekend,
				'is_holiday'       => $is_holiday,
				'holiday_name'     => $is_holiday && isset( $holiday_row['name'] ) ? (string) $holiday_row['name'] : '',
				'premium_mileage'  => $premium_rate,
				'is_off_hours'     => $is_off_hours,
				'is_urgent'        => (bool) $input['urgent'],
				'weight_rule_matched' => ( null !== $weight_rule ),
				'weight_rule_label'   => null === $weight_rule ? '' : (string) $weight_rule['label'],
			),
			'mileage'           => array(
				'billable_miles'  => $mileage['billable_miles'],
				'included_miles'  => $mileage['included_miles'],
				'rate_cents'      => $mileage['rate_cents'],
				'rate_is_premium' => $mileage['rate_is_premium'],
			),
			'wait'              => array(
				'minutes'            => (int) $input['wait_minutes'],
				'grace_minutes'      => $wait['grace_minutes'],
				'chargeable_minutes' => $wait['chargeable_minutes'],
				'rate_cents'         => $wait['rate_cents'],
			),
			'rates'             => array(
				'off_hours_percent' => $off_hours_percent,
				'urgency_percent'   => $urgency_percent,
			),
			'cents'             => array(
				'base_fee'                => $base_cents,
				'mileage_fee'             => $mileage['cents'],
				'weight_fee'              => $weight_cents,
				'applicable_delivery_fee' => $applicable_delivery_fee_cents,
				'off_hours_percentage_fee' => $off_hours_pct_cents,
				'off_hours_fixed_fee'     => $off_hours_fixed_cents,
				'pre_urgency_subtotal'    => $pre_urgency_subtotal_cents,
				'urgency_fee'             => $urgency_cents,
				'wait_fee'                => $wait['cents'],
				'total'                   => $total_cents,
			),
		);

		$breakdown = self::filter( 'danport_delivery_breakdown', $breakdown, $input, $this->settings );

		// Allow a final adjustment, then keep the reported total in sync.
		$final_total = (int) self::filter( 'danport_delivery_final_total', $breakdown['cents']['total'], $breakdown, $input );

		$breakdown['cents']['total'] = $final_total;
		$breakdown['dollars']        = $this->dollars_map( $breakdown['cents'] );
		$breakdown['formatted']      = $this->formatted_map( $breakdown['cents'] );
		$breakdown['line_items']     = $this->line_items( $breakdown );
		$breakdown['currency_symbol'] = $this->currency_symbol();

		return $breakdown;
	}

	/* =====================================================================
	 * Isolated rule methods
	 * ================================================================== */

	/**
	 * Mileage fee.
	 *
	 * WEEKEND / HOLIDAY AUTO PARTS EDGE CASE lives here and nowhere else.
	 *
	 * The written specification states that on a weekend or recognised holiday
	 * the weekend/holiday per-mile rate REPLACES the delivery type's normal
	 * mileage pricing while the base fee still applies. Applied literally, the
	 * Auto Parts "first 5 miles included" allowance is part of that replaced
	 * mileage pricing, so by default every mile is billed at the weekend rate.
	 *
	 * If the client later decides that the included miles should survive on
	 * weekends, flip the `weekend_holiday_respect_included_miles` setting (or
	 * the `danport_delivery_weekend_respects_included_miles` filter). No other
	 * code needs to change.
	 *
	 * @param float               $miles         Precise driving distance in miles.
	 * @param array<string,mixed> $type          Delivery type config.
	 * @param bool                $premium_rate  Whether weekend/holiday pricing applies.
	 * @return array{cents:int,billable_miles:float,included_miles:float,rate_cents:int,rate_is_premium:bool}
	 */
	private function mileage_fee( float $miles, array $type, bool $premium_rate ): array {
		$miles          = max( 0.0, $miles );
		$included_miles = max( 0.0, (float) $type['included_miles'] );

		if ( $premium_rate ) {
			$rate_cents = (int) $this->settings['weekend_holiday_per_mile_cents'];

			$respect_included = (bool) self::filter(
				'danport_delivery_weekend_respects_included_miles',
				! empty( $this->settings['weekend_holiday_respect_included_miles'] ),
				$type
			);

			if ( ! $respect_included ) {
				$included_miles = 0.0;
			}
		} else {
			$rate_cents = (int) $type['per_mile_cents'];
		}

		$billable_miles = max( 0.0, $miles - $included_miles );
		$cents          = Money::round_cents( $billable_miles * $rate_cents );

		return array(
			'cents'           => $cents,
			'billable_miles'  => $billable_miles,
			'included_miles'  => $included_miles,
			'rate_cents'      => $rate_cents,
			'rate_is_premium' => $premium_rate,
		);
	}

	/**
	 * Urgency fee.
	 *
	 * Isolated so the basis can be changed in exactly one place if the client
	 * clarifies the rule (see the urgency note in README.md).
	 *
	 * @param int   $basis_cents Pre-urgency subtotal in cents.
	 * @param float $percent     Urgency percentage.
	 * @return int Cents.
	 */
	private function urgency_fee( int $basis_cents, float $percent ): int {
		$basis_cents = (int) self::filter( 'danport_delivery_urgency_basis', $basis_cents, $this->settings );

		return Money::percent_of( $basis_cents, $percent );
	}

	/**
	 * Wait-time fee.
	 *
	 * chargeable = max(0, wait_minutes - grace); fee = chargeable * rate.
	 *
	 * @param int $wait_minutes Anticipated wait in minutes.
	 * @return array{cents:int,grace_minutes:int,chargeable_minutes:int,rate_cents:int}
	 */
	private function wait_fee( int $wait_minutes ): array {
		$grace      = max( 0, (int) $this->settings['wait_grace_minutes'] );
		$rate_cents = max( 0, (int) $this->settings['wait_rate_cents_per_minute'] );
		$chargeable = max( 0, $wait_minutes - $grace );

		return array(
			'cents'              => $chargeable * $rate_cents,
			'grace_minutes'      => $grace,
			'chargeable_minutes' => $chargeable,
			'rate_cents'         => $rate_cents,
		);
	}

	/**
	 * Whether a delivery time falls outside of active operating hours.
	 *
	 * Active window is inclusive of the start minute and exclusive of the end
	 * minute: with 08:00-17:00, 08:00 is active and 17:00 is off-hours.
	 * An overnight active window (start > end) is supported. If start === end
	 * the business is treated as always active.
	 *
	 * @param string $time HH:MM.
	 * @return bool
	 */
	public function is_off_hours( string $time ): bool {
		$minutes = self::time_to_minutes( $time );

		if ( null === $minutes ) {
			return false;
		}

		$start = self::time_to_minutes( (string) $this->settings['active_start'] );
		$end   = self::time_to_minutes( (string) $this->settings['active_end'] );

		if ( null === $start || null === $end || $start === $end ) {
			return false;
		}

		if ( $start < $end ) {
			$active = ( $minutes >= $start && $minutes < $end );
		} else {
			// Overnight active window, e.g. 20:00 -> 06:00.
			$active = ( $minutes >= $start || $minutes < $end );
		}

		return ! $active;
	}

	/**
	 * Find the first enabled weight rule that applies.
	 *
	 * Rules are inclusive on both bounds. An empty `types` array means the rule
	 * applies to every delivery type. When no rule matches the surcharge is
	 * $0.00 -- never an error.
	 *
	 * @param float  $weight_lbs Weight in pounds.
	 * @param string $type_key   Delivery type key.
	 * @return array<string,mixed>|null
	 */
	public function match_weight_rule( float $weight_lbs, string $type_key ) {
		$rules = isset( $this->settings['weight_rules'] ) && is_array( $this->settings['weight_rules'] )
			? $this->settings['weight_rules']
			: array();

		foreach ( $rules as $rule ) {
			if ( empty( $rule['enabled'] ) ) {
				continue;
			}

			$min = (float) ( $rule['min_lbs'] ?? 0 );
			$max = isset( $rule['max_lbs'] ) && '' !== $rule['max_lbs'] ? (float) $rule['max_lbs'] : INF;

			if ( $weight_lbs < $min || $weight_lbs > $max ) {
				continue;
			}

			$types = isset( $rule['types'] ) && is_array( $rule['types'] ) ? $rule['types'] : array();

			if ( ! empty( $types ) && ! in_array( $type_key, $types, true ) ) {
				continue;
			}

			return $rule;
		}

		return null;
	}

	/* =====================================================================
	 * Helpers
	 * ================================================================== */

	/**
	 * Resolve a delivery type config, falling back to a safe zero-rate type.
	 *
	 * @param string $key Delivery type key.
	 * @return array<string,mixed>
	 */
	private function delivery_type( string $key ): array {
		$types = isset( $this->settings['types'] ) && is_array( $this->settings['types'] ) ? $this->settings['types'] : array();

		if ( isset( $types[ $key ] ) && is_array( $types[ $key ] ) ) {
			return array(
				'label'          => (string) ( $types[ $key ]['label'] ?? $key ),
				'base_cents'     => (int) ( $types[ $key ]['base_cents'] ?? 0 ),
				'per_mile_cents' => (int) ( $types[ $key ]['per_mile_cents'] ?? 0 ),
				'included_miles' => (float) ( $types[ $key ]['included_miles'] ?? 0 ),
			);
		}

		return array(
			'label'          => $key,
			'base_cents'     => 0,
			'per_mile_cents' => 0,
			'included_miles' => 0.0,
		);
	}

	/**
	 * Coerce raw input into the shape the engine expects.
	 *
	 * @param array<string,mixed> $input Raw input.
	 * @return array<string,mixed>
	 */
	private function normalize_input( array $input ): array {
		$date = isset( $input['date'] ) ? (string) $input['date'] : '';
		$time = isset( $input['time'] ) ? (string) $input['time'] : '';

		return array(
			'delivery_type' => isset( $input['delivery_type'] ) ? (string) $input['delivery_type'] : '',
			'miles'         => isset( $input['miles'] ) ? max( 0.0, (float) $input['miles'] ) : 0.0,
			'weight_lbs'    => isset( $input['weight_lbs'] ) ? max( 0.0, (float) $input['weight_lbs'] ) : 0.0,
			'date'          => Holidays::is_valid_date( $date ) ? $date : '',
			'time'          => null === self::time_to_minutes( $time ) ? '' : self::normalize_time( $time ),
			'urgent'        => ! empty( $input['urgent'] ),
			'wait_minutes'  => isset( $input['wait_minutes'] ) ? max( 0, (int) $input['wait_minutes'] ) : 0,
		);
	}

	/**
	 * Convert HH:MM to minutes past midnight.
	 *
	 * @param string $time Time string.
	 * @return int|null
	 */
	public static function time_to_minutes( string $time ): ?int {
		if ( 1 !== preg_match( '/^(\d{1,2}):(\d{2})(?::\d{2})?$/', trim( $time ), $m ) ) {
			return null;
		}

		$hours   = (int) $m[1];
		$minutes = (int) $m[2];

		if ( $hours > 23 || $minutes > 59 ) {
			return null;
		}

		return ( $hours * 60 ) + $minutes;
	}

	/**
	 * Normalise a time string to zero padded HH:MM.
	 *
	 * @param string $time Time string.
	 * @return string
	 */
	public static function normalize_time( string $time ): string {
		$minutes = self::time_to_minutes( $time );

		if ( null === $minutes ) {
			return '';
		}

		return sprintf( '%02d:%02d', intdiv( $minutes, 60 ), $minutes % 60 );
	}

	/**
	 * Map every cents value to a float dollar value.
	 *
	 * @param array<string,int> $cents Cents map.
	 * @return array<string,float>
	 */
	private function dollars_map( array $cents ): array {
		$out = array();

		foreach ( $cents as $key => $value ) {
			$out[ $key ] = Money::to_dollars( (int) $value );
		}

		return $out;
	}

	/**
	 * Map every cents value to a formatted currency string.
	 *
	 * @param array<string,int> $cents Cents map.
	 * @return array<string,string>
	 */
	private function formatted_map( array $cents ): array {
		$symbol = $this->currency_symbol();
		$out    = array();

		foreach ( $cents as $key => $value ) {
			$out[ $key ] = Money::format( (int) $value, $symbol );
		}

		return $out;
	}

	/**
	 * Currency symbol used for display.
	 *
	 * @return string
	 */
	private function currency_symbol(): string {
		return (string) self::filter( 'danport_delivery_currency_symbol', '$' );
	}

	/**
	 * Build the display line items, hiding rows that carry no information.
	 *
	 * @param array<string,mixed> $b Breakdown.
	 * @return array<int,array<string,mixed>>
	 */
	private function line_items( array $b ): array {
		$symbol = $this->currency_symbol();
		$cents  = $b['cents'];
		$rows   = array();

		$add = static function ( string $key, string $label, int $amount, string $note = '' ) use ( &$rows, $symbol ): void {
			$rows[] = array(
				'key'       => $key,
				'label'     => $label,
				'note'      => $note,
				'cents'     => $amount,
				'formatted' => Money::format( $amount, $symbol ),
			);
		};

		$per_mile = Money::format( (int) $b['mileage']['rate_cents'], $symbol );

		$add( 'base_fee', self::text( 'Base Delivery Fee' ), (int) $cents['base_fee'] );

		$mileage_note = sprintf(
			/* translators: 1: billable miles, 2: per mile rate */
			self::text( '%1$s mi billable at %2$s/mi' ),
			number_format( (float) $b['mileage']['billable_miles'], 1, '.', ',' ),
			$per_mile
		);

		if ( (float) $b['mileage']['included_miles'] > 0 ) {
			$mileage_note .= ' ' . sprintf(
				/* translators: %s: number of included miles */
				self::text( '(first %s mi included)' ),
				number_format( (float) $b['mileage']['included_miles'], 1, '.', ',' )
			);
		}

		if ( $b['mileage']['rate_is_premium'] ) {
			$mileage_note .= ' ' . self::text( '(weekend/holiday rate)' );
		}

		$add( 'mileage_fee', self::text( 'Mileage Charge' ), (int) $cents['mileage_fee'], $mileage_note );

		if ( 0 !== (int) $cents['weight_fee'] ) {
			$add(
				'weight_fee',
				self::text( 'Weight Charge' ),
				(int) $cents['weight_fee'],
				(string) $b['flags']['weight_rule_label']
			);
		}

		if ( $b['flags']['is_off_hours'] ) {
			$add(
				'off_hours_percentage_fee',
				sprintf(
					/* translators: %s: percentage */
					self::text( 'Off-Hours Surcharge (%s%%)' ),
					self::trim_number( (float) $b['rates']['off_hours_percent'] )
				),
				(int) $cents['off_hours_percentage_fee']
			);

			if ( 0 !== (int) $cents['off_hours_fixed_fee'] ) {
				$add( 'off_hours_fixed_fee', self::text( 'Off-Hours Fee' ), (int) $cents['off_hours_fixed_fee'] );
			}
		}

		if ( $b['flags']['is_urgent'] && 0 !== (int) $cents['urgency_fee'] ) {
			$add(
				'urgency_fee',
				sprintf(
					/* translators: %s: percentage */
					self::text( 'Urgent / Immediate Delivery (%s%%)' ),
					self::trim_number( (float) $b['rates']['urgency_percent'] )
				),
				(int) $cents['urgency_fee']
			);
		}

		if ( 0 !== (int) $cents['wait_fee'] ) {
			$add(
				'wait_fee',
				self::text( 'Wait-Time Fee' ),
				(int) $cents['wait_fee'],
				sprintf(
					/* translators: 1: chargeable minutes, 2: grace minutes */
					self::text( '%1$d chargeable min (%2$d min grace)' ),
					(int) $b['wait']['chargeable_minutes'],
					(int) $b['wait']['grace_minutes']
				)
			);
		}

		return $rows;
	}

	/**
	 * Format a float without trailing zeros ("40" not "40.00").
	 *
	 * @param float $value Value.
	 * @return string
	 */
	private static function trim_number( float $value ): string {
		$out = number_format( $value, 2, '.', '' );
		$out = rtrim( rtrim( $out, '0' ), '.' );

		return '' === $out ? '0' : $out;
	}

	/**
	 * Translate a string when WordPress is available.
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

	/**
	 * apply_filters() that degrades to a no-op outside WordPress.
	 *
	 * @param string $hook  Filter name.
	 * @param mixed  $value Value.
	 * @param mixed  ...$args Extra args.
	 * @return mixed
	 */
	private static function filter( string $hook, $value, ...$args ) {
		if ( function_exists( 'apply_filters' ) ) {
			return apply_filters( $hook, $value, ...$args );
		}

		return $value;
	}
}
