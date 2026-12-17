<?php
/**
 * Pricing engine CLI bridge.
 *
 * Reads a JSON job from stdin and writes the authoritative PHP results to
 * stdout, so `tests/test-js-parity.js` can compare the JavaScript preview
 * mirror against the real engine.
 *
 * Input:  {"settings": {...engine settings overrides...}, "scenarios": [ {...input...} ]}
 * Output: [ {"cents": {...}, "line_items": [...]} ]
 *
 * @package Danport\DeliveryCalculator
 */

declare( strict_types = 1 );

define( 'DDRC_TESTING', true );

require_once __DIR__ . '/../includes/class-money.php';
require_once __DIR__ . '/../includes/class-holidays.php';
require_once __DIR__ . '/../includes/class-pricing-engine.php';
require_once __DIR__ . '/../includes/class-settings.php';

use Danport\DeliveryCalculator\Pricing_Engine;
use Danport\DeliveryCalculator\Settings;

$raw = (string) file_get_contents( 'php://stdin' );
$job = json_decode( $raw, true );

if ( ! is_array( $job ) ) {
	fwrite( STDERR, "Invalid job JSON on stdin.\n" );
	exit( 2 );
}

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

$settings = array_merge(
	array(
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
	),
	is_array( $job['settings'] ?? null ) ? $job['settings'] : array()
);

$engine  = new Pricing_Engine( $settings );
$results = array();

foreach ( (array) ( $job['scenarios'] ?? array() ) as $scenario ) {
	$breakdown = $engine->calculate( (array) $scenario );

	$results[] = array(
		'cents'      => $breakdown['cents'],
		'line_items' => array_map(
			static function ( array $item ): array {
				return array(
					'key'       => $item['key'],
					'cents'     => $item['cents'],
					'formatted' => $item['formatted'],
				);
			},
			$breakdown['line_items']
		),
		'flags'      => $breakdown['flags'],
	);
}

echo json_encode( $results );
