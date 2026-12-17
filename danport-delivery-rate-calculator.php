<?php
/**
 * Plugin Name:       Danport Delivery Rate Calculator
 * Plugin URI:        https://danportdelivery.com/
 * Description:       Configurable delivery quote calculator for Danport Delivery. Google Routes driving mileage, authoritative server-side pricing engine, and a dispatch request workflow.
 * Version:           1.0.2
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            Muhammad Wasif
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       danport-delivery-rate-calculator
 * Domain Path:       /languages
 *
 * @package Danport\DeliveryCalculator
 */

declare( strict_types = 1 );

namespace Danport\DeliveryCalculator;

defined( 'ABSPATH' ) || exit;

define( 'DDRC_VERSION', '1.0.2' );
define( 'DDRC_FILE', __FILE__ );
define( 'DDRC_PATH', plugin_dir_path( __FILE__ ) );
define( 'DDRC_URL', plugin_dir_url( __FILE__ ) );
define( 'DDRC_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Minimal autoloader.
 *
 * Danport\DeliveryCalculator\Pricing_Engine -> includes/class-pricing-engine.php
 */
spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = __NAMESPACE__ . '\\';

		if ( 0 !== strncmp( $prefix, $class_name, strlen( $prefix ) ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( $prefix ) );
		$file     = 'class-' . str_replace( '_', '-', strtolower( $relative ) ) . '.php';
		$path     = DDRC_PATH . 'includes/' . $file;

		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
);

register_activation_hook( __FILE__, array( Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Plugin::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( Plugin::class, 'instance' ) );
