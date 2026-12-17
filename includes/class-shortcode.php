<?php
/**
 * [danport_delivery_calculator] shortcode and conditional asset loading.
 *
 * Plugin CSS/JS is only enqueued on requests where the shortcode is actually
 * present.
 *
 * @package Danport\DeliveryCalculator
 */

declare( strict_types = 1 );

namespace Danport\DeliveryCalculator;

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode handler.
 */
final class Shortcode {

	/**
	 * Shortcode tag.
	 */
	public const TAG = 'danport_delivery_calculator';

	/**
	 * Script/style handle base.
	 */
	private const HANDLE = 'ddrc-calculator';

	/**
	 * Whether assets have already been enqueued this request.
	 *
	 * @var bool
	 */
	private bool $enqueued = false;

	/**
	 * How many instances have rendered (used for unique DOM ids).
	 *
	 * @var int
	 */
	private int $instance = 0;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_shortcode( self::TAG, array( $this, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue' ), 20 );
	}

	/**
	 * Register (but do not enqueue) the front-end assets.
	 *
	 * @return void
	 */
	public function register_assets(): void {
		wp_register_style(
			self::HANDLE,
			DDRC_URL . 'assets/css/calculator.css',
			array(),
			DDRC_VERSION
		);

		wp_register_script(
			self::HANDLE,
			DDRC_URL . 'assets/js/calculator.js',
			array(),
			DDRC_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Enqueue when the current singular content contains the shortcode.
	 *
	 * @return void
	 */
	public function maybe_enqueue(): void {
		if ( $this->enqueued ) {
			return;
		}

		$should = false;

		if ( is_singular() ) {
			$post = get_post();

			if ( $post instanceof \WP_Post && has_shortcode( (string) $post->post_content, self::TAG ) ) {
				$should = true;
			}
		}

		/**
		 * Force the calculator assets to load (page builders, widgets, template parts).
		 *
		 * @param bool $should Whether to enqueue.
		 */
		if ( ! apply_filters( 'danport_delivery_force_assets', $should ) ) {
			return;
		}

		$this->enqueue();
	}

	/**
	 * Enqueue and configure the assets.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		if ( $this->enqueued ) {
			return;
		}

		$this->enqueued = true;

		// A page builder or widget can render the shortcode before
		// wp_enqueue_scripts has fired; re-registering is a no-op otherwise.
		$this->register_assets();

		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );

		wp_add_inline_script(
			self::HANDLE,
			'window.DDRC_CONFIG = ' . wp_json_encode( $this->config() ) . ';',
			'before'
		);

		$general = Settings::general();
		$color   = (string) $general['brand_color'];

		if ( '' !== $color ) {
			wp_add_inline_style(
				self::HANDLE,
				// Both roots: the request modal is a sibling of the calculator.
				'.ddrc,.ddrc-modal{--ddrc-primary:' . esc_attr( $color ) . ';}'
			);
		}
	}

	/**
	 * Build the JavaScript configuration payload.
	 *
	 * IMPORTANT: only public information belongs here. The server Google key
	 * is never included.
	 *
	 * @return array<string,mixed>
	 */
	private function config(): array {
		$hours   = Settings::hours();
		$google  = Settings::google();
		$general = Settings::general();

		$types = array();

		foreach ( Settings::enabled_rates() as $key => $row ) {
			$types[] = array(
				'key'           => $key,
				'label'         => (string) $row['label'],
				'baseCents'     => (int) $row['base_cents'],
				'perMileCents'  => (int) $row['per_mile_cents'],
				'includedMiles' => (float) $row['included_miles'],
			);
		}

		$weight_rules = array();

		foreach ( Settings::weight_rules() as $rule ) {
			if ( empty( $rule['enabled'] ) ) {
				continue;
			}

			$weight_rules[] = array(
				'label'       => (string) $rule['label'],
				'minLbs'      => (float) $rule['min_lbs'],
				'maxLbs'      => '' === $rule['max_lbs'] ? null : (float) $rule['max_lbs'],
				'chargeCents' => (int) $rule['charge_cents'],
				'types'       => array_values( (array) $rule['types'] ),
			);
		}

		$holidays = array();

		foreach ( Settings::holidays() as $holiday ) {
			$holidays[] = array(
				'name'   => (string) $holiday['name'],
				'date'   => (string) $holiday['date'],
				'annual' => ! empty( $holiday['annual'] ),
			);
		}

		return array(
			'restUrl'          => esc_url_raw( rest_url( REST_API::REST_NAMESPACE ) ),
			'nonce'            => wp_create_nonce( 'wp_rest' ),
			'googleBrowserKey' => Settings::browser_key(),
			'regionCodes'      => array_values(
				array_filter(
					array_map( 'trim', explode( ',', (string) $google['region_codes'] ) )
				)
			),
			'restrictTexas'    => ! empty( $google['restrict_texas'] ),
			'requestFormEnabled' => ! empty( $general['request_form_enabled'] ),
			'currencySymbol'   => (string) apply_filters( 'danport_delivery_currency_symbol', '$' ),
			'disclaimer'       => (string) $general['estimate_disclaimer'],
			'pricing'          => array(
				'types'                      => $types,
				'weightRules'                => $weight_rules,
				'holidays'                   => $holidays,
				'activeStart'                => (string) $hours['active_start'],
				'activeEnd'                  => (string) $hours['active_end'],
				'weekendHolidayPerMileCents' => (int) $hours['weekend_holiday_per_mile_cents'],
				'weekendRespectsIncluded'    => (bool) $hours['weekend_holiday_respect_included_miles'],
				'offHoursPercent'            => (float) $hours['off_hours_percent'],
				'offHoursFixedCents'         => (int) $hours['off_hours_fixed_cents'],
				'urgencyPercent'             => (float) $hours['urgency_percent'],
				'waitGraceMinutes'           => (int) $hours['wait_grace_minutes'],
				'waitRateCentsPerMinute'     => (int) $hours['wait_rate_cents_per_minute'],
			),
			'i18n'             => array(
				'waitingAddresses' => __( 'Enter a pickup and delivery address to begin.', 'danport-delivery-rate-calculator' ),
				'calculatingRoute' => __( 'Calculating driving route…', 'danport-delivery-rate-calculator' ),
				'distanceReady'    => __( 'Driving distance calculated.', 'danport-delivery-rate-calculator' ),
				'updating'         => __( 'Updating estimate…', 'danport-delivery-rate-calculator' ),
				'quoteReady'       => __( 'Estimate ready.', 'danport-delivery-rate-calculator' ),
				'selectSuggestion' => __( 'Please choose an address from the suggestions list.', 'danport-delivery-rate-calculator' ),
				'genericError'     => __( 'Something went wrong. Please try again.', 'danport-delivery-rate-calculator' ),
				'mapsUnavailable'  => __( 'Address lookup is unavailable right now. Please call us for a quote.', 'danport-delivery-rate-calculator' ),
				'submitting'       => __( 'Sending your request…', 'danport-delivery-rate-calculator' ),
				'requiredFields'   => __( 'Please complete the highlighted fields.', 'danport-delivery-rate-calculator' ),
				'estimateLabel'    => __( 'Estimated Total', 'danport-delivery-rate-calculator' ),
				'milesSuffix'      => __( 'miles', 'danport-delivery-rate-calculator' ),
			),
		);
	}

	/**
	 * Render the calculator.
	 *
	 * @param array<string,mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'title'    => __( 'Delivery Rate Calculator', 'danport-delivery-rate-calculator' ),
				'subtitle' => __( 'Get an instant estimate for your Texas delivery.', 'danport-delivery-rate-calculator' ),
				'theme'    => 'light',
			),
			is_array( $atts ) ? $atts : array(),
			self::TAG
		);

		// Belt and braces: page builders and widgets can render a shortcode
		// after wp_enqueue_scripts has already run.
		$this->enqueue();

		++$this->instance;

		$context = array(
			'atts'         => $atts,
			'uid'          => 'ddrc-' . $this->instance,
			'types'        => Settings::enabled_rates(),
			'general'      => Settings::general(),
			'google'       => Settings::google(),
			'browser_key'  => Settings::browser_key(),
			'server_ready' => '' !== Settings::server_key(),
			'today'        => Validator::today(),
			'default_time' => Settings::hours()['active_start'],
			'request_form' => ! empty( Settings::general()['request_form_enabled'] ),
		);

		$configured = ( '' !== $context['browser_key'] && $context['server_ready'] );

		ob_start();
		$this->load_template( 'calculator.php', $context );

		// No calculator means no quote, so an orphan modal would be dead markup.
		if ( $context['request_form'] && $configured ) {
			$this->load_template( 'request-modal.php', $context );
		}

		return (string) ob_get_clean();
	}

	/**
	 * Include a template, allowing theme overrides.
	 *
	 * A theme can override by creating:
	 *   {theme}/danport-delivery-rate-calculator/{template}
	 *
	 * @param string              $template Template file name.
	 * @param array<string,mixed> $context  Variables exposed to the template.
	 * @return void
	 */
	private function load_template( string $template, array $context ): void {
		$override = locate_template( array( 'danport-delivery-rate-calculator/' . $template ) );
		$path     = '' !== $override ? $override : DDRC_PATH . 'templates/' . $template;

		if ( ! is_readable( $path ) ) {
			return;
		}

		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- controlled, internally built array.
		extract( $context, EXTR_SKIP );

		include $path;
	}
}
