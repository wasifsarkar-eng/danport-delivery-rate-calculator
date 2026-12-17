<?php
/**
 * Minimal WordPress function stubs.
 *
 * Just enough of the WordPress API to execute the admin screens, the
 * settings sanitisers and the front-end templates outside of a real
 * WordPress install, so `tests/test-integration.php` can run in CI without a
 * database.
 *
 * This file is a TEST FIXTURE. It is never loaded by the plugin itself.
 *
 * @package Danport\DeliveryCalculator
 */

declare( strict_types = 1 );

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'DDRC_TESTING', true );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );

/**
 * In-memory option store.
 *
 * @var array<string,mixed>
 */
$GLOBALS['ddrc_options'] = array();

/**
 * In-memory transient store.
 *
 * @var array<string,mixed>
 */
$GLOBALS['ddrc_transients'] = array();

/**
 * Registered hooks: ['action'|'filter'][hook][] = callback.
 *
 * @var array<string,array<string,array<int,mixed>>>
 */
$GLOBALS['ddrc_hooks'] = array( 'action' => array(), 'filter' => array() );

/**
 * Everything registered through the stubbed registration APIs.
 *
 * @var array<string,array<int,mixed>>
 */
$GLOBALS['ddrc_registry'] = array(
	'post_types' => array(),
	'rest'       => array(),
	'menus'      => array(),
	'settings'   => array(),
	'shortcodes' => array(),
	'styles'     => array(),
	'scripts'    => array(),
	'inline'     => array(),
	'errors'     => array(),
);

/* -------------------------------------------------------------------------
 * WP_Error
 * ---------------------------------------------------------------------- */

if ( ! class_exists( 'WP_Error' ) ) {
	/** Minimal WP_Error. */
	class WP_Error {
		/** @var string */
		public $code;
		/** @var string */
		public $message;
		/** @var array<string,mixed> */
		public $data;

		/**
		 * Constructor.
		 *
		 * @param string              $code    Code.
		 * @param string              $message Message.
		 * @param array<string,mixed> $data    Data.
		 */
		public function __construct( $code = '', $message = '', $data = array() ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}

		/** @return string */
		public function get_error_code() {
			return $this->code;
		}

		/** @return string */
		public function get_error_message() {
			return $this->message;
		}

		/** @return array<string,mixed> */
		public function get_error_data() {
			return $this->data;
		}
	}
}

if ( ! class_exists( 'WP_Post' ) ) {
	/** Minimal WP_Post. */
	class WP_Post {
		/** @var int */
		public $ID = 0;
		/** @var string */
		public $post_type = '';
		/** @var string */
		public $post_content = '';
	}
}

/* -------------------------------------------------------------------------
 * Escaping & i18n
 * ---------------------------------------------------------------------- */

