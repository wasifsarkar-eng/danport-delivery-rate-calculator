<?php
/**
 * Pricing engine test suite.
 *
 * Runs with plain PHP -- no WordPress and no PHPUnit required:
 *
 *     php tests/test-pricing-engine.php
 *
 * The pricing engine, validator, holidays and money helpers are deliberately
 * free of WordPress dependencies so this file can exercise them directly.
 *
 * @package Danport\DeliveryCalculator
 */

declare( strict_types = 1 );

define( 'DDRC_TESTING', true );

require_once __DIR__ . '/../includes/class-money.php';
require_once __DIR__ . '/../includes/class-holidays.php';
require_once __DIR__ . '/../includes/class-pricing-engine.php';
require_once __DIR__ . '/../includes/class-validator.php';
require_once __DIR__ . '/../includes/class-settings.php';
require_once __DIR__ . '/../includes/class-google-routes.php';

use Danport\DeliveryCalculator\Money;
use Danport\DeliveryCalculator\Pricing_Engine;
use Danport\DeliveryCalculator\Settings;
use Danport\DeliveryCalculator\Validator;

/* =========================================================================
 * Micro test harness
 * ====================================================================== */

final class DDRC_Tests {

	/** @var int */
	public static int $passed = 0;

	/** @var array<int,string> */
	public static array $failures = array();

	/** @var string */
	private static string $group = '';

	/**
	 * Start a named group.
	 *
	 * @param string $name Group name.
	 * @return void
	 */
	public static function group( string $name ): void {
		self::$group = $name;
		echo "\n" . $name . "\n" . str_repeat( '-', strlen( $name ) ) . "\n";
	}

	/**
	 * Assert two values are identical.
	 *
	 * @param mixed  $expected Expected.
	 * @param mixed  $actual   Actual.
	 * @param string $message  Description.
	 * @return void
	 */
	public static function same( $expected, $actual, string $message ): void {
		if ( $expected === $actual ) {
			++self::$passed;
			printf( "  [PASS] %s\n", $message );

			return;
		}

		$failure = sprintf(
			'%s :: %s -- expected %s, got %s',
			self::$group,
			$message,
			var_export( $expected, true ),
			var_export( $actual, true )
		);

		self::$failures[] = $failure;
		printf( "  [FAIL] %s (expected %s, got %s)\n", $message, var_export( $expected, true ), var_export( $actual, true ) );
	}

	/**
	 * Assert a condition is true.
	 *
	 * @param bool   $condition Condition.
	 * @param string $message   Description.
	 * @return void
	 */
	public static function ok( bool $condition, string $message ): void {
		self::same( true, $condition, $message );
	}

	/**
	 * Print the summary and return the process exit code.
	 *
	 * @return int
	 */
	public static function summary(): int {
		$total = self::$passed + count( self::$failures );

		echo "\n" . str_repeat( '=', 66 ) . "\n";
		printf( "%d of %d assertions passed.\n", self::$passed, $total );

		if ( ! empty( self::$failures ) ) {
			echo "\nFAILURES:\n";

			foreach ( self::$failures as $failure ) {
				echo '  - ' . $failure . "\n";
			}

			return 1;
		}

		echo "ALL TESTS PASSED\n";

		return 0;
	}
}

/* =========================================================================
 * Fixtures
 * ====================================================================== */

/**
 * Build engine settings from the documented defaults.
 *
 * @param array<string,mixed> $overrides Values to override.
 * @return array<string,mixed>
 */
function ddrc_settings( array $overrides = array() ): array {
	$rates = Settings::default_rates();
	$hours = Settings::default_hours();

	$types = array();

	foreach ( $rates as $key => $row ) {
		$types[ $key ] = array(
			'label'          => $row['label'],
			'base_cents'     => $row['base_cents'],
			'per_mile_cents' => $row['per_mile_cents'],
			'included_miles' => $row['included_miles'],
		);
	}

	$settings = array(
		'types'                                  => $types,
		'weight_rules'                           => array(),
		'holidays'                               => array(),
		'active_start'                           => $hours['active_start'],
		'active_end'                             => $hours['active_end'],
		'weekend_holiday_per_mile_cents'         => $hours['weekend_holiday_per_mile_cents'],
		'weekend_holiday_respect_included_miles' => $hours['weekend_holiday_respect_included_miles'],
		'off_hours_percent'                      => $hours['off_hours_percent'],
		'off_hours_fixed_cents'                  => $hours['off_hours_fixed_cents'],
		'urgency_percent'                        => $hours['urgency_percent'],
		'wait_grace_minutes'                     => $hours['wait_grace_minutes'],
		'wait_rate_cents_per_minute'             => $hours['wait_rate_cents_per_minute'],
	);

	return array_merge( $settings, $overrides );
}

