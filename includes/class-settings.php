<?php
/**
 * Settings storage, defaults, and sanitisation.
 *
 * Settings are split across one option per admin tab so that saving a single
 * tab through the Settings API can never wipe the other tabs.
 *
 * All monetary settings are persisted as INTEGER CENTS. The admin UI accepts
 * and renders dollars.
 *
 * @package Danport\DeliveryCalculator
 */

declare( strict_types = 1 );

namespace Danport\DeliveryCalculator;

defined( 'ABSPATH' ) || defined( 'DDRC_TESTING' ) || exit;

require_once __DIR__ . '/class-money.php';
require_once __DIR__ . '/class-holidays.php';
require_once __DIR__ . '/class-pricing-engine.php';

/**
 * Settings service.
 */
final class Settings {

	public const OPTION_RATES        = 'ddrc_rates';
	public const OPTION_WEIGHT_RULES = 'ddrc_weight_rules';
	public const OPTION_HOURS        = 'ddrc_hours';
	public const OPTION_HOLIDAYS     = 'ddrc_holidays';
	public const OPTION_GOOGLE       = 'ddrc_google';
	public const OPTION_GENERAL      = 'ddrc_general';

	public const OPTION_GROUP = 'ddrc_settings';

	/**
	 * Every option name this plugin owns.
	 *
	 * @return array<int,string>
	 */
	public static function option_names(): array {
		return array(
			self::OPTION_RATES,
			self::OPTION_WEIGHT_RULES,
			self::OPTION_HOURS,
			self::OPTION_HOLIDAYS,
			self::OPTION_GOOGLE,
			self::OPTION_GENERAL,
		);
	}

	/* =====================================================================
	 * Defaults
	 * ================================================================== */

	/**
	 * Canonical delivery types with their documented default rates.
	 *
	 * Money in cents. `included_miles` are miles bundled into the base fee.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function default_rates(): array {
		return array(
			'auto_parts' => array(
				'label'          => 'Auto Parts',
				'enabled'        => true,
				'base_cents'     => 2000,
				'per_mile_cents' => 175,
				'included_miles' => 5.0,
			),
			'packages'   => array(
				'label'          => 'Packages',
				'enabled'        => true,
				'base_cents'     => 2500,
				'per_mile_cents' => 225,
				'included_miles' => 0.0,
			),
			'floral'     => array(
				'label'          => 'Floral',
				'enabled'        => true,
				'base_cents'     => 2500,
				'per_mile_cents' => 200,
				'included_miles' => 0.0,
			),
			'deadlines'  => array(
				'label'          => 'Deadlines & Arrangements',
				'enabled'        => true,
				'base_cents'     => 3000,
				'per_mile_cents' => 250,
				'included_miles' => 0.0,
			),
			'medical'    => array(
				'label'          => 'Medical',
				'enabled'        => true,
				'base_cents'     => 3500,
				'per_mile_cents' => 250,
				'included_miles' => 0.0,
			),
			'specimen'   => array(
				'label'          => 'Specimen',
				'enabled'        => true,
				'base_cents'     => 4500,
				'per_mile_cents' => 300,
				'included_miles' => 0.0,
			),
		);
	}

	/**
	 * Hours and surcharge defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function default_hours(): array {
		return array(
			'active_start'                           => '08:00',
			'active_end'                             => '17:00',
			'weekend_holiday_per_mile_cents'         => 350,
			'weekend_holiday_respect_included_miles' => false,
			'off_hours_percent'                      => 40.0,
			'off_hours_fixed_cents'                  => 2000,
			'urgency_percent'                        => 25.0,
			'wait_grace_minutes'                     => 10,
			'wait_rate_cents_per_minute'             => 100,
		);
	}

	/**
	 * Google integration defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function default_google(): array {
		return array(
			'browser_key'    => '',
			'server_key'     => '',
			'restrict_texas' => true,
			'region_codes'   => 'us',
			'cache_ttl'      => 12 * 3600,
		);
	}

	/**
	 * General defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function default_general(): array {
		$email = function_exists( 'get_option' ) ? (string) get_option( 'admin_email', '' ) : '';

		return array(
			'notification_email'   => $email,
			'request_form_enabled' => true,
			'brand_color'          => '',
			'debug'                => false,
			'estimate_disclaimer'  => 'This is an estimated quote. Final pricing is confirmed by Danport Delivery dispatch.',
		);
	}

	/**
	 * Complete default configuration (all tabs).
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'rates'        => self::default_rates(),
			'weight_rules' => array(),
			'hours'        => self::default_hours(),
			'holidays'     => array(),
			'google'       => self::default_google(),
			'general'      => self::default_general(),
		);
	}

	/* =====================================================================
	 * Readers
	 * ================================================================== */