function __( $text, $domain = '' ) { return (string) $text; }
function _e( $text, $domain = '' ) { echo (string) $text; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_textarea( $text ) { return esc_html( $text ); }
function esc_url( $url ) { return filter_var( (string) $url, FILTER_SANITIZE_URL ) ?: ''; }
function esc_url_raw( $url ) { return esc_url( $url ); }
function esc_html__( $text, $domain = '' ) { return esc_html( $text ); }
function esc_attr__( $text, $domain = '' ) { return esc_attr( $text ); }
function esc_html_e( $text, $domain = '' ) { echo esc_html( $text ); }
function esc_attr_e( $text, $domain = '' ) { echo esc_attr( $text ); }
function _x( $text, $context, $domain = '' ) { return (string) $text; }
function number_format_i18n( $number, $decimals = 0 ) { return number_format( (float) $number, (int) $decimals ); }

/* -------------------------------------------------------------------------
 * Sanitising
 * ---------------------------------------------------------------------- */

function wp_strip_all_tags( $text, $remove_breaks = false ) {
	$text = (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text );

	return trim( strip_tags( $text ) );
}

function sanitize_text_field( $str ) {
	return trim( (string) preg_replace( '/[\r\n\t\0\x0B]+/', ' ', wp_strip_all_tags( (string) $str ) ) );
}

function sanitize_textarea_field( $str ) { return trim( wp_strip_all_tags( (string) $str ) ); }
function sanitize_email( $email ) { return (string) filter_var( trim( (string) $email ), FILTER_SANITIZE_EMAIL ); }
function is_email( $email ) { return false !== filter_var( (string) $email, FILTER_VALIDATE_EMAIL ); }
function sanitize_key( $key ) { return strtolower( (string) preg_replace( '/[^a-zA-Z0-9_\-]/', '', (string) $key ) ); }
function sanitize_hex_color( $color ) { return preg_match( '/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', (string) $color ) ? (string) $color : null; }
function absint( $value ) { return abs( (int) $value ); }
function wp_unslash( $value ) { return is_string( $value ) ? stripslashes( $value ) : $value; }
function wp_json_encode( $data, $flags = 0 ) { return json_encode( $data, (int) $flags ); }
function wp_kses( $string, $allowed ) { return (string) $string; }
function wp_kses_post( $string ) { return (string) $string; }
function nl2br_stub( $s ) { return nl2br( $s ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( (string) $url, (int) $component ); }
function wp_hash( $data, $scheme = 'auth' ) { return hash( 'sha256', 'stub-salt|' . $data ); }
function wp_using_ext_object_cache() { return false; }
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function wp_rand( $min = 0, $max = 0 ) { return random_int( $min, $max ?: PHP_INT_MAX ); }

/* -------------------------------------------------------------------------
 * Options & transients
 * ---------------------------------------------------------------------- */

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['ddrc_options'] ) ? $GLOBALS['ddrc_options'][ $name ] : $default;
}

function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['ddrc_options'][ $name ] = $value;

	return true;
}

function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
	if ( array_key_exists( $name, $GLOBALS['ddrc_options'] ) ) {
		return false;
	}

	$GLOBALS['ddrc_options'][ $name ] = $value;

	return true;
}

function delete_option( $name ) {
	unset( $GLOBALS['ddrc_options'][ $name ] );

	return true;
}

function get_transient( $key ) {
	return array_key_exists( $key, $GLOBALS['ddrc_transients'] ) ? $GLOBALS['ddrc_transients'][ $key ] : false;
}

function set_transient( $key, $value, $ttl = 0 ) {
	$GLOBALS['ddrc_transients'][ $key ] = $value;

	return true;
}

function delete_transient( $key ) {
	unset( $GLOBALS['ddrc_transients'][ $key ] );

	return true;
}

/* -------------------------------------------------------------------------
 * Hooks
 * ---------------------------------------------------------------------- */

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['ddrc_hooks']['action'][ $hook ][] = $callback;

	return true;
}

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['ddrc_hooks']['filter'][ $hook ][] = $callback;

	return true;
}

function do_action( $hook, ...$args ) {}

function apply_filters( $hook, $value, ...$args ) {
	foreach ( $GLOBALS['ddrc_hooks']['filter'][ $hook ] ?? array() as $callback ) {
		$value = $callback( $value, ...$args );
	}

	return $value;
}

function has_action( $hook, $callback = false ) { return ! empty( $GLOBALS['ddrc_hooks']['action'][ $hook ] ); }
function add_shortcode( $tag, $callback ) { $GLOBALS['ddrc_registry']['shortcodes'][ $tag ] = $callback; }
function has_shortcode( $content, $tag ) { return false !== strpos( (string) $content, '[' . $tag ); }

function shortcode_atts( $pairs, $atts, $shortcode = '' ) {
	$atts = (array) $atts;
	$out  = array();

	foreach ( $pairs as $name => $default ) {
		$out[ $name ] = array_key_exists( $name, $atts ) ? $atts[ $name ] : $default;
	}

	return $out;
}

/* -------------------------------------------------------------------------
 * Registration APIs
 * ---------------------------------------------------------------------- */