/**
 * Build a calculation input.
 *
 * @param array<string,mixed> $overrides Values to override.
 * @return array<string,mixed>
 */
function ddrc_input( array $overrides = array() ): array {
	return array_merge(
		array(
			'delivery_type' => 'packages',
			'miles'         => 10.0,
			'weight_lbs'    => 5.0,
			'date'          => '2026-09-16', // Wednesday.
			'time'          => '10:00',      // Regular hours.
			'urgent'        => false,
			'wait_minutes'  => 0,
		),
		$overrides
	);
}

/**
 * Convenience: run the engine and return the cents map.
 *
 * @param array<string,mixed> $input    Input.
 * @param array<string,mixed> $settings Settings.
 * @return array<string,int>
 */
function ddrc_calc( array $input, array $settings = array() ): array {
	$engine = new Pricing_Engine( ddrc_settings( $settings ) );

	return $engine->calculate( ddrc_input( $input ) )['cents'];
}

/* =========================================================================
 * Sanity: known calendar facts the date-based tests rely on
 * ====================================================================== */

DDRC_Tests::group( 'Fixture sanity' );
DDRC_Tests::same( 3, \Danport\DeliveryCalculator\Holidays::day_of_week( '2026-09-16' ), '2026-09-16 is a Wednesday' );
DDRC_Tests::same( 6, \Danport\DeliveryCalculator\Holidays::day_of_week( '2026-09-19' ), '2026-09-19 is a Saturday' );
DDRC_Tests::same( 7, \Danport\DeliveryCalculator\Holidays::day_of_week( '2026-09-20' ), '2026-09-20 is a Sunday' );

/* =========================================================================
 * TEST 1 - Auto Parts, 3 miles, weekday, regular hours
 * ====================================================================== */

DDRC_Tests::group( 'TEST 1 - Auto Parts 3 miles weekday = $20.00' );

$t1 = ddrc_calc( array( 'delivery_type' => 'auto_parts', 'miles' => 3.0 ) );

DDRC_Tests::same( 2000, $t1['base_fee'], 'base fee is $20.00' );
DDRC_Tests::same( 0, $t1['mileage_fee'], 'mileage is $0.00 inside the 5 included miles' );
DDRC_Tests::same( 0, $t1['weight_fee'], 'no weight surcharge configured' );
DDRC_Tests::same( 0, $t1['off_hours_percentage_fee'], 'not off-hours' );
DDRC_Tests::same( 0, $t1['urgency_fee'], 'not urgent' );
DDRC_Tests::same( 0, $t1['wait_fee'], 'no wait time' );
DDRC_Tests::same( 2000, $t1['total'], 'total is $20.00' );

/* =========================================================================
 * TEST 2 - Auto Parts, 8 miles, weekday
 * ====================================================================== */

DDRC_Tests::group( 'TEST 2 - Auto Parts 8 miles weekday = $25.25' );

$t2 = ddrc_calc( array( 'delivery_type' => 'auto_parts', 'miles' => 8.0 ) );

DDRC_Tests::same( 525, $t2['mileage_fee'], '3 chargeable miles x $1.75 = $5.25' );
DDRC_Tests::same( 2525, $t2['total'], 'total is $25.25' );

/* =========================================================================
 * TEST 3 - Packages, 10 miles, weekday
 * ====================================================================== */

DDRC_Tests::group( 'TEST 3 - Packages 10 miles weekday = $47.50' );

$t3 = ddrc_calc( array( 'delivery_type' => 'packages', 'miles' => 10.0 ) );

DDRC_Tests::same( 2500, $t3['base_fee'], 'base fee is $25.00' );
DDRC_Tests::same( 2250, $t3['mileage_fee'], '10 miles x $2.25 = $22.50' );
DDRC_Tests::same( 4750, $t3['total'], 'total is $47.50' );

/* =========================================================================
 * TEST 4 - Packages, 10 miles, weekend
 * ====================================================================== */

