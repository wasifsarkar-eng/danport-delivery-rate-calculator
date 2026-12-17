<?php
/**
 * Integration smoke tests against stubbed WordPress APIs.
 *
 *     php tests/test-integration.php
 *
 * Actually executes the admin screens, the Settings API sanitisers, the
 * shortcode and both templates, so typos and bad method calls surface here
 * rather than on a live site.
 *
 * @package Danport\DeliveryCalculator
 */

declare( strict_types = 1 );

require_once __DIR__ . '/wp-stubs.php';

define( 'DDRC_VERSION', '1.0.2' );
define( 'DDRC_FILE', dirname( __DIR__ ) . '/danport-delivery-rate-calculator.php' );
define( 'DDRC_PATH', dirname( __DIR__ ) . '/' );
define( 'DDRC_URL', 'https://example.test/wp-content/plugins/danport-delivery-rate-calculator/' );
define( 'DDRC_BASENAME', 'danport-delivery-rate-calculator/danport-delivery-rate-calculator.php' );

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'Danport\\DeliveryCalculator\\';

		if ( 0 !== strncmp( $prefix, $class_name, strlen( $prefix ) ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( $prefix ) );
		$path     = DDRC_PATH . 'includes/class-' . str_replace( '_', '-', strtolower( $relative ) ) . '.php';

		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
);

use Danport\DeliveryCalculator\Admin;
use Danport\DeliveryCalculator\Money;
use Danport\DeliveryCalculator\Plugin;
use Danport\DeliveryCalculator\Quote_Request;
use Danport\DeliveryCalculator\REST_API;
use Danport\DeliveryCalculator\Settings;
use Danport\DeliveryCalculator\Shortcode;

$passed = 0;
$failed = array();

/**
 * Assert helper.
 *
 * @param bool   $condition Condition.
 * @param string $message   Description.
 * @return void
 */
function ddrc_assert( bool $condition, string $message ): void {
	global $passed, $failed;

	if ( $condition ) {
		++$passed;
		echo "  [PASS] {$message}\n";

		return;
	}

	$failed[] = $message;
	echo "  [FAIL] {$message}\n";
}

/**
 * Run a callable, capturing its output and any thrown error.
 *
 * @param callable $fn Callable.
 * @return array{0:string,1:string} [output, error message]
 */
function ddrc_capture( callable $fn ): array {
	ob_start();

	try {
		$fn();
		$error = '';
	} catch ( Throwable $e ) {
		$error = get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine();
	}

	return array( (string) ob_get_clean(), $error );
}

/* =========================================================================
 * Activation & defaults
 * ====================================================================== */

echo "\nActivation seeding\n------------------\n";

Plugin::activate();

ddrc_assert( 2000 === Settings::rates()['auto_parts']['base_cents'], 'Auto Parts seeds at $20.00 base' );
ddrc_assert( 5.0 === Settings::rates()['auto_parts']['included_miles'], 'Auto Parts seeds with 5 included miles' );
ddrc_assert( 300 === Settings::rates()['specimen']['per_mile_cents'], 'Specimen seeds at $3.00/mile' );
ddrc_assert( 350 === Settings::hours()['weekend_holiday_per_mile_cents'], 'Weekend/holiday mileage seeds at $3.50' );
ddrc_assert( '08:00' === Settings::hours()['active_start'], 'Active hours start at 08:00' );
ddrc_assert( '17:00' === Settings::hours()['active_end'], 'Active hours end at 17:00' );
ddrc_assert( 40.0 === Settings::hours()['off_hours_percent'], 'Off-hours percentage seeds at 40%' );
ddrc_assert( 2000 === Settings::hours()['off_hours_fixed_cents'], 'Off-hours fixed fee seeds at $20.00' );
ddrc_assert( 25.0 === Settings::hours()['urgency_percent'], 'Urgency seeds at 25%' );
ddrc_assert( 10 === Settings::hours()['wait_grace_minutes'], 'Wait grace seeds at 10 minutes' );
ddrc_assert( 100 === Settings::hours()['wait_rate_cents_per_minute'], 'Wait rate seeds at $1.00/minute' );
ddrc_assert( array() === Settings::weight_rules(), 'Weight rules seed empty' );
ddrc_assert( array() === Settings::holidays(), 'Holiday dates seed empty' );
ddrc_assert( true === Settings::google()['restrict_texas'], 'Texas restriction defaults to enabled' );
ddrc_assert( 43200 === Settings::google()['cache_ttl'], 'Route cache defaults to 12 hours' );

