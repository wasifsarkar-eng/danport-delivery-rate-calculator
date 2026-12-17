<?php
/**
 * WordPress admin screens.
 *
 * Native wp-admin styling only -- no glassmorphism behind the dashboard.
 * Every save goes through the Settings API (nonce + capability + sanitise
 * callback) and every output is escaped.
 *
 * @package Danport\DeliveryCalculator
 */

declare( strict_types = 1 );

namespace Danport\DeliveryCalculator;

defined( 'ABSPATH' ) || exit;

/**
 * Admin controller.
 */
final class Admin {

	/**
	 * Top level menu slug.
	 */
	public const MENU_SLUG = 'danport-delivery';

	/**
	 * Capability required for every screen here.
	 */
	public const CAPABILITY = 'manage_options';

	/**
	 * Tab definitions: slug => [label, option, group].
	 *
	 * @return array<string,array<string,string>>
	 */
	private function tabs(): array {
		return array(
			'rates'    => array(
				'label'  => __( 'Delivery Rates', 'danport-delivery-rate-calculator' ),
				'option' => Settings::OPTION_RATES,
				'group'  => 'ddrc_rates_group',
			),
			'weight'   => array(
				'label'  => __( 'Weight Rules', 'danport-delivery-rate-calculator' ),
				'option' => Settings::OPTION_WEIGHT_RULES,
				'group'  => 'ddrc_weight_group',
			),
			'hours'    => array(
				'label'  => __( 'Hours & Surcharges', 'danport-delivery-rate-calculator' ),
				'option' => Settings::OPTION_HOURS,
				'group'  => 'ddrc_hours_group',
			),
			'holidays' => array(
				'label'  => __( 'Holidays', 'danport-delivery-rate-calculator' ),
				'option' => Settings::OPTION_HOLIDAYS,
				'group'  => 'ddrc_holidays_group',
			),
			'google'   => array(
				'label'  => __( 'Google Maps', 'danport-delivery-rate-calculator' ),
				'option' => Settings::OPTION_GOOGLE,
				'group'  => 'ddrc_google_group',
			),
			'general'  => array(
				'label'  => __( 'General', 'danport-delivery-rate-calculator' ),
				'option' => Settings::OPTION_GENERAL,
				'group'  => 'ddrc_general_group',
			),
		);
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_ddrc_test_google', array( $this, 'handle_google_test' ) );
		add_action( 'admin_notices', array( $this, 'configuration_notice' ) );
	}

	/* =====================================================================
	 * Menu
	 * ================================================================== */

	/**
	 * Register the admin menu.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		add_menu_page(
			__( 'Danport Delivery', 'danport-delivery-rate-calculator' ),
			__( 'Danport Delivery', 'danport-delivery-rate-calculator' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( $this, 'render_page' ),
			'dashicons-car',
			56
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Settings', 'danport-delivery-rate-calculator' ),
			__( 'Settings', 'danport-delivery-rate-calculator' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( $this, 'render_page' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Quote Requests', 'danport-delivery-rate-calculator' ),
			__( 'Quote Requests', 'danport-delivery-rate-calculator' ),
			'edit_posts',
			'edit.php?post_type=' . Quote_Request::POST_TYPE
		);
	}

	/**
	 * Enqueue admin assets on our screens only.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue( $hook ): void {
		$screen    = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$is_ours   = is_string( $hook ) && false !== strpos( $hook, self::MENU_SLUG );
		$is_request = $screen && Quote_Request::POST_TYPE === $screen->post_type;

		if ( ! $is_ours && ! $is_request ) {
			return;
		}

		wp_enqueue_style( 'ddrc-admin', DDRC_URL . 'assets/css/admin.css', array(), DDRC_VERSION );

		if ( $is_ours ) {
			wp_enqueue_style( 'wp-color-picker' );

			wp_enqueue_script(
				'ddrc-admin',
				DDRC_URL . 'assets/js/admin.js',
				array( 'jquery', 'wp-color-picker' ),
				DDRC_VERSION,
				array( 'in_footer' => true )
			);

			wp_add_inline_script(
				'ddrc-admin',
				'window.DDRC_ADMIN = ' . wp_json_encode(
					array(
						'confirmRemove' => __( 'Remove this row?', 'danport-delivery-rate-calculator' ),
					)
				) . ';',
				'before'
			);
		}
	}

	/* =====================================================================
	 * Settings registration
	 * ================================================================== */

	/**
	 * Register every option with its sanitise callback.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		register_setting(
			'ddrc_rates_group',
			Settings::OPTION_RATES,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize_rates' ),
				'default'           => Settings::default_rates(),
			)
		);

		register_setting(
			'ddrc_weight_group',
			Settings::OPTION_WEIGHT_RULES,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize_weight_rules' ),
				'default'           => array(),
			)
		);

		register_setting(
			'ddrc_hours_group',
			Settings::OPTION_HOURS,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize_hours' ),
				'default'           => Settings::default_hours(),
			)
		);

		register_setting(
			'ddrc_holidays_group',
			Settings::OPTION_HOLIDAYS,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize_holidays' ),
				'default'           => array(),
			)
		);

		register_setting(
			'ddrc_google_group',
			Settings::OPTION_GOOGLE,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize_google' ),
				'default'           => Settings::default_google(),
			)
		);

		register_setting(
			'ddrc_general_group',
			Settings::OPTION_GENERAL,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize_general' ),
				'default'           => Settings::default_general(),
			)
		);
	}

	/* =====================================================================
	 * Page rendering
	 * ================================================================== */

