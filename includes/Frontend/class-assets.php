<?php
/**
 * Front-end asset loader.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Frontend;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Settings;

/**
 * Class Assets
 */
class Assets {

	/**
	 * Register hooks.
	 */
	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_menu' ) );
	}

	/**
	 * Keep the public menu script available on every front-end page.
	 */
	public static function enqueue_menu(): void {
		if ( is_admin() ) {
			return;
		}
		wp_enqueue_style( 'rh-menu', RENTBYHOSTING_URL . 'assets/css/frontend-menu.css', array(), RENTBYHOSTING_VERSION );
		wp_enqueue_script( 'rh-menu', RENTBYHOSTING_URL . 'assets/js/frontend-menu.js', array(), RENTBYHOSTING_VERSION, true );
		wp_localize_script(
			'rh-menu',
			'rhMenu',
			array(
				'messagesUrl'   => esc_url_raw( NavMenu::messages_url() ),
				'messagesLabel' => __( 'Messages', 'rentbyhosting' ),
				'loggedIn'      => is_user_logged_in(),
				'unreadRest'    => esc_url_raw( rest_url( 'rentbyhosting/v1/messages-unread' ) ),
				'nonce'         => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	/**
	 * Enqueue when a block/shortcode is present or on plugin templates.
	 */
	public static function maybe_enqueue(): void {
		if ( is_admin() ) {
			return;
		}
		$load = is_singular( 'rh_condo_unit' ) || get_query_var( 'rh_confirmation' ) || Templates::is_confirmation_request() || \RentByHosting\Payments\Venmo::is_handoff_request() || PendingBanner::should_show() || Messages::is_messages_page();
		if ( ! $load && is_singular() ) {
			$post = get_post();
			if ( $post && (
				has_shortcode( $post->post_content, 'rbh_search' )
				|| has_shortcode( $post->post_content, 'rbh_account' )
				|| has_shortcode( $post->post_content, 'rbh_reviews' )
				|| has_shortcode( $post->post_content, 'rbh_comments' )
				|| has_shortcode( $post->post_content, 'rbh_posts' )
				|| has_shortcode( $post->post_content, 'rbh_postshow' )
				|| has_shortcode( $post->post_content, 'rbh_2units' )
				|| has_shortcode( $post->post_content, 'rbh_text_image' )
				|| has_shortcode( $post->post_content, 'rbh_image_text' )
				|| has_shortcode( $post->post_content, 'rbh_contact' )
				|| has_shortcode( $post->post_content, 'rbh_messages' )
				|| has_shortcode( $post->post_content, 'rbh_promotion' )
				|| has_block( 'rentbyhosting/search-wizard', $post )
				|| has_block( 'rentbyhosting/confirmation', $post )
				|| has_block( 'rentbyhosting/text-image', $post )
				|| has_block( 'rentbyhosting/image-text', $post )
				|| has_block( 'rentohost/search-wizard', $post )
				|| has_block( 'rentohost/confirmation', $post )
			) ) {
				$load = true;
			}
		}
		if ( $load ) {
			self::enqueue();
		}
	}

	/**
	 * Enqueue CSS/JS.
	 */
	public static function enqueue(): void {
		wp_enqueue_style( 'rh-frontend', RENTBYHOSTING_URL . 'assets/css/frontend.css', array(), RENTBYHOSTING_VERSION );
		wp_enqueue_script( 'rh-number-steppers', RENTBYHOSTING_URL . 'assets/js/number-steppers.js', array(), RENTBYHOSTING_VERSION, true );
		wp_enqueue_script( 'rh-frontend', RENTBYHOSTING_URL . 'assets/js/frontend-search.js', array( 'rh-number-steppers' ), RENTBYHOSTING_VERSION, true );
		if ( Messages::is_messages_page() || ( is_singular() && get_post() && has_shortcode( (string) get_post()->post_content, 'rbh_messages' ) ) ) {
			wp_enqueue_script( 'rh-messages', RENTBYHOSTING_URL . 'assets/js/frontend-messages.js', array(), RENTBYHOSTING_VERSION, true );
		}
		wp_localize_script(
			'rh-frontend',
			'rhApp',
			array(
				'rest'      => esc_url_raw( rest_url( 'rentbyhosting/v1/' ) ),
				'nonce'     => wp_create_nonce( 'rh_checkout' ),
				'restNonce' => wp_create_nonce( 'wp_rest' ),
				'symbol'   => Settings::get( 'currency_symbol', '$' ),
				'position' => Settings::get( 'currency_position', 'before' ),
				'stripe'   => (bool) Settings::get( 'stripe_enabled' ),
				'paypal'   => (bool) Settings::get( 'paypal_enabled' ),
				'paypalFeePercent' => (float) Settings::get( 'paypal_fee_percent', 3 ),
				'stripeFeePercent' => (float) Settings::get( 'stripe_fee_percent', 3 ),
				'venmoFeePercent'  => (float) Settings::get( 'venmo_fee_percent', 3 ),
				'zelle'    => (string) Settings::get( 'zelle_identity', '' ),
				'paypalId' => (string) Settings::get( 'paypal_email', '' ),
				'venmo'    => \RentByHosting\Payments\Venmo::identity(),
				'policy'   => Settings::get( 'payment_policy', 'full' ),
				'guest'    => self::current_guest(),
				'i18n'     => array(
					'searching'   => __( 'Searching availability…', 'rentbyhosting' ),
					'none'        => __( 'No condo units available for those dates and occupancy.', 'rentbyhosting' ),
					'error'       => __( 'Something went wrong. Please try again.', 'rentbyhosting' ),
					'select'      => __( 'Book Now', 'rentbyhosting' ),
					'from'        => __( 'From', 'rentbyhosting' ),
					'night'       => __( 'night', 'rentbyhosting' ),
					'nights'      => __( 'nights', 'rentbyhosting' ),
					'units'       => __( 'available', 'rentbyhosting' ),
					'continue'    => __( 'Continue', 'rentbyhosting' ),
					'back'        => __( 'Back', 'rentbyhosting' ),
					'pay'         => __( 'Pay now', 'rentbyhosting' ),
					'payNow'      => __( 'Pay Now', 'rentbyhosting' ),
					'payStripe'   => __( 'Pay Now (Stripe)', 'rentbyhosting' ),
					'payPaypal'   => __( 'Pay Now (PayPal)', 'rentbyhosting' ),
					'payZelle'    => __( 'Pay Now (Zelle)', 'rentbyhosting' ),
					'payVenmo'    => __( 'Pay Now (Venmo)', 'rentbyhosting' ),
					'paypalFee'   => __( 'A %s% PayPal transaction fee will be added to your total balance.', 'rentbyhosting' ),
					'stripeFee'   => __( 'A %s% Stripe transaction fee will be added to your total balance.', 'rentbyhosting' ),
					'venmoFee'    => __( 'A %s% Venmo transaction fee will be added to your total balance.', 'rentbyhosting' ),
					'payPaypalId' => __( 'Make payment to %s.', 'rentbyhosting' ),
					'payVenmoId'  => __( 'Make payment to %s.', 'rentbyhosting' ),
					'continuePaypal' => __( 'Continue', 'rentbyhosting' ),
					'cancelPaypal' => __( 'Cancel', 'rentbyhosting' ),
					'zelleMissing'=> __( 'Zelle identity has not been set.', 'rentbyhosting' ),
					'zellePay'    => __( 'Pay %1$s with Zelle to %2$s. Include reservation code %3$s in the memo. This reservation stays pending until the payment is confirmed.', 'rentbyhosting' ),
					'zelleBank'   => __( 'Zelle is offered from your bank or financial institution.', 'rentbyhosting' ),
					'confirm'     => __( 'Confirm reservation', 'rentbyhosting' ),
					'payWaiting'  => __( 'We are waiting for your payment to be confirmed. This page will update automatically.', 'rentbyhosting' ),
					'payDelayed'  => __( 'Your payment has not been confirmed yet. If you paid, please do not pay again. We will email you once your reservation is confirmed.', 'rentbyhosting' ),
					'payReview'   => __( 'We received your payment and are reviewing this reservation. Please do not pay again. We will contact you shortly.', 'rentbyhosting' ),
					'venmoKept'   => __( 'This reservation is still pending. Open the Venmo payment page to finish paying or to cancel it.', 'rentbyhosting' ),
					'venmoReturn' => __( 'Go to Venmo payment', 'rentbyhosting' ),
					'venmoPending' => __( 'Your reservation is pending while we verify your Venmo payment. We will email you once it is confirmed.', 'rentbyhosting' ),
					'venmoUnreported' => __( 'Your reservation is pending. Use the link in your Venmo payment email to report your payment before the deadline.', 'rentbyhosting' ),
					'reopened'    => __( 'We are reviewing this reservation. Please contact us with any questions about payment.', 'rentbyhosting' ),
					'venmoExpired' => __( 'The Venmo payment deadline passed, so this reservation expired. If you already paid, contact us with your reservation code.', 'rentbyhosting' ),
					'reservationId' => __( 'Reservation ID', 'rentbyhosting' ),
					'arrival'     => __( 'Pay on arrival', 'rentbyhosting' ),
					'adults'      => __( 'Adults', 'rentbyhosting' ),
					'children'    => __( 'Children', 'rentbyhosting' ),
					'maxAdults'   => __( 'This condo allows up to %d adults.', 'rentbyhosting' ),
					'maxChildren' => __( 'This condo allows up to %d children.', 'rentbyhosting' ),
					'maxGuests'   => __( 'This condo allows up to %d guests.', 'rentbyhosting' ),
					'maxNights'   => __( 'This stay cannot exceed %d night(s).', 'rentbyhosting' ),
					'maxDate'     => __( 'Reservations cannot extend beyond %s.', 'rentbyhosting' ),
					'minNights'   => __( 'This stay requires at least %d night(s).', 'rentbyhosting' ),
					'prev'        => __( 'Previous month', 'rentbyhosting' ),
					'next'        => __( 'Next month', 'rentbyhosting' ),
					'today'       => __( 'Today', 'rentbyhosting' ),
					'available'   => __( 'Available', 'rentbyhosting' ),
					'reserved'    => __( 'Reserved or blocked', 'rentbyhosting' ),
					'gapDay'      => __( 'Gap day', 'rentbyhosting' ),
					'calHelp'     => __( 'Click a check-in date and a check-out date on the calendar.', 'rentbyhosting' ),
					'calReserved' => __( 'Those dates include a reserved or blocked night.', 'rentbyhosting' ),
					'calGapDay'   => __( 'Those dates include a gap day that cannot be reserved.', 'rentbyhosting' ),
					'weekdays'    => array(
						__( 'Sun', 'rentbyhosting' ),
						__( 'Mon', 'rentbyhosting' ),
						__( 'Tue', 'rentbyhosting' ),
						__( 'Wed', 'rentbyhosting' ),
						__( 'Thu', 'rentbyhosting' ),
						__( 'Fri', 'rentbyhosting' ),
						__( 'Sat', 'rentbyhosting' ),
					),
					'subtotal'    => __( 'Stay subtotal', 'rentbyhosting' ),
					'coupon'      => __( 'Coupon', 'rentbyhosting' ),
					'promotion'   => __( 'Special Promotion', 'rentbyhosting' ),
					'couponCode'  => __( 'Coupon code', 'rentbyhosting' ),
					'applyCoupon' => __( 'Apply', 'rentbyhosting' ),
					'fees'        => __( 'Fees', 'rentbyhosting' ),
					'feeMandatory' => __( 'Mandatory', 'rentbyhosting' ),
					'feeOptional' => __( 'Optional add-on', 'rentbyhosting' ),
					'feeFixed'    => __( 'Fixed per stay', 'rentbyhosting' ),
					'feePerNight' => __( 'Per night', 'rentbyhosting' ),
					'feePerPerson' => __( 'Per person', 'rentbyhosting' ),
					'feePerNightPerson' => __( 'Per person / night', 'rentbyhosting' ),
					'feePercentPerStay' => __( 'Percent per stay', 'rentbyhosting' ),
					'coverage'    => __( 'Coverage', 'rentbyhosting' ),
					'tax'         => __( 'Tax', 'rentbyhosting' ),
					'taxBase'     => __( 'Base tax', 'rentbyhosting' ),
					'taxState'    => __( 'State tax', 'rentbyhosting' ),
					'taxCounty'   => __( 'County tax', 'rentbyhosting' ),
					'taxCity'     => __( 'City tax', 'rentbyhosting' ),
					'taxProperty' => __( 'Property tax', 'rentbyhosting' ),
					'taxLodging'  => __( 'Lodging tax', 'rentbyhosting' ),
					'total'       => __( 'Total', 'rentbyhosting' ),
					'due'         => __( 'Due now', 'rentbyhosting' ),
					'firstName'   => __( 'First name', 'rentbyhosting' ),
					'lastName'    => __( 'Last name', 'rentbyhosting' ),
					'email'       => __( 'Email', 'rentbyhosting' ),
					'phone'       => __( 'Phone', 'rentbyhosting' ),
					'notes'       => __( 'Notes', 'rentbyhosting' ),
				),
			)
		);
	}

	/**
	 * Logged-in WordPress user details for checkout.
	 *
	 * @return array{id:int,name:string,email:string,phone:string}|null
	 */
	private static function current_guest(): ?array {
		return Accounts::current_profile();
	}
}
