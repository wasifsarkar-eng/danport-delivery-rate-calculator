<?php
/**
 * Public REST API.
 *
 * Three endpoints with strictly separated responsibilities:
 *
 *   POST /danport/v1/route    Validate places, enforce the service area, call
 *                             the Google Routes API (cached), return miles.
 *   POST /danport/v1/quote    Validate pricing input, reuse the trusted
 *                             distance, run the pricing engine, return the
 *                             breakdown.
 *   POST /danport/v1/request  Validate the customer form, RECALCULATE the
 *                             quote, persist it, email the business.
 *
 * The endpoints are public (calculator users are logged out), so the nonce is
 * treated as one signal among several rather than the only protection:
 * rate limiting, a honeypot, route caching and full server-side validation do
 * the real work. No price, fee, percentage or mileage value sent by the
 * browser is ever trusted.
 *
 * @package Danport\DeliveryCalculator
 */

declare( strict_types = 1 );

namespace Danport\DeliveryCalculator;

defined( 'ABSPATH' ) || exit;

/**
 * REST controller.
 */
final class REST_API {

	/**
	 * Namespace.
	 */
	public const REST_NAMESPACE = 'danport/v1';

	/**
	 * Nonce action for the public calculator.
	 */
	public const NONCE_ACTION = 'ddrc_public';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$public = '__return_true';