// Re-activation (i.e. a plugin update) must not clobber a customised value.
update_option( Settings::OPTION_RATES, array( 'packages' => array( 'base_cents' => 9999, 'enabled' => true ) ) );
Plugin::activate();
ddrc_assert( 9999 === Settings::rates()['packages']['base_cents'], 'Re-activation preserves customised rates' );
ddrc_assert( 2000 === Settings::rates()['auto_parts']['base_cents'], 'Missing keys still fall back to defaults' );

// Restore clean defaults for the remaining tests.
update_option( Settings::OPTION_RATES, Settings::default_rates() );

/* =========================================================================
 * Sanitisers
 * ====================================================================== */

echo "\nSettings sanitisation\n---------------------\n";

$rates = Settings::sanitize_rates(
	array(
		'auto_parts' => array( 'enabled' => '1', 'label' => '<b>Auto Parts</b>', 'base' => '$20.00', 'per_mile' => '1.75', 'included_miles' => '5' ),
		'packages'   => array( 'label' => 'Packages', 'base' => '25', 'per_mile' => '2.25', 'included_miles' => '-3' ),
	)
);

ddrc_assert( 2000 === $rates['auto_parts']['base_cents'], 'Dollar input converts to cents' );
ddrc_assert( 'Auto Parts' === $rates['auto_parts']['label'], 'Labels are stripped of HTML' );
ddrc_assert( false === $rates['packages']['enabled'], 'An unchecked "enabled" box disables the type' );
ddrc_assert( 0.0 === $rates['packages']['included_miles'], 'Negative included miles clamp to zero' );
ddrc_assert( 6 === count( $rates ), 'Every canonical delivery type is preserved' );
ddrc_assert( 4500 === $rates['specimen']['base_cents'], 'Types absent from the POST fall back to defaults' );

$hours = Settings::sanitize_hours(
	array(
		'active_start'             => '8:00',
		'active_end'               => '17:00',
		'weekend_holiday_per_mile' => '3.50',
		'off_hours_percent'        => '40',
		'off_hours_fixed'          => '20',
		'urgency_percent'          => '25',
		'wait_grace_minutes'       => '10',
		'wait_rate'                => '1',
	)
);

ddrc_assert( '08:00' === $hours['active_start'], 'Times normalise to zero-padded HH:MM' );
ddrc_assert( 350 === $hours['weekend_holiday_per_mile_cents'], 'Weekend rate stores as cents' );
ddrc_assert( false === $hours['weekend_holiday_respect_included_miles'], 'Included-miles override defaults to off' );

$GLOBALS['ddrc_registry']['errors'] = array();

$weight = Settings::sanitize_weight_rules(
	array(
		array( 'enabled' => '1', 'label' => 'Heavy', 'min_lbs' => '100', 'max_lbs' => '50', 'charge' => '15' ),
		array( 'enabled' => '1', 'label' => 'Light', 'min_lbs' => '0', 'max_lbs' => '60', 'charge' => '5', 'types' => array( 'medical', 'bogus_type' ) ),
		array( 'label' => '', 'min_lbs' => '', 'max_lbs' => '', 'charge' => '' ),
	)
);

ddrc_assert( 2 === count( $weight ), 'Blank template rows are discarded' );
ddrc_assert( 50.0 === $weight[1]['min_lbs'] && 100.0 === $weight[1]['max_lbs'], 'Inverted min/max bounds are swapped' );
ddrc_assert( array( 'medical' ) === $weight[0]['types'], 'Unknown delivery types are filtered out' );
ddrc_assert( 0.0 === $weight[0]['min_lbs'], 'Rules are sorted by ascending minimum weight' );

$codes = array_column( $GLOBALS['ddrc_registry']['errors'], 1 );
ddrc_assert( in_array( 'ddrc_weight_range', $codes, true ), 'An inverted weight range raises an admin error' );
ddrc_assert( ! empty( preg_grep( '/^ddrc_weight_overlap/', $codes ) ), 'Overlapping brackets raise an admin warning' );

$GLOBALS['ddrc_registry']['errors'] = array();