DDRC_Tests::group( 'TEST 4 - Packages 10 miles Saturday = $60.00' );

$t4 = ddrc_calc( array( 'delivery_type' => 'packages', 'miles' => 10.0, 'date' => '2026-09-19' ) );

DDRC_Tests::same( 2500, $t4['base_fee'], 'base fee still applies' );
DDRC_Tests::same( 3500, $t4['mileage_fee'], '10 miles x $3.50 weekend rate' );
DDRC_Tests::same( 6000, $t4['total'], 'total is $60.00' );

$t4_sunday = ddrc_calc( array( 'delivery_type' => 'packages', 'miles' => 10.0, 'date' => '2026-09-20' ) );
DDRC_Tests::same( 6000, $t4_sunday['total'], 'Sunday behaves identically to Saturday' );

// The weekend rate REPLACES the standard rate; it is never stacked.
DDRC_Tests::ok( $t4['mileage_fee'] < ( 2250 + 3500 ), 'weekend mileage replaces rather than stacks' );

/* =========================================================================
 * TEST 5 - Off-hours on a $50 applicable delivery fee
 * ====================================================================== */

DDRC_Tests::group( 'TEST 5 - $50 delivery fee + off-hours = $90.00' );

// Custom type producing exactly $50.00 of base + mileage.
$fifty_settings = ddrc_settings();
$fifty_settings['types']['flat_fifty'] = array(
	'label'          => 'Flat Fifty',
	'base_cents'     => 5000,
	'per_mile_cents' => 0,
	'included_miles' => 0.0,
);

$engine_t5 = new Pricing_Engine( $fifty_settings );
$t5 = $engine_t5->calculate( ddrc_input( array( 'delivery_type' => 'flat_fifty', 'miles' => 0.0, 'time' => '19:00' ) ) )['cents'];

DDRC_Tests::same( 5000, $t5['applicable_delivery_fee'], 'applicable delivery fee is $50.00' );
DDRC_Tests::same( 2000, $t5['off_hours_percentage_fee'], '40% of $50.00 = $20.00' );
DDRC_Tests::same( 2000, $t5['off_hours_fixed_fee'], 'fixed off-hours fee is $20.00' );
DDRC_Tests::same( 9000, $t5['total'], 'total after off-hours is $90.00' );

/* =========================================================================
 * TEST 6 - Wait time
 * ====================================================================== */

DDRC_Tests::group( 'TEST 6 - 25 minute wait = $15.00' );

$t6 = ddrc_calc( array( 'wait_minutes' => 25 ) );

DDRC_Tests::same( 1500, $t6['wait_fee'], '15 chargeable minutes x $1.00' );

$t6_under = ddrc_calc( array( 'wait_minutes' => 10 ) );
DDRC_Tests::same( 0, $t6_under['wait_fee'], '10 minutes is entirely inside the grace period' );

$t6_zero = ddrc_calc( array( 'wait_minutes' => 0 ) );
DDRC_Tests::same( 0, $t6_zero['wait_fee'], 'zero wait costs nothing' );

/* =========================================================================
 * TEST 7 - Combined condition
 * ====================================================================== */

DDRC_Tests::group( 'TEST 7 - Packages, 10 mi, Saturday 19:00, urgent, 25 min wait = $145.00' );

$t7 = ddrc_calc(
	array(
		'delivery_type' => 'packages',
		'miles'         => 10.0,
		'date'          => '2026-09-19',
		'time'          => '19:00',
		'urgent'        => true,
		'wait_minutes'  => 25,
	)
);

DDRC_Tests::same( 2500, $t7['base_fee'], 'base $25.00' );
DDRC_Tests::same( 3500, $t7['mileage_fee'], 'weekend mileage $35.00' );
DDRC_Tests::same( 6000, $t7['applicable_delivery_fee'], 'applicable delivery fee $60.00' );
DDRC_Tests::same( 2400, $t7['off_hours_percentage_fee'], 'off-hours 40% = $24.00' );
DDRC_Tests::same( 2000, $t7['off_hours_fixed_fee'], 'off-hours fixed $20.00' );
DDRC_Tests::same( 10400, $t7['pre_urgency_subtotal'], 'pre-urgency subtotal $104.00' );
DDRC_Tests::same( 2600, $t7['urgency_fee'], 'urgency 25% of $104.00 = $26.00' );
DDRC_Tests::same( 1500, $t7['wait_fee'], 'wait fee $15.00' );
DDRC_Tests::same( 14500, $t7['total'], 'TOTAL = $145.00' );