	/**
	 * Current tab slug.
	 *
	 * @return string
	 */
	private function current_tab(): string {
		$tabs = $this->tabs();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switch.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'rates';

		return isset( $tabs[ $tab ] ) ? $tab : 'rates';
	}

	/**
	 * Render the settings page shell.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to manage Danport Delivery settings.', 'danport-delivery-rate-calculator' ) );
		}

		$tabs = $this->tabs();
		$tab  = $this->current_tab();

		echo '<div class="wrap ddrc-admin">';
		echo '<h1>' . esc_html__( 'Danport Delivery', 'danport-delivery-rate-calculator' ) . '</h1>';

		echo '<nav class="nav-tab-wrapper wp-clearfix">';

		foreach ( $tabs as $slug => $config ) {
			printf(
				'<a href="%s" class="nav-tab%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=' . $slug ) ),
				$slug === $tab ? ' nav-tab-active' : '',
				esc_html( $config['label'] )
			);
		}

		printf(
			'<a href="%s" class="nav-tab">%s</a>',
			esc_url( admin_url( 'edit.php?post_type=' . Quote_Request::POST_TYPE ) ),
			esc_html__( 'Quote Requests', 'danport-delivery-rate-calculator' )
		);

		echo '</nav>';

		settings_errors();

		echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
		settings_fields( $tabs[ $tab ]['group'] );
		printf( '<input type="hidden" name="_ddrc_tab" value="%s" />', esc_attr( $tab ) );

		switch ( $tab ) {
			case 'weight':
				$this->tab_weight();
				break;
			case 'hours':
				$this->tab_hours();
				break;
			case 'holidays':
				$this->tab_holidays();
				break;
			case 'google':
				$this->tab_google();
				break;
			case 'general':
				$this->tab_general();
				break;
			default:
				$this->tab_rates();
				break;
		}

		submit_button();
		echo '</form>';
		echo '</div>';
	}

	/* =====================================================================
	 * Tab: Delivery Rates
	 * ================================================================== */

