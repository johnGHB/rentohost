<?php
/**
 * REST API controller.
 *
 * @package RentByHosting
 */

namespace RentByHosting\REST;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Availability\GapOverrides;
use RentByHosting\Availability\Search;
use RentByHosting\Booking\Engine as BookingEngine;
use RentByHosting\Booking\Store;
use RentByHosting\Channel\Exporter;
use RentByHosting\Frontend\Messages;
use RentByHosting\Payments\PayPal;
use RentByHosting\Payments\Stripe;
use RentByHosting\Payments\Venmo;
use RentByHosting\Payments\Zelle;
use RentByHosting\Pricing\Coupons;
use RentByHosting\PostTypes\CondoUnit;
use RentByHosting\Pricing\Engine as PricingEngine;
use RentByHosting\Settings;

/**
 * Class Controller
 */
class Controller {

	public const NS = 'rentbyhosting/v1';

	/**
	 * Register routes.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Route map.
	 */
	public static function routes(): void {
		register_rest_route(
			self::NS,
			'/search',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'search' ),
				'permission_callback' => '__return_true',
				'args'                => self::stay_args(),
			)
		);

		register_rest_route(
			self::NS,
			'/availability',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'availability' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'condo_id' => array(
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
					'from'     => array(
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'to'       => array(
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/quote',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'quote' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NS,
			'/nonce',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'nonce' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NS,
			'/checkout',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'checkout' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NS,
			'/checkout/stripe-fee',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'stripe_fee' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NS,
			'/checkout/paypal-fee',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'paypal_fee' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NS,
			'/checkout/venmo-fee',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'venmo_fee' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NS,
			'/checkout/resume',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'resume' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NS,
			'/checkout/pay',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'pay' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NS,
			'/checkout/discard',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'discard' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NS,
			'/reservation/(?P<code>[A-Z0-9\-]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'reservation' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NS,
			'/webhooks/stripe',
			array(
				'methods'             => 'POST',
				'callback'            => array( Stripe::class, 'webhook' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NS,
			'/webhooks/paypal',
			array(
				'methods'             => 'POST',
				'callback'            => array( PayPal::class, 'ipn' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NS,
			'/ical/(?P<unit_id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( Exporter::class, 'rest_feed' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NS,
			'/ledger',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'ledger' ),
				'permission_callback' => array( __CLASS__, 'admin_permission' ),
			)
		);

		register_rest_route(
			self::NS,
			'/messages-unread',
			array(
				'methods'             => 'GET',
				'callback'            => array( Messages::class, 'rest_unread' ),
				'permission_callback' => static function () {
					return is_user_logged_in();
				},
			)
		);

		register_rest_route(
			self::NS,
			'/message-guests',
			array(
				'methods'             => 'GET',
				'callback'            => array( Messages::class, 'rest_search_guests' ),
				'permission_callback' => array( __CLASS__, 'admin_permission' ),
				'args'                => array(
					'q' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Stay query arguments.
	 *
	 * @return array
	 */
	private static function stay_args(): array {
		return array(
			'check_in'  => array(
				'required'          => true,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'check_out' => array(
				'required'          => true,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'adults'    => array(
				'default'           => 1,
				'sanitize_callback' => 'absint',
			),
			'children'  => array(
				'default'           => 0,
				'sanitize_callback' => 'absint',
			),
			'condo_id'  => array(
				'default'           => 0,
				'sanitize_callback' => 'absint',
			),
		);
	}

	/**
	 * Reserved dates for checkout availability calendars.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function availability( \WP_REST_Request $request ) {
		return rest_ensure_response(
			Search::calendars(
				(int) $request->get_param( 'condo_id' ),
				(string) $request->get_param( 'from' ),
				(string) $request->get_param( 'to' )
			)
		);
	}

	/**
	 * Search availability.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function search( \WP_REST_Request $request ) {
		$result = Search::query(
			(string) $request->get_param( 'check_in' ),
			(string) $request->get_param( 'check_out' ),
			(int) $request->get_param( 'adults' ),
			(int) $request->get_param( 'children' ),
			(int) $request->get_param( 'condo_id' )
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response(
			array(
				'results'  => $result,
				'currency' => Settings::get( 'currency', 'USD' ),
				'symbol'   => Settings::get( 'currency_symbol', '$' ),
			)
		);
	}

	/**
	 * Quote a selected type with add-ons.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function quote( \WP_REST_Request $request ) {
		$params = self::payload( $request );
		$id     = (int) ( $params['accommodation_id'] ?? 0 );
		$adults = (int) ( $params['adults'] ?? 1 );
		$children = (int) ( $params['children'] ?? 0 );
		$occupancy_error = CondoUnit::occupancy_error( $id, max( 1, $adults ), max( 0, $children ) );
		if ( $occupancy_error ) {
			return new \WP_Error( 'rh_occupancy', $occupancy_error, array( 'status' => 400 ) );
		}
		$check_in  = sanitize_text_field( $params['check_in'] ?? '' );
		$check_out = sanitize_text_field( $params['check_out'] ?? '' );
		$min       = GapOverrides::effective_min_nights( $id, $check_in, $check_out, CondoUnit::min_nights( $id ) );
		$max       = max( 0, (int) \RentByHosting\Settings::get( 'max_nights', 180 ) );
		$valid     = \RentByHosting\Support\Dates::validate_stay(
			$check_in,
			$check_out,
			$min,
			$max,
			\RentByHosting\Settings::max_reservation_date()
		);
		if ( is_wp_error( $valid ) ) {
			$valid->add_data( array( 'status' => 400 ) );
			return $valid;
		}
		$quote  = PricingEngine::quote(
			$id,
			sanitize_text_field( $params['check_in'] ?? '' ),
			sanitize_text_field( $params['check_out'] ?? '' ),
			(int) ( $params['adults'] ?? 1 ),
			(int) ( $params['children'] ?? 0 ),
			array_map( 'intval', (array) ( $params['fee_ids'] ?? array() ) ),
			Coupons::normalize_code( (string) ( $params['coupon_code'] ?? '' ) )
		);
		if ( is_wp_error( $quote ) ) {
			return $quote;
		}
		return rest_ensure_response(
			array(
				'quote'         => $quote,
				'optional_fees' => PricingEngine::optional_fees( $id ),
				'content'       => apply_filters( 'the_content', get_post_field( 'post_content', $id ) ),
			)
		);
	}

	/**
	 * Fresh checkout nonce for cached pages and logged-in REST requests.
	 *
	 * @return \WP_REST_Response
	 */
	public static function nonce() {
		return rest_ensure_response(
			array(
				'nonce'     => wp_create_nonce( 'rh_checkout' ),
				'restNonce' => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	/**
	 * JSON body, falling back to request params.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	private static function payload( \WP_REST_Request $request ): array {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}
		return is_array( $params ) ? $params : array();
	}

	/**
	 * Whether the checkout nonce is valid.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool
	 */
	private static function valid_checkout_nonce( \WP_REST_Request $request ): bool {
		$params = self::payload( $request );
		$nonce  = sanitize_text_field( (string) ( $params['nonce'] ?? '' ) );
		if ( '' === $nonce ) {
			$nonce = sanitize_text_field( (string) $request->get_header( 'X-RH-Nonce' ) );
		}
		return (bool) wp_verify_nonce( $nonce, 'rh_checkout' );
	}

	/**
	 * Create a pending reservation.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function checkout( \WP_REST_Request $request ) {
		$params = self::payload( $request );
		if ( ! self::valid_checkout_nonce( $request ) ) {
			return new \WP_Error( 'rh_nonce', __( 'Session expired. Please refresh and try again.', 'rentbyhosting' ), array( 'status' => 403 ) );
		}
		$result = BookingEngine::checkout( $params );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! empty( $result['reservation'] ) ) {
			$result['reservation'] = Venmo::with_availability( $result['reservation'] );
		}
		return rest_ensure_response( $result );
	}

	/**
	 * Apply the Stripe transaction fee before the guest continues to Stripe.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function stripe_fee( \WP_REST_Request $request ) {
		$params = self::payload( $request );
		if ( ! self::valid_checkout_nonce( $request ) ) {
			return new \WP_Error( 'rh_nonce', __( 'Session expired. Please refresh and try again.', 'rentbyhosting' ), array( 'status' => 403 ) );
		}

		$code = sanitize_text_field( $params['code'] ?? '' );
		$row  = Store::get_by_code( $code );
		if ( ! $row || 'pending' !== $row['status'] ) {
			return new \WP_Error( 'rh_pay', __( 'This reservation cannot be paid.', 'rentbyhosting' ), array( 'status' => 400 ) );
		}
		if ( BookingEngine::in_payment_review( $row ) ) {
			return BookingEngine::payment_review_error();
		}
		if ( Venmo::is_reported( $row ) ) {
			return Venmo::reported_error();
		}

		$row = Stripe::apply_fee( $row );
		return rest_ensure_response(
			array(
				'reservation'        => $row,
				'quote'              => PayPal::quote_from_reservation( $row ),
				'stripe_fee_percent' => Stripe::fee_percent(),
			)
		);
	}

	/**
	 * Apply the PayPal transaction fee before the guest continues to PayPal.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function paypal_fee( \WP_REST_Request $request ) {
		$params = self::payload( $request );
		if ( ! self::valid_checkout_nonce( $request ) ) {
			return new \WP_Error( 'rh_nonce', __( 'Session expired. Please refresh and try again.', 'rentbyhosting' ), array( 'status' => 403 ) );
		}

		$code = sanitize_text_field( $params['code'] ?? '' );
		$row  = Store::get_by_code( $code );
		if ( ! $row || 'pending' !== $row['status'] ) {
			return new \WP_Error( 'rh_pay', __( 'This reservation cannot be paid.', 'rentbyhosting' ), array( 'status' => 400 ) );
		}
		if ( BookingEngine::in_payment_review( $row ) ) {
			return BookingEngine::payment_review_error();
		}
		if ( Venmo::is_reported( $row ) ) {
			return Venmo::reported_error();
		}

		$row = PayPal::apply_fee( $row );
		return rest_ensure_response(
			array(
				'reservation'         => $row,
				'quote'               => PayPal::quote_from_reservation( $row ),
				'paypal_fee_percent'  => PayPal::fee_percent(),
				'paypal_id'           => (string) Settings::get( 'paypal_email', '' ),
			)
		);
	}

	/**
	 * Apply the Venmo transaction fee before the guest continues to Venmo.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function venmo_fee( \WP_REST_Request $request ) {
		$params = self::payload( $request );
		if ( ! self::valid_checkout_nonce( $request ) ) {
			return new \WP_Error( 'rh_nonce', __( 'Session expired. Please refresh and try again.', 'rentbyhosting' ), array( 'status' => 403 ) );
		}

		$code = sanitize_text_field( $params['code'] ?? '' );
		$row  = Store::get_by_code( $code );
		if ( ! $row || 'pending' !== $row['status'] ) {
			return new \WP_Error( 'rh_pay', __( 'This reservation cannot be paid.', 'rentbyhosting' ), array( 'status' => 400 ) );
		}
		if ( BookingEngine::in_payment_review( $row ) ) {
			return BookingEngine::payment_review_error();
		}
		if ( Venmo::is_reported( $row ) ) {
			return Venmo::reported_error();
		}

		if ( ! Venmo::is_available( $row ) ) {
			return Venmo::unavailable_error();
		}

		$row = Venmo::apply_fee( $row );
		return rest_ensure_response(
			array(
				'reservation'        => $row,
				'quote'              => PayPal::quote_from_reservation( $row ),
				'venmo_fee_percent'  => Venmo::fee_percent(),
				'venmo_id'           => Venmo::identity(),
			)
		);
	}

	/**
	 * Restore checkout for a pending reservation owned by the logged-in guest.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function resume( \WP_REST_Request $request ) {
		$params = self::payload( $request );
		if ( ! self::valid_checkout_nonce( $request ) ) {
			return new \WP_Error( 'rh_nonce', __( 'Session expired. Please refresh and try again.', 'rentbyhosting' ), array( 'status' => 403 ) );
		}
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'rh_login', __( 'Log in to continue payment.', 'rentbyhosting' ), array( 'status' => 401 ) );
		}

		$code = sanitize_text_field( $params['code'] ?? '' );
		$row  = $code ? Store::get_by_code( $code ) : null;
		if ( ! $row || ! \RentByHosting\Booking\Cancellation::guest_owns( $row, wp_get_current_user() ) ) {
			return new \WP_Error( 'rh_pay', __( 'This reservation cannot be paid.', 'rentbyhosting' ), array( 'status' => 403 ) );
		}

		$result = BookingEngine::resume_pending( $row );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'reservation' => Venmo::with_availability( $result ),
				'quote'       => PayPal::quote_from_reservation( $result ),
			)
		);
	}

	/**
	 * Start a payment session.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function pay( \WP_REST_Request $request ) {
		$params = self::payload( $request );
		if ( ! self::valid_checkout_nonce( $request ) ) {
			return new \WP_Error( 'rh_nonce', __( 'Session expired. Please refresh and try again.', 'rentbyhosting' ), array( 'status' => 403 ) );
		}

		$code = sanitize_text_field( $params['code'] ?? '' );
		$row  = Store::get_by_code( $code );
		if ( ! $row || 'pending' !== $row['status'] ) {
			return new \WP_Error( 'rh_pay', __( 'This reservation cannot be paid.', 'rentbyhosting' ), array( 'status' => 400 ) );
		}
		if ( BookingEngine::in_payment_review( $row ) ) {
			return BookingEngine::payment_review_error();
		}
		if ( Venmo::is_reported( $row ) ) {
			return Venmo::reported_error();
		}

		$id       = (int) $row['id'];
		$method   = sanitize_key( $params['payment_method'] ?? '' );
		$previous = (string) ( $row['gateway'] ?? '' );
		$result   = null;

		if ( 'venmo' === $method && ! Venmo::is_available( $row ) ) {
			return Venmo::unavailable_error();
		}

		$row = BookingEngine::resume_pending( $row );
		if ( is_wp_error( $row ) ) {
			if ( 'venmo' !== $previous ) {
				BookingEngine::discard_unpaid( $id );
			}
			return $row;
		}

		if ( 'stripe' === $method ) {
			$row    = Stripe::apply_fee( $row );
			$result = Stripe::create_session( $row );
		} elseif ( 'paypal' === $method ) {
			$row    = PayPal::apply_fee( $row );
			$result = PayPal::create_order( $row );
		} elseif ( 'zelle' === $method ) {
			$row    = Venmo::remove_fee( Stripe::remove_fee( PayPal::remove_fee( $row ) ) );
			$result = Zelle::instructions( $row );
		} elseif ( 'venmo' === $method ) {
			$row    = Venmo::apply_fee( $row );
			$result = Venmo::create_order( $row );
		} else {
			$result = new \WP_Error( 'rh_gateway', __( 'Unsupported payment method.', 'rentbyhosting' ), array( 'status' => 400 ) );
		}

		if ( is_wp_error( $result ) ) {
			if ( 'venmo' !== $previous ) {
				BookingEngine::discard_unpaid( $id );
			}
			return $result;
		}

		if ( in_array( $method, array( 'stripe', 'paypal' ), true ) && in_array( $previous, array( 'zelle', 'venmo' ), true ) ) {
			BookingEngine::time_hold( $id );
		}
		if ( 'venmo' === $previous && 'venmo' !== $method ) {
			Venmo::clear_deadline( $id );
		}

		$result['quote']       = PayPal::quote_from_reservation( $row );
		$result['reservation'] = $row;

		return rest_ensure_response( $result );
	}

	/**
	 * Delete an unpaid pending reservation after Back or Cancel, or cancel it when the guest left a payment site.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function discard( \WP_REST_Request $request ) {
		$params = self::payload( $request );
		if ( ! self::valid_checkout_nonce( $request ) ) {
			return new \WP_Error( 'rh_nonce', __( 'Session expired. Please refresh and try again.', 'rentbyhosting' ), array( 'status' => 403 ) );
		}

		$code = sanitize_text_field( $params['code'] ?? '' );
		$row  = $code ? Store::get_by_code( $code ) : null;
		if ( ! $row ) {
			return rest_ensure_response( array( 'deleted' => true ) );
		}

		$payment = ! empty( $params['payment_cancelled'] );
		if ( Venmo::is_waiting( $row ) ) {
			// The guest may already have paid in Venmo. Only the Venmo page can cancel this reservation.
			$result = new \WP_Error( 'rh_keep', __( 'This reservation cannot be cancelled.', 'rentbyhosting' ) );
		} else {
			$result = $payment ? BookingEngine::cancel_unpaid( (int) $row['id'] ) : BookingEngine::discard_unpaid( (int) $row['id'] );
		}
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 400 ) );
			return $result;
		}

		return rest_ensure_response( $payment ? array( 'cancelled' => true ) : array( 'deleted' => true ) );
	}

	/**
	 * Public confirmation lookup.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function reservation( \WP_REST_Request $request ) {
		$code = sanitize_text_field( $request['code'] );
		$row  = Store::get_by_code( $code );
		if ( ! $row ) {
			return new \WP_Error( 'rh_missing', __( 'Reservation not found.', 'rentbyhosting' ), array( 'status' => 404 ) );
		}
		$row = Venmo::expire_if_overdue( $row );
		return rest_ensure_response(
			array(
				'code'               => $row['code'],
				'status'             => $row['status'],
				'accommodation'      => $row['accommodation_title'],
				'check_in'           => $row['check_in'],
				'check_out'          => $row['check_out'],
				'nights'             => (int) $row['nights'],
				'adults'             => (int) $row['adults'],
				'children'           => (int) $row['children'],
				'guest_name'         => $row['guest_name'],
				'subtotal'           => (float) $row['subtotal'],
				'coupon_code'         => (string) ( $row['coupon_code'] ?? '' ),
				'coupon_discount'     => (float) ( $row['coupon_discount'] ?? 0 ),
				'promotion_percent'   => (float) ( $row['promotion_percent'] ?? 0 ),
				'promotion_discount'  => (float) ( $row['promotion_discount'] ?? 0 ),
				'fees_total'         => (float) $row['fees_total'],
				'fees'               => PayPal::quote_from_reservation( $row )['fees'],
				'taxes'              => $row['taxes'] ?? array(),
				'tax_total'          => (float) $row['tax_total'],
				'grand_total'        => (float) $row['grand_total'],
				'amount_due'         => (float) $row['amount_due'],
				'amount_paid'        => (float) $row['amount_paid'],
				'currency'           => $row['currency'],
				'gateway'            => (string) ( $row['gateway'] ?? '' ),
				'venmo_reported'     => Venmo::is_reported( $row ),
				'venmo_expired'      => Venmo::is_expired( $row ),
			)
		);
	}

	/**
	 * Admin ledger dump for a unit/date window.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function ledger( \WP_REST_Request $request ) {
		$unit = (int) $request->get_param( 'unit_id' );
		$from = sanitize_text_field( (string) $request->get_param( 'from' ) );
		$to   = sanitize_text_field( (string) $request->get_param( 'to' ) );
		$map  = \RentByHosting\Availability\Ledger::range_map( $unit, $from, $to );
		return rest_ensure_response( array( 'days' => $map ) );
	}

	/**
	 * Admin-only permission.
	 *
	 * @return bool
	 */
	public static function admin_permission(): bool {
		return current_user_can( 'manage_options' );
	}
}