/* =========================================================================
 * TEST 8 - Holiday falling on a Saturday must not double-adjust
 * ====================================================================== */

DDRC_Tests::group( 'TEST 8 - Holiday on a Saturday adjusts mileage only once' );

$holiday_saturday = ddrc_settings(
	array(
		'holidays' => array(
			array( 'name' => 'Test Holiday', 'date' => '2026-09-19', 'annual' => false ),
		),
	)
);

$engine_t8 = new Pricing_Engine( $holiday_saturday );
$t8 = $engine_t8->calculate( ddrc_input( array( 'delivery_type' => 'packages', 'miles' => 10.0, 'date' => '2026-09-19' ) ) );

DDRC_Tests::ok( $t8['flags']['is_weekend'], 'flagged as weekend' );
DDRC_Tests::ok( $t8['flags']['is_holiday'], 'flagged as holiday' );
DDRC_Tests::same( 3500, $t8['cents']['mileage_fee'], 'mileage is still 10 x $3.50, not doubled' );
DDRC_Tests::same( 6000, $t8['cents']['total'], 'total identical to the weekend-only case' );
DDRC_Tests::same( $t4['total'], $t8['cents']['total'], 'weekend-only and weekend+holiday totals match exactly' );

// A weekday holiday gets the same treatment.
$holiday_weekday = ddrc_settings(
	array(
		'holidays' => array(
			array( 'name' => 'Weekday Holiday', 'date' => '2026-09-16', 'annual' => false ),
		),
	)
);

$engine_t8b = new Pricing_Engine( $holiday_weekday );
$t8b = $engine_t8b->calculate( ddrc_input( array( 'delivery_type' => 'packages', 'miles' => 10.0, 'date' => '2026-09-16' ) ) )['cents'];

DDRC_Tests::same( 6000, $t8b['total'], 'weekday holiday uses the weekend/holiday rate once' );

// Annual holidays match on month/day in any year.
$annual = ddrc_settings(
	array(
		'holidays' => array(
			array( 'name' => 'Independence Day', 'date' => '2020-07-04', 'annual' => true ),
		),
	)
);

$engine_t8c = new Pricing_Engine( $annual );
$t8c = $engine_t8c->calculate( ddrc_input( array( 'delivery_type' => 'packages', 'miles' => 10.0, 'date' => '2027-07-04' ) ) )['cents'];

DDRC_Tests::same( 6000, $t8c['total'], 'annual holiday matches a later year' );

/* =========================================================================
 * TEST 9 - Urgency is applied exactly once
 * ====================================================================== */

DDRC_Tests::group( 'TEST 9 - Urgency applied exactly once' );

$t9 = ddrc_calc(
	array(
		'delivery_type' => 'medical',
		'miles'         => 18.5,
		'time'          => '19:00',
		'urgent'        => true,
		'wait_minutes'  => 25,
	)
);

$expected_urgency = Money::percent_of( $t9['pre_urgency_subtotal'], 25.0 );

DDRC_Tests::same( $expected_urgency, $t9['urgency_fee'], 'urgency equals 25% of the pre-urgency subtotal' );

$sum_of_parts = $t9['base_fee']
	+ $t9['mileage_fee']
	+ $t9['weight_fee']
	+ $t9['off_hours_percentage_fee']
	+ $t9['off_hours_fixed_fee']
	+ $t9['urgency_fee']
	+ $t9['wait_fee'];

DDRC_Tests::same( $sum_of_parts, $t9['total'], 'total is exactly the sum of its line items (no hidden second markup)' );

// The wait fee must not be inside the urgency basis.
$t9_no_wait = ddrc_calc(
	array(
		'delivery_type' => 'medical',
		'miles'         => 18.5,
		'time'          => '19:00',
		'urgent'        => true,
		'wait_minutes'  => 0,
	)
);

DDRC_Tests::same( $t9_no_wait['urgency_fee'], $t9['urgency_fee'], 'wait time does not change the urgency fee' );
DDRC_Tests::same( 1500, $t9['total'] - $t9_no_wait['total'], 'the only difference is the raw $15.00 wait fee' );

