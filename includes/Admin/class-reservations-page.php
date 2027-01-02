<?php
/**
 * Reservations admin list and detail.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Admin;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Booking\Cancellation;
use RentByHosting\Booking\Engine;
use RentByHosting\Booking\Store;
use RentByHosting\Notifications\Mailer;
use RentByHosting\Payments\Venmo;
use RentByHosting\PostTypes\CondoUnit;
use RentByHosting\Settings;

/**
 * Class ReservationsPage
 */
class ReservationsPage {

	/**
	 * Handle status actions.
	 */
	public static function handle(): void {
		$page = isset( $_REQUEST['page'] ) ? sanitize_key( wp_unslash( $_REQUEST['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $page, array( 'rentbyhosting-reservations', 'rentbyhosting-add-reservation' ), true ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$bulk = isset( $_POST['rh_bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['rh_bulk_action'] ) ) : '';
		if ( '' !== $bulk && 'rentbyhosting-reservations' === $page ) {
			self::handle_bulk( $bulk );
			return;
		}

		$action = isset( $_REQUEST['rh_action'] ) ? sanitize_key( wp_unslash( $_REQUEST['rh_action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'create' === $action ) {
			self::handle_create();
			return;
		}
		if ( 'rentbyhosting-add-reservation' === $page ) {
			return;
		}

		$id = isset( $_REQUEST['id'] ) ? (int) $_REQUEST['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $action || $id <= 0 ) {
			return;
		}

		check_admin_referer( 'rh_reservation_action' );
		$confirm_error = '';
		if ( 'confirm' === $action ) {
			$confirmed = Engine::confirm( $id, 'manual', 'admin' );
			if ( is_wp_error( $confirmed ) ) {
				$confirm_error = (string) $confirmed->get_error_code();
			}
		}
		$reopen_result = '';
		if ( 'reopen' === $action ) {
			$reopened      = Engine::reopen( $id );
			$reopen_result = is_wp_error( $reopened ) ? sanitize_key( $reopened->get_error_code() ) : 'done';
		}
		if ( 'cancel' === $action ) {
			$percent = isset( $_REQUEST['cancel_percent'] ) ? Cancellation::clamp_percent( wp_unslash( $_REQUEST['cancel_percent'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			Engine::cancel( $id, 'admin', $percent, 'admin' );
		}
		if ( 'override_cancel' === $action ) {
			$percent = Cancellation::clamp_percent( wp_unslash( $_REQUEST['cancel_percent'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			Engine::override_cancellation( $id, $percent );
		}
		if ( 'delete' === $action ) {
			Engine::delete( $id );
			wp_safe_redirect( admin_url( 'admin.php?page=rentbyhosting-reservations' ) );
			exit;
		}
		$redirect = admin_url( 'admin.php?page=rentbyhosting-reservations&id=' . $id );
		if ( '' !== $reopen_result ) {
			$redirect = add_query_arg( 'rh_reopen', $reopen_result, $redirect );
		}
		if ( '' !== $confirm_error ) {
			$redirect = add_query_arg( 'rh_confirm_error', $confirm_error, $redirect );
		}
		if ( 'resend_admin' === $action ) {
			$row  = Store::get( $id );
			$sent = $row ? Mailer::resend_admin( $row ) : false;
			$redirect = add_query_arg( $sent ? 'admin_mail' : 'admin_mail_failed', '1', $redirect );
		}
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Confirm, cancel, or delete the checked reservations.
	 *
	 * @param string $bulk Bulk action.
	 */
	private static function handle_bulk( string $bulk ): void {
		check_admin_referer( 'rh_reservation_bulk' );
		if ( 'create' === $bulk ) {
			wp_safe_redirect( add_query_arg( 'create', '1', self::list_url() ) );
			exit;
		}
		if ( ! in_array( $bulk, array( 'confirm', 'cancel', 'delete', 'refund' ), true ) ) {
			wp_safe_redirect( self::list_url() );
			exit;
		}

		$ids = isset( $_POST['reservation_ids'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['reservation_ids'] ) ) : array();
		$ids = array_values( array_filter( $ids ) );
		if ( 'refund' === $bulk ) {
			self::handle_refund( $ids );
			return;
		}
		$failed = 0;
		foreach ( $ids as $id ) {
			if ( 'confirm' === $bulk && is_wp_error( Engine::confirm( $id, 'manual', 'admin' ) ) ) {
				++$failed;
			}
			if ( 'cancel' === $bulk ) {
				Engine::cancel( $id, 'admin', null, 'admin' );
			}
			if ( 'delete' === $bulk ) {
				Engine::delete( $id );
			}
		}

		wp_safe_redirect( $failed ? add_query_arg( 'rh_confirm_failed', (string) $failed, self::list_url() ) : self::list_url() );
		exit;
	}

	/**
	 * Record a refund on each selected reservation and email the guest and admins.
	 *
	 * @param int[] $ids Reservation IDs.
	 */
	private static function handle_refund( array $ids ): void {
		$amount = isset( $_POST['refund_amount'] ) ? (float) wp_unslash( $_POST['refund_amount'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$note   = isset( $_POST['refund_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['refund_description'] ) ) : '';
		if ( empty( $ids ) || $amount <= 0 || '' === $note ) {
			wp_safe_redirect( add_query_arg( 'rh_refund_error', '1', self::list_url() ) );
			exit;
		}

		$saved = 0;
		foreach ( $ids as $id ) {
			$result = Engine::refund( $id, $amount, $note );
			if ( ! is_wp_error( $result ) ) {
				++$saved;
			}
		}

		$redirect = $saved
			? add_query_arg( 'rh_refunded', (string) $saved, self::list_url() )
			: add_query_arg( 'rh_refund_error', '1', self::list_url() );
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Reservations list URL, keeping the current filter.
	 *
	 * @return string
	 */
	private static function list_url(): string {
		$args = array( 'page' => 'rentbyhosting-reservations' );
		$status = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged  = isset( $_REQUEST['paged'] ) ? max( 1, (int) $_REQUEST['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $status ) {
			$args['status'] = $status;
		}
		if ( '' !== $search ) {
			$args['s'] = $search;
		}
		if ( $paged > 1 ) {
			$args['paged'] = $paged;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Send the admin to the selected unit Check Availability screen.
	 */
	private static function handle_create(): void {
		check_admin_referer( 'rh_reservation_create' );
		$unit_id = isset( $_REQUEST['unit_id'] ) ? (int) $_REQUEST['unit_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$url     = self::unit_availability_url( $unit_id );
		if ( '' === $url ) {
			$page = isset( $_REQUEST['page'] ) ? sanitize_key( wp_unslash( $_REQUEST['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$fallback = 'rentbyhosting-add-reservation' === $page
				? admin_url( 'admin.php?page=rentbyhosting-add-reservation' )
				: add_query_arg( 'create', '1', self::list_url() );
			wp_safe_redirect( $fallback );
			exit;
		}
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Public Check Availability URL for a published condo unit.
	 *
	 * @param int $unit_id Condo unit ID.
	 * @return string
	 */
	private static function unit_availability_url( int $unit_id ): string {
		$post = get_post( $unit_id );
		if ( ! $post || CondoUnit::SLUG !== $post->post_type || 'publish' !== $post->post_status ) {
			return '';
		}
		$url = get_permalink( $unit_id );
		return $url ? (string) $url : '';
	}

	/**
	 * Published condo units for the Create action.
	 *
	 * @return \WP_Post[]
	 */
	private static function create_units(): array {
		return CondoUnit::query_published();
	}

	/**
	 * Render the Add Reservations screen with the same unit picker as Create.
	 */
	public static function render_add(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap rh-admin">
			<h1><?php esc_html_e( 'Add Reservations', 'rentbyhosting' ); ?></h1>
			<?php self::render_create_picker( 'rentbyhosting-add-reservation' ); ?>
		</div>
		<?php
	}

	/**
	 * Render list or detail.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $id ) {
			self::detail( $id );
			return;
		}
		$page   = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status = sanitize_key( wp_unslash( $_GET['status'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$create = ! empty( $_GET['create'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$refunded = isset( $_GET['rh_refunded'] ) ? (int) $_GET['rh_refunded'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$refund_error = ! empty( $_GET['rh_refund_error'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$confirm_failed = isset( $_GET['rh_confirm_failed'] ) ? (int) $_GET['rh_confirm_failed'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$data   = Store::query(
			array(
				'page'     => $page,
				'per_page' => 20,
				'status'   => $status,
				'search'   => $search,
			)
		);
		?>
		<div class="wrap rh-admin">
			<h1><?php esc_html_e( 'Reservations', 'rentbyhosting' ); ?></h1>
			<?php if ( $refunded > 0 ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( sprintf( /* translators: %d: reservation count */ _n( 'Refund recorded for %d reservation.', 'Refund recorded for %d reservations.', $refunded, 'rentbyhosting' ), $refunded ) ); ?></p></div>
			<?php endif; ?>
			<?php if ( $refund_error ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Select at least one reservation and enter a refund amount and description.', 'rentbyhosting' ); ?></p></div>
			<?php endif; ?>
			<?php if ( $confirm_failed > 0 ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php echo esc_html( sprintf( /* translators: %d: reservation count */ _n( '%d reservation could not be confirmed because it is cancelled or its dates are no longer available.', '%d reservations could not be confirmed because they are cancelled or their dates are no longer available.', $confirm_failed, 'rentbyhosting' ), $confirm_failed ) ); ?></p></div>
			<?php endif; ?>
			<div class="rh-reservations-toolbar">
				<form method="get" class="rh-inline">
					<input type="hidden" name="page" value="rentbyhosting-reservations" />
					<select name="status">
						<option value=""><?php esc_html_e( 'All statuses', 'rentbyhosting' ); ?></option>
						<?php foreach ( array( 'pending', 'confirmed', 'cancelled', 'expired' ) as $st ) : ?>
							<option value="<?php echo esc_attr( $st ); ?>" <?php selected( $status, $st ); ?>><?php echo esc_html( ucfirst( $st ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Code, guest, email, condo unit, status', 'rentbyhosting' ); ?>" />
					<?php submit_button( __( 'Filter', 'rentbyhosting' ), 'secondary', '', false ); ?>
				</form>
				<form method="post" class="rh-inline" id="rh-reservations-bulk">
					<?php wp_nonce_field( 'rh_reservation_bulk' ); ?>
					<input type="hidden" name="page" value="rentbyhosting-reservations" />
					<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>" />
					<input type="hidden" name="s" value="<?php echo esc_attr( $search ); ?>" />
					<input type="hidden" name="paged" value="<?php echo esc_attr( (string) $page ); ?>" />
					<input type="hidden" name="refund_amount" id="rh-refund-amount-value" value="" />
					<input type="hidden" name="refund_description" id="rh-refund-description-value" value="" />
					<label class="screen-reader-text" for="rh-reservations-bulk-action"><?php esc_html_e( 'Actions', 'rentbyhosting' ); ?></label>
					<select name="rh_bulk_action" id="rh-reservations-bulk-action">
						<option value=""><?php esc_html_e( 'Actions', 'rentbyhosting' ); ?></option>
						<option value="create"><?php esc_html_e( 'Create', 'rentbyhosting' ); ?></option>
						<option value="confirm"><?php esc_html_e( 'Confirm', 'rentbyhosting' ); ?></option>
						<option value="cancel"><?php esc_html_e( 'Cancel', 'rentbyhosting' ); ?></option>
						<option value="delete"><?php esc_html_e( 'Delete', 'rentbyhosting' ); ?></option>
						<option value="refund"><?php esc_html_e( 'Refund', 'rentbyhosting' ); ?></option>
					</select>
					<?php submit_button( __( 'Apply', 'rentbyhosting' ), 'secondary', '', false ); ?>
				</form>
			</div>
			<?php if ( $create ) : ?>
				<?php self::render_create_picker( 'rentbyhosting-reservations' ); ?>
			<?php endif; ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<td class="check-column">
							<input type="checkbox" id="rh-reservations-all" />
						</td>
						<th><?php esc_html_e( 'Code', 'rentbyhosting' ); ?></th>
						<th><?php esc_html_e( 'Guest', 'rentbyhosting' ); ?></th>
						<th><?php esc_html_e( 'Condo unit', 'rentbyhosting' ); ?></th>
						<th><?php esc_html_e( 'Dates', 'rentbyhosting' ); ?></th>
						<th><?php esc_html_e( 'Status', 'rentbyhosting' ); ?></th>
						<th><?php esc_html_e( 'Total', 'rentbyhosting' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $data['items'] ) ) : ?>
						<tr><td colspan="7"><?php esc_html_e( 'No reservations found.', 'rentbyhosting' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $data['items'] as $row ) : ?>
						<tr>
							<th scope="row" class="check-column">
								<input
									type="checkbox"
									name="reservation_ids[]"
									value="<?php echo (int) $row['id']; ?>"
									form="rh-reservations-bulk"
								/>
							</th>
							<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=rentbyhosting-reservations&id=' . (int) $row['id'] ) ); ?>"><?php echo esc_html( $row['code'] ); ?></a></td>
							<td><?php echo esc_html( $row['guest_name'] ); ?><br /><span class="description"><?php echo esc_html( $row['guest_email'] ); ?></span></td>
							<td><?php echo esc_html( $row['accommodation_title'] ); ?></td>
							<td><?php echo esc_html( $row['check_in'] . ' → ' . $row['check_out'] ); ?></td>
							<td><?php echo esc_html( self::status_label( $row ) ); ?></td>
							<td><?php echo esc_html( Settings::format_money( (float) $row['grand_total'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<div class="rh-rate-modal" id="rh-refund-modal" hidden>
				<div class="rh-rate-dialog rh-refund-dialog" role="dialog" aria-modal="true" aria-labelledby="rh-refund-title">
					<h2 id="rh-refund-title"><?php esc_html_e( 'Refund', 'rentbyhosting' ); ?></h2>
					<label>
						<?php esc_html_e( 'Refund amount', 'rentbyhosting' ); ?>
						<input type="number" min="0.01" step="0.01" id="rh-refund-amount" />
					</label>
					<label>
						<?php esc_html_e( 'Description', 'rentbyhosting' ); ?>
						<textarea id="rh-refund-description" rows="3"></textarea>
					</label>
					<p class="rh-rate-error" id="rh-refund-error" hidden></p>
					<div class="rh-rate-actions">
						<button type="button" class="button rh-refund-cancel"><?php esc_html_e( 'Cancel', 'rentbyhosting' ); ?></button>
						<button type="button" class="button button-primary rh-refund-submit"><?php esc_html_e( 'Submit', 'rentbyhosting' ); ?></button>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Unit picker shown after the Create action is applied.
	 *
	 * @param string $page Admin page slug that owns the picker.
	 */
	private static function render_create_picker( string $page = 'rentbyhosting-reservations' ): void {
		$units = self::create_units();
		?>
		<form method="get" class="rh-create-reservation" id="rh-create-reservation">
			<input type="hidden" name="page" value="<?php echo esc_attr( $page ); ?>" />
			<input type="hidden" name="rh_action" value="create" />
			<?php wp_nonce_field( 'rh_reservation_create' ); ?>
			<label for="rh-create-unit"><?php esc_html_e( 'Condo unit', 'rentbyhosting' ); ?></label>
			<?php if ( empty( $units ) ) : ?>
				<p class="description"><?php esc_html_e( 'No condo units found.', 'rentbyhosting' ); ?></p>
			<?php else : ?>
				<select name="unit_id" id="rh-create-unit" required>
					<option value=""><?php esc_html_e( 'Select a condo unit', 'rentbyhosting' ); ?></option>
					<?php foreach ( $units as $unit ) : ?>
						<option value="<?php echo (int) $unit->ID; ?>"><?php echo esc_html( get_the_title( $unit ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php submit_button( __( 'Continue', 'rentbyhosting' ), 'primary', '', false ); ?>
			<?php endif; ?>
			<a class="button" href="<?php echo esc_url( self::list_url() ); ?>"><?php esc_html_e( 'Cancel', 'rentbyhosting' ); ?></a>
			<span class="rh-create-hint" id="rh-create-hint" hidden><?php esc_html_e( 'Press Continue to Create a New Reservation', 'rentbyhosting' ); ?></span>
		</form>
		<?php
	}

	/**
	 * Single reservation.
	 *
	 * @param int $id ID.
	 */
	private static function detail( int $id ): void {
		$row = Store::get( $id );
		if ( ! $row ) {
			echo '<div class="wrap"><p>' . esc_html__( 'Reservation not found.', 'rentbyhosting' ) . '</p></div>';
			return;
		}
		$confirm = wp_nonce_url( admin_url( 'admin.php?page=rentbyhosting-reservations&id=' . $id . '&rh_action=confirm' ), 'rh_reservation_action' );
		$delete  = wp_nonce_url( admin_url( 'admin.php?page=rentbyhosting-reservations&id=' . $id . '&rh_action=delete' ), 'rh_reservation_action' );
		$resend  = wp_nonce_url( admin_url( 'admin.php?page=rentbyhosting-reservations&id=' . $id . '&rh_action=resend_admin' ), 'rh_reservation_action' );
		$quote   = 'cancelled' === $row['status'] ? null : Cancellation::quote( $row );
		$confirm_error = sanitize_key( wp_unslash( $_GET['rh_confirm_error'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$reopen        = wp_nonce_url( admin_url( 'admin.php?page=rentbyhosting-reservations&id=' . $id . '&rh_action=reopen' ), 'rh_reservation_action' );
		$reopen_result = sanitize_key( wp_unslash( $_GET['rh_reopen'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap rh-admin">
			<h1><?php echo esc_html( $row['code'] ); ?></h1>
			<?php if ( '' !== $confirm_error ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( 'rh_cancelled' === $confirm_error ? __( 'A cancelled reservation cannot be confirmed.', 'rentbyhosting' ) : __( 'This reservation could not be confirmed because some of its dates are no longer available.', 'rentbyhosting' ) ); ?></p></div>
			<?php endif; ?>
			<?php if ( Engine::in_payment_review( $row ) ) : ?>
				<div class="notice notice-warning"><p><?php echo esc_html( sprintf( /* translators: %s: amount received */ __( 'A payment of %s was received, but this reservation could not be confirmed automatically. Check the payment and the dates, then mark it confirmed or refund the guest.', 'rentbyhosting' ), Settings::format_money( (float) $row['amount_paid'] ) ) ); ?></p></div>
			<?php endif; ?>
			<?php if ( 'done' === $reopen_result ) : ?>
				<div class="notice notice-success"><p><?php esc_html_e( 'Reservation returned to pending. The recorded payment was cleared and the dates are still held.', 'rentbyhosting' ); ?></p></div>
			<?php elseif ( '' !== $reopen_result ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( 'rh_reopen' === $reopen_result ? __( 'Only manually confirmed reservations can be returned to pending.', 'rentbyhosting' ) : __( 'This reservation could not be returned to pending. Please try again.', 'rentbyhosting' ) ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! empty( $_GET['admin_mail'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success"><p><?php esc_html_e( 'Admin email sent to the Settings admin email.', 'rentbyhosting' ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! empty( $_GET['admin_mail_failed'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'The admin email could not be sent. Check the Settings admin email.', 'rentbyhosting' ); ?></p></div>
			<?php endif; ?>
			<p>
				<a href="<?php echo esc_url( $confirm ); ?>" class="button button-primary"><?php esc_html_e( 'Mark confirmed', 'rentbyhosting' ); ?></a>
				<?php if ( Engine::can_reopen( $row ) ) : ?>
					<a href="<?php echo esc_url( $reopen ); ?>" class="button" onclick="return confirm('<?php echo esc_js( __( 'Return this reservation to pending? The recorded payment will be cleared and the dates will stay held. The guest will not be emailed.', 'rentbyhosting' ) ); ?>');"><?php esc_html_e( 'Return to pending', 'rentbyhosting' ); ?></a>
				<?php endif; ?>
				<a href="<?php echo esc_url( $resend ); ?>" class="button"><?php esc_html_e( 'Resend admin email', 'rentbyhosting' ); ?></a>
				<a href="<?php echo esc_url( $delete ); ?>" class="button button-link-delete" onclick="return confirm('<?php echo esc_js( __( 'Delete this reservation? This cannot be undone.', 'rentbyhosting' ) ); ?>');"><?php esc_html_e( 'Delete reservation', 'rentbyhosting' ); ?></a>
			</p>
			<?php if ( 'cancelled' !== $row['status'] && $quote ) : ?>
				<form method="post" class="rh-inline">
					<?php wp_nonce_field( 'rh_reservation_action' ); ?>
					<input type="hidden" name="page" value="rentbyhosting-reservations" />
					<input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>" />
					<input type="hidden" name="rh_action" value="cancel" />
					<label>
						<?php esc_html_e( 'Return percent', 'rentbyhosting' ); ?>
						<input type="number" step="0.01" min="0" max="100" name="cancel_percent" value="<?php echo esc_attr( (string) $quote['percent'] ); ?>" />
					</label>
					<?php submit_button( __( 'Cancel reservation', 'rentbyhosting' ), 'secondary', '', false ); ?>
					<p class="description">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: policy percent, 2: cancellation base, 3: refund amount */
								! empty( $quote['post_check_in'] )
									? __( 'After check-in, the cancellation amount is the nightly stay total without fees or taxes. Policy return is %1$s%% of %2$s. Refund due from payments received: %3$s. Change the percent to override the policy.', 'rentbyhosting' )
									: __( 'Policy return is %1$s%% of %2$s. Refund due from payments received: %3$s. Change the percent to override the policy.', 'rentbyhosting' ),
								rtrim( rtrim( number_format_i18n( (float) $quote['policy_percent'], 2 ), '0' ), '.' ),
								Settings::format_money( (float) $quote['base'] ),
								Settings::format_money( (float) $quote['refund'] )
							)
						);
						?>
					</p>
				</form>
			<?php endif; ?>
			<?php if ( Engine::is_reopened( $row ) && ! Engine::in_payment_review( $row ) ) : ?>
				<p class="description"><?php esc_html_e( 'An admin returned this reservation to pending. The dates stay held until it is confirmed or cancelled.', 'rentbyhosting' ); ?></p>
			<?php elseif ( 'pending' === $row['status'] && 'zelle' === $row['gateway'] ) : ?>
				<p class="description"><?php esc_html_e( 'This reservation is waiting for a Zelle payment. Mark it confirmed after the payment is received.', 'rentbyhosting' ); ?></p>
			<?php elseif ( Venmo::is_reported( $row ) ) : ?>
				<p class="description"><?php esc_html_e( 'The guest says they sent a Venmo payment. Check your Venmo account and mark this reservation confirmed after the payment is received.', 'rentbyhosting' ); ?></p>
			<?php elseif ( Venmo::is_waiting( $row ) && ! empty( $row['venmo_deadline'] ) ) : ?>
				<p class="description"><?php echo esc_html( sprintf( /* translators: %s: payment deadline */ __( 'This reservation is waiting for a Venmo payment. It expires on %s unless the guest reports sending the payment. Mark it confirmed after the payment is received.', 'rentbyhosting' ), Venmo::format_time( (string) $row['venmo_deadline'] ) ) ); ?></p>
			<?php elseif ( Venmo::is_waiting( $row ) ) : ?>
				<p class="description"><?php esc_html_e( 'This reservation is waiting for a Venmo payment. Mark it confirmed after the payment is received.', 'rentbyhosting' ); ?></p>
			<?php elseif ( Venmo::is_expired( $row ) ) : ?>
				<p class="description"><?php esc_html_e( 'This reservation expired because the guest did not report a Venmo payment before the deadline. If the payment arrived, you can mark it confirmed while the dates are still available.', 'rentbyhosting' ); ?></p>
			<?php endif; ?>
			<table class="form-table">
				<tr><th><?php esc_html_e( 'Status', 'rentbyhosting' ); ?></th><td><?php echo esc_html( self::status_label( $row ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Guest', 'rentbyhosting' ); ?></th><td><?php echo esc_html( $row['guest_name'] . ' · ' . $row['guest_email'] . ' · ' . $row['guest_phone'] ); ?></td></tr>
				<?php if ( ! empty( $row['user_id'] ) ) : ?>
					<tr><th><?php esc_html_e( 'WordPress user', 'rentbyhosting' ); ?></th><td><a href="<?php echo esc_url( get_edit_user_link( (int) $row['user_id'] ) ); ?>"><?php echo esc_html( (string) $row['user_id'] ); ?></a></td></tr>
				<?php endif; ?>
				<tr><th><?php esc_html_e( 'Stay', 'rentbyhosting' ); ?></th><td><?php echo esc_html( $row['check_in'] . ' → ' . $row['check_out'] . ' (' . $row['nights'] . ' nights)' ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Occupancy', 'rentbyhosting' ); ?></th><td><?php echo esc_html( $row['adults'] . ' adults / ' . $row['children'] . ' children' ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Condo unit', 'rentbyhosting' ); ?></th><td><?php echo esc_html( $row['accommodation_title'] ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Notes', 'rentbyhosting' ); ?></th><td><?php echo nl2br( esc_html( (string) $row['guest_notes'] ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Subtotal', 'rentbyhosting' ); ?></th><td><?php echo esc_html( Settings::format_money( (float) $row['subtotal'] ) ); ?></td></tr>
				<?php if ( ! empty( $row['promotion_discount'] ) ) : ?>
					<tr><th><?php echo esc_html( sprintf( /* translators: %s: promotion percent */ __( 'Special Promotion %s%%', 'rentbyhosting' ), rtrim( rtrim( number_format_i18n( (float) ( $row['promotion_percent'] ?? 0 ), 2 ), '0' ), '.' ) ) ); ?></th><td><?php echo esc_html( '-' . Settings::format_money( (float) $row['promotion_discount'] ) ); ?></td></tr>
				<?php endif; ?>
				<?php if ( ! empty( $row['coupon_discount'] ) ) : ?>
					<tr><th><?php echo esc_html( sprintf( /* translators: %s: coupon code */ __( 'Coupon %s', 'rentbyhosting' ), (string) ( $row['coupon_code'] ?? '' ) ) ); ?></th><td><?php echo esc_html( '-' . Settings::format_money( (float) $row['coupon_discount'] ) ); ?></td></tr>
				<?php endif; ?>
				<tr><th><?php esc_html_e( 'Fees', 'rentbyhosting' ); ?></th><td><?php echo esc_html( Settings::format_money( (float) $row['fees_total'] ) ); ?></td></tr>
				<?php foreach ( (array) ( $row['items'] ?? array() ) as $item ) : ?>
					<tr><th><?php echo esc_html( (string) ( $item['name'] ?? __( 'Fee', 'rentbyhosting' ) ) ); ?></th><td><?php echo esc_html( Settings::format_money( (float) ( $item['amount'] ?? 0 ) ) ); ?></td></tr>
				<?php endforeach; ?>
				<?php foreach ( (array) ( $row['taxes'] ?? array() ) as $tax ) : ?>
					<?php
					$label = (string) ( $tax['label'] ?? __( 'Tax', 'rentbyhosting' ) );
					if ( ! empty( $tax['rate'] ) ) {
						$label .= ' (' . number_format_i18n( (float) $tax['rate'], 4 ) . '%)';
					}
					?>
					<tr><th><?php echo esc_html( $label ); ?></th><td><?php echo esc_html( Settings::format_money( (float) ( $tax['amount'] ?? 0 ) ) ); ?></td></tr>
				<?php endforeach; ?>
				<tr><th><?php esc_html_e( 'Grand total', 'rentbyhosting' ); ?></th><td><?php echo esc_html( Settings::format_money( (float) $row['grand_total'] ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Collected / due', 'rentbyhosting' ); ?></th><td><?php echo esc_html( Settings::format_money( (float) $row['amount_paid'] ) . ' / ' . Settings::format_money( (float) $row['amount_due'] ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Gateway', 'rentbyhosting' ); ?></th><td><?php echo esc_html( $row['gateway'] . ' ' . $row['gateway_ref'] ); ?></td></tr>
				<?php if ( 'venmo' === $row['gateway'] && ! empty( $row['venmo_reported_at'] ) ) : ?>
					<?php if ( ! empty( $row['venmo_sender'] ) ) : ?>
						<tr><th><?php esc_html_e( 'Guest Venmo account', 'rentbyhosting' ); ?></th><td><?php echo esc_html( Venmo::format_identity( (string) $row['venmo_sender'] ) ); ?></td></tr>
					<?php endif; ?>
					<tr><th><?php esc_html_e( 'Venmo payment reported', 'rentbyhosting' ); ?></th><td><?php echo esc_html( Venmo::format_time( (string) $row['venmo_reported_at'] ) ); ?></td></tr>
				<?php endif; ?>
				<?php if ( 'cancelled' === $row['status'] ) : ?>
					<tr><th><?php esc_html_e( 'Cancelled', 'rentbyhosting' ); ?></th><td><?php echo esc_html( trim( (string) $row['cancelled_at'] . ' · ' . ( Cancellation::is_payment_cancel( $row ) ? __( 'payment cancelled', 'rentbyhosting' ) : (string) $row['cancelled_by'] ) ) ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Return percent', 'rentbyhosting' ); ?></th><td><?php echo esc_html( rtrim( rtrim( number_format_i18n( (float) $row['cancel_percent'], 2 ), '0' ), '.' ) . '%' . ( ! empty( $row['cancel_override'] ) ? ' (' . __( 'admin override', 'rentbyhosting' ) . ')' : '' ) ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Cancellation amount', 'rentbyhosting' ); ?></th><td><?php echo esc_html( Settings::format_money( (float) $row['cancel_base'] ) ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Refund due', 'rentbyhosting' ); ?></th><td><?php echo esc_html( Settings::format_money( (float) $row['cancel_refund'] ) ); ?></td></tr>
				<?php endif; ?>
				<?php if ( self::has_satisfaction_refund( $row ) ) : ?>
					<tr><th><?php esc_html_e( 'Guest satisfaction refund', 'rentbyhosting' ); ?></th><td><?php echo esc_html( self::satisfaction_refund_label( $row ) ); ?></td></tr>
				<?php endif; ?>
			</table>
			<?php if ( 'cancelled' === $row['status'] ) : ?>
				<form method="post" class="rh-inline">
					<?php wp_nonce_field( 'rh_reservation_action' ); ?>
					<input type="hidden" name="page" value="rentbyhosting-reservations" />
					<input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>" />
					<input type="hidden" name="rh_action" value="override_cancel" />
					<label>
						<?php esc_html_e( 'Override return percent', 'rentbyhosting' ); ?>
						<input type="number" step="0.01" min="0" max="100" name="cancel_percent" value="<?php echo esc_attr( (string) $row['cancel_percent'] ); ?>" />
					</label>
					<?php submit_button( __( 'Save override', 'rentbyhosting' ), 'secondary', '', false ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Reservation status, noting payments that need admin attention.
	 *
	 * @param array $row Reservation.
	 * @return string
	 */
	private static function status_label( array $row ): string {
		if ( Engine::in_payment_review( $row ) ) {
			return __( 'pending (payment needs review)', 'rentbyhosting' );
		}
		if ( Engine::is_reopened( $row ) ) {
			return __( 'pending (reopened by admin)', 'rentbyhosting' );
		}
		if ( Venmo::is_reported( $row ) ) {
			return __( 'pending (check Venmo payment)', 'rentbyhosting' );
		}
		return (string) $row['status'];
	}

	/**
	 * Whether a guest satisfaction refund has been stored on the reservation.
	 *
	 * @param array $row Reservation.
	 * @return bool
	 */
	private static function has_satisfaction_refund( array $row ): bool {
		return (float) ( $row['satisfaction_refund'] ?? 0 ) > 0 || '' !== trim( (string) ( $row['refund_note'] ?? '' ) );
	}

	/**
	 * Guest satisfaction refund amount, with the description on the same line.
	 *
	 * @param array $row Reservation.
	 * @return string
	 */
	private static function satisfaction_refund_label( array $row ): string {
		$label = Settings::format_money( (float) ( $row['satisfaction_refund'] ?? 0 ) );
		$note  = trim( (string) ( $row['refund_note'] ?? '' ) );
		if ( '' !== $note ) {
			$label .= ' — ' . $note;
		}
		return $label;
	}
}