		register_rest_route(
			self::REST_NAMESPACE,
			'/route',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_route' ),
				'permission_callback' => $public,
				'args'                => array(
					'origin_place_id'      => array( 'type' => 'string', 'required' => true ),
					'destination_place_id' => array( 'type' => 'string', 'required' => true ),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/quote',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_quote' ),
				'permission_callback' => $public,
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/request',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_request' ),
				'permission_callback' => $public,
			)
		);
	}

	/* =====================================================================
	 * /route
	 * ================================================================== */

	/**
	 * Resolve the driving distance between two Google places.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle_route( \WP_REST_Request $request ) {
		$limited = Rate_Limiter::check( 'route' );

		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$origin      = (string) $request->get_param( 'origin_place_id' );
		$destination = (string) $request->get_param( 'destination_place_id' );

		$resolved = $this->resolve_places( $origin, $destination );

		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}

		$distance = Google_Routes::distance( $origin, $destination );

		if ( is_wp_error( $distance ) ) {
			return $distance;
		}

		return rest_ensure_response(
			array(
				'success'  => true,
				'distance' => array(
					'miles'            => round( (float) $distance['miles'], 4 ),
					'miles_display'    => number_format( (float) $distance['miles'], 1, '.', ',' ),
					'meters'           => (int) $distance['meters'],
					'duration_seconds' => (int) $distance['duration_seconds'],
					'cached'           => (bool) $distance['cached'],
				),
				'origin'      => array(
					'place_id'          => $resolved['origin']['place_id'],
					'formatted_address' => $resolved['origin']['formatted_address'],
				),
				'destination' => array(
					'place_id'          => $resolved['destination']['place_id'],
					'formatted_address' => $resolved['destination']['formatted_address'],
				),
			)
		);
	}

	/* =====================================================================
	 * /quote
	 * ================================================================== */

	/**
	 * Produce an authoritative quote breakdown.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle_quote( \WP_REST_Request $request ) {
		$limited = Rate_Limiter::check( 'quote' );

		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$quote = $this->build_quote( (array) $request->get_json_params() ?: (array) $request->get_params() );

		if ( is_wp_error( $quote ) ) {
			return $quote;
		}

		return rest_ensure_response(
			array(
				'success'   => true,
				'quote'     => $this->public_quote( $quote['breakdown'] ),
				'addresses' => array(
					'origin'      => $quote['addresses']['origin']['formatted_address'],
					'destination' => $quote['addresses']['destination']['formatted_address'],
				),
			)
		);
	}

	/* =====================================================================
	 * /request
	 * ================================================================== */

	/**
	 * Accept a delivery request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle_request( \WP_REST_Request $request ) {
		$general = Settings::general();

		if ( empty( $general['request_form_enabled'] ) ) {
			return new \WP_Error(
				'ddrc_requests_disabled',
				__( 'Online delivery requests are currently closed. Please call us to book.', 'danport-delivery-rate-calculator' ),
				array( 'status' => 403 )
			);
		}

		$limited = Rate_Limiter::check( 'request' );

		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$params = (array) $request->get_json_params() ?: (array) $request->get_params();

		// Honeypot: a real browser never fills this hidden field in.
		if ( '' !== trim( (string) ( $params['ddrc_website'] ?? '' ) ) ) {
			Logger::debug( 'Honeypot triggered on delivery request' );

			// Respond like a success so bots do not learn the trap exists.
			return rest_ensure_response(
				array(
					'success'   => true,
					'reference' => '',
					'message'   => __( 'Thank you. Your delivery request has been received.', 'danport-delivery-rate-calculator' ),
				)
			);
		}

		$customer = Validator::validate_request_fields( $params );

		// Recalculate the quote from scratch. Anything the browser sent about
		// pricing is discarded.
		$quote = $this->build_quote( $params );

		if ( is_wp_error( $quote ) ) {
			if ( ! $customer['ok'] ) {
				// Surface the form errors alongside the quote failure.
				return $this->validation_error( $customer['errors'], $quote->get_error_message() );
			}

			return $quote;
		}

		if ( ! $customer['ok'] ) {
			return $this->validation_error( $customer['errors'] );
		}

		$post_id = Quote_Request::create( $customer['data'], $quote['breakdown'], $quote['input'], $quote['addresses'] );

		if ( is_wp_error( $post_id ) ) {
			return new \WP_Error(
				'ddrc_store_failed',
				__( 'We could not save your request. Please try again or call us directly.', 'danport-delivery-rate-calculator' ),
				array( 'status' => 500 )
			);
		}

		Quote_Request::notify( (int) $post_id, $customer['data'], $quote['breakdown'], $quote['input'] );

		return rest_ensure_response(
			array(
				'success'   => true,
				'reference' => Quote_Request::reference( (int) $post_id ),
				'quote'     => $this->public_quote( $quote['breakdown'] ),
				'message'   => __( 'Thank you. Your delivery request has been received and our dispatch team will confirm it shortly.', 'danport-delivery-rate-calculator' ),
			)
		);
	}

	/* =====================================================================
	 * Shared pipeline
	 * ================================================================== */

	/**
	 * Validate input, resolve a trusted distance, and run the pricing engine.
	 *
	 * @param array<string,mixed> $params Raw request parameters.
	 * @return array{breakdown:array<string,mixed>,input:array<string,mixed>,addresses:array<string,mixed>}|\WP_Error
	 */
	private function build_quote( array $params ) {
		$enabled = array_keys( Settings::enabled_rates() );

		$validated = Validator::validate_quote_input( $params, $enabled );

		if ( ! $validated['ok'] ) {
			return $this->validation_error( $validated['errors'] );
		}

		$input = $validated['data'];

		$resolved = $this->resolve_places( $input['origin_place_id'], $input['destination_place_id'] );

		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}

		// Distance always comes from the server (transient-cached Routes API
		// result), never from the browser payload.
		$distance = Google_Routes::distance( $input['origin_place_id'], $input['destination_place_id'] );

		if ( is_wp_error( $distance ) ) {
			return $distance;
		}

		$engine = new Pricing_Engine( Settings::for_engine() );

		$breakdown = $engine->calculate(
			array(
				'delivery_type' => $input['delivery_type'],
				'miles'         => (float) $distance['miles'],
				'weight_lbs'    => (float) $input['weight_lbs'],
				'date'          => $input['date'],
				'time'          => $input['time'],
				'urgent'        => (bool) $input['urgent'],
				'wait_minutes'  => (int) $input['wait_minutes'],
			)
		);

		return array(
			'breakdown' => $breakdown,
			'input'     => $input,
			'addresses' => $resolved,
		);
	}

	/**
	 * Resolve and service-area-validate both places.
	 *
	 * @param string $origin      Origin place ID.
	 * @param string $destination Destination place ID.
	 * @return array{origin:array<string,mixed>,destination:array<string,mixed>}|\WP_Error
	 */
	private function resolve_places( string $origin, string $destination ) {
		if ( ! Validator::is_place_id( $origin ) || ! Validator::is_place_id( $destination ) ) {
			return new \WP_Error(
				'ddrc_invalid_place',
				__( 'Please choose both the pickup and delivery addresses from the suggestions list.', 'danport-delivery-rate-calculator' ),
				array( 'status' => 400 )
			);
		}

		if ( $origin === $destination ) {
			return new \WP_Error(
				'ddrc_same_place',
				__( 'The pickup and delivery addresses must be different.', 'danport-delivery-rate-calculator' ),
				array( 'status' => 400 )
			);
		}

		$origin_details = Google_Places::details( $origin );

		if ( is_wp_error( $origin_details ) ) {
			return $origin_details;
		}

		$check = Google_Places::validate_service_area( $origin_details, __( 'pickup', 'danport-delivery-rate-calculator' ) );

		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$destination_details = Google_Places::details( $destination );

		if ( is_wp_error( $destination_details ) ) {
			return $destination_details;
		}

		$check = Google_Places::validate_service_area( $destination_details, __( 'delivery', 'danport-delivery-rate-calculator' ) );

		if ( is_wp_error( $check ) ) {
			return $check;
		}

		return array(
			'origin'      => $origin_details,
			'destination' => $destination_details,
		);
	}

	/**
	 * Shape a breakdown for public consumption.
	 *
	 * Internal-only values stay out of the response.
	 *
	 * @param array<string,mixed> $breakdown Engine breakdown.
	 * @return array<string,mixed>
	 */
	private function public_quote( array $breakdown ): array {
		$general = Settings::general();

		return array(
			'delivery_type'       => $breakdown['delivery_type'],
			'delivery_type_label' => $breakdown['delivery_type_label'],
			'distance'            => $breakdown['distance'],
			'weight_lbs'          => $breakdown['weight_lbs'],
			'date'                => $breakdown['date'],
			'time'                => $breakdown['time'],
			'flags'               => $breakdown['flags'],
			'mileage'             => $breakdown['mileage'],
			'wait'                => $breakdown['wait'],
			'rates'               => $breakdown['rates'],
			'line_items'          => $breakdown['line_items'],
			'cents'               => $breakdown['cents'],
			'formatted'           => $breakdown['formatted'],
			'currency_symbol'     => $breakdown['currency_symbol'],
			'disclaimer'          => (string) $general['estimate_disclaimer'],
		);
	}

	/**
	 * Build a 400 response carrying per-field validation messages.
	 *
	 * @param array<string,string> $errors  Field errors.
	 * @param string               $message Optional override message.
	 * @return \WP_Error
	 */
	private function validation_error( array $errors, string $message = '' ): \WP_Error {
		if ( '' === $message ) {
			$message = reset( $errors );
			$message = is_string( $message ) && '' !== $message
				? $message
				: __( 'Please check the highlighted fields and try again.', 'danport-delivery-rate-calculator' );
		}

		return new \WP_Error(
			'ddrc_validation_failed',
			$message,
			array(
				'status' => 400,
				'errors' => $errors,
			)
		);
	}
}