$holidays = Settings::sanitize_holidays(
	array(
		array( 'name' => 'Christmas Day', 'date' => '2026-12-25', 'annual' => '1' ),
		array( 'name' => 'Bad Date', 'date' => '2026-13-45' ),
		array( 'name' => 'Duplicate', 'date' => '2026-12-25', 'annual' => '1' ),
		array( 'name' => 'New Year', 'date' => '2027-01-01' ),
		array( 'name' => '', 'date' => '' ),
	)
);

ddrc_assert( 2 === count( $holidays ), 'Invalid, duplicate and empty holiday rows are dropped' );
ddrc_assert( '2026-12-25' === $holidays[0]['date'], 'Holidays are sorted by date' );
ddrc_assert( true === $holidays[0]['annual'], 'The annual flag is preserved' );
ddrc_assert( in_array( 'ddrc_holiday_date', array_column( $GLOBALS['ddrc_registry']['errors'], 1 ), true ), 'An invalid holiday date raises an admin error' );

$google = Settings::sanitize_google(
	array(
		'browser_key'    => ' AIzaSyFAKE-browser_key ',
		'server_key'     => '',
		'restrict_texas' => '1',
		'region_codes'   => 'US, MX!!',
		'cache_ttl'      => '86400',
	)
);

ddrc_assert( 'AIzaSyFAKE-browser_key' === $google['browser_key'], 'API keys are trimmed and character-filtered' );
ddrc_assert( 'us, mx' === $google['region_codes'], 'Region codes are lower-cased and cleaned' );
ddrc_assert( 86400 === $google['cache_ttl'], 'Cache TTL is honoured' );

// A blank server key with the "unchanged" marker must not erase the stored one.
update_option( Settings::OPTION_GOOGLE, array_merge( Settings::default_google(), array( 'server_key' => 'STORED_SERVER_KEY' ) ) );
$kept = Settings::sanitize_google( array( 'server_key' => '', 'server_key_unchanged' => '1', 'restrict_texas' => '1' ) );
ddrc_assert( 'STORED_SERVER_KEY' === $kept['server_key'], 'Submitting a blank server key keeps the saved key' );

$general = Settings::sanitize_general(
	array(
		'notification_email'   => 'dispatch@danport.test',
		'request_form_enabled' => '1',
		'brand_color'          => '#ef111b',
		'estimate_disclaimer'  => 'Estimate only.',
	)
);

ddrc_assert( 'dispatch@danport.test' === $general['notification_email'], 'A valid notification email is stored' );
ddrc_assert( '#ef111b' === $general['brand_color'], 'A valid hex colour is stored' );
ddrc_assert( '' === Settings::sanitize_general( array( 'brand_color' => 'javascript:alert(1)' ) )['brand_color'], 'A non-hex colour is rejected' );

/* =========================================================================
 * Google key resolution
 * ====================================================================== */

echo "\nGoogle key handling\n-------------------\n";

update_option(
	Settings::OPTION_GOOGLE,
	array_merge( Settings::default_google(), array( 'browser_key' => 'DB_BROWSER', 'server_key' => 'DB_SERVER' ) )
);

ddrc_assert( 'DB_BROWSER' === Settings::browser_key(), 'The browser key falls back to the database value' );
ddrc_assert( 'DB_SERVER' === Settings::server_key(), 'The server key falls back to the database value' );

define( 'DANPORT_GOOGLE_SERVER_KEY', 'CONSTANT_SERVER' );

ddrc_assert( 'CONSTANT_SERVER' === Settings::server_key(), 'A wp-config.php constant overrides the database' );
ddrc_assert( true === Settings::key_is_constant( 'server' ), 'The admin can see the key comes from a constant' );
ddrc_assert( false === Settings::key_is_constant( 'browser' ), 'The browser key is not constant-backed here' );

/* =========================================================================
 * Bootstrapping & registration
 * ====================================================================== */

echo "\nService registration\n--------------------\n";

$requests = new Quote_Request();
$requests->register_hooks();
$requests->register_post_type();

ddrc_assert( isset( $GLOBALS['ddrc_registry']['post_types']['ddrc_request'] ), 'The delivery request post type is registered' );
ddrc_assert( false === $GLOBALS['ddrc_registry']['post_types']['ddrc_request']['public'], 'The post type is private' );
ddrc_assert( false === $GLOBALS['ddrc_registry']['post_types']['ddrc_request']['publicly_queryable'], 'The post type is not publicly queryable' );
ddrc_assert( 20 >= strlen( Quote_Request::POST_TYPE ), 'The post type name is within the 20 character limit' );