	/**
	 * Delivery rates tab.
	 *
	 * @return void
	 */
	private function tab_rates(): void {
		$rates = Settings::rates();
		$name  = Settings::OPTION_RATES;

		echo '<h2>' . esc_html__( 'Delivery Rates', 'danport-delivery-rate-calculator' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Standard weekday, in-hours pricing for each delivery type. Included miles are bundled into the base fee; set 0 for types that bill from the first mile.', 'danport-delivery-rate-calculator' ) . '</p>';

		echo '<table class="widefat striped ddrc-table"><thead><tr>';
		echo '<th>' . esc_html__( 'Enabled', 'danport-delivery-rate-calculator' ) . '</th>';
		echo '<th>' . esc_html__( 'Delivery type', 'danport-delivery-rate-calculator' ) . '</th>';
		echo '<th>' . esc_html__( 'Base fee ($)', 'danport-delivery-rate-calculator' ) . '</th>';
		echo '<th>' . esc_html__( 'Per-mile rate ($)', 'danport-delivery-rate-calculator' ) . '</th>';
		echo '<th>' . esc_html__( 'Included miles', 'danport-delivery-rate-calculator' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $rates as $key => $row ) {
			$field = $name . '[' . $key . ']';

			echo '<tr>';
			echo '<td><input type="checkbox" name="' . esc_attr( $field ) . '[enabled]" value="1" ' . checked( ! empty( $row['enabled'] ), true, false ) . ' aria-label="' . esc_attr__( 'Enabled', 'danport-delivery-rate-calculator' ) . '" /></td>';
			echo '<td><input type="text" class="regular-text" name="' . esc_attr( $field ) . '[label]" value="' . esc_attr( (string) $row['label'] ) . '" aria-label="' . esc_attr__( 'Delivery type label', 'danport-delivery-rate-calculator' ) . '" /><br /><code>' . esc_html( $key ) . '</code></td>';
			echo '<td><input type="number" step="0.01" min="0" name="' . esc_attr( $field ) . '[base]" value="' . esc_attr( Money::to_decimal_string( (int) $row['base_cents'] ) ) . '" class="small-text" aria-label="' . esc_attr__( 'Base fee', 'danport-delivery-rate-calculator' ) . '" /></td>';
			echo '<td><input type="number" step="0.01" min="0" name="' . esc_attr( $field ) . '[per_mile]" value="' . esc_attr( Money::to_decimal_string( (int) $row['per_mile_cents'] ) ) . '" class="small-text" aria-label="' . esc_attr__( 'Per-mile rate', 'danport-delivery-rate-calculator' ) . '" /></td>';
			echo '<td><input type="number" step="0.1" min="0" name="' . esc_attr( $field ) . '[included_miles]" value="' . esc_attr( (string) $row['included_miles'] ) . '" class="small-text" aria-label="' . esc_attr__( 'Included miles', 'danport-delivery-rate-calculator' ) . '" /></td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
	}

	/* =====================================================================
	 * Tab: Weight Rules
	 * ================================================================== */

	/**
	 * Weight rules tab.
	 *
	 * @return void
	 */
	private function tab_weight(): void {
		$rules = Settings::weight_rules();
		$types = Settings::rates();
		$name  = Settings::OPTION_WEIGHT_RULES;

		echo '<h2>' . esc_html__( 'Weight Rules', 'danport-delivery-rate-calculator' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Optional weight surcharges. Bounds are inclusive. Leave the maximum blank for an open-ended top bracket. Leave every delivery type unchecked to apply the rule to all types. With no rules configured the weight surcharge is $0.00 and the calculator still collects and displays the weight.', 'danport-delivery-rate-calculator' ) . '</p>';
		echo '<p class="description"><strong>' . esc_html__( 'Note:', 'danport-delivery-rate-calculator' ) . '</strong> ' . esc_html__( 'When two enabled rules overlap for the same delivery type, only the rule with the lowest minimum weight is charged. A warning is shown on save.', 'danport-delivery-rate-calculator' ) . '</p>';

		echo '<table class="widefat striped ddrc-table ddrc-repeater" id="ddrc-weight-rules"><thead><tr>';
		echo '<th>' . esc_html__( 'Enabled', 'danport-delivery-rate-calculator' ) . '</th>';
		echo '<th>' . esc_html__( 'Label', 'danport-delivery-rate-calculator' ) . '</th>';
		echo '<th>' . esc_html__( 'Min lbs', 'danport-delivery-rate-calculator' ) . '</th>';
		echo '<th>' . esc_html__( 'Max lbs', 'danport-delivery-rate-calculator' ) . '</th>';
		echo '<th>' . esc_html__( 'Surcharge ($)', 'danport-delivery-rate-calculator' ) . '</th>';
		echo '<th>' . esc_html__( 'Applies to', 'danport-delivery-rate-calculator' ) . '</th>';
		echo '<th></th>';
		echo '</tr></thead><tbody>';

		if ( empty( $rules ) ) {
			echo '<tr class="ddrc-empty-row"><td colspan="7">' . esc_html__( 'No weight rules configured. Weight surcharge is $0.00.', 'danport-delivery-rate-calculator' ) . '</td></tr>';
		}

		foreach ( $rules as $index => $rule ) {
			$this->weight_row( $name, (int) $index, $rule, $types );
		}

		echo '</tbody></table>';

		echo '<p><button type="button" class="button ddrc-add-row" data-target="#ddrc-weight-rules" data-template="ddrc-weight-template">'
			. esc_html__( 'Add weight rule', 'danport-delivery-rate-calculator' ) . '</button></p>';

		echo '<script type="text/html" id="ddrc-weight-template">';
		$this->weight_row(
			$name,
			-1,
			array(
				'label'        => '',
				'min_lbs'      => '',
				'max_lbs'      => '',
				'charge_cents' => 0,
				'types'        => array(),
				'enabled'      => true,
			),
			$types
		);
		echo '</script>';
	}

	/**
	 * Render one weight rule row.
	 *
	 * @param string                           $name  Option name.
	 * @param int                              $index Row index (-1 for the template).
	 * @param array<string,mixed>              $rule  Rule data.
	 * @param array<string,array<string,mixed>> $types Delivery types.
	 * @return void
	 */
	private function weight_row( string $name, int $index, array $rule, array $types ): void {
		$key   = ( -1 === $index ) ? '__INDEX__' : (string) $index;
		$field = $name . '[' . $key . ']';

		echo '<tr class="ddrc-row">';
		echo '<td><input type="checkbox" name="' . esc_attr( $field ) . '[enabled]" value="1" ' . checked( ! empty( $rule['enabled'] ), true, false ) . ' aria-label="' . esc_attr__( 'Enabled', 'danport-delivery-rate-calculator' ) . '" /></td>';
		echo '<td><input type="text" class="regular-text" name="' . esc_attr( $field ) . '[label]" value="' . esc_attr( (string) ( $rule['label'] ?? '' ) ) . '" placeholder="' . esc_attr__( 'e.g. 51 - 100 lbs', 'danport-delivery-rate-calculator' ) . '" aria-label="' . esc_attr__( 'Rule label', 'danport-delivery-rate-calculator' ) . '" /></td>';
		echo '<td><input type="number" step="0.01" min="0" class="small-text" name="' . esc_attr( $field ) . '[min_lbs]" value="' . esc_attr( (string) ( $rule['min_lbs'] ?? '' ) ) . '" aria-label="' . esc_attr__( 'Minimum weight', 'danport-delivery-rate-calculator' ) . '" /></td>';
		echo '<td><input type="number" step="0.01" min="0" class="small-text" name="' . esc_attr( $field ) . '[max_lbs]" value="' . esc_attr( (string) ( $rule['max_lbs'] ?? '' ) ) . '" placeholder="' . esc_attr__( 'no limit', 'danport-delivery-rate-calculator' ) . '" aria-label="' . esc_attr__( 'Maximum weight', 'danport-delivery-rate-calculator' ) . '" /></td>';
		echo '<td><input type="number" step="0.01" min="0" class="small-text" name="' . esc_attr( $field ) . '[charge]" value="' . esc_attr( Money::to_decimal_string( (int) ( $rule['charge_cents'] ?? 0 ) ) ) . '" aria-label="' . esc_attr__( 'Surcharge', 'danport-delivery-rate-calculator' ) . '" /></td>';

		echo '<td class="ddrc-type-checks">';
		$selected = isset( $rule['types'] ) && is_array( $rule['types'] ) ? $rule['types'] : array();

		foreach ( $types as $type_key => $type ) {
			echo '<label><input type="checkbox" name="' . esc_attr( $field ) . '[types][]" value="' . esc_attr( $type_key ) . '" '
				. checked( in_array( $type_key, $selected, true ), true, false ) . ' /> '
				. esc_html( (string) $type['label'] ) . '</label>';
		}

		echo '</td>';
		echo '<td><button type="button" class="button-link delete ddrc-remove-row">' . esc_html__( 'Remove', 'danport-delivery-rate-calculator' ) . '</button></td>';
		echo '</tr>';
	}

	/* =====================================================================
	 * Tab: Hours & Surcharges
	 * ================================================================== */

	/**
	 * Hours and surcharges tab.
	 *
	 * @return void
	 */
	private function tab_hours(): void {
		$hours = Settings::hours();
		$name  = Settings::OPTION_HOURS;

		echo '<h2>' . esc_html__( 'Active Hours', 'danport-delivery-rate-calculator' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';

		$this->row(
			__( 'Active start time', 'danport-delivery-rate-calculator' ),
			'<input type="time" id="ddrc-active-start" name="' . esc_attr( $name ) . '[active_start]" value="' . esc_attr( (string) $hours['active_start'] ) . '" />',
			__( 'Deliveries at or after this time are in regular hours.', 'danport-delivery-rate-calculator' ),
			'ddrc-active-start'
		);

		$this->row(
			__( 'Active end time', 'danport-delivery-rate-calculator' ),
			'<input type="time" id="ddrc-active-end" name="' . esc_attr( $name ) . '[active_end]" value="' . esc_attr( (string) $hours['active_end'] ) . '" />',
			__( 'Deliveries at or after this time are off-hours. Everything outside the active window is off-hours.', 'danport-delivery-rate-calculator' ),
			'ddrc-active-end'
		);

		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Weekend & Holiday Mileage', 'danport-delivery-rate-calculator' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';

		$this->row(
			__( 'Weekend / holiday mileage rate ($ per mile)', 'danport-delivery-rate-calculator' ),
			'<input type="number" step="0.01" min="0" class="small-text" id="ddrc-wh-rate" name="' . esc_attr( $name ) . '[weekend_holiday_per_mile]" value="' . esc_attr( Money::to_decimal_string( (int) $hours['weekend_holiday_per_mile_cents'] ) ) . '" />',
			__( 'On Saturdays, Sundays and recognised holidays this rate REPLACES the delivery type per-mile rate. It is never added on top, and a holiday that falls on a weekend is only adjusted once.', 'danport-delivery-rate-calculator' ),
			'ddrc-wh-rate'
		);

		$this->row(
			__( 'Keep included miles on weekends/holidays', 'danport-delivery-rate-calculator' ),
			'<label><input type="checkbox" id="ddrc-wh-included" name="' . esc_attr( $name ) . '[weekend_holiday_respect_included_miles]" value="1" ' . checked( ! empty( $hours['weekend_holiday_respect_included_miles'] ), true, false ) . ' /> '
				. esc_html__( 'Honour each delivery type\'s included miles at the weekend rate', 'danport-delivery-rate-calculator' ) . '</label>',
			__( 'Off by default. Default behaviour: on a weekend or holiday, Auto Parts is charged base fee + ALL miles at the weekend rate. Turn this on only if the client confirms that the first 5 Auto Parts miles should stay free at weekends.', 'danport-delivery-rate-calculator' ),
			'ddrc-wh-included'
		);

		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Surcharges', 'danport-delivery-rate-calculator' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';

		$this->row(
			__( 'Off-hours percentage (%)', 'danport-delivery-rate-calculator' ),
			'<input type="number" step="0.1" min="0" class="small-text" id="ddrc-oh-pct" name="' . esc_attr( $name ) . '[off_hours_percent]" value="' . esc_attr( (string) $hours['off_hours_percent'] ) . '" />',
			__( 'Applied to base fee + mileage + weight.', 'danport-delivery-rate-calculator' ),
			'ddrc-oh-pct'
		);

		$this->row(
			__( 'Off-hours fixed fee ($)', 'danport-delivery-rate-calculator' ),
			'<input type="number" step="0.01" min="0" class="small-text" id="ddrc-oh-fixed" name="' . esc_attr( $name ) . '[off_hours_fixed]" value="' . esc_attr( Money::to_decimal_string( (int) $hours['off_hours_fixed_cents'] ) ) . '" />',
			__( 'Added once, on top of the off-hours percentage.', 'danport-delivery-rate-calculator' ),
			'ddrc-oh-fixed'
		);

		$this->row(
			__( 'Urgency markup (%)', 'danport-delivery-rate-calculator' ),
			'<input type="number" step="0.1" min="0" class="small-text" id="ddrc-urgency" name="' . esc_attr( $name ) . '[urgency_percent]" value="' . esc_attr( (string) $hours['urgency_percent'] ) . '" />',
			__( 'Applied once to the pre-urgency subtotal (delivery fee + off-hours charges). The wait-time fee is never marked up.', 'danport-delivery-rate-calculator' ),
			'ddrc-urgency'
		);

		$this->row(
			__( 'Wait-time grace period (minutes)', 'danport-delivery-rate-calculator' ),
			'<input type="number" step="1" min="0" class="small-text" id="ddrc-wait-grace" name="' . esc_attr( $name ) . '[wait_grace_minutes]" value="' . esc_attr( (string) $hours['wait_grace_minutes'] ) . '" />',
			__( 'Free waiting time before the per-minute rate begins.', 'danport-delivery-rate-calculator' ),
			'ddrc-wait-grace'
		);

		$this->row(
			__( 'Wait-time rate ($ per minute)', 'danport-delivery-rate-calculator' ),
			'<input type="number" step="0.01" min="0" class="small-text" id="ddrc-wait-rate" name="' . esc_attr( $name ) . '[wait_rate]" value="' . esc_attr( Money::to_decimal_string( (int) $hours['wait_rate_cents_per_minute'] ) ) . '" />',
			__( 'Charged for each minute beyond the grace period.', 'danport-delivery-rate-calculator' ),
			'ddrc-wait-rate'
		);

		echo '</tbody></table>';
	}

	/* =====================================================================
	 * Tab: Holidays
	 * ================================================================== */

	/**
	 * Holidays tab.
	 *
	 * @return void
	 */
	private function tab_holidays(): void {
		$holidays = Settings::holidays();
		$name     = Settings::OPTION_HOLIDAYS;

		echo '<h2>' . esc_html__( 'Recognised Holidays', 'danport-delivery-rate-calculator' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Dates listed here use the weekend/holiday mileage rate. Holidays are managed here only -- no third-party holiday API is used. Tick "Repeats annually" to match the month and day every year.', 'danport-delivery-rate-calculator' ) . '</p>';

		echo '<table class="widefat striped ddrc-table ddrc-repeater" id="ddrc-holidays"><thead><tr>';
		echo '<th>' . esc_html__( 'Holiday name', 'danport-delivery-rate-calculator' ) . '</th>';
		echo '<th>' . esc_html__( 'Date', 'danport-delivery-rate-calculator' ) . '</th>';
		echo '<th>' . esc_html__( 'Repeats annually', 'danport-delivery-rate-calculator' ) . '</th>';
		echo '<th></th>';
		echo '</tr></thead><tbody>';

		if ( empty( $holidays ) ) {
			echo '<tr class="ddrc-empty-row"><td colspan="4">' . esc_html__( 'No holidays configured yet.', 'danport-delivery-rate-calculator' ) . '</td></tr>';
		}

		foreach ( $holidays as $index => $holiday ) {
			$this->holiday_row( $name, (int) $index, $holiday );
		}

		echo '</tbody></table>';

		echo '<p><button type="button" class="button ddrc-add-row" data-target="#ddrc-holidays" data-template="ddrc-holiday-template">'
			. esc_html__( 'Add holiday', 'danport-delivery-rate-calculator' ) . '</button></p>';

		echo '<script type="text/html" id="ddrc-holiday-template">';
		$this->holiday_row( $name, -1, array( 'name' => '', 'date' => '', 'annual' => false ) );
		echo '</script>';
	}

	/**
	 * Render one holiday row.
	 *
	 * @param string              $name    Option name.
	 * @param int                 $index   Row index (-1 for the template).
	 * @param array<string,mixed> $holiday Holiday data.
	 * @return void
	 */
	private function holiday_row( string $name, int $index, array $holiday ): void {
		$key   = ( -1 === $index ) ? '__INDEX__' : (string) $index;
		$field = $name . '[' . $key . ']';

		echo '<tr class="ddrc-row">';
		echo '<td><input type="text" class="regular-text" name="' . esc_attr( $field ) . '[name]" value="' . esc_attr( (string) ( $holiday['name'] ?? '' ) ) . '" placeholder="' . esc_attr__( 'e.g. Thanksgiving', 'danport-delivery-rate-calculator' ) . '" aria-label="' . esc_attr__( 'Holiday name', 'danport-delivery-rate-calculator' ) . '" /></td>';
		echo '<td><input type="date" name="' . esc_attr( $field ) . '[date]" value="' . esc_attr( (string) ( $holiday['date'] ?? '' ) ) . '" aria-label="' . esc_attr__( 'Holiday date', 'danport-delivery-rate-calculator' ) . '" /></td>';
		echo '<td><input type="checkbox" name="' . esc_attr( $field ) . '[annual]" value="1" ' . checked( ! empty( $holiday['annual'] ), true, false ) . ' aria-label="' . esc_attr__( 'Repeats annually', 'danport-delivery-rate-calculator' ) . '" /></td>';
		echo '<td><button type="button" class="button-link delete ddrc-remove-row">' . esc_html__( 'Remove', 'danport-delivery-rate-calculator' ) . '</button></td>';
		echo '</tr>';
	}

	/* =====================================================================
	 * Tab: Google
	 * ================================================================== */

	/**
	 * Google Maps tab.
	 *
	 * @return void
	 */
	private function tab_google(): void {
		$google = Settings::google();
		$name   = Settings::OPTION_GOOGLE;

		echo '<h2>' . esc_html__( 'Google Maps Platform', 'danport-delivery-rate-calculator' ) . '</h2>';

		$this->google_status();

		echo '<table class="form-table" role="presentation"><tbody>';

		if ( Settings::key_is_constant( 'browser' ) ) {
			$this->row(
				__( 'Browser API key', 'danport-delivery-rate-calculator' ),
				'<code>' . esc_html__( 'Set via DANPORT_GOOGLE_BROWSER_KEY in wp-config.php', 'danport-delivery-rate-calculator' ) . '</code>',
				__( 'The constant overrides this setting. Remove it from wp-config.php to manage the key here.', 'danport-delivery-rate-calculator' )
			);
		} else {
			$this->row(
				__( 'Browser API key', 'danport-delivery-rate-calculator' ),
				'<input type="text" class="regular-text code" id="ddrc-browser-key" name="' . esc_attr( $name ) . '[browser_key]" value="' . esc_attr( (string) $google['browser_key'] ) . '" autocomplete="off" spellcheck="false" />',
				__( 'Used in the browser for the Maps JavaScript API and Places autocomplete. Restrict it by HTTP referrer to this site\'s domains. This key IS visible in page source -- that is expected and is why it must be referrer-restricted.', 'danport-delivery-rate-calculator' ),
				'ddrc-browser-key'
			);
		}

		if ( Settings::key_is_constant( 'server' ) ) {
			$this->row(
				__( 'Server API key', 'danport-delivery-rate-calculator' ),
				'<code>' . esc_html__( 'Set via DANPORT_GOOGLE_SERVER_KEY in wp-config.php', 'danport-delivery-rate-calculator' ) . '</code>',
				__( 'The constant overrides this setting. This is the recommended way to store the server key.', 'danport-delivery-rate-calculator' )
			);
		} else {
			$stored = '' !== (string) $google['server_key'];

			$this->row(
				__( 'Server API key', 'danport-delivery-rate-calculator' ),
				'<input type="password" class="regular-text code" id="ddrc-server-key" name="' . esc_attr( $name ) . '[server_key]" value="" autocomplete="new-password" spellcheck="false" placeholder="' . esc_attr( $stored ? __( 'Saved - leave blank to keep', 'danport-delivery-rate-calculator' ) : __( 'Not set', 'danport-delivery-rate-calculator' ) ) . '" />'
					. '<input type="hidden" name="' . esc_attr( $name ) . '[server_key_unchanged]" value="1" />',
				__( 'Used by PHP only, for the Routes API and Place Details. It is never printed into HTML or JavaScript. Restrict it by server IP address, never by HTTP referrer. Leave blank to keep the saved key.', 'danport-delivery-rate-calculator' ),
				'ddrc-server-key'
			);
		}

		$this->row(
			__( 'Restrict pickup and destination to Texas', 'danport-delivery-rate-calculator' ),
			'<label><input type="checkbox" id="ddrc-texas" name="' . esc_attr( $name ) . '[restrict_texas]" value="1" ' . checked( ! empty( $google['restrict_texas'] ), true, false ) . ' /> '
				. esc_html__( 'Reject addresses outside Texas', 'danport-delivery-rate-calculator' ) . '</label>',
			__( 'Validated on the server against the selected place, not just in the autocomplete dropdown. Turn this off to serve other states.', 'danport-delivery-rate-calculator' ),
			'ddrc-texas'
		);

		$this->row(
			__( 'Autocomplete region codes', 'danport-delivery-rate-calculator' ),
			'<input type="text" class="regular-text code" id="ddrc-regions" name="' . esc_attr( $name ) . '[region_codes]" value="' . esc_attr( (string) $google['region_codes'] ) . '" />',
			__( 'Comma separated ISO country codes used to bias/restrict the autocomplete suggestions. Default: us', 'danport-delivery-rate-calculator' ),
			'ddrc-regions'
		);

		$this->row(
			__( 'Route cache duration (seconds)', 'danport-delivery-rate-calculator' ),
			'<input type="number" step="60" min="300" max="604800" class="regular-text" id="ddrc-cache" name="' . esc_attr( $name ) . '[cache_ttl]" value="' . esc_attr( (string) $google['cache_ttl'] ) . '" />',
			__( 'How long a driving distance is reused for the same pickup/destination pair. Default 43200 (12 hours). Higher values mean fewer billable Google requests.', 'danport-delivery-rate-calculator' ),
			'ddrc-cache'
		);

		echo '</tbody></table>';

		echo '<h3>' . esc_html__( 'Required Google Cloud APIs', 'danport-delivery-rate-calculator' ) . '</h3>';
		echo '<ul class="ddrc-list">';
		echo '<li>' . esc_html__( 'Maps JavaScript API (browser key)', 'danport-delivery-rate-calculator' ) . '</li>';
		echo '<li>' . esc_html__( 'Places API (New) (browser key for autocomplete, server key for place details)', 'danport-delivery-rate-calculator' ) . '</li>';
		echo '<li>' . esc_html__( 'Routes API (server key)', 'danport-delivery-rate-calculator' ) . '</li>';
		echo '</ul>';
	}

	/**
	 * Render the Google configuration status panel.
	 *
	 * @return void
	 */
	private function google_status(): void {
		$browser = '' !== Settings::browser_key();
		$server  = '' !== Settings::server_key();

		echo '<table class="widefat striped ddrc-status"><tbody>';

		$this->status_row(
			__( 'Browser key', 'danport-delivery-rate-calculator' ),
			$browser,
			$browser
				? ( Settings::key_is_constant( 'browser' ) ? __( 'Configured via wp-config.php constant', 'danport-delivery-rate-calculator' ) : __( 'Configured in settings', 'danport-delivery-rate-calculator' ) )
				: __( 'Missing - address autocomplete will not load', 'danport-delivery-rate-calculator' )
		);

		$this->status_row(
			__( 'Server key', 'danport-delivery-rate-calculator' ),
			$server,
			$server
				? ( Settings::key_is_constant( 'server' ) ? __( 'Configured via wp-config.php constant (recommended)', 'danport-delivery-rate-calculator' ) : __( 'Configured in settings', 'danport-delivery-rate-calculator' ) )
				: __( 'Missing - distance lookups will fail', 'danport-delivery-rate-calculator' )
		);

		echo '</tbody></table>';

		if ( $server ) {
			$url = wp_nonce_url(
				admin_url( 'admin-post.php?action=ddrc_test_google' ),
				'ddrc_test_google'
			);

			echo '<p><a href="' . esc_url( $url ) . '" class="button">' . esc_html__( 'Test Routes API connection', 'danport-delivery-rate-calculator' ) . '</a> ';
			echo '<span class="description">' . esc_html__( 'Makes one live, uncached Routes request between two fixed Texas coordinates.', 'danport-delivery-rate-calculator' ) . '</span></p>';
		}
	}

	/**
	 * Handle the "Test Routes API connection" button.
	 *
	 * @return void
	 */
	public function handle_google_test(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'danport-delivery-rate-calculator' ) );
		}

		check_admin_referer( 'ddrc_test_google' );

		$result = Google_Routes::test_connection();

		if ( is_wp_error( $result ) ) {
			set_transient(
				'ddrc_google_test',
				array(
					'ok'      => false,
					'message' => $result->get_error_message(),
				),
				60
			);
		} else {
			set_transient(
				'ddrc_google_test',
				array(
					'ok'      => true,
					'message' => sprintf(
						/* translators: %s: distance in miles */
						__( 'Success. The Routes API returned %s miles for the Dallas to Fort Worth test route.', 'danport-delivery-rate-calculator' ),
						number_format( (float) $result['miles'], 1 )
					),
				),
				60
			);
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=google' ) );
		exit;
	}

	/* =====================================================================
	 * Tab: General
	 * ================================================================== */

	/**
	 * General tab.
	 *
	 * @return void
	 */
	private function tab_general(): void {
		$general = Settings::general();
		$name    = Settings::OPTION_GENERAL;

		echo '<h2>' . esc_html__( 'General', 'danport-delivery-rate-calculator' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';

		$this->row(
			__( 'Notification email', 'danport-delivery-rate-calculator' ),
			'<input type="email" class="regular-text" id="ddrc-email" name="' . esc_attr( $name ) . '[notification_email]" value="' . esc_attr( (string) $general['notification_email'] ) . '" />',
			sprintf(
				/* translators: %s: WordPress admin email */
				__( 'Where new delivery requests are sent. Defaults to the WordPress admin email (%s).', 'danport-delivery-rate-calculator' ),
				(string) get_option( 'admin_email' )
			),
			'ddrc-email'
		);

		$this->row(
			__( 'Delivery request form', 'danport-delivery-rate-calculator' ),
			'<label><input type="checkbox" id="ddrc-form-enabled" name="' . esc_attr( $name ) . '[request_form_enabled]" value="1" ' . checked( ! empty( $general['request_form_enabled'] ), true, false ) . ' /> '
				. esc_html__( 'Show the "Schedule Delivery Now" button and accept requests', 'danport-delivery-rate-calculator' ) . '</label>',
			__( 'Turn this off to run the calculator as a quote-only tool.', 'danport-delivery-rate-calculator' ),
			'ddrc-form-enabled'
		);

		$this->row(
			__( 'Primary brand colour', 'danport-delivery-rate-calculator' ),
			'<input type="text" class="ddrc-color-field" id="ddrc-color" name="' . esc_attr( $name ) . '[brand_color]" value="' . esc_attr( (string) $general['brand_color'] ) . '" data-default-color="#ef111b" />',
			__( 'Optional override for the calculator accent colour. Leave blank to use the plugin default (Danport red).', 'danport-delivery-rate-calculator' ),
			'ddrc-color'
		);

		$this->row(
			__( 'Estimate disclaimer', 'danport-delivery-rate-calculator' ),
			'<input type="text" class="large-text" id="ddrc-disclaimer" name="' . esc_attr( $name ) . '[estimate_disclaimer]" value="' . esc_attr( (string) $general['estimate_disclaimer'] ) . '" />',
			__( 'Shown under the estimated total and included in the request confirmation.', 'danport-delivery-rate-calculator' ),
			'ddrc-disclaimer'
		);

		$this->row(
			__( 'Debug logging', 'danport-delivery-rate-calculator' ),
			'<label><input type="checkbox" id="ddrc-debug" name="' . esc_attr( $name ) . '[debug]" value="1" ' . checked( ! empty( $general['debug'] ), true, false ) . ' /> '
				. esc_html__( 'Log sanitised Google API diagnostics', 'danport-delivery-rate-calculator' ) . '</label>',
			__( 'Only writes to the log when WP_DEBUG is also enabled. API keys and customer details are never logged.', 'danport-delivery-rate-calculator' ),
			'ddrc-debug'
		);

		echo '</tbody></table>';

		echo '<h3>' . esc_html__( 'Shortcode', 'danport-delivery-rate-calculator' ) . '</h3>';
		echo '<p>' . esc_html__( 'Place this on any page, post or builder text block:', 'danport-delivery-rate-calculator' ) . '</p>';
		echo '<p><code>[' . esc_html( Shortcode::TAG ) . ']</code></p>';
		echo '<p class="description">' . esc_html__( 'Optional attributes: title, subtitle. Example:', 'danport-delivery-rate-calculator' )
			. ' <code>[' . esc_html( Shortcode::TAG ) . ' title="Get a Quote" subtitle="Fast Texas courier delivery"]</code></p>';
	}

	/* =====================================================================
	 * Notices & small helpers
	 * ================================================================== */

	/**
	 * Surface configuration problems and Google test results.
	 *
	 * @return void
	 */
	public function configuration_notice(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$test = get_transient( 'ddrc_google_test' );

		if ( is_array( $test ) ) {
			delete_transient( 'ddrc_google_test' );

			printf(
				'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
				esc_attr( ! empty( $test['ok'] ) ? 'success' : 'error' ),
				esc_html( (string) $test['message'] )
			);
		}

		$screen = get_current_screen();

		if ( ! $screen || false === strpos( (string) $screen->id, self::MENU_SLUG ) ) {
			return;
		}

		$missing = array();

		if ( '' === Settings::browser_key() ) {
			$missing[] = __( 'browser API key', 'danport-delivery-rate-calculator' );
		}

		if ( '' === Settings::server_key() ) {
			$missing[] = __( 'server API key', 'danport-delivery-rate-calculator' );
		}

		if ( empty( $missing ) ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p><strong>%s</strong> %s</p></div>',
			esc_html__( 'Danport Delivery Calculator:', 'danport-delivery-rate-calculator' ),
			esc_html(
				sprintf(
					/* translators: %s: comma separated list of missing keys */
					__( 'the calculator cannot produce quotes until the %s is configured on the Google Maps tab.', 'danport-delivery-rate-calculator' ),
					implode( __( ' and ', 'danport-delivery-rate-calculator' ), $missing )
				)
			)
		);
	}

	/**
	 * Render one form-table row.
	 *
	 * @param string $label       Field label.
	 * @param string $control     Pre-escaped control markup.
	 * @param string $description Description text.
	 * @param string $for         Optional input id for the label.
	 * @return void
	 */
	private function row( string $label, string $control, string $description = '', string $for = '' ): void {
		echo '<tr><th scope="row">';

		if ( '' !== $for ) {
			echo '<label for="' . esc_attr( $for ) . '">' . esc_html( $label ) . '</label>';
		} else {
			echo esc_html( $label );
		}

		echo '</th><td>';

		// $control is assembled from escaped fragments above.
		echo wp_kses( $control, self::allowed_control_html() );

		if ( '' !== $description ) {
			echo '<p class="description">' . esc_html( $description ) . '</p>';
		}

		echo '</td></tr>';
	}

	/**
	 * Render one status row.
	 *
	 * @param string $label   Label.
	 * @param bool   $ok      Status.
	 * @param string $message Message.
	 * @return void
	 */
	private function status_row( string $label, bool $ok, string $message ): void {
		echo '<tr><th scope="row" style="width:200px">' . esc_html( $label ) . '</th><td>';
		echo '<span class="ddrc-badge ' . ( $ok ? 'ddrc-badge-ok' : 'ddrc-badge-bad' ) . '">'
			. esc_html( $ok ? __( 'OK', 'danport-delivery-rate-calculator' ) : __( 'Missing', 'danport-delivery-rate-calculator' ) )
			. '</span> ' . esc_html( $message );
		echo '</td></tr>';
	}

	/**
	 * Allowed HTML for admin form controls.
	 *
	 * @return array<string,array<string,bool>>
	 */
	private static function allowed_control_html(): array {
		$attrs = array(
			'type' => true, 'name' => true, 'id' => true, 'value' => true, 'class' => true,
			'step' => true, 'min' => true, 'max' => true, 'checked' => true, 'placeholder' => true,
			'autocomplete' => true, 'spellcheck' => true, 'aria-label' => true, 'data-default-color' => true,
			'readonly' => true, 'disabled' => true, 'for' => true,
		);

		return array(
			'input'  => $attrs,
			'label'  => $attrs,
			'select' => $attrs,
			'option' => $attrs,
			'code'   => array(),
			'span'   => array( 'class' => true ),
			'br'     => array(),
			'strong' => array(),
		);
	}
}