function register_post_type( $type, $args = array() ) { $GLOBALS['ddrc_registry']['post_types'][ $type ] = $args; }
function register_rest_route( $ns, $route, $args = array() ) { $GLOBALS['ddrc_registry']['rest'][] = $ns . $route; }
function register_setting( $group, $option, $args = array() ) { $GLOBALS['ddrc_registry']['settings'][ $option ] = array( $group, $args ); }
function add_menu_page( ...$args ) { $GLOBALS['ddrc_registry']['menus'][] = $args; return 'toplevel_page_' . $args[3]; }
function add_submenu_page( ...$args ) { $GLOBALS['ddrc_registry']['menus'][] = $args; return 'ddrc_page'; }
function add_meta_box( ...$args ) {}
function settings_fields( $group ) { echo '<input type="hidden" name="option_page" value="' . esc_attr( $group ) . '" />'; }
function submit_button( $text = null ) { echo '<p class="submit"><button type="submit">' . esc_html( $text ?: 'Save Changes' ) . '</button></p>'; }
function settings_errors( $setting = '' ) {}

function add_settings_error( $setting, $code, $message, $type = 'error' ) {
	$GLOBALS['ddrc_registry']['errors'][] = array( $setting, $code, $message, $type );
}

function wp_register_style( $handle, $src = '', $deps = array(), $ver = false ) { $GLOBALS['ddrc_registry']['styles'][ $handle ] = $src; }
function wp_register_script( $handle, $src = '', $deps = array(), $ver = false, $args = array() ) { $GLOBALS['ddrc_registry']['scripts'][ $handle ] = $src; }
function wp_enqueue_style( $handle, $src = '', $deps = array(), $ver = false ) {}
function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $args = array() ) {}
function wp_add_inline_script( $handle, $data, $position = 'after' ) { $GLOBALS['ddrc_registry']['inline'][] = $data; }
function wp_add_inline_style( $handle, $data ) { $GLOBALS['ddrc_registry']['inline'][] = $data; }

/* -------------------------------------------------------------------------
 * Context helpers
 * ---------------------------------------------------------------------- */

function is_admin() { return true; }
function is_multisite() { return false; }
function is_singular( $types = '' ) { return true; }
function get_post( $id = null ) { return null; }
function current_user_can( $cap, ...$args ) { return true; }
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' ); }
function rest_url( $path = '' ) { return 'https://example.test/wp-json/' . ltrim( (string) $path, '/' ); }
function wp_create_nonce( $action = -1 ) { return 'stub-nonce'; }
function wp_nonce_url( $url, $action = -1 ) { return $url . '&_wpnonce=stub-nonce'; }
function check_admin_referer( $action = -1, $arg = '_wpnonce' ) { return true; }
function wp_safe_redirect( $location, $status = 302 ) { return true; }
function wp_die( $message = '', $title = '', $args = array() ) { throw new RuntimeException( 'wp_die: ' . (string) $message ); }
function get_current_screen() { return null; }
function get_edit_post_link( $id = 0, $context = 'display' ) { return 'https://example.test/wp-admin/post.php?post=' . (int) $id . '&action=edit'; }
function get_privacy_policy_url() { return 'https://example.test/privacy/'; }
function locate_template( $names, $load = false, $require_once = true ) { return ''; }
function wp_date( $format, $timestamp = null, $timezone = null ) { return gmdate( (string) $format, $timestamp ?? time() ); }
function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ) { return true; }
function wp_insert_post( $postarr, $wp_error = false ) { return 4242; }
function update_post_meta( $post_id, $key, $value ) { return true; }
function get_post_meta( $post_id, $key = '', $single = false ) { return ''; }
function plugin_dir_path( $file ) { return rtrim( str_replace( '\\', '/', dirname( (string) $file ) ), '/' ) . '/'; }
function plugin_dir_url( $file ) { return 'https://example.test/wp-content/plugins/danport-delivery-rate-calculator/'; }
function plugin_basename( $file ) { return 'danport-delivery-rate-calculator/danport-delivery-rate-calculator.php'; }
function register_activation_hook( $file, $callback ) {}
function register_deactivation_hook( $file, $callback ) {}
function rest_ensure_response( $response ) { return $response; }
function checked( $checked, $current = true, $echo = true ) {
	$out = ( (string) $checked === (string) $current || ( $checked && $current ) ) ? " checked='checked'" : '';

	if ( $echo ) {
		echo $out;
	}

	return $out;
}
function selected( $selected, $current = true, $echo = true ) {
	$out = ( (string) $selected === (string) $current ) ? " selected='selected'" : '';

	if ( $echo ) {
		echo $out;
	}

	return $out;
}