// Turning urgency off removes the fee entirely.
$t9_off = ddrc_calc(
	array(
		'delivery_type' => 'medical',
		'miles'         => 18.5,
		'time'          => '19:00',
		'urgent'        => false,
		'wait_minutes'  => 25,
	)
);

DDRC_Tests::same( 0, $t9_off['urgency_fee'], 'no urgency fee when the toggle is off' );
DDRC_Tests::same( $t9['total'] - $t9['urgency_fee'], $t9_off['total'], 'urgency contributes exactly its own line' );

/* =========================================================================
 * TEST 10 / 11 - Non-address changes must never trigger a Google request
 * ====================================================================== */

DDRC_Tests::group( 'TEST 10 & 11 - Route lookups depend only on the addresses' );

$key_base = \Danport\DeliveryCalculator\Google_Routes::cache_key( 'ChIJ_ORIGIN_ABC', 'ChIJ_DEST_XYZ' );
$key_same = \Danport\DeliveryCalculator\Google_Routes::cache_key( 'ChIJ_ORIGIN_ABC', 'ChIJ_DEST_XYZ', 'DRIVE' );

DDRC_Tests::same( $key_base, $key_same, 'cache key is stable for the same origin/destination/mode' );

$key_other = \Danport\DeliveryCalculator\Google_Routes::cache_key( 'ChIJ_ORIGIN_ABC', 'ChIJ_OTHER_DEST' );
DDRC_Tests::ok( $key_base !== $key_other, 'a changed destination produces a different cache key' );

// The cache key signature accepts nothing but the two place IDs and the
// travel mode, so no pricing input can participate in it.
$reflection = new ReflectionMethod( \Danport\DeliveryCalculator\Google_Routes::class, 'cache_key' );
DDRC_Tests::same( 3, $reflection->getNumberOfParameters(), 'cache_key() takes exactly origin, destination and travel mode' );

// Static guard on the front-end: requestRoute() must have exactly one call
// site, inside maybeRequestRoute(), and refreshQuote() must not reference it.
$js = (string) file_get_contents( __DIR__ . '/../assets/js/calculator.js' );

DDRC_Tests::same(
	1,
	preg_match_all( '/this\.requestRoute\(/', $js ),
	'calculator.js calls requestRoute() from exactly one place'
);

$refresh_start = strpos( $js, 'Calculator.prototype.refreshQuote' );
$refresh_end   = strpos( $js, 'Calculator.prototype.fetchQuote' );
$refresh_body  = substr( $js, (int) $refresh_start, (int) $refresh_end - (int) $refresh_start );

DDRC_Tests::ok(
	false === strpos( $refresh_body, 'requestRoute' ),
	'refreshQuote() (weight/date/time/type/urgency/wait) never requests a route'
);

$maybe_start = strpos( $js, 'Calculator.prototype.maybeRequestRoute' );
$maybe_end   = strpos( $js, 'Calculator.prototype.requestRoute' );
$maybe_body  = substr( $js, (int) $maybe_start, (int) $maybe_end - (int) $maybe_start );

DDRC_Tests::ok(
	false !== strpos( $maybe_body, 'this.lastRouteKey' ),
	'maybeRequestRoute() reuses the cached distance when the addresses are unchanged'
);

/* =========================================================================
 * TEST 12 - Unvalidated typed addresses cannot produce a quote
 * ====================================================================== */

DDRC_Tests::group( 'TEST 12 - A typed address without a Google place is rejected' );

$enabled = array_keys( Settings::default_rates() );

$typed = Validator::validate_quote_input(
	array(
		'origin_place_id'      => '123 Main Street, Dallas TX',
		'destination_place_id' => '',
		'delivery_type'        => 'packages',
		'weight_lbs'           => 10,
		'date'                 => '2099-01-01',
		'time'                 => '10:00',
	),
	$enabled
);

DDRC_Tests::same( false, $typed['ok'], 'validation fails' );
DDRC_Tests::ok( isset( $typed['errors']['origin_place_id'] ), 'the typed pickup address is rejected' );
DDRC_Tests::ok( isset( $typed['errors']['destination_place_id'] ), 'the empty destination is rejected' );