	/**
	 * Delivery rate configuration merged over defaults.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function rates(): array {
		$defaults = self::default_rates();
		$stored   = get_option( self::OPTION_RATES, array() );
		$stored   = is_array( $stored ) ? $stored : array();
		$out      = array();

		foreach ( $defaults as $key => $default ) {
			$row = isset( $stored[ $key ] ) && is_array( $stored[ $key ] ) ? $stored[ $key ] : array();

			$out[ $key ] = array(
				'label'          => isset( $row['label'] ) && '' !== $row['label'] ? (string) $row['label'] : $default['label'],
				'enabled'        => isset( $row['enabled'] ) ? (bool) $row['enabled'] : $default['enabled'],
				'base_cents'     => isset( $row['base_cents'] ) ? (int) $row['base_cents'] : $default['base_cents'],
				'per_mile_cents' => isset( $row['per_mile_cents'] ) ? (int) $row['per_mile_cents'] : $default['per_mile_cents'],
				'included_miles' => isset( $row['included_miles'] ) ? (float) $row['included_miles'] : $default['included_miles'],
			);
		}

		return $out;
	}

	/**
	 * Only the delivery types that are enabled for customers.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function enabled_rates(): array {
		return array_filter(
			self::rates(),
			static fn( array $row ): bool => ! empty( $row['enabled'] )
		);
	}

	/**
	 * Hours and surcharges merged over defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function hours(): array {
		$stored = get_option( self::OPTION_HOURS, array() );
		$stored = is_array( $stored ) ? $stored : array();

		return array_merge( self::default_hours(), $stored );
	}

	/**
	 * Weight rules.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function weight_rules(): array {
		$stored = get_option( self::OPTION_WEIGHT_RULES, array() );

		return is_array( $stored ) ? array_values( $stored ) : array();
	}

	/**
	 * Holiday rows.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function holidays(): array {
		$stored = get_option( self::OPTION_HOLIDAYS, array() );

		return is_array( $stored ) ? array_values( $stored ) : array();
	}

	/**
	 * Google settings merged over defaults (keys resolved through constants).
	 *
	 * @return array<string,mixed>
	 */
	public static function google(): array {
		$stored = get_option( self::OPTION_GOOGLE, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$out    = array_merge( self::default_google(), $stored );

		$out['cache_ttl'] = max( 0, (int) $out['cache_ttl'] );

		return $out;
	}

	/**
	 * General settings merged over defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function general(): array {
		$stored = get_option( self::OPTION_GENERAL, array() );
		$stored = is_array( $stored ) ? $stored : array();

		return array_merge( self::default_general(), $stored );
	}

	/* =====================================================================
	 * Google key resolution
	 * ================================================================== */

	/**
	 * Browser (front-end) Google Maps key.
	 *
	 * Constant DANPORT_GOOGLE_BROWSER_KEY wins over the database value.
	 *
	 * @return string
	 */
	public static function browser_key(): string {
		if ( defined( 'DANPORT_GOOGLE_BROWSER_KEY' ) && '' !== (string) constant( 'DANPORT_GOOGLE_BROWSER_KEY' ) ) {
			return trim( (string) constant( 'DANPORT_GOOGLE_BROWSER_KEY' ) );
		}

		$google = self::google();

		return trim( (string) $google['browser_key'] );
	}

	/**
	 * Server-side Google key. NEVER output this to the browser.
	 *
	 * Constant DANPORT_GOOGLE_SERVER_KEY wins over the database value.
	 *
	 * @return string
	 */
	public static function server_key(): string {
		if ( defined( 'DANPORT_GOOGLE_SERVER_KEY' ) && '' !== (string) constant( 'DANPORT_GOOGLE_SERVER_KEY' ) ) {
			return trim( (string) constant( 'DANPORT_GOOGLE_SERVER_KEY' ) );
		}

		$google = self::google();

		return trim( (string) $google['server_key'] );
	}

	/**
	 * Whether a key is supplied by a wp-config.php constant.
	 *
	 * @param string $which 'browser' or 'server'.
	 * @return bool
	 */
	public static function key_is_constant( string $which ): bool {
		$constant = 'browser' === $which ? 'DANPORT_GOOGLE_BROWSER_KEY' : 'DANPORT_GOOGLE_SERVER_KEY';

		return defined( $constant ) && '' !== (string) constant( $constant );
	}

	/* =====================================================================
	 * Engine payload
	 * ================================================================== */

	/**
	 * Build the flat, normalised settings array the pricing engine consumes.
	 *
	 * @return array<string,mixed>
	 */
	public static function for_engine(): array {
		$rates = self::rates();
		$hours = self::hours();

		$types = array();

		foreach ( $rates as $key => $row ) {
			$types[ $key ] = array(
				'label'          => (string) $row['label'],
				'base_cents'     => (int) $row['base_cents'],
				'per_mile_cents' => (int) $row['per_mile_cents'],
				'included_miles' => (float) $row['included_miles'],
			);
		}

		$settings = array(
			'types'                                  => $types,
			'weight_rules'                           => self::weight_rules(),
			'holidays'                               => self::holidays(),
			'active_start'                           => (string) $hours['active_start'],
			'active_end'                             => (string) $hours['active_end'],
			'weekend_holiday_per_mile_cents'         => (int) $hours['weekend_holiday_per_mile_cents'],
			'weekend_holiday_respect_included_miles' => (bool) $hours['weekend_holiday_respect_included_miles'],
			'off_hours_percent'                      => (float) $hours['off_hours_percent'],
			'off_hours_fixed_cents'                  => (int) $hours['off_hours_fixed_cents'],
			'urgency_percent'                        => (float) $hours['urgency_percent'],
			'wait_grace_minutes'                     => (int) $hours['wait_grace_minutes'],
			'wait_rate_cents_per_minute'             => (int) $hours['wait_rate_cents_per_minute'],
		);

		/**
		 * Filter the settings handed to the pricing engine.
		 *
		 * @param array<string,mixed> $settings Engine settings.
		 */
		return (array) apply_filters( 'danport_delivery_settings', $settings );
	}

	/* =====================================================================
	 * Activation seeding
	 * ================================================================== */

	/**
	 * Seed defaults without ever overwriting an existing configuration.
	 *
	 * add_option() is a no-op when the option already exists, which is exactly
	 * the behaviour required on plugin updates.
	 *
	 * @return void
	 */
	public static function seed_defaults(): void {
		add_option( self::OPTION_RATES, self::default_rates() );
		add_option( self::OPTION_WEIGHT_RULES, array() );
		add_option( self::OPTION_HOURS, self::default_hours() );
		add_option( self::OPTION_HOLIDAYS, array() );
		add_option( self::OPTION_GOOGLE, self::default_google() );
		add_option( self::OPTION_GENERAL, self::default_general() );
	}

	/* =====================================================================
	 * Sanitisation callbacks (Settings API)
	 * ================================================================== */

	/**
	 * Sanitise the delivery rates tab.
	 *
	 * @param mixed $input Raw POST value.
	 * @return array<string,array<string,mixed>>
	 */
	public static function sanitize_rates( $input ): array {
		$defaults = self::default_rates();
		$current  = self::rates();
		$input    = is_array( $input ) ? $input : array();
		$out      = array();

		foreach ( $defaults as $key => $default ) {
			// A delivery type absent from the submission was never on the
			// screen, so keep whatever is already configured instead of
			// silently zeroing its rates.
			if ( ! isset( $input[ $key ] ) || ! is_array( $input[ $key ] ) ) {
				$out[ $key ] = $current[ $key ] ?? $default;
				continue;
			}

			$row = $input[ $key ];

			$label = isset( $row['label'] ) ? sanitize_text_field( (string) $row['label'] ) : '';

			$out[ $key ] = array(
				'label'          => '' !== $label ? $label : $default['label'],
				'enabled'        => ! empty( $row['enabled'] ),
				'base_cents'     => max( 0, Money::to_cents( $row['base'] ?? 0 ) ),
				'per_mile_cents' => max( 0, Money::to_cents( $row['per_mile'] ?? 0 ) ),
				'included_miles' => max( 0.0, round( (float) ( $row['included_miles'] ?? 0 ), 2 ) ),
			);
		}

		return $out;
	}

	/**
	 * Sanitise the hours & surcharges tab.
	 *
	 * @param mixed $input Raw POST value.
	 * @return array<string,mixed>
	 */
	public static function sanitize_hours( $input ): array {
		$defaults = self::default_hours();
		$input    = is_array( $input ) ? $input : array();

		$start = Pricing_Engine::normalize_time( (string) ( $input['active_start'] ?? '' ) );
		$end   = Pricing_Engine::normalize_time( (string) ( $input['active_end'] ?? '' ) );

		if ( '' === $start ) {
			$start = $defaults['active_start'];
		}

		if ( '' === $end ) {
			$end = $defaults['active_end'];
		}

		if ( $start === $end ) {
			add_settings_error(
				self::OPTION_HOURS,
				'ddrc_hours_equal',
				__( 'Active start and end times are identical, so no delivery time will ever be treated as off-hours. Please use different times.', 'danport-delivery-rate-calculator' ),
				'warning'
			);
		}

		return array(
			'active_start'                           => $start,
			'active_end'                             => $end,
			'weekend_holiday_per_mile_cents'         => max( 0, Money::to_cents( $input['weekend_holiday_per_mile'] ?? 0 ) ),
			'weekend_holiday_respect_included_miles' => ! empty( $input['weekend_holiday_respect_included_miles'] ),
			'off_hours_percent'                      => self::clamp_percent( $input['off_hours_percent'] ?? 0 ),
			'off_hours_fixed_cents'                  => max( 0, Money::to_cents( $input['off_hours_fixed'] ?? 0 ) ),
			'urgency_percent'                        => self::clamp_percent( $input['urgency_percent'] ?? 0 ),
			'wait_grace_minutes'                     => max( 0, min( 1440, absint( $input['wait_grace_minutes'] ?? 0 ) ) ),
			'wait_rate_cents_per_minute'             => max( 0, Money::to_cents( $input['wait_rate'] ?? 0 ) ),
		);
	}

	/**
	 * Sanitise the weight rules tab, including overlap validation.
	 *
	 * @param mixed $input Raw POST value.
	 * @return array<int,array<string,mixed>>
	 */
	public static function sanitize_weight_rules( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$valid_types = array_keys( self::default_rates() );
		$out   = array();

		foreach ( $input as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$label = sanitize_text_field( (string) ( $row['label'] ?? '' ) );
			$min   = max( 0.0, round( (float) ( $row['min_lbs'] ?? 0 ), 2 ) );

			$max_raw = trim( (string) ( $row['max_lbs'] ?? '' ) );
			$has_max = ( '' !== $max_raw );
			$max     = $has_max ? max( 0.0, round( (float) $max_raw, 2 ) ) : null;

			$types = isset( $row['types'] ) && is_array( $row['types'] )
				? array_values( array_intersect( array_map( 'sanitize_key', $row['types'] ), $valid_types ) )
				: array();

			$charge = max( 0, Money::to_cents( $row['charge'] ?? 0 ) );

			// Drop completely empty rows created by the "add row" template.
			if ( '' === $label && 0.0 === $min && null === $max && 0 === $charge ) {
				continue;
			}

			if ( null !== $max && $max < $min ) {
				add_settings_error(
					self::OPTION_WEIGHT_RULES,
					'ddrc_weight_range',
					sprintf(
						/* translators: %s: weight rule label */
						__( 'Weight rule "%s" has a maximum weight below its minimum weight. The bounds were swapped.', 'danport-delivery-rate-calculator' ),
						'' !== $label ? $label : __( '(unnamed)', 'danport-delivery-rate-calculator' )
					),
					'error'
				);

				$swap = $min;
				$min  = $max;
				$max  = $swap;
			}

			$out[] = array(
				'label'        => '' !== $label ? $label : self::auto_weight_label( $min, $max ),
				'min_lbs'      => $min,
				'max_lbs'      => null === $max ? '' : $max,
				'charge_cents' => $charge,
				'types'        => $types,
				'enabled'      => ! empty( $row['enabled'] ),
			);
		}

		// Deterministic evaluation order: lowest minimum first.
		usort(
			$out,
			static function ( array $a, array $b ): int {
				return $a['min_lbs'] <=> $b['min_lbs'];
			}
		);

		self::warn_on_overlaps( $out );

		return $out;
	}

	/**
	 * Emit an admin warning for overlapping enabled weight brackets.
	 *
	 * Overlaps are not fatal -- the engine deterministically uses the first
	 * match -- but they are almost always a configuration mistake.
	 *
	 * @param array<int,array<string,mixed>> $rules Sanitised rules.
	 * @return void
	 */
	private static function warn_on_overlaps( array $rules ): void {
		$count = count( $rules );

		for ( $i = 0; $i < $count; $i++ ) {
			if ( empty( $rules[ $i ]['enabled'] ) ) {
				continue;
			}

			for ( $j = $i + 1; $j < $count; $j++ ) {
				if ( empty( $rules[ $j ]['enabled'] ) ) {
					continue;
				}

				$a_min = (float) $rules[ $i ]['min_lbs'];
				$a_max = '' === $rules[ $i ]['max_lbs'] ? INF : (float) $rules[ $i ]['max_lbs'];
				$b_min = (float) $rules[ $j ]['min_lbs'];
				$b_max = '' === $rules[ $j ]['max_lbs'] ? INF : (float) $rules[ $j ]['max_lbs'];

				if ( $a_min > $b_max || $b_min > $a_max ) {
					continue; // Disjoint.
				}

				$a_types = (array) $rules[ $i ]['types'];
				$b_types = (array) $rules[ $j ]['types'];

				$types_collide = ( empty( $a_types ) || empty( $b_types ) || array_intersect( $a_types, $b_types ) );

				if ( ! $types_collide ) {
					continue;
				}

				add_settings_error(
					self::OPTION_WEIGHT_RULES,
					'ddrc_weight_overlap_' . $i . '_' . $j,
					sprintf(
						/* translators: 1: first rule label, 2: second rule label */
						__( 'Weight rules "%1$s" and "%2$s" overlap for at least one delivery type. Only the first matching rule (lowest minimum weight) is charged.', 'danport-delivery-rate-calculator' ),
						(string) $rules[ $i ]['label'],
						(string) $rules[ $j ]['label']
					),
					'warning'
				);
			}
		}
	}

	/**
	 * Build a readable label for an unnamed weight rule.
	 *
	 * @param float      $min Minimum lbs.
	 * @param float|null $max Maximum lbs or null.
	 * @return string
	 */
	private static function auto_weight_label( float $min, ?float $max ): string {
		if ( null === $max ) {
			/* translators: %s: minimum weight */
			return sprintf( __( '%s lbs and over', 'danport-delivery-rate-calculator' ), self::trim_float( $min ) );
		}

		/* translators: 1: minimum weight, 2: maximum weight */
		return sprintf( __( '%1$s - %2$s lbs', 'danport-delivery-rate-calculator' ), self::trim_float( $min ), self::trim_float( $max ) );
	}

	/**
	 * Sanitise the holidays tab.
	 *
	 * @param mixed $input Raw POST value.
	 * @return array<int,array<string,mixed>>
	 */
	public static function sanitize_holidays( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$out   = array();
		$seen  = array();

		foreach ( $input as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$name = sanitize_text_field( (string) ( $row['name'] ?? '' ) );
			$date = sanitize_text_field( (string) ( $row['date'] ?? '' ) );

			if ( '' === $name && '' === $date ) {
				continue;
			}

			if ( ! Holidays::is_valid_date( $date ) ) {
				add_settings_error(
					self::OPTION_HOLIDAYS,
					'ddrc_holiday_date',
					sprintf(
						/* translators: %s: holiday name */
						__( 'Holiday "%s" was skipped because its date is not a valid YYYY-MM-DD date.', 'danport-delivery-rate-calculator' ),
						'' !== $name ? $name : __( '(unnamed)', 'danport-delivery-rate-calculator' )
					),
					'error'
				);
				continue;
			}

			$annual = ! empty( $row['annual'] );
			$key    = ( $annual ? 'a:' : 'd:' ) . ( $annual ? substr( $date, 5 ) : $date );

			if ( isset( $seen[ $key ] ) ) {
				continue; // Silently de-duplicate; a duplicate cannot double-charge anyway.
			}

			$seen[ $key ] = true;

			$out[] = array(
				'name'   => '' !== $name ? $name : __( 'Holiday', 'danport-delivery-rate-calculator' ),
				'date'   => $date,
				'annual' => $annual,
			);
		}

		usort(
			$out,
			static function ( array $a, array $b ): int {
				return strcmp( (string) $a['date'], (string) $b['date'] );
			}
		);

		return $out;
	}

	/**
	 * Sanitise the Google tab.
	 *
	 * @param mixed $input Raw POST value.
	 * @return array<string,mixed>
	 */
	public static function sanitize_google( $input ): array {
		$defaults = self::default_google();
		$input    = is_array( $input ) ? $input : array();
		$existing = get_option( self::OPTION_GOOGLE, array() );
		$existing = is_array( $existing ) ? array_merge( $defaults, $existing ) : $defaults;

		$browser = self::sanitize_api_key( (string) ( $input['browser_key'] ?? '' ) );
		$server  = self::sanitize_api_key( (string) ( $input['server_key'] ?? '' ) );

		// A masked/blank submission must not erase a stored key.
		if ( '' === $server && ! empty( $input['server_key_unchanged'] ) ) {
			$server = (string) $existing['server_key'];
		}

		$ttl = absint( $input['cache_ttl'] ?? 0 );
		$ttl = 0 === $ttl ? (int) $defaults['cache_ttl'] : max( 300, min( 7 * 86400, $ttl ) );

		$regions = strtolower( sanitize_text_field( (string) ( $input['region_codes'] ?? 'us' ) ) );
		$regions = preg_replace( '/[^a-z,\s]/', '', $regions );
		$regions = trim( (string) $regions );

		return array(
			'browser_key'    => $browser,
			'server_key'     => $server,
			'restrict_texas' => ! empty( $input['restrict_texas'] ),
			'region_codes'   => '' !== $regions ? $regions : 'us',
			'cache_ttl'      => $ttl,
		);
	}

	/**
	 * Sanitise the general tab.
	 *
	 * @param mixed $input Raw POST value.
	 * @return array<string,mixed>
	 */
	public static function sanitize_general( $input ): array {
		$defaults = self::default_general();
		$input    = is_array( $input ) ? $input : array();

		$email = sanitize_email( (string) ( $input['notification_email'] ?? '' ) );

		if ( '' !== $email && ! is_email( $email ) ) {
			add_settings_error(
				self::OPTION_GENERAL,
				'ddrc_email',
				__( 'The notification email address is not valid. Falling back to the WordPress admin email.', 'danport-delivery-rate-calculator' ),
				'error'
			);
			$email = '';
		}

		$color = sanitize_hex_color( (string) ( $input['brand_color'] ?? '' ) );

		return array(
			'notification_email'   => '' !== $email ? $email : (string) $defaults['notification_email'],
			'request_form_enabled' => ! empty( $input['request_form_enabled'] ),
			'brand_color'          => is_string( $color ) ? $color : '',
			'debug'                => ! empty( $input['debug'] ),
			'estimate_disclaimer'  => sanitize_text_field( (string) ( $input['estimate_disclaimer'] ?? $defaults['estimate_disclaimer'] ) ),
		);
	}

	/* =====================================================================
	 * Small helpers
	 * ================================================================== */

	/**
	 * Strip anything that cannot be part of a Google API key.
	 *
	 * @param string $key Raw key.
	 * @return string
	 */
	private static function sanitize_api_key( string $key ): string {
		$key = trim( $key );

		return (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', $key );
	}

	/**
	 * Clamp a percentage into a sane 0-500 range.
	 *
	 * @param mixed $value Raw value.
	 * @return float
	 */
	private static function clamp_percent( $value ): float {
		$value = (float) preg_replace( '/[^0-9.\-]/', '', (string) $value );

		return max( 0.0, min( 500.0, round( $value, 3 ) ) );
	}

	/**
	 * Render a float without trailing zeros.
	 *
	 * @param float $value Value.
	 * @return string
	 */
	private static function trim_float( float $value ): string {
		$out = rtrim( rtrim( number_format( $value, 2, '.', '' ), '0' ), '.' );

		return '' === $out ? '0' : $out;
	}
}
