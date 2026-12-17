<?php
/**
 * Delivery request storage (private custom post type) and notifications.
 *
 * A submission is a REQUEST for dispatch confirmation. Nothing here confirms
 * a delivery and no payment is processed.
 *
 * @package Danport\DeliveryCalculator
 */

declare( strict_types = 1 );

namespace Danport\DeliveryCalculator;

defined( 'ABSPATH' ) || exit;

/**
 * Delivery request custom post type.
 */
final class Quote_Request {

	/**
	 * Post type name.
	 */
	public const POST_TYPE = 'ddrc_request';

	/**
	 * Meta key prefix.
	 */
	public const META_PREFIX = '_ddrc_';

	/**
	 * Hook everything up.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( $this, 'render_column' ), 10, 2 );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_filter( 'post_row_actions', array( $this, 'row_actions' ), 10, 2 );
	}

	/**
	 * Register the private post type.
	 *
	 * @return void
	 */
	public function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Quote Requests', 'danport-delivery-rate-calculator' ),
					'singular_name' => __( 'Quote Request', 'danport-delivery-rate-calculator' ),
					'menu_name'     => __( 'Quote Requests', 'danport-delivery-rate-calculator' ),
					'search_items'  => __( 'Search Quote Requests', 'danport-delivery-rate-calculator' ),
					'not_found'     => __( 'No quote requests yet.', 'danport-delivery-rate-calculator' ),
					'all_items'     => __( 'Quote Requests', 'danport-delivery-rate-calculator' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => false, // Added manually under the Danport Delivery menu.
				'show_in_rest'        => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'capability_type'     => 'post',
				'capabilities'        => array(
					'create_posts' => 'do_not_allow',
				),
				'map_meta_cap'        => true,
				'supports'            => array( 'title' ),
				'menu_icon'           => 'dashicons-clipboard',
			)
		);
	}

	/**
	 * Persist a delivery request.
	 *
	 * @param array<string,mixed> $customer  Validated customer fields.
	 * @param array<string,mixed> $quote     Authoritative breakdown from the pricing engine.
	 * @param array<string,mixed> $input     Validated quote input.
	 * @param array<string,mixed> $addresses Resolved Google addresses.
	 * @return int|\WP_Error Post ID.
	 */
	public static function create( array $customer, array $quote, array $input, array $addresses ) {
		$title = sprintf(
			/* translators: 1: customer name, 2: delivery type label, 3: date */
			__( '%1$s - %2$s (%3$s)', 'danport-delivery-rate-calculator' ),
			$customer['customer_name'],
			(string) ( $quote['delivery_type_label'] ?? '' ),
			(string) ( $input['date'] ?? '' )
		);

		$post_id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_title'  => wp_strip_all_tags( $title ),
				'post_status' => 'publish',
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			Logger::debug( 'Failed to store delivery request', array( 'code' => $post_id->get_error_code() ) );

			return $post_id;
		}

		$post_id = (int) $post_id;

		$meta = array(
			'reference'            => self::reference( $post_id ),
			'customer_name'        => $customer['customer_name'],
			'company_name'         => $customer['company_name'],
			'email'                => $customer['email'],
			'phone'                => $customer['phone'],
			'pickup_contact_name'  => $customer['pickup_contact_name'],
			'pickup_address'       => $customer['pickup_address'],
			'pickup_date'          => $customer['pickup_date'],
			'pickup_time'          => $customer['pickup_time'],
			'delivery_contact_name' => $customer['delivery_contact_name'],
			'delivery_address'     => $customer['delivery_address'],
			'cargo_description'    => $customer['cargo_description'],
			'special_instructions' => $customer['special_instructions'],
			'acknowledge_estimate' => $customer['acknowledge_estimate'] ? 1 : 0,
			'agree_privacy'        => $customer['agree_privacy'] ? 1 : 0,
			'delivery_type'        => (string) ( $input['delivery_type'] ?? '' ),
			'delivery_type_label'  => (string) ( $quote['delivery_type_label'] ?? '' ),
			'delivery_date'        => (string) ( $input['date'] ?? '' ),
			'delivery_time'        => (string) ( $input['time'] ?? '' ),
			'weight_lbs'           => (float) ( $input['weight_lbs'] ?? 0 ),
			'wait_minutes'         => (int) ( $input['wait_minutes'] ?? 0 ),
			'urgent'               => ! empty( $input['urgent'] ) ? 1 : 0,
			'miles'                => (float) ( $quote['distance']['miles'] ?? 0 ),
			'origin_formatted'     => (string) ( $addresses['origin']['formatted_address'] ?? '' ),
			'destination_formatted' => (string) ( $addresses['destination']['formatted_address'] ?? '' ),
			'origin_place_id'      => (string) ( $addresses['origin']['place_id'] ?? '' ),
			'destination_place_id' => (string) ( $addresses['destination']['place_id'] ?? '' ),
			'total_cents'          => (int) ( $quote['cents']['total'] ?? 0 ),
			'quote'                => wp_json_encode( $quote ),
			'status'               => 'new',
			'plugin_version'       => DDRC_VERSION,
		);

		foreach ( $meta as $key => $value ) {
			update_post_meta( $post_id, self::META_PREFIX . $key, $value );
		}

		/**
		 * Fires after a delivery request has been stored.
		 *
		 * @param int                 $post_id  Request post ID.
		 * @param array<string,mixed> $customer Customer fields.
		 * @param array<string,mixed> $quote    Authoritative quote breakdown.
		 */
		do_action( 'danport_delivery_request_created', $post_id, $customer, $quote );

		return $post_id;
	}

	/**
	 * Human readable reference number.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function reference( int $post_id ): string {
		return 'DD-' . str_pad( (string) $post_id, 6, '0', STR_PAD_LEFT );
	}

	/**
	 * Read a request meta value.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key without prefix.
	 * @return mixed
	 */
	public static function meta( int $post_id, string $key ) {
		return get_post_meta( $post_id, self::META_PREFIX . $key, true );
	}

	/* =====================================================================
	 * Notification email
	 * ================================================================== */

	/**
	 * Notify the business about a new request.
	 *
	 * @param int                 $post_id  Request post ID.
	 * @param array<string,mixed> $customer Customer fields.
	 * @param array<string,mixed> $quote    Quote breakdown.
	 * @param array<string,mixed> $input    Quote input.
	 * @return bool Whether wp_mail() accepted the message.
	 */
	public static function notify( int $post_id, array $customer, array $quote, array $input ): bool {
		$general   = Settings::general();
		$recipient = (string) $general['notification_email'];

		if ( '' === $recipient || ! is_email( $recipient ) ) {
			$recipient = (string) get_option( 'admin_email' );
		}

		/**
		 * Filter the delivery request notification recipient(s).
		 *
		 * @param string|array<int,string> $recipient Recipient(s).
		 * @param int                      $post_id   Request post ID.
		 */
		$recipient = apply_filters( 'danport_delivery_notification_recipient', $recipient, $post_id );

		if ( empty( $recipient ) ) {
			return false;
		}

		$reference = self::reference( $post_id );

		$subject = sprintf(
			/* translators: 1: reference number, 2: delivery type */
			__( '[Delivery Request %1$s] %2$s', 'danport-delivery-rate-calculator' ),
			$reference,
			(string) ( $quote['delivery_type_label'] ?? '' )
		);

		$body = self::notification_body( $post_id, $customer, $quote, $input );

		// Defence in depth against header injection. sanitize_text_field()
		// already strips line breaks, but headers are never worth a gamble.
		$reply_name  = trim( (string) preg_replace( '/[\r\n<>]+/', ' ', (string) $customer['customer_name'] ) );
		$reply_email = is_email( (string) $customer['email'] ) ? (string) $customer['email'] : '';
		$headers     = array( 'Content-Type: text/plain; charset=UTF-8' );

		if ( '' !== $reply_email ) {
			$headers[] = 'Reply-To: ' . ( '' !== $reply_name ? $reply_name . ' <' . $reply_email . '>' : $reply_email );
		}

		/**
		 * Filter the notification email arguments.
		 *
		 * @param array<string,mixed> $args    wp_mail arguments.
		 * @param int                 $post_id Request post ID.
		 */
		$args = (array) apply_filters(
			'danport_delivery_notification_email',
			array(
				'to'      => $recipient,
				'subject' => $subject,
				'message' => $body,
				'headers' => $headers,
			),
			$post_id
		);

		$sent = wp_mail( $args['to'], $args['subject'], $args['message'], $args['headers'] );

		update_post_meta( $post_id, self::META_PREFIX . 'notified', $sent ? 1 : 0 );

		if ( ! $sent ) {
			Logger::debug( 'Notification email was rejected by wp_mail()', array( 'request' => $reference ) );
		}

		return (bool) $sent;
	}

	/**
	 * Build the plain-text notification body.
	 *
	 * @param int                 $post_id  Request post ID.
	 * @param array<string,mixed> $customer Customer fields.
	 * @param array<string,mixed> $quote    Quote breakdown.
	 * @param array<string,mixed> $input    Quote input.
	 * @return string
	 */
	private static function notification_body( int $post_id, array $customer, array $quote, array $input ): string {
		$lines = array();

		$lines[] = __( 'A new delivery request has been submitted through the website calculator.', 'danport-delivery-rate-calculator' );
		$lines[] = __( 'This is a REQUEST for dispatch confirmation - the delivery is not yet confirmed.', 'danport-delivery-rate-calculator' );
		$lines[] = '';
		$lines[] = __( 'Reference:', 'danport-delivery-rate-calculator' ) . ' ' . self::reference( $post_id );
		$lines[] = __( 'Admin link:', 'danport-delivery-rate-calculator' ) . ' ' . get_edit_post_link( $post_id, 'raw' );
		$lines[] = '';
		$lines[] = '== ' . __( 'Customer', 'danport-delivery-rate-calculator' ) . ' ==';
		$lines[] = __( 'Name:', 'danport-delivery-rate-calculator' ) . ' ' . $customer['customer_name'];

		if ( '' !== $customer['company_name'] ) {
			$lines[] = __( 'Company:', 'danport-delivery-rate-calculator' ) . ' ' . $customer['company_name'];
		}

		$lines[] = __( 'Email:', 'danport-delivery-rate-calculator' ) . ' ' . $customer['email'];
		$lines[] = __( 'Phone:', 'danport-delivery-rate-calculator' ) . ' ' . $customer['phone'];
		$lines[] = '';
		$lines[] = '== ' . __( 'Pickup', 'danport-delivery-rate-calculator' ) . ' ==';
		$lines[] = __( 'Contact:', 'danport-delivery-rate-calculator' ) . ' ' . $customer['pickup_contact_name'];
		$lines[] = __( 'Address:', 'danport-delivery-rate-calculator' ) . ' ' . $customer['pickup_address'];
		$lines[] = __( 'Date / time:', 'danport-delivery-rate-calculator' ) . ' ' . $customer['pickup_date'] . ' ' . $customer['pickup_time'];
		$lines[] = '';
		$lines[] = '== ' . __( 'Delivery', 'danport-delivery-rate-calculator' ) . ' ==';
		$lines[] = __( 'Contact:', 'danport-delivery-rate-calculator' ) . ' ' . $customer['delivery_contact_name'];
		$lines[] = __( 'Address:', 'danport-delivery-rate-calculator' ) . ' ' . $customer['delivery_address'];
		$lines[] = __( 'Requested date / time:', 'danport-delivery-rate-calculator' ) . ' ' . $input['date'] . ' ' . $input['time'];

		if ( '' !== $customer['cargo_description'] ) {
			$lines[] = __( 'Cargo:', 'danport-delivery-rate-calculator' ) . ' ' . $customer['cargo_description'];
		}

		if ( '' !== $customer['special_instructions'] ) {
			$lines[] = __( 'Special instructions:', 'danport-delivery-rate-calculator' ) . ' ' . $customer['special_instructions'];
		}

		$lines[] = '';
		$lines[] = '== ' . __( 'Server-recalculated estimate', 'danport-delivery-rate-calculator' ) . ' ==';
		$lines[] = __( 'Delivery type:', 'danport-delivery-rate-calculator' ) . ' ' . (string) $quote['delivery_type_label'];
		$lines[] = __( 'Driving distance:', 'danport-delivery-rate-calculator' ) . ' ' . (string) $quote['distance']['miles_display'] . ' ' . __( 'miles', 'danport-delivery-rate-calculator' );
		$lines[] = __( 'Weight:', 'danport-delivery-rate-calculator' ) . ' ' . (string) $input['weight_lbs'] . ' lbs';
		$lines[] = __( 'Anticipated wait:', 'danport-delivery-rate-calculator' ) . ' ' . (string) $input['wait_minutes'] . ' ' . __( 'minutes', 'danport-delivery-rate-calculator' );
		$lines[] = __( 'Urgent:', 'danport-delivery-rate-calculator' ) . ' ' . ( ! empty( $input['urgent'] ) ? __( 'Yes', 'danport-delivery-rate-calculator' ) : __( 'No', 'danport-delivery-rate-calculator' ) );

		if ( ! empty( $quote['flags']['premium_mileage'] ) ) {
			$lines[] = __( 'Weekend / holiday mileage rate applied.', 'danport-delivery-rate-calculator' );
		}

		if ( ! empty( $quote['flags']['is_off_hours'] ) ) {
			$lines[] = __( 'Off-hours surcharge applied.', 'danport-delivery-rate-calculator' );
		}

		$lines[] = '';

		foreach ( (array) $quote['line_items'] as $item ) {
			$lines[] = str_pad( (string) $item['label'], 42 ) . (string) $item['formatted'];
		}

		$lines[] = str_repeat( '-', 56 );
		$lines[] = str_pad( __( 'ESTIMATED TOTAL', 'danport-delivery-rate-calculator' ), 42 ) . (string) $quote['formatted']['total'];
		$lines[] = '';
		$lines[] = __( 'The estimate above was recalculated on the server from current settings.', 'danport-delivery-rate-calculator' );

		return implode( "\n", $lines );
	}

	/* =====================================================================
	 * Admin list table
	 * ================================================================== */

	/**
	 * Custom list table columns.
	 *
	 * @param array<string,string> $columns Existing columns.
	 * @return array<string,string>
	 */
	public function columns( array $columns ): array {
		return array(
			'cb'            => $columns['cb'] ?? '',
			'ddrc_ref'      => __( 'Reference', 'danport-delivery-rate-calculator' ),
			'ddrc_customer' => __( 'Customer', 'danport-delivery-rate-calculator' ),
			'ddrc_type'     => __( 'Type', 'danport-delivery-rate-calculator' ),
			'ddrc_when'     => __( 'Requested for', 'danport-delivery-rate-calculator' ),
			'ddrc_distance' => __( 'Distance', 'danport-delivery-rate-calculator' ),
			'ddrc_total'    => __( 'Estimate', 'danport-delivery-rate-calculator' ),
			'date'          => __( 'Submitted', 'danport-delivery-rate-calculator' ),
		);
	}

	/**
	 * Render a custom column.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public function render_column( $column, $post_id ): void {
		$post_id = (int) $post_id;

		switch ( $column ) {
			case 'ddrc_ref':
				echo '<strong><a href="' . esc_url( (string) get_edit_post_link( $post_id ) ) . '">'
					. esc_html( (string) self::meta( $post_id, 'reference' ) ) . '</a></strong>';
				break;

			case 'ddrc_customer':
				echo esc_html( (string) self::meta( $post_id, 'customer_name' ) );
				$company = (string) self::meta( $post_id, 'company_name' );
				if ( '' !== $company ) {
					echo '<br><span class="description">' . esc_html( $company ) . '</span>';
				}
				break;

			case 'ddrc_type':
				echo esc_html( (string) self::meta( $post_id, 'delivery_type_label' ) );
				if ( self::meta( $post_id, 'urgent' ) ) {
					echo ' <span class="dashicons dashicons-warning" title="' . esc_attr__( 'Urgent', 'danport-delivery-rate-calculator' ) . '"></span>';
				}
				break;

			case 'ddrc_when':
				echo esc_html( trim( (string) self::meta( $post_id, 'delivery_date' ) . ' ' . (string) self::meta( $post_id, 'delivery_time' ) ) );
				break;

			case 'ddrc_distance':
				echo esc_html( number_format( (float) self::meta( $post_id, 'miles' ), 1 ) . ' mi' );
				break;

			case 'ddrc_total':
				echo esc_html( Money::format( (int) self::meta( $post_id, 'total_cents' ) ) );
				break;
		}
	}

	/**
	 * Remove the inline editor from the requests list.
	 *
	 * @param array<string,string> $actions Row actions.
	 * @param \WP_Post             $post    Post object.
	 * @return array<string,string>
	 */
	public function row_actions( array $actions, $post ): array {
		if ( isset( $post->post_type ) && self::POST_TYPE === $post->post_type ) {
			unset( $actions['inline hide-if-no-js'] );
		}

		return $actions;
	}

	/* =====================================================================
	 * Detail meta box
	 * ================================================================== */

	/**
	 * Register the read-only detail meta box.
	 *
	 * @return void
	 */
	public function add_meta_box(): void {
		add_meta_box(
			'ddrc_request_details',
			__( 'Delivery Request Details', 'danport-delivery-rate-calculator' ),
			array( $this, 'render_meta_box' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Render request details.
	 *
	 * @param \WP_Post $post Post object.
	 * @return void
	 */
	public function render_meta_box( $post ): void {
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}

		$post_id = (int) $post->ID;
		$quote   = json_decode( (string) self::meta( $post_id, 'quote' ), true );
		$quote   = is_array( $quote ) ? $quote : array();

		$sections = array(
			__( 'Customer', 'danport-delivery-rate-calculator' )  => array(
				__( 'Reference', 'danport-delivery-rate-calculator' )    => self::meta( $post_id, 'reference' ),
				__( 'Name', 'danport-delivery-rate-calculator' )         => self::meta( $post_id, 'customer_name' ),
				__( 'Company', 'danport-delivery-rate-calculator' )      => self::meta( $post_id, 'company_name' ),
				__( 'Email', 'danport-delivery-rate-calculator' )        => self::meta( $post_id, 'email' ),
				__( 'Phone', 'danport-delivery-rate-calculator' )        => self::meta( $post_id, 'phone' ),
			),
			__( 'Pickup', 'danport-delivery-rate-calculator' )    => array(
				__( 'Contact', 'danport-delivery-rate-calculator' )      => self::meta( $post_id, 'pickup_contact_name' ),
				__( 'Address', 'danport-delivery-rate-calculator' )      => self::meta( $post_id, 'pickup_address' ),
				__( 'Google address', 'danport-delivery-rate-calculator' ) => self::meta( $post_id, 'origin_formatted' ),
				__( 'Date / time', 'danport-delivery-rate-calculator' )  => trim( (string) self::meta( $post_id, 'pickup_date' ) . ' ' . (string) self::meta( $post_id, 'pickup_time' ) ),
			),
			__( 'Delivery', 'danport-delivery-rate-calculator' )  => array(
				__( 'Contact', 'danport-delivery-rate-calculator' )      => self::meta( $post_id, 'delivery_contact_name' ),
				__( 'Address', 'danport-delivery-rate-calculator' )      => self::meta( $post_id, 'delivery_address' ),
				__( 'Google address', 'danport-delivery-rate-calculator' ) => self::meta( $post_id, 'destination_formatted' ),
				__( 'Requested for', 'danport-delivery-rate-calculator' ) => trim( (string) self::meta( $post_id, 'delivery_date' ) . ' ' . (string) self::meta( $post_id, 'delivery_time' ) ),
			),
			__( 'Shipment', 'danport-delivery-rate-calculator' )  => array(
				__( 'Delivery type', 'danport-delivery-rate-calculator' ) => self::meta( $post_id, 'delivery_type_label' ),
				__( 'Weight (lbs)', 'danport-delivery-rate-calculator' )  => self::meta( $post_id, 'weight_lbs' ),
				__( 'Driving distance', 'danport-delivery-rate-calculator' ) => number_format( (float) self::meta( $post_id, 'miles' ), 1 ) . ' mi',
				__( 'Anticipated wait', 'danport-delivery-rate-calculator' ) => (string) self::meta( $post_id, 'wait_minutes' ) . ' min',
				__( 'Urgent', 'danport-delivery-rate-calculator' )        => self::meta( $post_id, 'urgent' ) ? __( 'Yes', 'danport-delivery-rate-calculator' ) : __( 'No', 'danport-delivery-rate-calculator' ),
				__( 'Cargo', 'danport-delivery-rate-calculator' )         => self::meta( $post_id, 'cargo_description' ),
				__( 'Special instructions', 'danport-delivery-rate-calculator' ) => self::meta( $post_id, 'special_instructions' ),
			),
		);

		echo '<div class="ddrc-request-detail">';

		foreach ( $sections as $heading => $rows ) {
			echo '<h3>' . esc_html( (string) $heading ) . '</h3><table class="widefat striped"><tbody>';

			foreach ( $rows as $label => $value ) {
				$value = (string) $value;

				if ( '' === $value ) {
					continue;
				}

				echo '<tr><th scope="row" style="width:220px">' . esc_html( (string) $label ) . '</th><td>' . nl2br( esc_html( $value ) ) . '</td></tr>';
			}

			echo '</tbody></table>';
		}

		echo '<h3>' . esc_html__( 'Estimated quote (recalculated on the server at submission)', 'danport-delivery-rate-calculator' ) . '</h3>';
		echo '<table class="widefat striped"><tbody>';

		foreach ( (array) ( $quote['line_items'] ?? array() ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			echo '<tr><th scope="row" style="width:220px">' . esc_html( (string) ( $item['label'] ?? '' ) ) . '</th><td>' . esc_html( (string) ( $item['formatted'] ?? '' ) );

			if ( ! empty( $item['note'] ) ) {
				echo ' <span class="description">' . esc_html( (string) $item['note'] ) . '</span>';
			}

			echo '</td></tr>';
		}

		echo '<tr><th scope="row"><strong>' . esc_html__( 'Estimated total', 'danport-delivery-rate-calculator' ) . '</strong></th><td><strong>'
			. esc_html( Money::format( (int) self::meta( $post_id, 'total_cents' ) ) ) . '</strong></td></tr>';
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Estimate only. This request has not been confirmed or dispatched.', 'danport-delivery-rate-calculator' ) . '</p>';
		echo '</div>';
	}
}