$rest = new REST_API();
$rest->register_hooks();
$rest->register_routes();

$routes = $GLOBALS['ddrc_registry']['rest'];
ddrc_assert( in_array( 'danport/v1/route', $routes, true ), '/danport/v1/route is registered' );
ddrc_assert( in_array( 'danport/v1/quote', $routes, true ), '/danport/v1/quote is registered' );
ddrc_assert( in_array( 'danport/v1/request', $routes, true ), '/danport/v1/request is registered' );

$admin = new Admin();
$admin->register_hooks();
$admin->register_menu();
$admin->register_settings();

ddrc_assert( count( $GLOBALS['ddrc_registry']['menus'] ) >= 3, 'The admin menu and submenus are registered' );

foreach ( Settings::option_names() as $option ) {
	ddrc_assert( isset( $GLOBALS['ddrc_registry']['settings'][ $option ] ), "Option {$option} is registered with the Settings API" );

	$args = $GLOBALS['ddrc_registry']['settings'][ $option ][1];
	ddrc_assert( is_callable( $args['sanitize_callback'] ), "Option {$option} has a callable sanitise callback" );
}

/* =========================================================================
 * Admin screens actually render
 * ====================================================================== */

echo "\nAdmin screen rendering\n----------------------\n";

update_option( Settings::OPTION_WEIGHT_RULES, $weight );
update_option( Settings::OPTION_HOLIDAYS, $holidays );

foreach ( array( 'rates', 'weight', 'hours', 'holidays', 'google', 'general' ) as $tab ) {
	$_GET['tab'] = $tab;

	list( $html, $error ) = ddrc_capture( static fn() => $admin->render_page() );

	ddrc_assert( '' === $error, "Tab '{$tab}' renders without errors" . ( '' !== $error ? " ({$error})" : '' ) );
	ddrc_assert( strlen( $html ) > 500, "Tab '{$tab}' produces markup" );
	ddrc_assert( false !== strpos( $html, 'nav-tab-active' ), "Tab '{$tab}' marks itself active" );
	ddrc_assert( false === strpos( $html, 'CONSTANT_SERVER' ), "Tab '{$tab}' never prints the server API key" );
	ddrc_assert( false === strpos( $html, 'DB_SERVER' ), "Tab '{$tab}' never prints a stored server key" );
}

unset( $_GET['tab'] );

/* =========================================================================
 * Shortcode & templates
 * ====================================================================== */

echo "\nShortcode rendering\n-------------------\n";

$shortcode = new Shortcode();
$shortcode->register_hooks();

ddrc_assert( isset( $GLOBALS['ddrc_registry']['shortcodes']['danport_delivery_calculator'] ), 'The shortcode is registered' );

// Unconfigured: the browser key is missing, so the customer sees a graceful notice.
update_option( Settings::OPTION_GOOGLE, array_merge( Settings::default_google(), array( 'browser_key' => '' ) ) );

list( $html, $error ) = ddrc_capture( static function () use ( $shortcode ) { echo $shortcode->render( array() ); } );

ddrc_assert( '' === $error, 'The unconfigured calculator renders without errors' . ( '' !== $error ? " ({$error})" : '' ) );
ddrc_assert( false !== strpos( $html, 'data-configured="0"' ), 'The unconfigured state is flagged for JavaScript' );
ddrc_assert( false === strpos( $html, 'data-ddrc-form' ), 'No form is rendered when Google is not configured' );
ddrc_assert( false === strpos( $html, 'data-ddrc-modal' ), 'No orphan request modal is rendered when Google is not configured' );

// Configured.
update_option(
	Settings::OPTION_GOOGLE,
	array_merge( Settings::default_google(), array( 'browser_key' => 'BROWSER_KEY_VALUE', 'server_key' => 'DB_SERVER' ) )
);

// A fresh instance, because assets (and therefore the JS config) are built
// once per page load.
$GLOBALS['ddrc_registry']['inline'] = array();
$shortcode = new Shortcode();

list( $html, $error ) = ddrc_capture( static function () use ( $shortcode ) { echo $shortcode->render( array( 'title' => 'Get a Quote' ) ); } );