DDRC_Tests::same( false, Validator::is_place_id( '123 Main St' ), 'a street address is not a place ID' );
DDRC_Tests::same( false, Validator::is_place_id( '' ), 'an empty string is not a place ID' );
DDRC_Tests::same( false, Validator::is_place_id( 'short' ), 'a too-short token is not a place ID' );
DDRC_Tests::same( true, Validator::is_place_id( 'ChIJd8BlQ2BZwokRAFUEcm_qrcA' ), 'a real place ID is accepted' );

$valid = Validator::validate_quote_input(
	array(
		'origin_place_id'      => 'ChIJd8BlQ2BZwokRAFUEcm_qrcA',
		'destination_place_id' => 'ChIJN1t_tDeuEmsRUsoyG83frY4',
		'delivery_type'        => 'packages',
		'weight_lbs'           => 10,
		'date'                 => '2099-01-01',
		'time'                 => '10:00',
		'wait_minutes'         => 25,
	),
	$enabled
);

DDRC_Tests::same( true, $valid['ok'], 'two real place IDs validate cleanly' );

// Weight is mandatory.
$no_weight = Validator::validate_quote_input(
	array(
		'origin_place_id'      => 'ChIJd8BlQ2BZwokRAFUEcm_qrcA',
		'destination_place_id' => 'ChIJN1t_tDeuEmsRUsoyG83frY4',
		'delivery_type'        => 'packages',
		'weight_lbs'           => '',
		'date'                 => '2099-01-01',
		'time'                 => '10:00',
	),
	$enabled
);

DDRC_Tests::same( false, $no_weight['ok'], 'a missing weight fails validation' );
DDRC_Tests::ok( isset( $no_weight['errors']['weight_lbs'] ), 'the weight error is reported on the weight field' );

/* =========================================================================
 * TEST 13 - No weight bracket means $0.00, not an error
 * ====================================================================== */

DDRC_Tests::group( 'TEST 13 - Unconfigured weight brackets cost $0.00' );

$t13 = ddrc_calc( array( 'weight_lbs' => 4200.0 ) );

DDRC_Tests::same( 0, $t13['weight_fee'], 'a very heavy shipment with no rules costs $0.00' );
DDRC_Tests::same( 4750, $t13['total'], 'the rest of the quote is unaffected' );

// With rules configured the first matching bracket is used.
$weight_settings = ddrc_settings(
	array(
		'weight_rules' => array(
			array( 'label' => '0-50 lbs', 'min_lbs' => 0, 'max_lbs' => 50, 'charge_cents' => 0, 'types' => array(), 'enabled' => true ),
			array( 'label' => '51-100 lbs', 'min_lbs' => 50.01, 'max_lbs' => 100, 'charge_cents' => 500, 'types' => array(), 'enabled' => true ),
			array( 'label' => '100+ lbs', 'min_lbs' => 100.01, 'max_lbs' => '', 'charge_cents' => 1500, 'types' => array( 'medical' ), 'enabled' => true ),
			array( 'label' => 'disabled rule', 'min_lbs' => 0, 'max_lbs' => 1, 'charge_cents' => 9900, 'types' => array(), 'enabled' => false ),
		),
	)
);

$engine_t13 = new Pricing_Engine( $weight_settings );

DDRC_Tests::same( 0, $engine_t13->calculate( ddrc_input( array( 'weight_lbs' => 25.0 ) ) )['cents']['weight_fee'], '25 lbs falls in the free bracket' );
DDRC_Tests::same( 500, $engine_t13->calculate( ddrc_input( array( 'weight_lbs' => 75.0 ) ) )['cents']['weight_fee'], '75 lbs costs $5.00' );
DDRC_Tests::same( 1500, $engine_t13->calculate( ddrc_input( array( 'weight_lbs' => 250.0, 'delivery_type' => 'medical' ) ) )['cents']['weight_fee'], '250 lbs medical costs $15.00' );
DDRC_Tests::same( 0, $engine_t13->calculate( ddrc_input( array( 'weight_lbs' => 250.0, 'delivery_type' => 'packages' ) ) )['cents']['weight_fee'], 'the open bracket only applies to medical' );
DDRC_Tests::same( 0, $engine_t13->calculate( ddrc_input( array( 'weight_lbs' => 0.5 ) ) )['cents']['weight_fee'], 'a disabled rule never charges' );

// The weight surcharge is added BEFORE the off-hours percentage.
$t13_off = $engine_t13->calculate( ddrc_input( array( 'weight_lbs' => 75.0, 'time' => '19:00' ) ) )['cents'];

