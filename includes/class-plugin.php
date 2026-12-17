<?php
/**
 * Plugin bootstrap.
 *
 * @package Danport\DeliveryCalculator
 */

declare( strict_types = 1 );

namespace Danport\DeliveryCalculator;

defined( 'ABSPATH' ) || exit;

/**
 * Container / bootstrap.
 */
final class Plugin {

	/**
	 * Option that records the installed version.
	 */
	public const VERSION_OPTION = 'ddrc_version';

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Shortcode service.
	 *
	 * @var Shortcode
	 */
	public Shortcode $shortcode;

	/**
	 * REST service.
	 *
	 * @var REST_API
	 */
	public REST_API $rest;

	/**
	 * Request post type service.
	 *
	 * @var Quote_Request
	 */
	public Quote_Request $requests;

	/**
	 * Admin service (only built in wp-admin).
	 *
	 * @var Admin|null
	 */
	public ?Admin $admin = null;

	/**
	 * Boot (or return) the plugin.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}

		return self::$instance;
	}

	/**
	 * Private constructor.
	 */
	private function __construct() {
		$this->shortcode = new Shortcode();
		$this->rest      = new REST_API();
		$this->requests  = new Quote_Request();
	}

	/**
	 * Wire up every service.
	 *
	 * @return void
	 */
	private function boot(): void {
		$this->requests->register_hooks();
		$this->rest->register_hooks();
		$this->shortcode->register_hooks();

		if ( is_admin() ) {
			$this->admin = new Admin();
			$this->admin->register_hooks();
		}

		add_action( 'init', array( $this, 'maybe_upgrade' ), 5 );
		add_filter( 'plugin_action_links_' . DDRC_BASENAME, array( $this, 'action_links' ) );
	}

	/**
	 * Activation: seed defaults without touching an existing configuration.
	 *
	 * @return void
	 */
	public static function activate(): void {
		Settings::seed_defaults();

		update_option( self::VERSION_OPTION, DDRC_VERSION );
	}

	/**
	 * Deactivation: drop cached routes so a re-activation starts clean.
	 *
	 * Settings are intentionally preserved.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		Google_Routes::flush_cache();
	}

	/**
	 * Run once after an update. Never overwrites saved settings.
	 *
	 * @return void
	 */
	public function maybe_upgrade(): void {
		$installed = (string) get_option( self::VERSION_OPTION, '' );

		if ( DDRC_VERSION === $installed ) {
			return;
		}

		// add_option() is a no-op for options that already exist, so this only
		// fills in genuinely new settings introduced by an upgrade.
		Settings::seed_defaults();

		update_option( self::VERSION_OPTION, DDRC_VERSION );

		/**
		 * Fires after the plugin has been installed or upgraded.
		 *
		 * @param string $to   New version.
		 * @param string $from Previously installed version ('' on first install).
		 */
		do_action( 'danport_delivery_upgraded', DDRC_VERSION, $installed );
	}

	/**
	 * Add a Settings link on the plugins screen.
	 *
	 * @param array<int|string,string> $links Existing links.
	 * @return array<int|string,string>
	 */
	public function action_links( array $links ): array {
		$settings = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=' . Admin::MENU_SLUG ) ),
			esc_html__( 'Settings', 'danport-delivery-rate-calculator' )
		);

		array_unshift( $links, $settings );

		return $links;
	}
}