ddrc_assert( '' === $error, 'The configured calculator renders without errors' . ( '' !== $error ? " ({$error})" : '' ) );
ddrc_assert( false !== strpos( $html, 'data-configured="1"' ), 'The configured state is flagged for JavaScript' );
ddrc_assert( false !== strpos( $html, 'Get a Quote' ), 'The title attribute is honoured' );
ddrc_assert( false !== strpos( $html, 'data-ddrc-address-input="origin"' ), 'The pickup address field renders' );
ddrc_assert( false !== strpos( $html, 'data-ddrc-address-input="destination"' ), 'The delivery address field renders' );
ddrc_assert( false !== strpos( $html, 'data-ddrc-input="delivery_type"' ), 'The delivery type field renders' );
ddrc_assert( false !== strpos( $html, 'data-ddrc-input="weight_lbs"' ), 'The weight field renders' );
ddrc_assert( false !== strpos( $html, 'data-ddrc-input="date"' ), 'The date field renders' );
ddrc_assert( false !== strpos( $html, 'data-ddrc-input="time"' ), 'The time field renders' );
ddrc_assert( false !== strpos( $html, 'data-ddrc-input="urgent"' ), 'The urgency toggle renders' );
ddrc_assert( false !== strpos( $html, 'data-ddrc-input="wait_minutes"' ), 'The wait-time field renders' );
ddrc_assert( false !== strpos( $html, 'data-ddrc-open-modal' ), 'The Schedule Delivery Now CTA renders' );
ddrc_assert( false !== strpos( $html, 'data-ddrc-modal' ), 'The request modal renders' );
ddrc_assert( false !== strpos( $html, 'name="ddrc_website"' ), 'The honeypot field is present' );
ddrc_assert( false !== strpos( $html, 'aria-modal="true"' ), 'The modal is marked up as a dialog' );
ddrc_assert( false !== strpos( $html, 'aria-live="polite"' ), 'The quote region is an aria-live region' );
ddrc_assert( false === strpos( $html, 'CONSTANT_SERVER' ), 'The server key never reaches the front-end markup' );
ddrc_assert( false === strpos( $html, 'DB_SERVER' ), 'No stored server key reaches the front-end markup' );

// Every required delivery type is offered.
foreach ( array( 'Auto Parts', 'Packages', 'Floral', 'Deadlines &amp; Arrangements', 'Medical', 'Specimen' ) as $label ) {
	ddrc_assert( false !== strpos( $html, $label ), "The '{$label}' delivery type is available" );
}

/* =========================================================================
 * Localised JS config
 * ====================================================================== */

echo "\nLocalised JavaScript config\n---------------------------\n";

$inline = implode( "\n", $GLOBALS['ddrc_registry']['inline'] );

ddrc_assert( false !== strpos( $inline, 'window.DDRC_CONFIG' ), 'The JS config is localised' );
ddrc_assert( false === strpos( $inline, 'CONSTANT_SERVER' ), 'The server key is never localised (constant)' );
ddrc_assert( false === strpos( $inline, 'DB_SERVER' ), 'The server key is never localised (database)' );
ddrc_assert( false !== strpos( $inline, 'BROWSER_KEY_VALUE' ), 'The browser key IS localised (it must be, and is referrer-restricted)' );

preg_match( '/window\.DDRC_CONFIG = (\{.*?\});/s', $inline, $m );
$config = json_decode( $m[1] ?? '{}', true );

ddrc_assert( is_array( $config ) && ! empty( $config ), 'The JS config is valid JSON' );
ddrc_assert( ! array_key_exists( 'googleServerKey', $config ), 'No server key field exists in the JS config at all' );
ddrc_assert( isset( $config['pricing']['types'] ) && 6 === count( $config['pricing']['types'] ), 'All six delivery types reach the front end' );
ddrc_assert( 350 === ( $config['pricing']['weekendHolidayPerMileCents'] ?? 0 ), 'The weekend rate reaches the front end' );

$serialised = wp_json_encode( $config );
ddrc_assert( false === stripos( (string) $serialised, 'hourly' ), 'No hourly rate is exposed to the front end' );

/* =========================================================================
 * Summary
 * ====================================================================== */

$total = $passed + count( $failed );

echo "\n" . str_repeat( '=', 66 ) . "\n";
printf( "%d of %d assertions passed.\n", $passed, $total );

if ( ! empty( $failed ) ) {
	echo "\nFAILURES:\n";

	foreach ( $failed as $failure ) {
		echo '  - ' . $failure . "\n";
	}

	exit( 1 );
}

echo "ALL TESTS PASSED\n";
exit( 0 );