// Packages: $25.00 base + (10 mi x $2.25) $22.50 + $5.00 weight = $52.50.
DDRC_Tests::same( 5250, $t13_off['applicable_delivery_fee'], 'base + mileage + weight = $52.50' );
DDRC_Tests::same( 2100, $t13_off['off_hours_percentage_fee'], 'the off-hours 40% includes the weight surcharge (40% of $52.50)' );

// Proof that the weight surcharge is inside the off-hours basis: without it
// the 40% would only be $19.00.
$t13_no_weight = ( new Pricing_Engine( ddrc_settings() ) )->calculate( ddrc_input( array( 'weight_lbs' => 75.0, 'time' => '19:00' ) ) )['cents'];
DDRC_Tests::same( 1900, $t13_no_weight['off_hours_percentage_fee'], 'without a weight rule the same shipment is only 40% of $47.50' );

/* =========================================================================
 * TEST 14 - The legacy $35/hour rule must not exist anywhere
 * ====================================================================== */

DDRC_Tests::group( 'TEST 14 - The legacy $35/hour rule is never applied' );

$breakdown_keys = array_keys( ddrc_calc( array() ) );

foreach ( $breakdown_keys as $key ) {
	DDRC_Tests::ok(
		false === stripos( $key, 'hour' ) || false !== stripos( $key, 'off_hours' ),
		'breakdown key "' . $key . '" is not an hourly charge'
	);
}

$sources = array_merge(
	glob( __DIR__ . '/../includes/*.php' ) ?: array(),
	glob( __DIR__ . '/../assets/js/*.js' ) ?: array(),
	glob( __DIR__ . '/../templates/*.php' ) ?: array()
);

$hourly_hits = array();

foreach ( $sources as $file ) {
	$contents = (string) file_get_contents( $file );

	if ( preg_match( '/(hourly|per_hour|perHour|per-hour|hourly_rate)/i', $contents ) ) {
		$hourly_hits[] = basename( $file );
	}
}

DDRC_Tests::same( array(), $hourly_hits, 'no source file contains an hourly rate concept' );

// A long weekend night delivery is priced by percentage + fixed fee only --
// never by elapsed hours.
$t14 = ddrc_calc(
	array(
		'delivery_type' => 'specimen',
		'miles'         => 20.0,
		'date'          => '2026-09-19',
		'time'          => '23:00',
		'wait_minutes'  => 180,
	)
);

$expected_t14 = 4500                    // base
	+ 7000                              // 20 mi x $3.50 weekend
	+ 0                                 // weight
	+ Money::percent_of( 11500, 40.0 )  // off-hours 40%
	+ 2000                              // off-hours fixed
	+ 0                                 // not urgent
	+ ( 170 * 100 );                    // wait: 180 - 10 grace

DDRC_Tests::same( $expected_t14, $t14['total'], 'a 23:00 weekend delivery uses only documented charges' );

/* =========================================================================
 * Supporting behaviour
 * ====================================================================== */

DDRC_Tests::group( 'Off-hours boundaries' );

DDRC_Tests::same( 0, ddrc_calc( array( 'time' => '08:00' ) )['off_hours_percentage_fee'], '08:00 is in regular hours' );
DDRC_Tests::same( 0, ddrc_calc( array( 'time' => '16:59' ) )['off_hours_percentage_fee'], '16:59 is in regular hours' );
DDRC_Tests::ok( ddrc_calc( array( 'time' => '17:00' ) )['off_hours_percentage_fee'] > 0, '17:00 is off-hours' );
DDRC_Tests::ok( ddrc_calc( array( 'time' => '07:59' ) )['off_hours_percentage_fee'] > 0, '07:59 is off-hours' );
DDRC_Tests::ok( ddrc_calc( array( 'time' => '03:00' ) )['off_hours_percentage_fee'] > 0, '03:00 is off-hours' );

DDRC_Tests::group( 'Auto Parts weekend edge case (isolated + switchable)' );

$auto_weekend_default = ddrc_calc(
	array( 'delivery_type' => 'auto_parts', 'miles' => 10.0, 'date' => '2026-09-19' )
);

DDRC_Tests::same( 3500, $auto_weekend_default['mileage_fee'], 'DEFAULT: all 10 miles at the weekend rate' );
DDRC_Tests::same( 5500, $auto_weekend_default['total'], 'DEFAULT total = $20 base + $35 mileage' );

