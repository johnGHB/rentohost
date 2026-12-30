<?php
/**
 * Homepage pending-reservation link for a logged-in guest.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Class PendingBanner
 */
class PendingBanner {

	/**
	 * Register homepage banner hooks.
	 */
	public static function register(): void {
		add_action( 'wp_body_open', array( __CLASS__, 'render' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render_fallback' ), 5 );
	}

	/**
	 * Whether the homepage banner should appear.
	 */
	public static function should_show(): bool {
		return is_front_page() && null !== Accounts::latest_pending_for_current_user();
	}

	/**
	 * Print the banner at the start of the body.
	 */
	public static function render(): void {
		self::print_banner();
	}

	/**
	 * Print the banner in the footer when the theme skipped wp_body_open.
	 */
	public static function render_fallback(): void {
		if ( did_action( 'wp_body_open' ) ) {
			return;
		}
		self::print_banner();
	}

	/**
	 * Output the pending reservation link once.
	 */
	private static function print_banner(): void {
		static $printed = false;
		if ( $printed || ! self::should_show() ) {
			return;
		}

		$pending = Accounts::latest_pending_for_current_user();
		if ( ! $pending || empty( $pending['code'] ) ) {
			return;
		}

		$printed = true;
		$url     = Accounts::page_url();
		if ( ! \RentByHosting\Booking\Engine::in_payment_review( $pending ) && ! \RentByHosting\Payments\Venmo::is_reported( $pending ) ) {
			$url = add_query_arg( 'rh_pay', (string) $pending['code'], $url );
		}
		?>
		<p id="rh-pending-home" class="rh-pending-home" hidden>
			<a class="rh-pending-home-link" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Pending Reservation', 'rentbyhosting' ); ?></a>
		</p>
		<?php
	}
}