$auto_weekend_included = ddrc_calc(
	array( 'delivery_type' => 'auto_parts', 'miles' => 10.0, 'date' => '2026-09-19' ),
	array( 'weekend_holiday_respect_included_miles' => true )
);

DDRC_Tests::same( 1750, $auto_weekend_included['mileage_fee'], 'SWITCHED: 5 chargeable miles at the weekend rate' );
DDRC_Tests::same( 3750, $auto_weekend_included['total'], 'SWITCHED total = $20 base + $17.50 mileage' );

DDRC_Tests::group( 'Money and rounding' );

DDRC_Tests::same( 2000, Money::to_cents( '20' ), '"20" -> 2000 cents' );
DDRC_Tests::same( 2050, Money::to_cents( '$20.50' ), '"$20.50" -> 2050 cents' );
DDRC_Tests::same( 175, Money::to_cents( 1.75 ), '1.75 -> 175 cents' );
DDRC_Tests::same( 123456, Money::to_cents( '1,234.56' ), 'thousands separators are handled' );
DDRC_Tests::same( 0, Money::to_cents( 'abc' ), 'garbage becomes 0' );
DDRC_Tests::same( 3, Money::round_cents( 2.5 ), 'half rounds up (2.5 -> 3)' );
DDRC_Tests::same( 3, Money::round_cents( 2.675 ), 'binary float noise does not round down' );
DDRC_Tests::same( '35.00', Money::to_decimal_string( 3500 ), 'currency renders to exactly 2 decimals' );
DDRC_Tests::same( '$1,234.50', Money::format( 123450 ), 'display formatting includes separators' );

// Distance keeps full precision internally, but displays to 1 decimal.
$engine_precision = new Pricing_Engine( ddrc_settings() );
$precise = $engine_precision->calculate( ddrc_input( array( 'delivery_type' => 'medical', 'miles' => 18.435 ) ) );

DDRC_Tests::same( '18.4', $precise['distance']['miles_display'], '18.435 miles displays as 18.4' );
DDRC_Tests::same( 4609, $precise['cents']['mileage_fee'], 'mileage is calculated from 18.435, not 18.4 (18.435 x 250 = 4608.75 -> 4609)' );

DDRC_Tests::group( 'Distance conversion' );

DDRC_Tests::same( 1.0, round( \Danport\DeliveryCalculator\Google_Routes::meters_to_miles( 1609.344 ), 9 ), '1609.344 m is exactly 1 mile' );
DDRC_Tests::same( 10.0, round( \Danport\DeliveryCalculator\Google_Routes::meters_to_miles( 16093.44 ), 9 ), '16093.44 m is exactly 10 miles' );

DDRC_Tests::group( 'Undocumented pricing is never invented' );

$documented = array(
	'base_fee',
	'mileage_fee',
	'weight_fee',
	'applicable_delivery_fee',
	'off_hours_percentage_fee',
	'off_hours_fixed_fee',
	'pre_urgency_subtotal',
	'urgency_fee',
	'wait_fee',
	'total',
);

DDRC_Tests::same( $documented, array_keys( ddrc_calc( array() ) ), 'the breakdown contains only documented charges' );

$line_keys = array_column(
	( new Pricing_Engine( ddrc_settings() ) )->calculate( ddrc_input( array( 'urgent' => true, 'time' => '19:00', 'wait_minutes' => 25 ) ) )['line_items'],
	'key'
);

$allowed_lines = array( 'base_fee', 'mileage_fee', 'weight_fee', 'off_hours_percentage_fee', 'off_hours_fixed_fee', 'urgency_fee', 'wait_fee' );

DDRC_Tests::same( array(), array_diff( $line_keys, $allowed_lines ), 'no fuel, tax, liftgate, vehicle or minimum-order line items exist' );

DDRC_Tests::group( 'Zero-value rows are hidden' );

$plain = ( new Pricing_Engine( ddrc_settings() ) )->calculate( ddrc_input( array() ) );
$plain_keys = array_column( $plain['line_items'], 'key' );

DDRC_Tests::same( array( 'base_fee', 'mileage_fee' ), $plain_keys, 'a simple weekday quote shows only base and mileage' );

exit( DDRC_Tests::summary() );
